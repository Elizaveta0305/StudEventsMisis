<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/registration.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function adminUsersRespond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function adminUsersBody(): array
{
    try {
        $body = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        adminUsersRespond(400, ['error' => 'Некорректные данные запроса.']);
    }

    if (!is_array($body)) {
        adminUsersRespond(400, ['error' => 'Ожидались данные запроса.']);
    }
    return $body;
}

function adminUsersString(array $input, string $key): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value)) {
        adminUsersRespond(422, ['error' => 'Проверьте значения полей формы.']);
    }
    return trim($value);
}

function adminUsersRequireCsrf(): void
{
    $expected = $_SESSION['csrf_token'] ?? '';
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$expected || !$provided || !hash_equals($expected, $provided)) {
        adminUsersRespond(419, ['error' => 'Сессия устарела. Обновите страницу и попробуйте снова.']);
    }
}

function adminUsersDirectory(PDO $db): array
{
    $students = $db->query(
        'SELECT p.`id_пользователя` AS `id`, p.`логин` AS `login`,
                p.`id_уровня_доступа` AS `role`,
                COALESCE(NULLIF(CONCAT_WS(\' \', s.`фамилия`, s.`имя`, s.`отчество`), \'\'), p.`логин`) AS `name`,
                g.`название_группы` AS `detail`
         FROM `Пользователи` p
         LEFT JOIN `Информация_о_студентах` s ON s.`id_студента` = p.`id_пользователя`
         LEFT JOIN `Группы` g ON g.`id_группы` = s.`id_группы`
         WHERE p.`id_уровня_доступа` = \'student\'
         ORDER BY s.`фамилия`, s.`имя`, s.`отчество`'
    )->fetchAll();
    $employees = $db->query(
        'SELECT p.`id_пользователя` AS `id`, p.`логин` AS `login`,
                p.`id_уровня_доступа` AS `role`,
                COALESCE(NULLIF(CONCAT_WS(\' \', s.`фамилия`, s.`имя`, s.`отчество`), \'\'), p.`логин`) AS `name`,
                d.`название_подразделения` AS `detail`
         FROM `Пользователи` p
         LEFT JOIN `Сотрудники` s ON s.`id_сотрудника` = p.`id_пользователя`
         LEFT JOIN `Подразделение` d ON d.`id_подразделения` = s.`id_подразделения`
         WHERE p.`id_уровня_доступа` IN (\'employee\', \'teacher\')
         ORDER BY s.`фамилия`, s.`имя`, s.`отчество`'
    )->fetchAll();

    $normalizeUser = static fn(array $user): array => [
        'id' => (int)$user['id'],
        'role' => (string)$user['role'],
        'name' => trim((string)$user['name']),
        'login' => (string)$user['login'],
        'detail' => (string)($user['detail'] ?? ''),
    ];
    $students = array_map($normalizeUser, $students);
    $employees = array_map($normalizeUser, $employees);

    return ['students' => $students, 'employees' => $employees];
}

function adminUsersCreateStudent(PDO $db, array $input): never
{
    $studentNumber = adminUsersString($input, 'student_number');
    $firstName = adminUsersString($input, 'first_name');
    $lastName = adminUsersString($input, 'last_name');
    $patronymic = adminUsersString($input, 'patronymic');
    $phone = adminUsersString($input, 'phone');
    $birthDate = adminUsersString($input, 'birth_date');
    $login = adminUsersString($input, 'login');
    $password = $input['password'] ?? null;
    $passwordConfirmation = $input['password_confirmation'] ?? null;
    $facultyId = filter_var($input['faculty_id'] ?? null, FILTER_VALIDATE_INT);
    $groupId = filter_var($input['group_id'] ?? null, FILTER_VALIDATE_INT);

    if (!preg_match('/^[1-9]\d{0,9}$/', $studentNumber) || (int)$studentNumber > 2147483647) {
        adminUsersRespond(422, ['error' => 'Введите корректный номер студенческого билета.']);
    }
    if ($firstName === '' || $lastName === '' ||
        mb_strlen($firstName, 'UTF-8') > 100 ||
        mb_strlen($lastName, 'UTF-8') > 100 ||
        mb_strlen($patronymic, 'UTF-8') > 100) {
        adminUsersRespond(422, ['error' => 'Проверьте имя, фамилию и отчество: длина каждого не должна превышать 100 символов.']);
    }
    if (mb_strlen($phone, 'UTF-8') > 20 || ($phone !== '' && preg_match('/^[0-9+()\-\s]+$/u', $phone) !== 1)) {
        adminUsersRespond(422, ['error' => 'Проверьте номер телефона.']);
    }
    $parsedBirthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate);
    if (!$parsedBirthDate || $parsedBirthDate->format('Y-m-d') !== $birthDate || $birthDate > date('Y-m-d')) {
        adminUsersRespond(422, ['error' => 'Укажите корректную дату рождения.']);
    }
    if (!$facultyId || !$groupId) {
        adminUsersRespond(422, ['error' => 'Выберите факультет и группу из списка.']);
    }
    $existingAccount = $db->prepare(
        'SELECT `id_уровня_доступа` FROM `Пользователи`
         WHERE `id_пользователя` = :user_id LIMIT 1'
    );
    $existingAccount->execute(['user_id' => (int)$studentNumber]);
    $existingRole = $existingAccount->fetchColumn();
    if ($existingRole === 'employee' || $existingRole === 'teacher') {
        adminUsersRespond(409, [
            'error' => $existingRole === 'teacher'
                ? 'Этот номер уже принадлежит преподавателю. Укажите номер студенческого билета студента.'
                : 'Этот номер уже принадлежит сотруднику. Укажите номер студенческого билета студента.',
        ]);
    }
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $login)) {
        adminUsersRespond(422, ['error' => 'Логин: от 3 до 50 символов — латинские буквы, цифры, точка, дефис или подчёркивание.']);
    }
    if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72) {
        adminUsersRespond(422, ['error' => 'Пароль должен содержать от 12 до 72 байт.']);
    }
    if (!is_string($passwordConfirmation) || !hash_equals($password, $passwordConfirmation)) {
        adminUsersRespond(422, ['error' => 'Пароли не совпадают.']);
    }

    $groupCheck = $db->prepare(
        'SELECT 1 FROM `Группы`
         WHERE `id_группы` = :group_id AND `id_факультет` = :faculty_id LIMIT 1'
    );
    $groupCheck->execute(['group_id' => $groupId, 'faculty_id' => $facultyId]);
    if (!$groupCheck->fetchColumn()) {
        adminUsersRespond(422, ['error' => 'Выбранная группа не относится к указанному факультету.']);
    }

    $register = $db->prepare('CALL `usp_ЗарегистрироватьСтудента`(?, ?, ?, ?, ?, ?, ?, ?)');
    $register->execute([
        (int)$studentNumber,
        $lastName,
        $firstName,
        $patronymic !== '' ? $patronymic : null,
        $phone !== '' ? $phone : null,
        $groupId,
        $login,
        password_hash($password, PASSWORD_DEFAULT),
    ]);
    $register->closeCursor();

    $birthUpdate = $db->prepare(
        'UPDATE `Информация_о_студентах`
         SET `дата_рождения` = :birth_date
         WHERE `id_студента` = :student_id'
    );
    $birthUpdate->execute([
        'birth_date' => $birthDate,
        'student_id' => (int)$studentNumber,
    ]);

    adminUsersRespond(201, ['message' => 'Студент добавлен.']);
}

function adminUsersCreateEmployee(PDO $db, array $input): never
{
    $employeeNumber = filter_var($input['employee_number'] ?? null, FILTER_VALIDATE_INT);
    $departmentId = filter_var($input['department_id'] ?? null, FILTER_VALIDATE_INT);
    $positionId = filter_var($input['position_id'] ?? null, FILTER_VALIDATE_INT);
    $firstName = adminUsersString($input, 'first_name');
    $lastName = adminUsersString($input, 'last_name');
    $patronymic = adminUsersString($input, 'patronymic');
    $login = adminUsersString($input, 'login');
    $password = $input['password'] ?? null;
    $passwordConfirmation = $input['password_confirmation'] ?? null;

    if (!$employeeNumber || $employeeNumber < 1 || $employeeNumber > 2147483647) {
        adminUsersRespond(422, ['error' => 'Введите корректный табельный номер сотрудника.']);
    }
    if ($firstName === '' || $lastName === '' ||
        mb_strlen($firstName, 'UTF-8') > 100 ||
        mb_strlen($lastName, 'UTF-8') > 100 ||
        mb_strlen($patronymic, 'UTF-8') > 100) {
        adminUsersRespond(422, ['error' => 'Проверьте имя, фамилию и отчество: длина каждого не должна превышать 100 символов.']);
    }
    if (!$departmentId || !$positionId) {
        adminUsersRespond(422, ['error' => 'Выберите подразделение и должность из списка.']);
    }
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $login)) {
        adminUsersRespond(422, ['error' => 'Логин: от 3 до 50 символов — латинские буквы, цифры, точка, дефис или подчёркивание.']);
    }
    if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72) {
        adminUsersRespond(422, ['error' => 'Пароль должен содержать от 12 до 72 байт.']);
    }
    if (!is_string($passwordConfirmation) || !hash_equals($password, $passwordConfirmation)) {
        adminUsersRespond(422, ['error' => 'Пароли не совпадают.']);
    }

    $departmentCheck = $db->prepare('SELECT 1 FROM `Подразделение` WHERE `id_подразделения` = :id');
    $departmentCheck->execute(['id' => $departmentId]);
    $positionCheck = $db->prepare(
        'SELECT `название_должности` FROM `Должность`
         WHERE `id_должности` = :id LIMIT 1'
    );
    $positionCheck->execute(['id' => $positionId]);
    $positionName = $positionCheck->fetchColumn();
    if (!$departmentCheck->fetchColumn() || $positionName === false) {
        adminUsersRespond(422, ['error' => 'Подразделение или должность больше не доступны. Обновите страницу.']);
    }

    $normalizedPosition = mb_strtolower(trim((string)$positionName), 'UTF-8');
    $accessLevel = $normalizedPosition === 'преподаватель' ? 'teacher' : 'employee';
    $create = $db->prepare('CALL `usp_СоздатьСотрудника`(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $create->execute([
        (int)$_SESSION['auth_user']['id'],
        $employeeNumber,
        $lastName,
        $firstName,
        $patronymic !== '' ? $patronymic : null,
        $departmentId,
        $positionId,
        $accessLevel,
        $login,
        password_hash($password, PASSWORD_DEFAULT),
        (new DateTimeImmutable('+90 days'))->format('Y-m-d H:i:s'),
    ]);
    $create->closeCursor();

    $message = $accessLevel === 'teacher'
        ? 'Преподаватель добавлен. При первом входе ему потребуется сменить временный пароль.'
        : 'Сотрудник добавлен. При первом входе ему потребуется сменить временный пароль.';
    adminUsersRespond(201, ['message' => $message]);
}

