<?php

declare(strict_types=1);
require dirname(__DIR__) . '/config.php';
if (PHP_SAPI !== 'cli') { exit(1); }
$db=database(config(),'portfolio_ops_demo');
$db->query("CREATE TABLE IF NOT EXISTS inventory_items (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, status VARCHAR(20) NOT NULL) ENGINE=InnoDB");
$db->query("CREATE TABLE IF NOT EXISTS inventory_snapshots (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, month_start DATE NOT NULL UNIQUE, captured_at DATETIME NOT NULL) ENGINE=InnoDB");
$db->query("CREATE TABLE IF NOT EXISTS inventory_snapshot_counts (snapshot_id BIGINT UNSIGNED NOT NULL, status VARCHAR(20) NOT NULL, item_count BIGINT UNSIGNED NOT NULL, PRIMARY KEY(snapshot_id,status), FOREIGN KEY(snapshot_id) REFERENCES inventory_snapshots(id)) ENGINE=InnoDB");
echo "Inventory schema ready.\n";
