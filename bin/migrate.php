<?php

declare(strict_types=1);
require dirname(__DIR__) . '/config.php';
if (PHP_SAPI !== 'cli') { exit(1); }
try {
    $db = database(config(), 'portfolio_ops_demo');
    $db->query("CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(100) PRIMARY KEY, applied_at DATETIME NOT NULL) ENGINE=InnoDB");
    $version = '001_review_decisions';
    $stmt = $db->prepare('SELECT version FROM schema_migrations WHERE version=?');
    $stmt->bind_param('s', $version); $stmt->execute();
    if ($stmt->get_result()->num_rows === 0) {
        $db->query("CREATE TABLE IF NOT EXISTS bank_review_decisions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, bank_entry_id BIGINT UNSIGNED NOT NULL, deposit_id BIGINT UNSIGNED NULL, action VARCHAR(20) NOT NULL, actor VARCHAR(100) NOT NULL, reason VARCHAR(500) NOT NULL, created_at DATETIME NOT NULL, FOREIGN KEY(bank_entry_id) REFERENCES bank_entries(id), FOREIGN KEY(deposit_id) REFERENCES deposits(id), INDEX(bank_entry_id,id)) ENGINE=InnoDB");
        $stmt = $db->prepare('INSERT INTO schema_migrations (version,applied_at) VALUES (?,UTC_TIMESTAMP())');
        $stmt->bind_param('s', $version); $stmt->execute(); echo "Applied $version.\n";
    } else { echo "$version already applied.\n"; }
    $version = '002_job_history';
    $stmt = $db->prepare('SELECT version FROM schema_migrations WHERE version=?');
    $stmt->bind_param('s', $version); $stmt->execute();
    if ($stmt->get_result()->num_rows === 0) {
        $db->query("CREATE TABLE IF NOT EXISTS job_runs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, job VARCHAR(50) NOT NULL, actor VARCHAR(100) NOT NULL, status VARCHAR(20) NOT NULL, started_at DATETIME NOT NULL, ended_at DATETIME NULL, processed INT UNSIGNED NULL, error_code VARCHAR(50) NULL, INDEX(job,started_at)) ENGINE=InnoDB");
        $db->query("CREATE TABLE IF NOT EXISTS asset_audit_actors (asset_audit_id BIGINT UNSIGNED PRIMARY KEY, actor VARCHAR(100) NOT NULL, FOREIGN KEY(asset_audit_id) REFERENCES asset_audit(id)) ENGINE=InnoDB");
        $stmt = $db->prepare('INSERT INTO schema_migrations (version,applied_at) VALUES (?,UTC_TIMESTAMP())');
        $stmt->bind_param('s', $version); $stmt->execute(); echo "Applied $version.\n";
    } else { echo "$version already applied.\n"; }
    $version = '003_inventory_action_audit';
    $stmt = $db->prepare('SELECT version FROM schema_migrations WHERE version=?');
    $stmt->bind_param('s', $version); $stmt->execute();
    if ($stmt->get_result()->num_rows === 0) {
        $db->query("CREATE TABLE IF NOT EXISTS inventory_action_audit (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, item_id BIGINT UNSIGNED NOT NULL, actor VARCHAR(100) NOT NULL, action VARCHAR(30) NOT NULL, created_at DATETIME NOT NULL, FOREIGN KEY(item_id) REFERENCES inventory_items(id)) ENGINE=InnoDB");
        $stmt = $db->prepare('INSERT INTO schema_migrations (version,applied_at) VALUES (?,UTC_TIMESTAMP())');
        $stmt->bind_param('s', $version); $stmt->execute(); echo "Applied $version.\n";
    } else { echo "$version already applied.\n"; }
    $version = '004_login_throttle';
    $stmt = $db->prepare('SELECT version FROM schema_migrations WHERE version=?');
    $stmt->bind_param('s', $version); $stmt->execute();
    if ($stmt->get_result()->num_rows === 0) {
        $db->query("CREATE TABLE IF NOT EXISTS login_throttle (id TINYINT UNSIGNED PRIMARY KEY, failures INT UNSIGNED NOT NULL DEFAULT 0, window_start DATETIME NOT NULL, locked_until DATETIME NULL) ENGINE=InnoDB");
        $db->query("INSERT INTO login_throttle (id,window_start) VALUES (1,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id=id");
        $stmt = $db->prepare('INSERT INTO schema_migrations (version,applied_at) VALUES (?,UTC_TIMESTAMP())');
        $stmt->bind_param('s', $version); $stmt->execute(); echo "Applied $version.\n";
    } else { echo "$version already applied.\n"; }
    $version = '005_case_sensitive_idempotency';
    $stmt = $db->prepare('SELECT version FROM schema_migrations WHERE version=?');
    $stmt->bind_param('s', $version); $stmt->execute();
    if ($stmt->get_result()->num_rows === 0) {
        $remote = database(config(), 'portfolio_ops_remote_demo');
        $db->query('ALTER TABLE sync_records MODIFY idempotency_key VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL');
        $remote->query('ALTER TABLE received_records MODIFY idempotency_key VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL');
        $stmt = $db->prepare('INSERT INTO schema_migrations (version,applied_at) VALUES (?,UTC_TIMESTAMP())');
        $stmt->bind_param('s', $version); $stmt->execute(); echo "Applied $version.\n";
    } else { echo "$version already applied.\n"; }
    $version = '006_sync_http_status';
    $stmt = $db->prepare('SELECT version FROM schema_migrations WHERE version=?'); $stmt->bind_param('s', $version); $stmt->execute();
    if ($stmt->get_result()->num_rows === 0) {
        $column=$db->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sync_attempts' AND COLUMN_NAME='http_status'")->fetch_row()[0];
        if ((int)$column===0) { $db->query('ALTER TABLE sync_attempts ADD COLUMN http_status SMALLINT UNSIGNED NULL'); }
        $stmt=$db->prepare('INSERT INTO schema_migrations (version,applied_at) VALUES (?,UTC_TIMESTAMP())'); $stmt->bind_param('s',$version); $stmt->execute(); echo "Applied $version.\n";
    } else { echo "$version already applied.\n"; }
    $version = '007_action_actors';
    $stmt=$db->prepare('SELECT version FROM schema_migrations WHERE version=?'); $stmt->bind_param('s',$version); $stmt->execute();
    if ($stmt->get_result()->num_rows === 0) {
        $db->query("CREATE TABLE IF NOT EXISTS sync_action_audit (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, record_id BIGINT UNSIGNED NOT NULL, action VARCHAR(20) NOT NULL, actor VARCHAR(100) NOT NULL, created_at DATETIME NOT NULL, FOREIGN KEY(record_id) REFERENCES sync_records(id), INDEX(record_id,id)) ENGINE=InnoDB");
        $db->query("CREATE TABLE IF NOT EXISTS bank_import_actors (import_id BIGINT UNSIGNED PRIMARY KEY, actor VARCHAR(100) NOT NULL, FOREIGN KEY(import_id) REFERENCES bank_imports(id)) ENGINE=InnoDB");
        $stmt=$db->prepare('INSERT INTO schema_migrations (version,applied_at) VALUES (?,UTC_TIMESTAMP())'); $stmt->bind_param('s',$version); $stmt->execute(); echo "Applied $version.\n";
    } else { echo "$version already applied.\n"; }
} catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1); }
