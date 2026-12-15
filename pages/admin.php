<?php
require_once '../includes/auth.php';
stud_require('admin');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Админ-панель</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/style.css?v=11">
    <link rel="stylesheet" href="../css/pages/admin.css?v=16">
    <link rel="icon" type="image/x-icon" href="../assets/logo/favicon.svg">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    <div class="container">
        <main class="admin-page">
            <div class="admin-heading">
                <div>
                    <p class="admin-eyebrow">УПРАВЛЕНИЕ</p>
                    <h1>Панель управления</h1>
                </div>
            </div>

            <nav class="admin-nav" aria-label="Разделы админ-панели">
                <a class="admin-nav-active" href="#events">Мероприятия</a>
                <a href="#students">Студенты</a>
                <a href="#staff">Сотрудники</a>
            </nav>

            <section class="admin-section" id="events" aria-labelledby="adminEventsTitle">
                <div class="admin-section-heading">
                    <div>
                        <p class="admin-section-kicker">СОБЫТИЯ</p>
                        <h2 id="adminEventsTitle">Мероприятия</h2>
                    </div>
                    <button class="admin-button" id="adminCreateEvent" type="button">Создать мероприятие</button>
                </div>

                <div class="admin-toolbar">
                    <div class="admin-field admin-toolbar-search">
                        <label class="admin-visually-hidden" for="adminEventSearch">Поиск мероприятий</label>
                        <input type="search" id="adminEventSearch" placeholder="Поиск по названию, месту или подписанту" autocomplete="off">
                    </div>
                    <div class="admin-field admin-toolbar-type">
                        <label class="admin-visually-hidden" for="adminEventTypeFilter">Тип мероприятия</label>
                        <select id="adminEventTypeFilter">
                            <option value="">Все типы</option>
                            <option>Научное</option>
                            <option>Спортивное</option>
                            <option>Общественное</option>
                            <option>Творческое</option>
                        </select>
                    </div>
                    <div class="admin-segmented" role="group" aria-label="Период">
                        <button type="button" class="is-active" data-period="upcoming" aria-pressed="true">Предстоящие <span class="admin-segmented-count" data-count="upcoming"></span></button>
                        <button type="button" data-period="past" aria-pressed="false">Прошедшие <span class="admin-segmented-count" data-count="past"></span></button>
                        <button type="button" data-period="all" aria-pressed="false">Все <span class="admin-segmented-count" data-count="all"></span></button>
                    </div>
                </div>

                <p class="admin-list-summary" id="adminEventsSummary" role="status" aria-live="polite"></p>
                <ul class="admin-event-list" id="adminEventList"></ul>

                <div class="admin-empty" id="adminEventsEmpty" hidden>
                    <strong id="adminEmptyTitle"></strong>
                    <p id="adminEmptyText"></p>
                    <div class="admin-empty-actions" id="adminEmptyActions"></div>
                </div>
            </section>

            <section class="admin-section" id="students" aria-labelledby="adminStudentsTitle">
                <div class="admin-section-heading">
                    <div>
                        <p class="admin-section-kicker">УЧЁТНЫЕ ЗАПИСИ</p>
                        <h2 id="adminStudentsTitle">Добавить студента</h2>
                    </div>
                </div>

                <form class="admin-form" id="adminStudentForm" aria-label="Данные нового студента" novalidate>
                    <div class="admin-form-grid">
                        <label class="admin-field">
                            <span>Номер студенческого билета</span>
                            <input type="text" name="student_number" inputmode="numeric" pattern="[1-9][0-9]{0,9}" maxlength="10" required>
                        </label>
                        <label class="admin-field">
                            <span>Имя</span>
                            <input type="text" name="first_name" maxlength="100" required>
                        </label>
                        <label class="admin-field">
                            <span>Фамилия</span>
                            <input type="text" name="last_name" maxlength="100" required>
                        </label>
                        <label class="admin-field">
                            <span>Отчество</span>
                            <input type="text" name="patronymic" maxlength="100">
                        </label>
                        <label class="admin-field">
                            <span>Факультет</span>
                            <select id="adminStudentFaculty" name="faculty_id" required disabled>
                                <option value="" selected disabled>Загрузка факультетов...</option>
                            </select>
                        </label>
                        <label class="admin-field">
                            <span>Группа</span>
                            <select id="adminStudentGroup" name="group_id" required disabled>
                                <option value="" selected disabled>Сначала выберите факультет</option>
                            </select>
                        </label>
                        <label class="admin-field">
                            <span>Дата рождения</span>
                            <input type="date" name="birth_date" required>
                        </label>
                        <label class="admin-field">
                            <span>Номер телефона</span>
                            <input type="tel" id="phone" name="phone" inputmode="tel" autocomplete="tel" maxlength="18" placeholder="+7 (___) ___-__-__">
                        </label>
                        <label class="admin-field">
                            <span>Логин</span>
                            <input type="text" name="login" minlength="3" maxlength="50" autocomplete="username" required>
                        </label>
                        <label class="admin-field">
                            <span>Пароль</span>
                            <input type="password" name="password" minlength="12" maxlength="72" autocomplete="new-password" required>
                        </label>
                        <label class="admin-field">
                            <span>Повторите пароль</span>
                            <input type="password" name="password_confirmation" minlength="12" maxlength="72" autocomplete="new-password" required>
                        </label>
                    </div>
                    <div class="admin-form-actions">
                        <span class="admin-form-status" id="adminStudentStatus" role="status" aria-live="polite"></span>
                        <button class="admin-button admin-button-secondary" id="adminStudentSubmit" type="submit" disabled>Добавить студента</button>
                    </div>
                </form>
                <div class="admin-form-grid admin-user-delete">
                    <label class="admin-field">
                        <span>Удалить студента</span>
                        <select id="adminStudentDeleteSelect" disabled>
                            <option value="" selected>Загрузка списка студентов...</option>
                        </select>
                    </label>
                    <div class="admin-field admin-user-delete-action">
                        <span aria-hidden="true">&nbsp;</span>
                        <button class="admin-button admin-button-danger" id="adminStudentDelete" type="button" disabled>Удалить студента</button>
                    </div>
                </div>
            </section>

            <section class="admin-section" id="staff" aria-labelledby="adminStaffTitle">
                <div class="admin-section-heading">
                    <div>
                        <p class="admin-section-kicker">УЧЁТНЫЕ ЗАПИСИ</p>
                        <h2 id="adminStaffTitle">Добавить сотрудника</h2>
                    </div>
                </div>

                <form class="admin-form" id="adminStaffForm" aria-label="Данные нового сотрудника" novalidate>
                    <div class="admin-form-grid">
                        <label class="admin-field">
                            <span>Табельный номер</span>
                            <input type="number" name="employee_number" min="1" max="2147483647" step="1" required>
                        </label>
                        <label class="admin-field">
                            <span>Имя</span>
                            <input type="text" name="first_name" maxlength="100" required>
                        </label>
                        <label class="admin-field">
                            <span>Фамилия</span>
                            <input type="text" name="last_name" maxlength="100" required>
                        </label>
                        <label class="admin-field">
                            <span>Отчество</span>
                            <input type="text" name="patronymic" maxlength="100">
                        </label>
                        <label class="admin-field">
                            <span>Подразделение</span>
                            <select name="department_id" required>
                                <option value="" selected disabled>Загрузка подразделений...</option>
                            </select>
                        </label>
                        <label class="admin-field">
                            <span>Должность</span>
                            <select name="position_id" required>
                                <option value="" selected disabled>Загрузка должностей...</option>
                            </select>
                        </label>
                        <label class="admin-field">
                            <span>Логин</span>
                            <input type="text" name="register_login" minlength="3" maxlength="50" autocomplete="username" required>
                        </label>
                        <label class="admin-field">
                            <span>Пароль</span>
                            <input type="password" name="register_password" minlength="12" maxlength="72" autocomplete="new-password" required>
                        </label>
                        <label class="admin-field">
                            <span>Повторите пароль</span>
                            <input type="password" name="confirm_password" minlength="12" maxlength="72" autocomplete="new-password" required>
                        </label>
                    </div>
                    <div class="admin-form-actions">
                        <span class="admin-form-status" id="adminStaffStatus" role="status" aria-live="polite"></span>
                        <button class="admin-button admin-button-secondary" id="adminStaffSubmit" type="submit">Добавить сотрудника</button>
                    </div>
                </form>
                <div class="admin-form-grid admin-user-delete">
                    <label class="admin-field">
                        <span>Удалить сотрудника</span>
                        <select id="adminStaffDeleteSelect" disabled>
                            <option value="" selected>Загрузка списка сотрудников...</option>
                        </select>
                    </label>
                    <div class="admin-field admin-user-delete-action">
                        <span aria-hidden="true">&nbsp;</span>
                        <button class="admin-button admin-button-danger" id="adminStaffDelete" type="button" disabled>Удалить сотрудника</button>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <div class="admin-drawer-overlay" id="adminDrawerOverlay"></div>
    <aside class="admin-drawer" id="adminDrawer" role="dialog" aria-modal="true" aria-labelledby="adminDrawerTitle" aria-hidden="true">
        <form class="admin-drawer-form" id="adminEventForm" novalidate>
            <div class="admin-drawer-header">
                <div>
                    <p class="admin-section-kicker" id="adminDrawerKicker">НОВОЕ МЕРОПРИЯТИЕ</p>
                    <h2 id="adminDrawerTitle">Создание мероприятия</h2>
                </div>
                <button class="admin-drawer-close" id="adminDrawerClose" type="button" aria-label="Закрыть форму">&times;</button>
            </div>

            <div class="admin-drawer-body">
                <fieldset class="admin-fieldset">
                    <legend>Основное</legend>
                    <div class="admin-form-grid">
                        <div class="admin-field admin-field-wide" data-field="title">
                            <label for="adminEventTitle">Название <span class="admin-required" aria-hidden="true">*</span></label>
                            <input type="text" id="adminEventTitle" name="event_title" placeholder="Например, День открытых дверей" maxlength="140" autocomplete="off">
                            <small class="admin-field-error" data-error-for="title" hidden></small>
                        </div>
                        <div class="admin-field" data-field="type">
                            <label for="adminEventType">Тип <span class="admin-required" aria-hidden="true">*</span></label>
                            <select id="adminEventType" name="event_type">
                                <option value="" selected disabled>Выберите тип</option>
                                <option>Научное</option>
                                <option>Спортивное</option>
                                <option>Общественное</option>
                                <option>Творческое</option>
                            </select>
                            <small class="admin-field-error" data-error-for="type" hidden></small>
                        </div>
                        <div class="admin-field" data-field="level">
                            <label for="adminEventLevel">Уровень <span class="admin-required" aria-hidden="true">*</span></label>
                            <select id="adminEventLevel" name="event_level">
                                <option value="" selected disabled>Выберите уровень</option>
                                <option value="Университетский">Университетский</option>
                                <option value="Городской">Городской</option>
                                <option value="Региональный">Региональный</option>
                                <option value="Международный">Международный</option>
                                <option value="Всероссийский">Всероссийский</option>
                            </select>
                            <small class="admin-field-error" data-error-for="level" hidden></small>
                        </div>
                        <div class="admin-field admin-field-wide">
                            <label for="adminEventDescription">Описание</label>
                            <textarea id="adminEventDescription" name="event_description" rows="3" placeholder="Краткая информация о мероприятии"></textarea>
                            <label class="admin-description-toggle">
                                <input type="checkbox" name="event_description_hidden" value="1">
                                <span>Не показывать описание на странице мероприятия</span>
                            </label>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="admin-fieldset">
                    <legend>Дата и место</legend>
                    <div class="admin-form-grid">
                        <div class="admin-field" data-field="date">
                            <label for="adminEventDate">Дата <span class="admin-required" aria-hidden="true">*</span></label>
                            <input type="date" id="adminEventDate" name="event_date">
                            <small class="admin-field-error" data-error-for="date" hidden></small>
                            <small class="admin-document-hint" id="adminDateHint" hidden></small>
                        </div>
                        <div class="admin-time-range">
                            <div class="admin-field">
                                <label for="adminEventStartTime">Начало мероприятия</label>
                                <input type="text" id="adminEventStartTime" name="event_start_time" inputmode="numeric" placeholder="ЧЧ:ММ или —">
                            </div>
                            <div class="admin-field">
                                <label for="adminEventEndTime">Окончание мероприятия</label>
                                <input type="text" id="adminEventEndTime" name="event_end_time" inputmode="numeric" placeholder="ЧЧ:ММ или —">
                            </div>
                        </div>
                        <div class="admin-field">
                            <label for="adminEventLocation">Место проведения</label>
                            <input type="text" id="adminEventLocation" name="event_location" placeholder="Корпус, аудитория или адрес" autocomplete="off">
                        </div>
                        <div class="admin-field">
                            <label for="adminEventSigner">Кто подписывает служебные записки <span class="admin-required" aria-hidden="true">*</span></label>
                            <input type="text" id="adminEventSigner" name="event_signer" list="adminSignerList" placeholder="ФИО ответственного" autocomplete="off" required>
                            <datalist id="adminSignerList"></datalist>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="admin-fieldset">
                    <legend>Студенты и сотрудники</legend>
                    <div class="admin-form-grid">
                        <div class="admin-field">
                            <span id="adminOrganizersLabel">Организаторы</span>
                            <div data-people-role="organizers" data-label-id="adminOrganizersLabel" data-placeholder="Найти студента"></div>
                        </div>
                        <div class="admin-field">
                            <span id="adminVolunteersLabel">Волонтёры</span>
                            <div data-people-role="volunteers" data-label-id="adminVolunteersLabel" data-placeholder="Найти студента"></div>
                        </div>
                        <div class="admin-field">
                            <span id="adminParticipantsLabel">Участники</span>
                            <div data-people-role="participants" data-label-id="adminParticipantsLabel" data-placeholder="Найти студента"></div>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="admin-fieldset">
                    <legend>Материалы</legend>
                    <div class="admin-form-grid">
                        <div class="admin-field admin-field-wide">
                            <label for="adminEventOrder">Приказ или документ мероприятия</label>
                            <input class="admin-file-input" id="adminEventOrder" type="file" name="event_order" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document">
                            <div class="admin-file-chip" id="adminOrderChip" hidden>
                                <span class="admin-file-badge" id="adminOrderExt">PDF</span>
                                <span class="admin-file-name" id="adminOrderName"></span>
                                <button class="admin-chip-button" id="adminOrderRemove" type="button">Убрать</button>
                            </div>
                            <small class="admin-document-hint" id="adminOrderHint">PDF, DOC или DOCX, не больше 2,5 МБ.</small>
                        </div>
                        <div class="admin-field admin-field-wide">
                            <label for="adminEventCover">Обложка мероприятия</label>
                            <input class="admin-file-input" id="adminEventCover" type="file" name="event_cover" accept="image/jpeg,image/png,image/webp">
                            <div class="admin-cover-preview" id="adminCoverPreview" hidden>
                                <img id="adminCoverPreviewImage" alt="Предпросмотр обложки мероприятия">
                                <button class="admin-chip-button" id="adminRemoveCover" type="button">Убрать обложку</button>
                            </div>
                            <small class="admin-document-hint" id="adminCoverHint">JPG, PNG или WebP до 1,5 МБ. Горизонтальное изображение размещается во всю ширину страницы мероприятия.</small>
                        </div>
                    </div>
                </fieldset>
            </div>

            <div class="admin-drawer-footer">
                <button class="admin-button admin-button-danger-outline" id="adminDrawerDelete" type="button" hidden>Удалить</button>
                <span class="admin-event-form-status" id="adminEventStatus" role="status" aria-live="polite"></span>
                <button class="admin-button admin-button-secondary" id="adminDrawerCancel" type="button">Отмена</button>
                <button class="admin-button" id="adminEventSubmit" type="submit">Создать мероприятие</button>
            </div>
        </form>
    </aside>

    <?php include '../includes/footer.php'; ?>
    <script src="../js/custom-select.js?v=4"></script>
    <script src="../js/admin.js?v=17"></script>
</body>
</html>