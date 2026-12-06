<?php

function stud_db(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $projectRoot = dirname(__DIR__);
    $envFile = $projectRoot . '/.env';

    if (is_file($envFile) && is_readable($envFile)) {
        $environment = parse_ini_file($envFile, false, INI_SCANNER_RAW);
        if ($environment === false) {
            throw new RuntimeException('Не удалось прочитать конфигурацию базы данных из .env.');
        }

        foreach ($environment as $key => $value) {
            if (getenv($key) === false && is_string($value)) {
                putenv($key . '=' . $value);
            }
        }
    }

    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '8889';
    $database = getenv('DB_NAME') ?: 'StudEventMisis';
    $username = getenv('DB_USER') ?: 'root';
    $password = getenv('DB_PASSWORD');

    if ($password === false) {
        throw new RuntimeException('Задайте DB_PASSWORD в локальном .env файле проекта.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $host,
        $port,
        $database
    );

    try {
        $connection = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $exception) {
        error_log('StudEvents database connection failed: ' . $exception->getMessage());
        throw new RuntimeException(
            'Не удалось подключиться к MySQL. Проверьте, что сервер MAMP запущен и параметры DB_* в .env верны.',
            0,
            $exception
        );
    }

    return $connection;
}
