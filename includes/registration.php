<?php
require_once __DIR__ . '/database.php';

function stud_registration_options(): array
{
    $db = stud_db();
    $faculties = $db->query(
        'SELECT `id_факультет`, `название` FROM `Факультет` ORDER BY `название`'
    )->fetchAll();
    $groups = $db->query(
        'SELECT `id_группы`, `название_группы`, `id_факультет`
         FROM `Группы` ORDER BY `название_группы`'
    )->fetchAll();

    return ['faculties' => $faculties, 'groups' => $groups];
}
