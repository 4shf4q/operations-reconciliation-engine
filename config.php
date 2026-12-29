<?php

declare(strict_types=1);

date_default_timezone_set('UTC');

function config(): array
{
    $path = __DIR__ . '/.env';
    if (!is_file($path)) {
        throw new RuntimeException('Copy .env.example to .env and configure it first.');
    }
    $values = parse_ini_file($path, false, INI_SCANNER_RAW);
    if ($values === false) {
        throw new RuntimeException('Could not read .env.');
    }
    if (!in_array($values['DB_HOST'] ?? '', ['127.0.0.1', 'localhost', '::1'], true)) {
        throw new RuntimeException('Database host must be local.');
    }
    return $values;
}

function database(array $config, string $name): mysqli
{
    if (!in_array($name, ['portfolio_ops_demo', 'portfolio_ops_remote_demo'], true)) {
        throw new RuntimeException('Unexpected database name.');
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli($config['DB_HOST'], $config['DB_USER'], $config['DB_PASSWORD'], $name, (int) $config['DB_PORT']);
    $db->set_charset('utf8mb4');
    $db->query("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    return $db;
}
