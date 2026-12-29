<?php

declare(strict_types=1);
require dirname(__DIR__) . '/inventory.php';
if (PHP_SAPI !== 'cli') { exit(1); }
try {
    $db=database(config(),'portfolio_ops_demo'); $action=$argv[1] ?? '';
    if ($action==='add' && count($argv)===4) {
        $name=trim($argv[2]); $status=$argv[3];
        if ($name==='' || mb_strlen($name)>100 || !in_array($status,['available','assigned','repair','retired'],true)) { throw new InvalidArgumentException('Invalid item'); }
        $stmt=$db->prepare('INSERT INTO inventory_items (name,status) VALUES (?,?)'); $stmt->bind_param('ss',$name,$status); $stmt->execute(); echo "Item added.\n";
    } elseif ($action==='snapshot') { echo snapshotInventory($db,new DateTimeImmutable('now',new DateTimeZone('UTC'))) ? "Snapshot captured.\n" : "Month already captured; unchanged.\n"; }
    elseif ($action==='report') {
        $rows=$db->query('SELECT s.month_start,s.captured_at,c.status,c.item_count FROM inventory_snapshots s JOIN inventory_snapshot_counts c ON c.snapshot_id=s.id ORDER BY s.month_start DESC,c.status');
        while ($row=$rows->fetch_assoc()) { echo implode("\t",$row).PHP_EOL; }
    } else { throw new InvalidArgumentException('Usage: inventory.php add NAME STATUS | snapshot | report'); }
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL); exit(1); }
