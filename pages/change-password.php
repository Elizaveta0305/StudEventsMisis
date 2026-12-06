<?php
require_once __DIR__ . '/../includes/auth.php';
stud_require_login(true);
$authFlash = stud_auth_flash();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Смена пароля</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/style.css?v=9">
    <link rel="icon" type="image/x-icon" href="../assets/logo/favicon.svg">
</head>
<body>
    <main>
        <div class="auth-container">
            <div class="auth-wrapper">
                <div class="auth-header">
                    <div class="welcome-text">Смените временный пароль, чтобы продолжить</div>
                    <img src="../assets/logo/misis_logo.png" alt="Логотип" class="auth-logo logo-light">
                    <img src="../assets/logo/misis_logo_dark.png" alt="" class="auth-logo logo-dark" aria-hidden="true">
                </div>
                <div class="auth-box">
                    <div class="text-auth">Смена пароля</div>
                    <?php if ($authFlash): ?>
                        <p class="auth-message auth-message-<?= htmlspecialchars($authFlash['type'], ENT_QUOTES, 'UTF-8') ?>" role="<?= $authFlash['type'] === 'error' ? 'alert' : 'status' ?>">
                            <?= htmlspecialchars($authFlash['message'], ENT_QUOTES, 'UTF-8') ?>
                        </p>
                    <?php endif; ?>
                    <form action="../api/auth.php" method="post" class="auth-form">
                        <input type="hidden" name="auth_action" value="change_password">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(stud_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                        <label for="current-password">Текущий пароль</label>
                        <input id="current-password" name="current_password" type="password" autocomplete="current-password" required>

                        <label for="new-password">Новый пароль</label>
                        <input id="new-password" name="new_password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required>

                        <label for="confirm-password">Повторите новый пароль</label>
                        <input id="confirm-password" name="confirm_password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required>

                        <button type="submit" class="btn-login">Сохранить новый пароль</button>
                    </form>
                </div>
            </div>
        </div>
    </main>
    <script src="../js/ui.js"></script>
    <script src="../js/password-visibility.js?v=1"></script>
</body>
</html>
