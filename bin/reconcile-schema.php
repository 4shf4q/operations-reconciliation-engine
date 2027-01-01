<?php

declare(strict_types=1);
require dirname(__DIR__) . '/config.php';
if (PHP_SAPI !== 'cli') { exit(1); }
try {
    $db=database(config(),'portfolio_ops_demo');
    $db->query("CREATE TABLE IF NOT EXISTS deposits (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, reference VARCHAR(100) NULL, currency CHAR(3) NOT NULL, amount DECIMAL(12,2) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'pending', created_at DATETIME NOT NULL, INDEX(reference)) ENGINE=InnoDB");
    $db->query("CREATE TABLE IF NOT EXISTS bank_imports (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, content_hash CHAR(64) NOT NULL UNIQUE, imported_at DATETIME NOT NULL) ENGINE=InnoDB");
    $db->query("CREATE TABLE IF NOT EXISTS bank_entries (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, import_id BIGINT UNSIGNED NOT NULL, `row_number` INT UNSIGNED NOT NULL, reference VARCHAR(100) NULL, currency CHAR(3) NOT NULL, amount DECIMAL(12,2) NOT NULL, business_date DATE NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'pending', deposit_id BIGINT UNSIGNED NULL UNIQUE, FOREIGN KEY(import_id) REFERENCES bank_imports(id), FOREIGN KEY(deposit_id) REFERENCES deposits(id), UNIQUE(import_id,`row_number`), INDEX(reference)) ENGINE=InnoDB");
    $db->query("CREATE TABLE IF NOT EXISTS reconciliation_audit (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, bank_entry_id BIGINT UNSIGNED NOT NULL, deposit_id BIGINT UNSIGNED NULL, action VARCHAR(30) NOT NULL, created_at DATETIME NOT NULL, FOREIGN KEY(bank_entry_id) REFERENCES bank_entries(id), FOREIGN KEY(deposit_id) REFERENCES deposits(id)) ENGINE=InnoDB");
    echo "Reconciliation schema ready.\n";
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL); exit(1); }
