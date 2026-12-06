<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/registration.php';

if (stud_is_authenticated()) {
    header('Location: ./calendar.php');
    exit;
}

$registrationOptions = stud_registration_options();
$faculties = $registrationOptions['faculties'];
$groups = $registrationOptions['groups'];
$authFlash = stud_auth_flash();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Регистрация</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/style.css?v=9">
    <link rel="icon" type="image/x-icon" href="../assets/logo/favicon.svg">
</head>
<body>
    <main>
        <div class="auth-container">
            <div class="auth-wrapper">
                <div class="auth-header">
                    <div class="welcome-text">Добро пожаловать на сервис учета мероприятий</div>
                    <img src="../assets/logo/misis_logo.png" alt="Logo" class="logo-light">
                    <img src="../assets/logo/misis_logo_dark.png" alt="" class="logo-dark" aria-hidden="true">
                </div>
                <div class="auth-box">
                    <div class="text-auth">Регистрация</div>
                    <?php if ($authFlash): ?>
                        <p class="auth-message auth-message-<?= htmlspecialchars($authFlash['type'], ENT_QUOTES, 'UTF-8') ?>" role="<?= $authFlash['type'] === 'error' ? 'alert' : 'status' ?>">
                            <?= htmlspecialchars($authFlash['message'], ENT_QUOTES, 'UTF-8') ?>
                        </p>
                    <?php endif; ?>
                    <?php if (!$faculties || !$groups): ?>
                        <p class="auth-message auth-message-error" role="alert">
                            Регистрация пока недоступна: в базе не настроены факультеты и группы.
                        </p>
                    <?php endif; ?>
                    <form action="../api/auth.php" method="post" class="auth-form register-form">
                        <input type="hidden" name="auth_action" value="register">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(stud_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                        <label for="first-name">Имя</label>
                        <input id="first-name" name="first_name" type="text" required>

                        <label for="last-name">Фамилия</label>
                        <input id="last-name" name="last_name" type="text" required>

                        <label for="student-number">Номер студенческого билета</label>
                        <input id="student-number" name="student_number" type="text" inputmode="numeric" pattern="[1-9][0-9]{0,9}" maxlength="10" placeholder="Например, 2001440" autocomplete="off" required>

                        <label for="patronymic">Отчество</label>
                        <input id="patronymic" name="patronymic" type="text">

                        <label for="faculty">Факультет</label>
                        <select id="faculty" name="faculty_id" required>
                            <option value="" selected disabled>Выберите факультет</option>
                            <?php foreach ($faculties as $faculty): ?>
                                <option value="<?= (int)$faculty['id_факультет'] ?>"><?= htmlspecialchars($faculty['название'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>

                        <label for="group">Группа</label>
                        <select id="group" name="group_id" required disabled>
                            <option value="" selected disabled>Сначала выберите факультет</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?= (int)$group['id_группы'] ?>" data-faculty-id="<?= (int)$group['id_факультет'] ?>"><?= htmlspecialchars($group['название_группы'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>

                        <div class="date-field">
                        <label for="birth-date">Дата рождения</label>
                            <div class="date-input-wrap">
                                <input id="birth-date" class="date-input-custom" name="birth_date" type="date" required>
                                <button type="button" class="date-trigger" aria-label="Открыть календарь"></button>
                            </div>
                        </div>

                        <label for="phone">Номер телефона</label>
                        <input id="phone" name="phone" type="tel" placeholder="+7 (___) ___-__-__" maxlength="18" required>


                        <label for="register-login">Логин</label>
                        <input id="register-login" name="register_login" type="text" autocomplete="username" required>

                        <label for="register-password">Пароль</label>
                        <input id="register-password" name="register_password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required>

                        <label for="confirm-password">Повторите пароль</label>
                        <input id="confirm-password" name="confirm_password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required>

                        <label>Проверка</label>
                        <div id="captcha" class="captcha"></div>

                        <button type="submit" class="btn-login" <?= !$faculties || !$groups ? 'disabled' : '' ?>>Зарегистрироваться</button>
                    </form>

                    <p class="auth-switch">
                        Уже есть аккаунт? <a href="../index.php">Войдите</a>
                    </p>
                </div>
            </div>
        </div>
    </main>
    <script src="../js/ui.js?v=2"></script>
    <script src="../js/custom-select.js?v=10"></script>
    <script src="../js/register.js?v=1"></script>
    <script src="../js/password-visibility.js?v=1"></script>
</body>
</html>