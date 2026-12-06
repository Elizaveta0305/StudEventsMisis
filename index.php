<?php
require_once __DIR__ . '/includes/auth.php';

if (stud_is_authenticated()) {
    header('Location: pages/' . (!empty($_SESSION['auth_user']['must_change_password']) ? 'change-password.php' : 'calendar.php'));
    exit;
}

$authFlash = stud_auth_flash();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Авторизация</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="./css/style.css?v=1">
    <link rel="icon" type="image/x-icon" href="./assets/logo/favicon.svg">
</head>
<body>
    <main>
            <div class="auth-container">
                <div class="auth-wrapper">
                    <div class="auth-header">
                        <div class="welcome-text">Добро пожаловать на сервис учета мероприятий</div>
                        <img src="./assets/logo/misis_logo.png" alt="logo" class="auth-logo logo-light">
                        <img src="./assets/logo/misis_logo_dark.png" alt="" class="auth-logo logo-dark" aria-hidden="true">
                    </div>
                    <div class="auth-box">
                        <div class="text-auth">Авторизация</div>
                        <?php if ($authFlash): ?>
                            <p class="auth-message auth-message-<?= htmlspecialchars($authFlash['type'], ENT_QUOTES, 'UTF-8') ?>" role="<?= $authFlash['type'] === 'error' ? 'alert' : 'status' ?>">
                                <?= htmlspecialchars($authFlash['message'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        <?php endif; ?>
                        <form action="./api/auth.php" method="post" class="auth-form login-form">
                            <input type="hidden" name="auth_action" value="login">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(stud_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                            <label for="login">Логин</label>
                            <input id="login" name="login" type="text" autocomplete="username" required>

                            <label for="password">Пароль</label>
                            <input id="password" name="password" type="password" autocomplete="current-password" required>

                            <button type="submit" class="btn-login">Войти</button>

                            <p class="auth-switch">
                                Если у вас нет аккаунта, <a href="./pages/register.php">зарегистрируйтесь</a>
                            </p>
                        </form>
                    </div>
                </div>
            </div>
    </main>
    <script src="./js/ui.js"></script>
    <script src="./js/password-visibility.js?v=1"></script>
</body>
</html>
