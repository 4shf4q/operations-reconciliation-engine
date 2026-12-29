<?php

declare(strict_types=1);
require dirname(__DIR__) . '/config.php';
if (PHP_SAPI !== 'cli') { exit(1); }
$db=database(config(),'portfolio_ops_demo');
$db->query("CREATE TABLE IF NOT EXISTS assets (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, holder VARCHAR(100) NOT NULL, assignment_version INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB");
$db->query("CREATE TABLE IF NOT EXISTS asset_transfers (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, asset_id BIGINT UNSIGNED NOT NULL, original_holder VARCHAR(100) NOT NULL, temporary_holder VARCHAR(100) NOT NULL, effective_date DATE NOT NULL, expiry_date DATE NOT NULL, assignment_version INT UNSIGNED NOT NULL, status VARCHAR(20) NOT NULL, FOREIGN KEY(asset_id) REFERENCES assets(id), INDEX(status,expiry_date)) ENGINE=InnoDB");
$db->query("CREATE TABLE IF NOT EXISTS asset_audit (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, asset_id BIGINT UNSIGNED NOT NULL, transfer_id BIGINT UNSIGNED NULL, action VARCHAR(30) NOT NULL, created_at DATETIME NOT NULL, FOREIGN KEY(asset_id) REFERENCES assets(id), FOREIGN KEY(transfer_id) REFERENCES asset_transfers(id)) ENGINE=InnoDB");
echo "Asset schema ready.\n";
