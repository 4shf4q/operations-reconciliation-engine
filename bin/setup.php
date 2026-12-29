<?php

declare(strict_types=1);
require dirname(__DIR__) . '/config.php';
if (PHP_SAPI !== 'cli') { exit(1); }
try {
    $config = config();
    if (($config['DB_NAME'] ?? '') !== 'portfolio_ops_demo' || ($config['REMOTE_DB_NAME'] ?? '') !== 'portfolio_ops_remote_demo') {
        throw new RuntimeException('Database names must match the dedicated demo names.');
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli($config['DB_HOST'], $config['DB_USER'], $config['DB_PASSWORD'], '', (int) $config['DB_PORT']);
    $db->set_charset('utf8mb4');
    foreach (['portfolio_ops_demo', 'portfolio_ops_remote_demo'] as $name) {
        $check = $db->prepare('SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?');
        $check->bind_param('s', $name);
        $check->execute();
        if ($check->get_result()->num_rows !== 0) {
            throw new RuntimeException("Database $name already exists; refusing to alter it.");
        }
    }
    foreach (['portfolio_ops_demo', 'portfolio_ops_remote_demo'] as $name) {
        $db->query("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        echo "Created $name\n";
    }
    $db->select_db('portfolio_ops_demo');
    $schema = file_get_contents(__DIR__ . '/schema.sql');
    if ($schema === false) { throw new RuntimeException('Could not read schema.sql.'); }
    $db->multi_query($schema);
    do {
        $result = $db->store_result();
        if ($result instanceof mysqli_result) { $result->free(); }
    } while ($db->more_results() && $db->next_result());
    echo "Applied schema to portfolio_ops_demo\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
