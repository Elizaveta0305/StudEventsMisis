<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/service-memo.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

final class EventApiError extends RuntimeException
{
    public int $status;

    public function __construct(string $message, int $status = 400)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function normalizeText(string $value): string
{
    $value = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
    return mb_strtolower(str_replace('ё', 'е', $value), 'UTF-8');
}

function requestBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }

    try {
        $body = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new EventApiError('Некорректный JSON запроса.');
    }

    if (!is_array($body)) {
        throw new EventApiError('Ожидался JSON-объект.');
    }

    return $body;
}

function requireCsrf(): void
{
    $expected = $_SESSION['csrf_token'] ?? '';
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$expected || !$provided || !hash_equals($expected, $provided)) {
        throw new EventApiError('Сессия устарела. Обновите страницу и попробуйте снова.', 419);
    }
}

function resolveLookupId(PDO $db, string $table, string $idColumn, string $nameColumn, string $name): int
{
    $allowed = [
        'Тип_мероприятия' => ['id_типа_мероприятия', 'название_типа'],
        'Уровень_мероприятия' => ['id_уровня', 'название_уровня'],
    ];
    if (!isset($allowed[$table]) || $allowed[$table] !== [$idColumn, $nameColumn]) {
        throw new LogicException('Недопустимый справочник.');
    }

    $statement = $db->prepare("SELECT `$idColumn` FROM `$table` WHERE `$nameColumn` = :name LIMIT 1");
    $statement->execute(['name' => $name]);
    $id = $statement->fetchColumn();
    if ($id !== false) {
        return (int)$id;
    }

    throw new EventApiError("В справочнике отсутствует значение «$name».", 422);
}

function lookupRoleIds(PDO $db): array
{
    $roleIds = [];
    foreach ($db->query('SELECT `id_роли`, `название_роли` FROM `Роли`')->fetchAll() as $row) {
        $roleIds[normalizeText($row['название_роли'])] = (int)$row['id_роли'];
    }

    $aliases = [
        'organizers' => ['организатор'],
        'volunteers' => ['волонтер'],
        'participants' => ['участник'],
    ];
    $resolved = [];
    foreach ($aliases as $key => $names) {
        foreach ($names as $name) {
            if (isset($roleIds[$name])) {
                $resolved[$key] = $roleIds[$name];
                break;
            }
        }
        if (!isset($resolved[$key])) {
            throw new RuntimeException('В справочнике ролей не найдена роль: ' . $key);
        }
    }

    return $resolved;
}

function resolveEmployeeId(PDO $db, string $name): ?int
{
    if (trim($name) === '') {
        return null;
    }

    $statement = $db->query(
        'SELECT `id_сотрудника`, CONCAT_WS(\' \', `фамилия`, `имя`, `отчество`) AS `ФИО`
         FROM `Сотрудники`'
    );
    foreach ($statement->fetchAll() as $employee) {
        if (normalizeText($employee['ФИО']) === normalizeText($name)) {
            return (int)$employee['id_сотрудника'];
        }
    }

    throw new EventApiError('Ответственный должен быть выбран из списка сотрудников базы данных.', 422);
}

function normalizeTime(?string $value, string $field): ?string
{
    $value = trim((string)$value);
    if ($value === '' || preg_match('/^[-–—−]$/u', $value)) {
        return null;
    }
    if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value)) {
        throw new EventApiError("$field: укажите время в формате ЧЧ:ММ или поставьте прочерк.", 422);
    }
    return $value . ':00';
}

