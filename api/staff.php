<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function staffApiRespond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function staffApiBody(): array
{
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) {
        staffApiRespond(400, ['error' => 'Не удалось прочитать данные формы.']);
    }
    return $body;
}

try {
    if (!stud_is_authenticated() || !stud_can('admin')) {
        staffApiRespond(403, ['error' => 'Добавлять сотрудников может только администратор.']);
    }
    if (stud_must_change_password()) {
        staffApiRespond(403, ['error' => 'Сначала смените временный пароль.']);
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $db = stud_db();
    if ($method === 'GET') {
        $departments = $db->query(
            'SELECT `id_подразделения` AS `id`, `название_подразделения` AS `name`
             FROM `Подразделение` ORDER BY `название_подразделения`'
        )->fetchAll();
        $positions = $db->query(
            'SELECT `id_должности` AS `id`, `название_должности` AS `name`
             FROM `Должность` ORDER BY `название_должности`'
        )->fetchAll();
        staffApiRespond(200, ['departments' => $departments, 'positions' => $positions]);
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        staffApiRespond(405, ['error' => 'Метод запроса не поддерживается.']);
    }

    $expectedToken = $_SESSION['csrf_token'] ?? '';
    $providedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$expectedToken || !$providedToken || !hash_equals($expectedToken, $providedToken)) {
        staffApiRespond(419, ['error' => 'Сессия устарела. Обновите страницу и попробуйте снова.']);
    }

    $input = staffApiBody();
    $employeeNumber = filter_var($input['employee_number'] ?? null, FILTER_VALIDATE_INT);
    $departmentId = filter_var($input['department_id'] ?? null, FILTER_VALIDATE_INT);
    $positionId = filter_var($input['position_id'] ?? null, FILTER_VALIDATE_INT);
    $firstName = trim((string)($input['first_name'] ?? ''));
    $lastName = trim((string)($input['last_name'] ?? ''));
    $patronymic = trim((string)($input['patronymic'] ?? ''));
    $login = trim((string)($input['login'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $passwordConfirmation = (string)($input['password_confirmation'] ?? '');

    if (!$employeeNumber || $employeeNumber < 1 || $employeeNumber > 2147483647) {
        staffApiRespond(422, ['error' => 'Введите корректный табельный номер сотрудника.']);
    }
    if ($firstName === '' || $lastName === '' ||
        mb_strlen($firstName, 'UTF-8') > 100 ||
        mb_strlen($lastName, 'UTF-8') > 100 ||
        mb_strlen($patronymic, 'UTF-8') > 100) {
        staffApiRespond(422, ['error' => 'Проверьте имя, фамилию и отчество: длина каждого не должна превышать 100 символов.']);
    }
    if (!$departmentId || !$positionId) {
        staffApiRespond(422, ['error' => 'Выберите подразделение и должность из списка.']);
    }
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $login)) {
        staffApiRespond(422, ['error' => 'Логин: от 3 до 50 символов — латинские буквы, цифры, точка, дефис или подчёркивание.']);
    }
    if (strlen($password) < 12 || strlen($password) > 72) {
        staffApiRespond(422, ['error' => 'Пароль должен содержать от 12 до 72 байт.']);
    }
    if (!hash_equals($password, $passwordConfirmation)) {
        staffApiRespond(422, ['error' => 'Пароли не совпадают.']);
    }

    $departmentCheck = $db->prepare('SELECT 1 FROM `Подразделение` WHERE `id_подразделения` = :id');
    $departmentCheck->execute(['id' => $departmentId]);
    $positionCheck = $db->prepare('SELECT 1 FROM `Должность` WHERE `id_должности` = :id');
    $positionCheck->execute(['id' => $positionId]);
    if (!$departmentCheck->fetchColumn() || !$positionCheck->fetchColumn()) {
        staffApiRespond(422, ['error' => 'Подразделение или должность больше не доступны. Обновите страницу.']);
    }

    $expiresAt = (new DateTimeImmutable('+90 days'))->format('Y-m-d H:i:s');
    $create = $db->prepare('CALL `usp_СоздатьСотрудника`(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $create->execute([
        (int)$_SESSION['auth_user']['id'],
        $employeeNumber,
        $lastName,
        $firstName,
        $patronymic !== '' ? $patronymic : null,
        $departmentId,
        $positionId,
        'employee',
        $login,
        password_hash($password, PASSWORD_DEFAULT),
        $expiresAt,
    ]);
    $create->closeCursor();

    staffApiRespond(201, [
        'message' => 'Сотрудник добавлен. При первом входе ему потребуется сменить временный пароль.',
    ]);
} catch (PDOException $exception) {
    error_log('Staff API database error: ' . $exception->getMessage());
    staffApiRespond(
        $exception->getCode() === '23000' ? 409 : 500,
        ['error' => $exception->getCode() === '23000'
            ? 'Такой табельный номер или логин уже зарегистрирован.'
            : 'Не удалось добавить сотрудника. Проверьте данные и попробуйте снова.']
    );
} catch (Throwable $exception) {
    error_log('Staff API failure: ' . $exception->getMessage());
    staffApiRespond(500, ['error' => 'Не удалось добавить сотрудника. Попробуйте позже.']);
}
