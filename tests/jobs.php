<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/jobs.php';
function checkJob(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$db=database(config(),'portfolio_ops_demo');
$db->query('CREATE TEMPORARY TABLE job_runs (id INT AUTO_INCREMENT PRIMARY KEY,job VARCHAR(50),actor VARCHAR(100),status VARCHAR(20),started_at DATETIME,ended_at DATETIME,processed INT NULL,error_code VARCHAR(50) NULL) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE inventory_items (id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100),status VARCHAR(20)) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE inventory_snapshots (id INT AUTO_INCREMENT PRIMARY KEY,month_start DATE UNIQUE,captured_at DATETIME) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE inventory_snapshot_counts (snapshot_id INT,status VARCHAR(20),item_count INT,PRIMARY KEY(snapshot_id,status)) ENGINE=InnoDB');
$db->query("INSERT INTO inventory_items (name,status) VALUES ('Item','available')");
$first=runDemoJob($db,'inventory_snapshot','tester'); $second=runDemoJob($db,'inventory_snapshot','tester');
checkJob($first['processed']===1 && $second['processed']===0,'Snapshot idempotence');
$db->query("UPDATE inventory_items SET status='invalid'");
$db->query('DELETE FROM inventory_snapshot_counts'); $db->query('DELETE FROM inventory_snapshots');
try { runDemoJob($db,'inventory_snapshot','tester'); throw new RuntimeException('Bad item accepted'); } catch (RuntimeException $e) { checkJob($e->getMessage()==='Unknown inventory status','Unexpected failure'); }
$rows=$db->query('SELECT status,processed,error_code FROM job_runs ORDER BY id')->fetch_all(MYSQLI_ASSOC);
checkJob(count($rows)===3 && $rows[0]['status']==='success' && $rows[2]['status']==='failed' && $rows[2]['error_code']==='job_failed','Job history');
$other=database(config(),'portfolio_ops_demo'); $other->query("SELECT GET_LOCK('portfolio_ops_job_inventory_snapshot',0)");
try { runDemoJob($db,'inventory_snapshot','tester'); throw new RuntimeException('Concurrent job accepted'); } catch (InvalidArgumentException $expected) {} finally { $other->query("SELECT RELEASE_LOCK('portfolio_ops_job_inventory_snapshot')"); }
checkJob((int)$db->query('SELECT COUNT(*) FROM job_runs')->fetch_row()[0]===3,'Concurrent history');
$db->query('CREATE TEMPORARY TABLE deposits (id INT PRIMARY KEY,reference VARCHAR(100),currency CHAR(3),amount DECIMAL(12,2),status VARCHAR(20)) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE bank_entries (id INT PRIMARY KEY,import_id INT,reference VARCHAR(100),currency CHAR(3),amount DECIMAL(12,2),status VARCHAR(20),deposit_id INT NULL) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE reconciliation_audit (id INT AUTO_INCREMENT PRIMARY KEY,bank_entry_id INT,deposit_id INT NULL,action VARCHAR(30),created_at DATETIME) ENGINE=InnoDB');
$db->query("INSERT INTO bank_entries VALUES (1,1,NULL,'USD',1.00,'pending',NULL),(2,1,NULL,'USD',1.00,'pending',NULL)");
$matched=runDemoJob($db,'bank_matching','tester',1,1);
checkJob($matched['processed']===1 && (int)$db->query("SELECT COUNT(*) FROM bank_entries WHERE status='pending'")->fetch_row()[0]===1,'Bounded matching');
echo "Job history, failure, snapshot repeat, lock and bounded matching passed.\n";
