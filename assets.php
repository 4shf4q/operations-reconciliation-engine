<?php

declare(strict_types=1);
require_once __DIR__ . '/config.php';
function assetDate(string $date): string { if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/',$date)) { throw new InvalidArgumentException('Invalid date'); } $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date); if (!$d || $d->format('Y-m-d')!==$date) { throw new InvalidArgumentException('Invalid date'); } return $date; }
function assetAction(mysqli $db,string $action,int $id,array $args,string $today, ?string $actor = null): bool {
    assetDate($today); $db->begin_transaction();
    try {
        $stmt=$db->prepare('SELECT * FROM assets WHERE id=? FOR UPDATE'); $stmt->bind_param('i',$id); $stmt->execute(); $asset=$stmt->get_result()->fetch_assoc();
        if (!$asset) { throw new InvalidArgumentException('Unknown asset'); }
        $stmt=$db->prepare("SELECT * FROM asset_transfers WHERE asset_id=? AND status='active' FOR UPDATE"); $stmt->bind_param('i',$id); $stmt->execute(); $active=$stmt->get_result()->fetch_assoc();
        $transferId=null;
        if ($action==='transfer') {
            if ($active || count($args)!==3 || trim($args[0])==='' || mb_strlen($args[0])>100) { throw new InvalidArgumentException('Invalid transfer'); }
            [$holder,$effective,$expiry]=$args; $holder=trim($holder); assetDate($effective); assetDate($expiry);
            if ($effective!==$today || $expiry<$effective) { throw new InvalidArgumentException('Transfer must start today and expire on or after start'); }
            $version=(int)$asset['assignment_version']+1;
            $stmt=$db->prepare("INSERT INTO asset_transfers (asset_id,original_holder,temporary_holder,effective_date,expiry_date,assignment_version,status) VALUES (?,?,?,?,?,?,'active')");
            $stmt->bind_param('issssi',$id,$asset['holder'],$holder,$effective,$expiry,$version); $stmt->execute(); $transferId=$db->insert_id;
            $stmt=$db->prepare('UPDATE assets SET holder=?,assignment_version=? WHERE id=?'); $stmt->bind_param('sii',$holder,$version,$id); $stmt->execute();
        } elseif ($action==='assign') {
            if (count($args)!==1 || trim($args[0])==='' || mb_strlen($args[0])>100) { throw new InvalidArgumentException('Invalid holder'); }
            if ($active) { $transferId=(int)$active['id']; $stmt=$db->prepare("UPDATE asset_transfers SET status='superseded' WHERE id=?"); $stmt->bind_param('i',$transferId); $stmt->execute(); }
            $holder=trim($args[0]); $stmt=$db->prepare('UPDATE assets SET holder=?,assignment_version=assignment_version+1 WHERE id=?'); $stmt->bind_param('si',$holder,$id); $stmt->execute();
        } elseif ($action==='extend') {
            if (!$active || count($args)!==1) { throw new InvalidArgumentException('No active transfer'); }
            $expiry=assetDate($args[0]); if ($expiry < $active['expiry_date'] || $expiry < $today) { throw new InvalidArgumentException('Expiry cannot be shortened or in the past'); }
            $transferId=(int)$active['id']; $stmt=$db->prepare('UPDATE asset_transfers SET expiry_date=? WHERE id=?'); $stmt->bind_param('si',$expiry,$transferId); $stmt->execute();
        } elseif ($action==='return' || $action==='expire') {
            if (!$active) { if ($action==='expire') { $db->rollback(); return false; } throw new InvalidArgumentException('No active transfer'); }
            if ($action==='expire' && $active['expiry_date'] >= $today) { $db->rollback(); return false; }
            $transferId=(int)$active['id'];
            if ((int)$active['assignment_version'] === (int)$asset['assignment_version'] && $active['temporary_holder'] === $asset['holder']) {
                $holder=$active['original_holder']; $stmt=$db->prepare('UPDATE assets SET holder=?,assignment_version=assignment_version+1 WHERE id=?'); $stmt->bind_param('si',$holder,$id); $stmt->execute(); $status='returned';
            } else { $status='superseded'; }
            $stmt=$db->prepare('UPDATE asset_transfers SET status=? WHERE id=?'); $stmt->bind_param('si',$status,$transferId); $stmt->execute();
        } else { throw new InvalidArgumentException('Unknown action'); }
        $stmt=$db->prepare('INSERT INTO asset_audit (asset_id,transfer_id,action,created_at) VALUES (?,?,?,UTC_TIMESTAMP())'); $stmt->bind_param('iis',$id,$transferId,$action); $stmt->execute();
        if ($actor !== null) {
            $actor=trim($actor); if ($actor==='' || mb_strlen($actor)>100 || !mb_check_encoding($actor,'UTF-8')) { throw new InvalidArgumentException('Invalid actor'); }
            $auditId=$db->insert_id; $stmt=$db->prepare('INSERT INTO asset_audit_actors (asset_audit_id,actor) VALUES (?,?)'); $stmt->bind_param('is',$auditId,$actor); $stmt->execute();
        }
        $db->commit(); return true;
    } catch (Throwable $e) { $db->rollback(); throw $e; }
}
function expireAssets(mysqli $db,string $today, ?int $limit = null, ?string $actor = null): int {
    assetDate($today);
    if ($limit !== null && ($limit < 1 || $limit > 1000)) { throw new InvalidArgumentException('Invalid expiry limit'); }
    $sql="SELECT asset_id FROM asset_transfers WHERE status='active' AND expiry_date < ? ORDER BY id";
    if ($limit !== null) { $sql .= ' LIMIT ' . $limit; }
    $stmt=$db->prepare($sql); $stmt->bind_param('s',$today); $stmt->execute(); $rows=$stmt->get_result(); $processed=0;
    while ($row=$rows->fetch_assoc()) { if (assetAction($db,'expire',(int)$row['asset_id'],[],$today,$actor)) { $processed++; } }
    return $processed;
}
