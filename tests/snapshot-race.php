<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/config.php';
$db=database(config(),'portfolio_ops_demo'); $suffix=bin2hex(random_bytes(6));
$items='snapshot_test_items_'.$suffix; $snapshots='snapshot_test_months_'.$suffix; $counts='snapshot_test_counts_'.$suffix;
$db->query("CREATE TABLE `$items` (id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100),status VARCHAR(20)) ENGINE=InnoDB");
$db->query("CREATE TABLE `$snapshots` (id INT AUTO_INCREMENT PRIMARY KEY,month_start DATE NOT NULL UNIQUE,captured_at DATETIME NOT NULL) ENGINE=InnoDB");
$db->query("CREATE TABLE `$counts` (snapshot_id INT,status VARCHAR(20),item_count INT,PRIMARY KEY(snapshot_id,status)) ENGINE=InnoDB");
$db->query("INSERT INTO `$items` (name,status) VALUES ('synthetic','available')");
$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'ops-snapshot-'.$suffix; if (!mkdir($dir,0700)) { throw new RuntimeException('Temporary directory failed'); }
copy(dirname(__DIR__).'/config.php',$dir.'/config.php'); copy(dirname(__DIR__).'/.env',$dir.'/.env');
$source=file_get_contents(dirname(__DIR__).'/inventory.php');
$source=str_replace(['inventory_snapshot_counts','inventory_snapshots','inventory_items'],[$counts,$snapshots,$items],$source); file_put_contents($dir.'/inventory.php',$source);
$worker=<<<'PHP'
<?php
require __DIR__.'/inventory.php';
$db=database(config(),'portfolio_ops_demo');
echo "ready\n"; flush(); fgets(STDIN);
echo snapshotInventory($db,new DateTimeImmutable('now',new DateTimeZone('UTC'))) ? 'captured' : 'duplicate';
PHP;
file_put_contents($dir.'/worker.php',$worker);
$processes=[]; $pipes=[];
try {
    for ($i=0;$i<2;$i++) { $processes[$i]=proc_open([PHP_BINARY,$dir.'/worker.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes[$i]); if (trim((string)fgets($pipes[$i][1]))!=='ready') { throw new RuntimeException('Snapshot worker failed to start'); } }
    foreach ($pipes as $pipe) { fwrite($pipe[0],"go\n"); fclose($pipe[0]); }
    $outputs=[];
    foreach ($processes as $i=>$process) { $outputs[]=trim((string)stream_get_contents($pipes[$i][1])); $error=stream_get_contents($pipes[$i][2]); fclose($pipes[$i][1]); fclose($pipes[$i][2]); if (proc_close($process)!==0 || $error!=='') { throw new RuntimeException('Snapshot worker failed'); } }
    sort($outputs); if ($outputs!==['captured','duplicate']) { throw new RuntimeException('Concurrent snapshots did not produce one capture'); }
    if ((int)$db->query("SELECT COUNT(*) FROM `$snapshots`")->fetch_row()[0]!==1 || (int)$db->query("SELECT COUNT(*) FROM `$counts`")->fetch_row()[0]!==4) { throw new RuntimeException('Snapshot counts are inconsistent'); }
    echo "Concurrent snapshot creation: one capture, one duplicate, four status counts. Synthetic test tables retained.\n";
} finally { @unlink($dir.'/.env'); }
