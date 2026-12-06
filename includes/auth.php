<?php
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

const STUD_ROLES = [
    'student' => [
        'label' => 'Студент',
        'permissions' => ['profile', 'student_analytics', 'notice_view'],
    ],
    'employee' => [
        'label' => 'Сотрудник',
        'permissions' => ['profile', 'analytics', 'create_event', 'edit_event', 'delete_event', 'notice_send', 'notice_view'],
    ],
    'teacher' => [
        'label' => 'Преподаватель',
        'permissions' => ['notice_view'],
    ],
    'admin' => [
        'label' => 'Администратор',
        'permissions' => ['analytics', 'admin', 'create_event', 'edit_event', 'delete_event', 'notice_send', 'notice_view', 'student_analytics'],
    ],
];

$authUser = $_SESSION['auth_user'] ?? null;
$studRole = is_array($authUser) && isset(STUD_ROLES[$authUser['level'] ?? ''])
    ? $authUser['level']
    : null;
$studUser = $studRole === null
    ? ['label' => '', 'name' => '', 'permissions' => []]
    : array_merge(STUD_ROLES[$studRole], ['name' => (string)($authUser['name'] ?? '')]);

function stud_is_authenticated(): bool
{
    global $studRole;
    return $studRole !== null;
}

function stud_must_change_password(): bool
{
    return !empty($_SESSION['auth_user']['must_change_password']);
}

function stud_can(string $permission): bool
{
    global $studUser;
    return in_array($permission, $studUser['permissions'], true);
}

function stud_csrf_token(): string
{
    return $_SESSION['csrf_token'];
}

function stud_auth_flash(): ?array
{
    $flash = $_SESSION['auth_flash'] ?? null;
    unset($_SESSION['auth_flash']);
    return is_array($flash) ? $flash : null;
}

function stud_require_login(bool $allowPasswordChange = false): void
{
    if (!stud_is_authenticated()) {
        header('Location: ../index.php');
        exit;
    }

    if (!$allowPasswordChange && stud_must_change_password()) {
        header('Location: ./change-password.php');
        exit;
    }
}

function stud_require(string $permission): void
{
    stud_require_login();
    if (!stud_can($permission)) {
        header('Location: ./calendar.php');
        exit;
    }
}