function decodeUpload(mixed $value, array $allowedMimes, int $maxBytes, string $field): ?array
{
    if ($value === null || $value === '') {
        return null;
    }

    if (is_string($value)) {
        $url = $value;
        $name = $field;
    } elseif (is_array($value) && isset($value['url']) && is_string($value['url'])) {
        $url = $value['url'];
        $name = (string)($value['name'] ?? $field);
    } else {
        throw new EventApiError("Некорректный файл в поле «{$field}».", 422);
    }

    if (!preg_match('/^data:([a-zA-Z0-9.+-]+\/[a-zA-Z0-9.+-]+);base64,([A-Za-z0-9+\/=]+)$/', $url, $matches)) {
        throw new EventApiError("Не удалось прочитать файл «{$field}». Выберите его заново.", 422);
    }

    $mime = strtolower($matches[1]);
    if (!in_array($mime, $allowedMimes, true)) {
        throw new EventApiError("Недопустимый формат файла «{$field}».", 422);
    }

    $contents = base64_decode($matches[2], true);
    if ($contents === false || strlen($contents) > $maxBytes) {
        throw new EventApiError("Файл «{$field}» превышает допустимый размер.", 422);
    }

    return [
        'name' => mb_substr($name, 0, 255, 'UTF-8'),
        'mime' => $mime,
        'contents' => $contents,
    ];
}

