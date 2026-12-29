<?php

declare(strict_types=1);
require dirname(__DIR__) . '/config.php';
if (PHP_SAPI !== 'cli') { exit(1); }
try {
    $config = config();
    $local = database($config, 'portfolio_ops_demo');
    $remote = database($config, 'portfolio_ops_remote_demo');
    $local->query("CREATE TABLE IF NOT EXISTS sync_records (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, external_ref VARCHAR(100) NOT NULL UNIQUE, idempotency_key VARCHAR(100) NOT NULL UNIQUE, payload TEXT NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'pending', remote_id BIGINT UNSIGNED NULL, attempts INT UNSIGNED NOT NULL DEFAULT 0, next_attempt_at DATETIME NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB");
    $local->query("CREATE TABLE IF NOT EXISTS sync_attempts (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, record_id BIGINT UNSIGNED NOT NULL, attempted_at DATETIME NOT NULL, result VARCHAR(50) NOT NULL, FOREIGN KEY(record_id) REFERENCES sync_records(id)) ENGINE=InnoDB");
    $remote->query("CREATE TABLE IF NOT EXISTS received_records (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, external_ref VARCHAR(100) NOT NULL UNIQUE, idempotency_key VARCHAR(100) NOT NULL UNIQUE, payload TEXT NOT NULL, payload_hash CHAR(64) NOT NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB");
    echo "Synchronization schema ready.\n";
} catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1); }