function adminUsersDelete(PDO $db, array $input): never
{
    $userId = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
    $role = $input['role'] ?? null;
    if (!$userId || !in_array($role, ['student', 'employee', 'teacher'], true)) {
        adminUsersRespond(422, ['error' => 'Выберите корректную учётную запись для удаления.']);
    }
    if ($userId === (int)$_SESSION['auth_user']['id']) {
        adminUsersRespond(422, ['error' => 'Нельзя удалить собственную учётную запись.']);
    }

    $db->beginTransaction();
    try {
        $account = $db->prepare(
            'SELECT `id_уровня_доступа` FROM `Пользователи`
             WHERE `id_пользователя` = :user_id FOR UPDATE'
        );
        $account->execute(['user_id' => $userId]);
        if ($account->fetchColumn() !== $role) {
            $db->rollBack();
            adminUsersRespond(404, ['error' => 'Учётная запись не найдена или её роль изменилась.']);
        }

        if ($role === 'student') {
            $deleteParticipations = $db->prepare(
                'DELETE ds FROM `Документы_и_студенты` ds
                 WHERE ds.`id_студента` = :student_id'
            );
            $deleteParticipations->execute(['student_id' => $userId]);
            $deleteProfile = $db->prepare(
                'DELETE FROM `Информация_о_студентах` WHERE `id_студента` = :student_id'
            );
            $deleteProfile->execute(['student_id' => $userId]);
        } else {
            $documentCount = $db->prepare(
                'SELECT COUNT(*) FROM `Документы` WHERE `id_исполнителя` = :employee_id'
            );
            $documentCount->execute(['employee_id' => $userId]);
            if ((int)$documentCount->fetchColumn() > 0) {
                $nullable = $db->prepare(
                    'SELECT `IS_NULLABLE` FROM `information_schema`.`COLUMNS`
                     WHERE `TABLE_SCHEMA` = DATABASE()
                       AND `TABLE_NAME` = :table_name
                       AND `COLUMN_NAME` = :column_name LIMIT 1'
                );
                $nullable->execute(['table_name' => 'Документы', 'column_name' => 'id_исполнителя']);
                if ($nullable->fetchColumn() !== 'YES') {
                    $db->rollBack();
                    adminUsersRespond(409, [
                        'error' => 'Сотрудник указан исполнителем в документах, а схема БД не позволяет отвязать документы. Учётная запись не удалена.',
                    ]);
                }

                $unlinkDocuments = $db->prepare(
                    'UPDATE `Документы` SET `id_исполнителя` = NULL
                     WHERE `id_исполнителя` = :employee_id'
                );
                $unlinkDocuments->execute(['employee_id' => $userId]);
            }

            $deleteProfile = $db->prepare(
                'DELETE FROM `Сотрудники` WHERE `id_сотрудника` = :employee_id'
            );
            $deleteProfile->execute(['employee_id' => $userId]);
        }

        $deleteAccount = $db->prepare(
            'DELETE FROM `Пользователи` WHERE `id_пользователя` = :user_id'
        );
        $deleteAccount->execute(['user_id' => $userId]);
        $db->commit();
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }

    adminUsersRespond(200, ['message' => 'Учётная запись и профиль удалены.']);
}

