<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function profileRespond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function profileInput(): array
{
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        profileRespond(400, ['error' => 'Не удалось прочитать данные профиля.']);
    }
    return $input;
}

function profileString(array $input, string $key): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value)) {
        profileRespond(422, ['error' => 'Проверьте значения полей профиля.']);
    }
    return trim($value);
}

try {
    if (!stud_is_authenticated() || !stud_can('profile')) {
        profileRespond(403, ['error' => 'Личный кабинет недоступен для этой учётной записи.']);
    }
    if (stud_must_change_password()) {
        profileRespond(403, ['error' => 'Сначала смените временный пароль.']);
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['GET', 'PUT'], true)) {
        header('Allow: GET, PUT');
        profileRespond(405, ['error' => 'Метод запроса не поддерживается.']);
    }

    $db = stud_db();
    $userId = (int)$_SESSION['auth_user']['id'];

    if ($method === 'GET') {
        if ($studRole === 'student') {
            $statement = $db->prepare(
                'SELECT p.`логин` AS `login`, s.`id_студента` AS `studentTicket`,
                        s.`фамилия` AS `lastName`,
                        s.`имя` AS `firstName`, s.`отчество` AS `patronymic`,
                        s.`номер_телефона` AS `phone`, s.`email`,
                        DATE_FORMAT(s.`дата_рождения`, \'%Y-%m-%d\') AS `birth`,
                        g.`id_группы` AS `groupId`, g.`название_группы` AS `group`,
                        f.`id_факультет` AS `facultyId`, f.`название` AS `faculty`
                 FROM `Пользователи` p
                 JOIN `Информация_о_студентах` s ON s.`id_студента` = p.`id_пользователя`
                 JOIN `Группы` g ON g.`id_группы` = s.`id_группы`
                 JOIN `Факультет` f ON f.`id_факультет` = g.`id_факультет`
                 WHERE p.`id_пользователя` = :user_id LIMIT 1'
            );
            $statement->execute(['user_id' => $userId]);
            $profile = $statement->fetch();
            if (!$profile) {
                profileRespond(404, ['error' => 'Профиль студента не найден в базе данных.']);
            }

            $faculties = $db->query(
                'SELECT `id_факультет` AS `id`, `название` AS `name`
                 FROM `Факультет` ORDER BY `название`'
            )->fetchAll();
            $groups = $db->query(
                'SELECT `id_группы` AS `id`, `название_группы` AS `name`,
                        `id_факультет` AS `facultyId`
                 FROM `Группы` ORDER BY `название_группы`'
            )->fetchAll();
            $eventTypes = $db->query(
                'SELECT `id_типа_мероприятия` AS `id`, `название_типа` AS `name`
                 FROM `Тип_мероприятия` ORDER BY `название_типа`'
            )->fetchAll();

            $eventsQuery = $db->prepare(
                'SELECT e.`id_мероприятия` AS `id`, e.`название_мероприятия` AS `title`,
                        e.`описание` AS `description`, e.`дата_проведения` AS `date`,
                        e.`время_проведения` AS `startTime`,
                        e.`время_окончания` AS `endTime`,
                        e.`место_проведения` AS `location`,
                        t.`название_типа` AS `type`, l.`название_уровня` AS `level`,
                        GROUP_CONCAT(DISTINCT r.`название_роли` ORDER BY r.`id_роли` SEPARATOR \', \') AS `roles`
                 FROM `Документы_и_студенты` ds
                 JOIN `Документы` d ON d.`номер_документа` = ds.`номер_документа`
                 JOIN `План_мероприятий` e ON e.`id_мероприятия` = d.`id_мероприятия`
                 JOIN `Тип_мероприятия` t ON t.`id_типа_мероприятия` = e.`id_типа_мероприятия`
                 JOIN `Уровень_мероприятия` l ON l.`id_уровня` = e.`id_уровня`
                 LEFT JOIN `Роли` r ON r.`id_роли` = ds.`id_роли`
                 WHERE ds.`id_студента` = :student_id
                 GROUP BY e.`id_мероприятия`, e.`название_мероприятия`, e.`описание`,
                          e.`дата_проведения`, e.`время_проведения`, e.`время_окончания`,
                          e.`место_проведения`, t.`название_типа`, l.`название_уровня`
                 ORDER BY e.`дата_проведения` DESC, e.`id_мероприятия` DESC'
            );
            $eventsQuery->execute(['student_id' => $userId]);

            profileRespond(200, [
                'profile' => $profile,
                'faculties' => $faculties,
                'groups' => $groups,
                'eventTypes' => $eventTypes,
                'events' => $eventsQuery->fetchAll(),
            ]);
        }

        if ($studRole === 'employee') {
            $statement = $db->prepare(
                'SELECT p.`логин` AS `login`,
                        CONCAT_WS(\' \', s.`фамилия`, s.`имя`, s.`отчество`) AS `fullName`,
                        d.`название_подразделения` AS `department`,
                        j.`название_должности` AS `position`
                 FROM `Пользователи` p
                 JOIN `Сотрудники` s ON s.`id_сотрудника` = p.`id_пользователя`
                 JOIN `Подразделение` d ON d.`id_подразделения` = s.`id_подразделения`
                 JOIN `Должность` j ON j.`id_должности` = s.`id_должности`
                 WHERE p.`id_пользователя` = :user_id LIMIT 1'
            );
            $statement->execute(['user_id' => $userId]);
            $profile = $statement->fetch();
            if (!$profile) {
                profileRespond(404, ['error' => 'Профиль сотрудника не найден в базе данных.']);
            }
            profileRespond(200, ['profile' => $profile]);
        }

        profileRespond(403, ['error' => 'Личный кабинет недоступен для этой учётной записи.']);
    }

    if ($studRole !== 'student') {
        profileRespond(403, ['error' => 'Редактировать этот профиль нельзя.']);
    }

    $expectedToken = $_SESSION['csrf_token'] ?? '';
    $providedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$expectedToken || !$providedToken || !hash_equals($expectedToken, $providedToken)) {
        profileRespond(419, ['error' => 'Сессия устарела. Обновите страницу и попробуйте снова.']);
    }

    $input = profileInput();
    $lastName = profileString($input, 'lastName');
    $firstName = profileString($input, 'firstName');
    $patronymic = profileString($input, 'patronymic');
    $phone = profileString($input, 'phone');
    $email = profileString($input, 'email');
    $birth = profileString($input, 'birth');
    $facultyId = filter_var($input['facultyId'] ?? null, FILTER_VALIDATE_INT);
    $groupId = filter_var($input['groupId'] ?? null, FILTER_VALIDATE_INT);

    if ($lastName === '' || $firstName === '' ||
        mb_strlen($lastName, 'UTF-8') > 100 ||
        mb_strlen($firstName, 'UTF-8') > 100 ||
        mb_strlen($patronymic, 'UTF-8') > 100) {
        profileRespond(422, ['error' => 'Укажите фамилию и имя; длина каждого поля не должна превышать 100 символов.']);
    }
    if (mb_strlen($phone, 'UTF-8') > 20 || ($phone !== '' && preg_match('/^[0-9+()\-\s]+$/u', $phone) !== 1)) {
        profileRespond(422, ['error' => 'Проверьте номер телефона.']);
    }
    if (mb_strlen($email, 'UTF-8') > 255 || ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
        profileRespond(422, ['error' => 'Проверьте адрес электронной почты.']);
    }
    if ($birth !== '') {
        $parsedBirth = DateTimeImmutable::createFromFormat('!Y-m-d', $birth);
        if (!$parsedBirth || $parsedBirth->format('Y-m-d') !== $birth || $birth > date('Y-m-d')) {
            profileRespond(422, ['error' => 'Проверьте дату рождения.']);
        }
    }
    if (!$facultyId || !$groupId) {
        profileRespond(422, ['error' => 'Выберите факультет и группу.']);
    }

    $groupCheck = $db->prepare(
        'SELECT 1 FROM `Группы`
         WHERE `id_группы` = :group_id AND `id_факультет` = :faculty_id LIMIT 1'
    );
    $groupCheck->execute(['group_id' => $groupId, 'faculty_id' => $facultyId]);
    if (!$groupCheck->fetchColumn()) {
        profileRespond(422, ['error' => 'Выбранная группа не относится к указанному факультету.']);
    }

    $update = $db->prepare(
        'UPDATE `Информация_о_студентах`
         SET `фамилия` = :last_name, `имя` = :first_name, `отчество` = :patronymic,
             `номер_телефона` = :phone, `email` = :email, `дата_рождения` = :birth,
             `id_группы` = :group_id
         WHERE `id_студента` = :student_id'
    );
    $update->execute([
        'last_name' => $lastName,
        'first_name' => $firstName,
        'patronymic' => $patronymic !== '' ? $patronymic : null,
        'phone' => $phone !== '' ? $phone : null,
        'email' => $email !== '' ? $email : null,
        'birth' => $birth !== '' ? $birth : null,
        'group_id' => $groupId,
        'student_id' => $userId,
    ]);

    $name = trim(implode(' ', array_filter([$lastName, $firstName, $patronymic])));
    $_SESSION['auth_user']['name'] = $name;

    profileRespond(200, ['message' => 'Данные профиля обновлены.']);
} catch (PDOException $exception) {
    error_log('Profile API database error: ' . $exception->getMessage());
    profileRespond(500, ['error' => 'Не удалось загрузить или сохранить профиль. Попробуйте позже.']);
} catch (Throwable $exception) {
    error_log('Profile API failure: ' . $exception->getMessage());
    profileRespond(500, ['error' => 'Не удалось обработать профиль. Попробуйте позже.']);
}
