<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/inventory.php';
function checkInventory(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$db=database(config(),'portfolio_ops_demo');
$db->query('CREATE TEMPORARY TABLE inventory_items (id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100),status VARCHAR(20)) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE inventory_action_audit (id INT AUTO_INCREMENT PRIMARY KEY,item_id INT,actor VARCHAR(100),action VARCHAR(30),created_at DATETIME) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE inventory_snapshots (id INT AUTO_INCREMENT PRIMARY KEY,month_start DATE UNIQUE,captured_at DATETIME) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE inventory_snapshot_counts (snapshot_id INT,status VARCHAR(20),item_count INT,PRIMARY KEY(snapshot_id,status)) ENGINE=InnoDB');
$db->query("INSERT INTO inventory_items (name,status) VALUES ('One','available'),('Two','assigned')");
checkInventory(snapshotInventory($db,new DateTimeImmutable('2024-01-31 23:59:59 UTC')),'First snapshot');
$db->query("INSERT INTO inventory_items (name,status) VALUES ('Three','available')");
checkInventory(!snapshotInventory($db,new DateTimeImmutable('2024-02-01 07:59:59 +08:00')),'UTC same month repeat');
checkInventory(snapshotInventory($db,new DateTimeImmutable('2024-02-01 08:00:00 +08:00')),'UTC month boundary');
$rows=$db->query("SELECT s.month_start,c.item_count FROM inventory_snapshots s JOIN inventory_snapshot_counts c ON c.snapshot_id=s.id WHERE c.status='available' ORDER BY s.month_start")->fetch_all(MYSQLI_ASSOC);
checkInventory(count($rows)===2 && $rows[0]['month_start']==='2024-01-01' && (int)$rows[0]['item_count']===1 && $rows[1]['month_start']==='2024-02-01' && (int)$rows[1]['item_count']===2,'Immutable counts');
addInventoryItem($db,' New item ','repair','tester');
checkInventory((int)$db->query("SELECT COUNT(*) FROM inventory_action_audit WHERE actor='tester'")->fetch_row()[0]===1,'Inventory actor audit');
try { addInventoryItem($db,'bad','unknown','tester'); throw new RuntimeException('Invalid status accepted'); } catch (InvalidArgumentException $expected) {}
echo "UTC boundary, immutable snapshots and audited inventory action passed.\n";