try {
    if (!stud_is_authenticated() || !stud_can('admin')) {
        adminUsersRespond(403, ['error' => 'Управлять учётными записями может только администратор.']);
    }
    if (stud_must_change_password()) {
        adminUsersRespond(403, ['error' => 'Сначала смените временный пароль.']);
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['GET', 'POST', 'DELETE'], true)) {
        header('Allow: GET, POST, DELETE');
        adminUsersRespond(405, ['error' => 'Метод запроса не поддерживается.']);
    }

    $db = stud_db();
    if ($method === 'GET') {
        $options = stud_registration_options();
        $departments = $db->query(
            'SELECT `id_подразделения` AS `id`, `название_подразделения` AS `name`
             FROM `Подразделение` ORDER BY `название_подразделения`'
        )->fetchAll();
        $positions = $db->query(
            'SELECT `id_должности` AS `id`, `название_должности` AS `name`
             FROM `Должность` ORDER BY `название_должности`'
        )->fetchAll();
        $directory = adminUsersDirectory($db);

        adminUsersRespond(200, [
            'faculties' => array_map(static fn(array $faculty): array => [
                'id' => (int)$faculty['id_факультет'],
                'name' => $faculty['название'],
            ], $options['faculties']),
            'groups' => array_map(static fn(array $group): array => [
                'id' => (int)$group['id_группы'],
                'name' => $group['название_группы'],
                'facultyId' => (int)$group['id_факультет'],
            ], $options['groups']),
            'departments' => array_map(static fn(array $row): array => [
                'id' => (int)$row['id'],
                'name' => $row['name'],
            ], $departments),
            'positions' => array_map(static fn(array $row): array => [
                'id' => (int)$row['id'],
                'name' => $row['name'],
            ], $positions),
            'students' => $directory['students'],
            'employees' => $directory['employees'],
        ]);
    }

    adminUsersRequireCsrf();
    $input = adminUsersBody();
    if ($method === 'DELETE') {
        adminUsersDelete($db, $input);
    }

    $type = $input['type'] ?? null;
    if ($type === 'student') {
        adminUsersCreateStudent($db, $input);
    }
    if ($type === 'employee') {
        adminUsersCreateEmployee($db, $input);
    }
    adminUsersRespond(422, ['error' => 'Неизвестный тип учётной записи.']);
} catch (PDOException $exception) {
    error_log('Admin users API database error: ' . $exception->getMessage());
    if ($exception->getCode() === '23000') {
        if ($method === 'POST' && in_array($input['type'] ?? null, ['student', 'employee'], true)) {
            adminUsersRespond(409, [
                'error' => $input['type'] === 'employee'
                    ? 'Такой табельный номер или логин уже зарегистрирован.'
                    : 'Такой номер студенческого билета или логин уже зарегистрирован.',
            ]);
        }
        adminUsersRespond(409, [
            'error' => 'Запись нельзя удалить из-за связанных данных.',
        ]);
    }
    $sqlState = $exception->errorInfo[0] ?? '';
    if ($sqlState === '45000' && isset($exception->errorInfo[2])) {
        adminUsersRespond(422, ['error' => $exception->errorInfo[2]]);
    }
    adminUsersRespond(500, ['error' => 'Не удалось обработать учётную запись. Проверьте конфигурацию БД и попробуйте снова.']);
} catch (Throwable $exception) {
    error_log('Admin users API failure: ' . $exception->getMessage());
    adminUsersRespond(500, ['error' => 'Не удалось обработать учётную запись. Попробуйте позже.']);
}
