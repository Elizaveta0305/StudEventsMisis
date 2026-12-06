<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/database.php';

function authRedirect(string $path, string $type, string $message): never
{
    $_SESSION['auth_flash'] = ['type' => $type, 'message' => $message];
    header('Location: ' . $path);
    exit;
}

function requireAuthCsrf(): void
{
    $provided = $_POST['csrf_token'] ?? '';
    if (!is_string($provided) || !hash_equals(stud_csrf_token(), $provided)) {
        authRedirect('../index.php', 'error', 'Форма устарела. Обновите страницу и попробуйте снова.');
    }
}

function establishAuthSession(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['auth_user'] = [
        'id' => (int)$user['id_пользователя'],
        'level' => $user['id_уровня_доступа'],
        'name' => trim((string)$user['display_name']),
        'must_change_password' => (bool)$user['must_change_password'],
    ];
}

function authenticateUser(PDO $db, string $login, string $password): ?array
{
    $statement = $db->prepare(
        'SELECT p.`id_пользователя`, p.`id_уровня_доступа`, p.`пароль_хеш`,
                p.`смена_пароля`, p.`срок_пароля`,
                CASE
                    WHEN p.`id_уровня_доступа` = :student_level
                    THEN CONCAT_WS(:student_space, s.`фамилия`, s.`имя`, s.`отчество`)
                    ELSE CONCAT_WS(:staff_space, e.`фамилия`, e.`имя`, e.`отчество`)
                END AS `display_name`
         FROM `Пользователи` p
         LEFT JOIN `Информация_о_студентах` s ON s.`id_студента` = p.`id_пользователя`
         LEFT JOIN `Сотрудники` e ON e.`id_сотрудника` = p.`id_пользователя`
         WHERE p.`логин` = :login
         LIMIT 1'
    );
    $statement->execute([
        'student_level' => 'student',
        'student_space' => ' ',
        'staff_space' => ' ',
        'login' => $login,
    ]);
    $user = $statement->fetch();
    if (!$user || !password_verify($password, $user['пароль_хеш'])) {
        return null;
    }

    if (!isset(STUD_ROLES[$user['id_уровня_доступа']])) {
        return null;
    }

    $expiry = $user['срок_пароля'];
    $expired = $expiry !== null && strtotime($expiry) <= time();
    $user['must_change_password'] = (bool)$user['смена_пароля'] || $expired;
    return $user;
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        exit('Метод запроса не поддерживается.');
    }

    requireAuthCsrf();
    $action = $_POST['auth_action'] ?? '';

    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $cookie = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $cookie['path'],
                'domain' => $cookie['domain'],
                'secure' => $cookie['secure'],
                'httponly' => $cookie['httponly'],
                'samesite' => $cookie['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        header('Location: ../index.php');
        exit;
    }

    $db = stud_db();

    if ($action === 'login') {
        $login = trim((string)($_POST['login'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $user = authenticateUser($db, $login, $password);
        if ($user === null) {
            authRedirect('../index.php', 'error', 'Неверный логин или пароль.');
        }

        establishAuthSession($user);
        if ($user['must_change_password']) {
            header('Location: ../pages/change-password.php');
            exit;
        }
        header('Location: ../pages/calendar.php');
        exit;
    }

    if ($action === 'register') {
        $ticket = trim((string)($_POST['student_number'] ?? ''));
        $lastName = trim((string)($_POST['last_name'] ?? ''));
        $firstName = trim((string)($_POST['first_name'] ?? ''));
        $patronymic = trim((string)($_POST['patronymic'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $facultyId = filter_var($_POST['faculty_id'] ?? null, FILTER_VALIDATE_INT);
        $groupId = filter_var($_POST['group_id'] ?? null, FILTER_VALIDATE_INT);
        $birthDate = trim((string)($_POST['birth_date'] ?? ''));
        $login = trim((string)($_POST['register_login'] ?? ''));
        $password = (string)($_POST['register_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if (!preg_match('/^[1-9]\d{0,9}$/', $ticket) || (int)$ticket > 2147483647) {
            authRedirect('../pages/register.php', 'error', 'Введите корректный номер студенческого билета.');
        }
        foreach ([$lastName, $firstName] as $requiredName) {
            if ($requiredName === '' || mb_strlen($requiredName, 'UTF-8') > 100) {
                authRedirect('../pages/register.php', 'error', 'Укажите фамилию и имя (не более 100 символов каждое).');
            }
        }
        if (mb_strlen($patronymic, 'UTF-8') > 100 || mb_strlen($phone, 'UTF-8') > 20) {
            authRedirect('../pages/register.php', 'error', 'Проверьте длину отчества и номера телефона.');
        }
        $parsedBirthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate);
        if (!$parsedBirthDate || $parsedBirthDate->format('Y-m-d') !== $birthDate || $birthDate > date('Y-m-d')) {
            authRedirect('../pages/register.php', 'error', 'Укажите корректную дату рождения.');
        }
        if (!$facultyId || !$groupId) {
            authRedirect('../pages/register.php', 'error', 'Выберите факультет и группу.');
        }
        if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $login)) {
            authRedirect('../pages/register.php', 'error', 'Логин: от 3 до 50 символов — латинские буквы, цифры, точка, дефис или подчёркивание.');
        }
        if (strlen($password) < 12 || strlen($password) > 72) {
            authRedirect('../pages/register.php', 'error', 'Пароль должен содержать от 12 до 72 байт.');
        }
        if (!hash_equals($password, $confirm)) {
            authRedirect('../pages/register.php', 'error', 'Пароли не совпадают.');
        }

        $groupCheck = $db->prepare(
            'SELECT 1 FROM `Группы`
             WHERE `id_группы` = :group_id AND `id_факультет` = :faculty_id
             LIMIT 1'
        );
        $groupCheck->execute(['group_id' => $groupId, 'faculty_id' => $facultyId]);
        if (!$groupCheck->fetchColumn()) {
            authRedirect('../pages/register.php', 'error', 'Выбранная группа не относится к указанному факультету.');
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $register = $db->prepare('CALL `usp_ЗарегистрироватьСтудента`(?, ?, ?, ?, ?, ?, ?, ?)');
        $register->execute([
            (int)$ticket,
            $lastName,
            $firstName,
            $patronymic !== '' ? $patronymic : null,
            $phone !== '' ? $phone : null,
            $groupId,
            $login,
            $passwordHash,
        ]);
        $register->closeCursor();

        $birthUpdate = $db->prepare(
            'UPDATE `Информация_о_студентах`
             SET `дата_рождения` = :birth_date
             WHERE `id_студента` = :student_id'
        );
        $birthUpdate->execute(['birth_date' => $birthDate, 'student_id' => (int)$ticket]);

        establishAuthSession([
            'id_пользователя' => (int)$ticket,
            'id_уровня_доступа' => 'student',
            'display_name' => trim("$lastName $firstName $patronymic"),
            'must_change_password' => false,
        ]);
        header('Location: ../pages/calendar.php');
        exit;
    }

    if ($action === 'change_password') {
        if (!stud_is_authenticated()) {
            authRedirect('../index.php', 'error', 'Войдите, чтобы продолжить.');
        }

        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');
        if (strlen($newPassword) < 12 || strlen($newPassword) > 72) {
            authRedirect('../pages/change-password.php', 'error', 'Новый пароль должен содержать от 12 до 72 байт.');
        }
        if (!hash_equals($newPassword, $confirmPassword)) {
            authRedirect('../pages/change-password.php', 'error', 'Новые пароли не совпадают.');
        }

        $userId = (int)$_SESSION['auth_user']['id'];
        $findPassword = $db->prepare(
            'SELECT `пароль_хеш` FROM `Пользователи`
             WHERE `id_пользователя` = :user_id LIMIT 1'
        );
        $findPassword->execute(['user_id' => $userId]);
        $passwordHash = $findPassword->fetchColumn();
        if (!is_string($passwordHash) || !password_verify($currentPassword, $passwordHash)) {
            authRedirect('../pages/change-password.php', 'error', 'Текущий пароль указан неверно.');
        }

        $changePassword = $db->prepare('CALL `usp_СменитьПароль`(?, ?)');
        $changePassword->execute([$userId, password_hash($newPassword, PASSWORD_DEFAULT)]);
        $changePassword->closeCursor();
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['auth_user']['must_change_password'] = false;
        header('Location: ../pages/calendar.php');
        exit;
    }

    authRedirect('../index.php', 'error', 'Неизвестное действие.');
} catch (PDOException $exception) {
    error_log('Authentication database error: ' . $exception->getMessage());
    if (($_POST['auth_action'] ?? '') === 'register') {
        $message = $exception->getCode() === '23000'
            ? 'Такой номер студенческого билета или логин уже зарегистрирован.'
            : 'Не удалось завершить регистрацию. Проверьте данные и попробуйте снова.';
        authRedirect('../pages/register.php', 'error', $message);
    }
    authRedirect('../index.php', 'error', 'Не удалось выполнить запрос. Попробуйте позже.');
} catch (Throwable $exception) {
    error_log('Authentication request failed: ' . $exception->getMessage());
    authRedirect('../index.php', 'error', 'Не удалось выполнить запрос. Попробуйте позже.');
}