function normalizeRoles(PDO $db, mixed $rawRoles): array
{
    if (!is_array($rawRoles)) {
        $rawRoles = [];
    }

    $studentRows = $db->query(
        'SELECT s.`id_студента`,
                CONCAT_WS(\' \', s.`фамилия`, s.`имя`, s.`отчество`) AS `ФИО`,
                g.`название_группы`
         FROM `Информация_о_студентах` s
         LEFT JOIN `Группы` g ON g.`id_группы` = s.`id_группы`'
    )->fetchAll();
    $studentsByName = [];
    foreach ($studentRows as $student) {
        $studentsByName[normalizeText($student['ФИО'])] = [
            'id' => (int)$student['id_студента'],
            'name' => $student['ФИО'],
            'group' => $student['название_группы'] ?? '',
        ];
    }

    $roles = ['organizers' => [], 'volunteers' => [], 'participants' => []];
    $assignedStudents = [];
    foreach ($roles as $role => $_) {
        $people = $rawRoles[$role] ?? [];
        if (!is_array($people)) {
            throw new EventApiError("Некорректный список студентов: $role.", 422);
        }

        $seen = [];
        foreach ($people as $person) {
            $name = is_string($person) ? trim($person) : trim((string)($person['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $key = normalizeText($name);
            if (!isset($studentsByName[$key])) {
                throw new EventApiError("Студент «$name» не найден в базе данных.", 422);
            }
            if (isset($assignedStudents[$key]) && $assignedStudents[$key] !== $role) {
                throw new EventApiError("Студент «$name» может иметь только одну роль в мероприятии.", 422);
            }
            if (!isset($seen[$key])) {
                $roles[$role][] = $studentsByName[$key];
                $seen[$key] = true;
                $assignedStudents[$key] = $role;
            }
        }
    }

    return $roles;
}

function eventSelectSql(bool $includeCover = true): string
{
    $coverColumn = $includeCover ? 'e.`обложка`' : 'NULL';
    return 'SELECT e.`id_мероприятия`, e.`название_мероприятия`, e.`описание`,
                   e.`дата_проведения`, t.`название_типа`, l.`название_уровня`,
                   e.`время_проведения`, e.`время_окончания`, e.`место_проведения`,
                   ' . $coverColumn . ' AS `обложка`,
                   CONCAT_WS(\' \', s.`фамилия`, s.`имя`, s.`отчество`) AS `ответственный`
            FROM `План_мероприятий` e
            JOIN `Тип_мероприятия` t ON t.`id_типа_мероприятия` = e.`id_типа_мероприятия`
            JOIN `Уровень_мероприятия` l ON l.`id_уровня` = e.`id_уровня`
            LEFT JOIN `Документы` memo ON memo.`номер_документа` = (
                SELECT d.`номер_документа`
                FROM `Документы` d
                JOIN `Вид_документа` v
                  ON v.`id_названия_документа` = d.`id_названия_документа`
                 AND v.`название_документа` = \'Служебная записка\'
                WHERE d.`id_мероприятия` = e.`id_мероприятия`
                  AND d.`имя_файла` LIKE \'Служебная записка — %\'
                ORDER BY d.`номер_документа` DESC
                LIMIT 1
            )
            LEFT JOIN `Сотрудники` s ON s.`id_сотрудника` = memo.`id_исполнителя`';
}

function mapEvent(PDO $db, array $row, bool $includeFiles): array
{
    $eventId = (int)$row['id_мероприятия'];
    $roles = ['organizers' => [], 'volunteers' => [], 'participants' => []];
    $statement = $db->prepare(
        'SELECT ds.`id_студента`,
                CONCAT_WS(\' \', s.`фамилия`, s.`имя`, s.`отчество`) AS `ФИО`,
                g.`название_группы`, r.`название_роли`
         FROM `Документы` d
         JOIN `Документы_и_студенты` ds ON ds.`номер_документа` = d.`номер_документа`
         JOIN `Информация_о_студентах` s ON s.`id_студента` = ds.`id_студента`
         LEFT JOIN `Группы` g ON g.`id_группы` = s.`id_группы`
         JOIN `Роли` r ON r.`id_роли` = ds.`id_роли`
         WHERE d.`id_мероприятия` = :event_id
         ORDER BY d.`номер_документа` DESC'
    );
    $statement->execute(['event_id' => $eventId]);
    $roleNames = [
        'организатор' => 'organizers',
        'волонтер' => 'volunteers',
        'участник' => 'participants',
    ];
    $seenStudents = [];
    foreach ($statement->fetchAll() as $person) {
        $studentId = (int)$person['id_студента'];
        if (isset($seenStudents[$studentId])) {
            continue;
        }
        $role = $roleNames[normalizeText($person['название_роли'])] ?? null;
        if ($role !== null) {
            $roles[$role][] = [
                'name' => $person['ФИО'],
                'group' => $person['название_группы'] ?? '',
            ];
            $seenStudents[$studentId] = true;
        }
    }

    $cover = '';
    if ($row['обложка'] !== null && $row['обложка'] !== '') {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($row['обложка']) ?: 'image/jpeg';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $mime = 'image/jpeg';
        }
        $cover = 'data:' . $mime . ';base64,' . base64_encode($row['обложка']);
    }

    $startTime = $row['время_проведения'] ? substr($row['время_проведения'], 0, 5) : '';
    $endTime = $row['время_окончания'] ? substr($row['время_окончания'], 0, 5) : '';
    $event = [
        'id' => (string)$eventId,
        'title' => $row['название_мероприятия'],
        'type' => $row['название_типа'],
        'level' => $row['название_уровня'],
        'date' => $row['дата_проведения'],
        'dateISO' => $row['дата_проведения'],
        'startTime' => $startTime,
        'endTime' => $endTime,
        'time' => $startTime,
        'location' => $row['место_проведения'] ?? '',
        'signer' => $row['ответственный'] ?? '',
        'description' => $row['описание'] ?? '',
        'descriptionHidden' => $row['описание'] === null,
        'roles' => $roles,
    ];

    if ($includeFiles) {
        $event['cover'] = $cover;
        $event['orderFile'] = null;
        $event['serviceMemo'] = null;
        $order = $db->prepare(
            'SELECT d.`имя_файла`, d.`файл`, v.`название_документа`
             FROM `Документы` d
             JOIN `Вид_документа` v ON v.`id_названия_документа` = d.`id_названия_документа`
             WHERE d.`id_мероприятия` = :event_id AND v.`название_документа` = :kind
             ORDER BY d.`номер_документа` DESC LIMIT 1'
        );
        $order->execute(['event_id' => $eventId, 'kind' => 'Приказ']);
        $file = $order->fetch();
        if ($file && $file['файл'] !== null) {
            $extension = strtolower(pathinfo($file['имя_файла'] ?: '', PATHINFO_EXTENSION));
            $mime = [
                'pdf' => 'application/pdf',
                'doc' => 'application/msword',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ][$extension] ?? ((new finfo(FILEINFO_MIME_TYPE))->buffer($file['файл']) ?: 'application/octet-stream');
            $event['orderFile'] = [
                'name' => $file['имя_файла'] ?: 'Приказ',
                'size' => strlen($file['файл']) . ' Б',
                'ext' => strtoupper(pathinfo($file['имя_файла'] ?: '', PATHINFO_EXTENSION)),
                'url' => 'data:' . $mime . ';base64,' . base64_encode($file['файл']),
            ];
        }

        $memo = $db->prepare(
            'SELECT d.`имя_файла`, d.`файл`
             FROM `Документы` d
             JOIN `Вид_документа` v ON v.`id_названия_документа` = d.`id_названия_документа`
             WHERE d.`id_мероприятия` = :event_id
               AND v.`название_документа` = :kind
               AND d.`имя_файла` LIKE :generated_name
             ORDER BY d.`номер_документа` DESC LIMIT 1'
        );
        $memo->execute([
            'event_id' => $eventId,
            'kind' => 'Служебная записка',
            'generated_name' => 'Служебная записка — %.docx',
        ]);
        $memoFile = $memo->fetch();
        if ($memoFile && $memoFile['файл'] !== null) {
            $memoName = preg_replace(
                '/ \(' . preg_quote((string)$eventId, '/') . '\)\.docx$/i',
                '.docx',
                (string)$memoFile['имя_файла']
            ) ?? (string)$memoFile['имя_файла'];
            $event['serviceMemo'] = [
                'name' => $memoName,
                'size' => strlen($memoFile['файл']) . ' Б',
                'ext' => 'DOCX',
                'url' => 'data:application/vnd.openxmlformats-officedocument.wordprocessingml.document;base64,' . base64_encode($memoFile['файл']),
            ];
        } else {
            $legacyMemo = $db->prepare(
                'SELECT 1
                 FROM `Документы` d
                 JOIN `Вид_документа` v ON v.`id_названия_документа` = d.`id_названия_документа`
                 WHERE d.`id_мероприятия` = :event_id
                   AND v.`название_документа` = :kind
                   AND d.`имя_файла` LIKE :legacy_name
                   AND d.`имя_файла` LIKE :legacy_extension
                 LIMIT 1'
            );
            $legacyMemo->execute([
                'event_id' => $eventId,
                'kind' => 'Служебная записка',
                'legacy_name' => 'Служебная записка — %',
                'legacy_extension' => '%.doc',
            ]);
            if ($legacyMemo->fetchColumn()) {
                $generated = stud_build_service_memo($event);
                $event['serviceMemo'] = [
                    'name' => $generated['name'],
                    'size' => strlen($generated['contents']) . ' Б',
                    'ext' => 'DOCX',
                    'url' => 'data:application/vnd.openxmlformats-officedocument.wordprocessingml.document;base64,' . base64_encode($generated['contents']),
                ];
            }
        }
    }

    return $event;
}

function findEvent(PDO $db, int $id, bool $includeFiles = true): ?array
{
    $statement = $db->prepare(eventSelectSql() . ' WHERE e.`id_мероприятия` = :id');
    $statement->execute(['id' => $id]);
    $row = $statement->fetch();
    return $row ? mapEvent($db, $row, $includeFiles) : null;
}

function findEmployeeId(PDO $db, string $name): ?int
{
    return resolveEmployeeId($db, $name);
}

function validateEventData(PDO $db, array $input, bool $isCreate): array
{
    $title = trim((string)($input['title'] ?? ''));
    $date = trim((string)($input['date'] ?? $input['dateISO'] ?? ''));
    $type = trim((string)($input['type'] ?? ''));
    $level = trim((string)($input['level'] ?? ''));
    if ($title === '' || mb_strlen($title, 'UTF-8') > 255) {
        throw new EventApiError('Укажите название мероприятия (не более 255 символов).', 422);
    }
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) {
        throw new EventApiError('Укажите корректную дату мероприятия.', 422);
    }
    if ($isCreate && $date < date('Y-m-d') && !stud_can('admin')) {
        throw new EventApiError('Создать мероприятие задним числом может только администратор.', 403);
    }
    if ($type === '' || $level === '') {
        throw new EventApiError('Выберите тип и уровень мероприятия.', 422);
    }
    $allowedLevels = ['университетский', 'городской', 'региональный', 'всероссийский', 'международный'];
    if (!in_array(normalizeText($level), $allowedLevels, true)) {
        throw new EventApiError('Выберите допустимый уровень мероприятия из списка.', 422);
    }

    $signer = trim((string)($input['signer'] ?? ''));
    $responsibleId = findEmployeeId($db, $signer);
    $roles = normalizeRoles($db, $input['roles'] ?? []);

    return [
        'title' => $title,
        'typeId' => resolveLookupId($db, 'Тип_мероприятия', 'id_типа_мероприятия', 'название_типа', $type),
        'type' => $type,
        'levelId' => resolveLookupId($db, 'Уровень_мероприятия', 'id_уровня', 'название_уровня', $level),
        'level' => $level,
        'date' => $date,
        'startTime' => normalizeTime(isset($input['startTime']) ? (string)$input['startTime'] : (string)($input['time'] ?? ''), 'Начало мероприятия'),
        'endTime' => normalizeTime(isset($input['endTime']) ? (string)$input['endTime'] : '', 'Окончание мероприятия'),
        'location' => trim((string)($input['location'] ?? '')),
        'signer' => $signer,
        'responsibleId' => $responsibleId,
        'description' => !empty($input['descriptionHidden']) ? null : trim((string)($input['description'] ?? '')),
        'roles' => $roles,
        'cover' => decodeUpload($input['cover'] ?? null, ['image/jpeg', 'image/png', 'image/webp'], 1572864, 'обложка'),
        'coverProvided' => array_key_exists('cover', $input),
        'orderFileProvided' => array_key_exists('orderFile', $input),
        'orderFile' => decodeUpload($input['orderFile'] ?? null, [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ], 2621440, 'приказ'),
    ];
}

function saveServiceMemo(PDO $db, int $eventId, ?int $executorId, array $data): int
{
    if ($executorId === null) {
        throw new EventApiError('Для автоматического создания служебной записки выберите ответственного сотрудника из базы.', 422);
    }

    $findType = $db->prepare(
        'SELECT `id_названия_документа` FROM `Вид_документа`
         WHERE `название_документа` = :name LIMIT 1'
    );
    $findType->execute(['name' => 'Служебная записка']);
    $documentTypeId = $findType->fetchColumn();
    if ($documentTypeId === false) {
        throw new RuntimeException('В справочнике документов отсутствует тип «Служебная записка».');
    }

    $memo = stud_build_service_memo($data);
    $find = $db->prepare(
        'SELECT `номер_документа` FROM `Документы`
         WHERE `id_мероприятия` = :event_id
           AND `id_названия_документа` = :type_id
           AND `имя_файла` LIKE :generated_name
         ORDER BY `номер_документа` DESC LIMIT 1'
    );
    $find->execute([
        'event_id' => $eventId,
        'type_id' => $documentTypeId,
        'generated_name' => 'Служебная записка — %',
    ]);
    $documentId = $find->fetchColumn();

    if ($documentId !== false) {
        $update = $db->prepare(
            'UPDATE `Документы`
             SET `файл` = :file, `имя_файла` = :name, `дата_создания` = :created,
                 `id_исполнителя` = :executor
             WHERE `номер_документа` = :id'
        );
        $update->execute([
            'file' => $memo['contents'],
            'name' => $memo['name'],
            'created' => date('Y-m-d'),
            'executor' => $executorId,
            'id' => $documentId,
        ]);
        return (int)$documentId;
    }

    $insert = $db->prepare(
        'INSERT INTO `Документы` (`файл`, `имя_файла`, `дата_создания`,
                                  `id_названия_документа`, `id_исполнителя`, `id_мероприятия`)
         VALUES (:file, :name, :created, :type_id, :executor, :event_id)'
    );
    $insert->execute([
        'file' => $memo['contents'],
        'name' => $memo['name'],
        'created' => date('Y-m-d'),
        'type_id' => $documentTypeId,
        'executor' => $executorId,
        'event_id' => $eventId,
    ]);
    return (int)$db->lastInsertId();
}

function saveStudentLinks(PDO $db, int $eventId, int $documentId, array $roles): void
{
    $roleIds = lookupRoleIds($db);
    $db->prepare(
        'DELETE ds FROM `Документы_и_студенты` ds
         JOIN `Документы` d ON d.`номер_документа` = ds.`номер_документа`
         WHERE d.`id_мероприятия` = :event_id'
    )->execute(['event_id' => $eventId]);

    $insert = $db->prepare(
        'INSERT INTO `Документы_и_студенты` (`номер_документа`, `id_студента`, `id_роли`)
         VALUES (:document_id, :student_id, :role_id)'
    );
    foreach ($roles as $role => $people) {
        foreach ($people as $person) {
            $insert->execute([
                'document_id' => $documentId,
                'student_id' => $person['id'],
                'role_id' => $roleIds[$role],
            ]);
        }
    }
}

function saveOrderFile(PDO $db, int $eventId, ?int $executorId, ?array $file): void
{
    $findType = $db->prepare('SELECT `id_названия_документа` FROM `Вид_документа` WHERE `название_документа` = :name LIMIT 1');
    $findType->execute(['name' => 'Приказ']);
    $documentTypeId = $findType->fetchColumn();
    if ($documentTypeId === false) {
        throw new RuntimeException('В справочнике документов отсутствует тип «Приказ».');
    }

    $find = $db->prepare(
        'SELECT `номер_документа` FROM `Документы`
         WHERE `id_мероприятия` = :event_id AND `id_названия_документа` = :type_id
         ORDER BY `номер_документа` DESC'
    );
    $find->execute(['event_id' => $eventId, 'type_id' => $documentTypeId]);
    $documentIds = array_map('intval', $find->fetchAll(PDO::FETCH_COLUMN));

    if ($file === null) {
        if ($documentIds) {
            $delete = $db->prepare('DELETE FROM `Документы` WHERE `номер_документа` = :id');
            foreach ($documentIds as $documentId) {
                $delete->execute(['id' => $documentId]);
            }
        }
        return;
    }

    if ($executorId === null) {
        throw new EventApiError('Чтобы прикрепить приказ, выберите ответственного сотрудника из базы.', 422);
    }

    $today = date('Y-m-d');
    if ($documentIds) {
        $update = $db->prepare(
            'UPDATE `Документы`
             SET `файл` = :file, `дата_создания` = :created, `id_исполнителя` = :executor,
                 `имя_файла` = :name
             WHERE `номер_документа` = :id'
        );
        $update->execute([
            'file' => $file['contents'],
            'created' => $today,
            'executor' => $executorId,
            'name' => $file['name'],
            'id' => $documentIds[0],
        ]);
        if (count($documentIds) > 1) {
            $delete = $db->prepare('DELETE FROM `Документы` WHERE `номер_документа` = :id');
            foreach (array_slice($documentIds, 1) as $documentId) {
                $delete->execute(['id' => $documentId]);
            }
        }
        return;
    }

    $insert = $db->prepare(
        'INSERT INTO `Документы` (`файл`, `дата_создания`, `id_названия_документа`,
                                  `id_исполнителя`, `id_мероприятия`, `имя_файла`)
         VALUES (:file, :created, :type_id, :executor, :event_id, :name)'
    );
    $insert->execute([
        'file' => $file['contents'],
        'created' => $today,
        'type_id' => $documentTypeId,
        'executor' => $executorId,
        'event_id' => $eventId,
        'name' => $file['name'],
    ]);
}

function persistEvent(PDO $db, array $input, ?int $eventId): array
{
    $existing = $eventId !== null ? findEvent($db, $eventId, true) : null;
    if ($eventId !== null && $existing === null) {
        throw new EventApiError('Мероприятие не найдено.', 404);
    }
    if ($existing !== null) {
        $input = array_replace($existing, $input);
    }
    $data = validateEventData($db, $input, $eventId === null);
    if (!$data['coverProvided'] && $existing) {
        $data['cover'] = null;
    }

    $db->beginTransaction();
    try {
        if ($eventId === null) {
            $insert = $db->prepare(
                'INSERT INTO `План_мероприятий`
                    (`название_мероприятия`, `описание`, `дата_проведения`, `id_типа_мероприятия`,
                     `id_уровня`, `время_проведения`, `время_окончания`, `место_проведения`,
                     `обложка`)
                 VALUES
                    (:title, :description, :date, :type_id, :level_id, :start_time, :end_time,
                     :location, :cover)'
            );
            $insert->execute([
                'title' => $data['title'],
                'description' => $data['description'],
                'date' => $data['date'],
                'type_id' => $data['typeId'],
                'level_id' => $data['levelId'],
                'start_time' => $data['startTime'],
                'end_time' => $data['endTime'],
                'location' => $data['location'] ?: null,
                'cover' => $data['cover']['contents'] ?? null,
            ]);
            $eventId = (int)$db->lastInsertId();
        } else {
            $update = $db->prepare(
                'UPDATE `План_мероприятий`
                 SET `название_мероприятия` = :title, `описание` = :description,
                     `дата_проведения` = :date, `id_типа_мероприятия` = :type_id,
                     `id_уровня` = :level_id, `время_проведения` = :start_time,
                     `время_окончания` = :end_time, `место_проведения` = :location,
                     `обложка` = CASE WHEN :cover_provided = 1 THEN :cover ELSE `обложка` END
                 WHERE `id_мероприятия` = :id'
            );
            $update->execute([
                'title' => $data['title'],
                'description' => $data['description'],
                'date' => $data['date'],
                'type_id' => $data['typeId'],
                'level_id' => $data['levelId'],
                'start_time' => $data['startTime'],
                'end_time' => $data['endTime'],
                'location' => $data['location'] ?: null,
                'cover_provided' => $data['coverProvided'] ? 1 : 0,
                'cover' => $data['cover']['contents'] ?? null,
                'id' => $eventId,
            ]);
        }

        if ($data['orderFileProvided']) {
            saveOrderFile($db, $eventId, $data['responsibleId'], $data['orderFile']);
        }
        $memoDocumentId = saveServiceMemo($db, $eventId, $data['responsibleId'], $data);
        saveStudentLinks($db, $eventId, $memoDocumentId, $data['roles']);

        $db->commit();
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }

    return findEvent($db, $eventId, true) ?? throw new RuntimeException('Сохранённое мероприятие не удалось загрузить.');
}

function fetchDirectory(PDO $db): array
{
    $students = $db->query(
        'SELECT CONCAT_WS(\' \', s.`фамилия`, s.`имя`, s.`отчество`) AS `name`,
                g.`название_группы` AS `group`
         FROM `Информация_о_студентах` s
         LEFT JOIN `Группы` g ON g.`id_группы` = s.`id_группы`
         ORDER BY s.`фамилия`, s.`имя`, s.`отчество`'
    )->fetchAll();
    $staff = $db->query(
        'SELECT CONCAT_WS(\' \', `фамилия`, `имя`, `отчество`) AS `name`
         FROM `Сотрудники` ORDER BY `фамилия`, `имя`, `отчество`'
    )->fetchAll();
    $eventTypes = $db->query(
        'SELECT `название_типа` AS `name` FROM `Тип_мероприятия` ORDER BY `название_типа`'
    )->fetchAll();
    $allowedLevels = ['университетский', 'городской', 'региональный', 'всероссийский', 'международный'];
    $placeholders = implode(', ', array_fill(0, count($allowedLevels), '?'));
    $levelStatement = $db->prepare(
        'SELECT `название_уровня` AS `name` FROM `Уровень_мероприятия`
         WHERE LOWER(`название_уровня`) IN (' . $placeholders . ')
         ORDER BY `id_уровня`'
    );
    $levelStatement->execute($allowedLevels);
    $eventLevels = $levelStatement->fetchAll();
    return [
        'students' => $students,
        'staff' => $staff,
        'eventTypes' => $eventTypes,
        'eventLevels' => $eventLevels,
    ];
}

try {
    if (!stud_is_authenticated()) {
        throw new EventApiError('Для работы с мероприятиями необходимо войти в систему.', 401);
    }
    if (stud_must_change_password()) {
        throw new EventApiError('Сначала смените временный пароль.', 403);
    }

    $db = stud_db();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : null;

    if ($method === 'GET') {
        if (($_GET['resource'] ?? '') === 'directory') {
            if (!stud_can('create_event') && !stud_can('edit_event')) {
                throw new EventApiError('Недостаточно прав для просмотра списков студентов.', 403);
            }
            respond(200, fetchDirectory($db));
        }
        if ($id !== null) {
            $event = findEvent($db, $id, true);
            if ($event === null) {
                throw new EventApiError('Мероприятие не найдено.', 404);
            }
            respond(200, ['event' => $event]);
        }

        $rows = $db->query(eventSelectSql(false) . ' ORDER BY e.`дата_проведения`, e.`время_проведения`, e.`id_мероприятия`')->fetchAll();
        $events = array_map(static fn($row) => mapEvent($db, $row, false), $rows);
        respond(200, ['events' => $events]);
    }

    requireCsrf();
    if ($method === 'POST') {
        if (!stud_can('create_event')) {
            throw new EventApiError('Недостаточно прав для создания мероприятия.', 403);
        }
        respond(201, ['event' => persistEvent($db, requestBody(), null)]);
    }

    if ($method === 'PUT' || $method === 'PATCH') {
        if (!stud_can('edit_event')) {
            throw new EventApiError('Недостаточно прав для изменения мероприятия.', 403);
        }
        if ($id === null) {
            throw new EventApiError('Не указан идентификатор мероприятия.');
        }
        respond(200, ['event' => persistEvent($db, requestBody(), $id)]);
    }

    if ($method === 'DELETE') {
        if (!stud_can('delete_event')) {
            throw new EventApiError('Недостаточно прав для удаления мероприятия.', 403);
        }
        if ($id === null) {
            throw new EventApiError('Не указан идентификатор мероприятия.');
        }
        $db->beginTransaction();
        try {
            $statement = $db->prepare('DELETE FROM `План_мероприятий` WHERE `id_мероприятия` = :id');
            $statement->execute(['id' => $id]);
            if ($statement->rowCount() === 0) {
                throw new EventApiError('Мероприятие не найдено.', 404);
            }
            $db->commit();
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
        respond(200, ['deleted' => true]);
    }

    header('Allow: GET, POST, PUT, PATCH, DELETE');
    throw new EventApiError('Метод запроса не поддерживается.', 405);
} catch (EventApiError $exception) {
    respond($exception->status, ['error' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log('Events API failure: ' . $exception->getMessage());
    respond(500, ['error' => 'Не удалось обработать запрос к мероприятиям. Проверьте конфигурацию базы и справочники.']);
}
