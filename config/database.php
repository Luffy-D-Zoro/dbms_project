<?php

function app_config(): array
{
    static $config;
    if ($config === null) {
        $config = require __DIR__ . '/config.example.php';
        $localConfig = __DIR__ . '/.env.php';
        if (is_file($localConfig)) {
            $config = array_replace($config, require $localConfig);
        }

        // Allow the demo server and local tests to choose an isolated database.
        foreach (['DB_HOST', 'DB_PORT', 'DB_SOCKET', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $key) {
            $value = getenv('OSS_' . $key);
            if ($value !== false) {
                $config[strtolower($key)] = $value;
            }
        }
        if (getenv('OSS_DEMO_ENABLED') !== false) {
            $config['demo_enabled'] = getenv('OSS_DEMO_ENABLED') === '1';
        }
    }
    return $config;
}

function db(): mysqli
{
    static $connection;
    if ($connection === null) {
        $config = app_config();
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $connection = new mysqli(
            $config['db_host'], $config['db_user'], $config['db_password'],
            $config['db_name'], (int) $config['db_port'], $config['db_socket']
        );
        $connection->set_charset('utf8mb4');
        $connection->query("SET time_zone = '+00:00'");
    }
    return $connection;
}

// PHP 8.2+ binds each parameter in this prepared statement automatically.
function db_run(string $sql, array $params = []): mysqli_result|bool
{
    return db()->execute_query($sql, $params);
}

function db_one(string $sql, array $params = []): ?array
{
    return db_run($sql, $params)->fetch_assoc();
}

function db_all(string $sql, array $params = []): array
{
    return db_run($sql, $params)->fetch_all(MYSQLI_ASSOC);
}
