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
} catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1); }
