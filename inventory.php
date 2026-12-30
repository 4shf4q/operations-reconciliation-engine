<?php

declare(strict_types=1);
require_once __DIR__ . '/config.php';
function snapshotInventory(mysqli $db,DateTimeImmutable $now): bool {
    $now=$now->setTimezone(new DateTimeZone('UTC')); $month=$now->format('Y-m-01'); $captured=$now->format('Y-m-d H:i:s');
    $db->begin_transaction();
    try {
        $stmt=$db->prepare('INSERT INTO inventory_snapshots (month_start,captured_at) VALUES (?,?)'); $stmt->bind_param('ss',$month,$captured);
        try { $stmt->execute(); } catch (mysqli_sql_exception $e) { if ($e->getCode()===1062) { $db->rollback(); return false; } throw $e; }
        $snapshotId=$db->insert_id;
        $rows=$db->query('SELECT status,COUNT(*) AS item_count FROM inventory_items GROUP BY status')->fetch_all(MYSQLI_ASSOC);
        $counts=['available'=>0,'assigned'=>0,'repair'=>0,'retired'=>0];
        foreach ($rows as $row) { if (!array_key_exists($row['status'],$counts)) { throw new RuntimeException('Unknown inventory status'); } $counts[$row['status']]=(int)$row['item_count']; }
        $stmt=$db->prepare('INSERT INTO inventory_snapshot_counts (snapshot_id,status,item_count) VALUES (?,?,?)');
        foreach ($counts as $status=>$count) { $stmt->bind_param('isi',$snapshotId,$status,$count); $stmt->execute(); }
        $db->commit(); return true;
    } catch (Throwable $e) { $db->rollback(); throw $e; }
}

function addInventoryItem(mysqli $db, string $name, string $status, string $actor): void
{
    $name=trim($name); $actor=trim($actor);
    if ($name==='' || mb_strlen($name)>100 || $actor==='' || mb_strlen($actor)>100 || !mb_check_encoding($name.$actor,'UTF-8') || !in_array($status,['available','assigned','repair','retired'],true)) { throw new InvalidArgumentException('Invalid inventory item.'); }
    $db->begin_transaction();
    try {
        $stmt=$db->prepare('INSERT INTO inventory_items (name,status) VALUES (?,?)'); $stmt->bind_param('ss',$name,$status); $stmt->execute(); $id=$db->insert_id;
        $action='created'; $stmt=$db->prepare('INSERT INTO inventory_action_audit (item_id,actor,action,created_at) VALUES (?,?,?,UTC_TIMESTAMP())'); $stmt->bind_param('iss',$id,$actor,$action); $stmt->execute();
        $db->commit();
    } catch (Throwable $e) { $db->rollback(); throw $e; }
}
