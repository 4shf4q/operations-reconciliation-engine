<?php

declare(strict_types=1);
require_once __DIR__ . '/config.php';

function enqueueSync(mysqli $db, string $reference, string $key, string $payload, ?string $actor = null): void
{
    if (!preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $reference) || !preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $key) || strlen($payload) > 4000) { throw new InvalidArgumentException('Invalid record.'); }
    $db->begin_transaction();
    try {
        $stmt=$db->prepare('INSERT INTO sync_records (external_ref,idempotency_key,payload,created_at) VALUES (?,?,?,UTC_TIMESTAMP())'); $stmt->bind_param('sss',$reference,$key,$payload); $stmt->execute(); $id=$db->insert_id;
        if ($actor !== null) { auditSyncAction($db,(int)$id,'enqueue',$actor); }
        $db->commit();
    } catch (Throwable $e) { $db->rollback(); throw $e; }
}

function requeueSync(mysqli $db, string $reference, ?string $actor = null): void
{
    $db->begin_transaction();
    try {
        $stmt=$db->prepare("UPDATE sync_records SET status='pending',attempts=0,next_attempt_at=NULL WHERE external_ref=? AND status='failed'"); $stmt->bind_param('s',$reference); $stmt->execute();
        if ($stmt->affected_rows !== 1) { throw new InvalidArgumentException('No failed record with this reference.'); }
        if ($actor !== null) {
            $stmt=$db->prepare('SELECT id FROM sync_records WHERE external_ref=?'); $stmt->bind_param('s',$reference); $stmt->execute(); $id=(int)$stmt->get_result()->fetch_assoc()['id'];
            auditSyncAction($db,$id,'requeue',$actor);
        }
        $db->commit();
    } catch (Throwable $e) { $db->rollback(); throw $e; }
}

function auditSyncAction(mysqli $db, int $id, string $action, string $actor): void
{
    $actor=trim($actor);
    if ($actor==='' || mb_strlen($actor)>100 || !mb_check_encoding($actor,'UTF-8')) { throw new InvalidArgumentException('Invalid actor.'); }
    $stmt=$db->prepare('INSERT INTO sync_action_audit (record_id,action,actor,created_at) VALUES (?,?,?,UTC_TIMESTAMP())'); $stmt->bind_param('iss',$id,$action,$actor); $stmt->execute();
}
/** Complete only the exact still-current attempt, even after a lease expires or a record is requeued. */
function finalizeSyncAttempt(mysqli $db, int $id, int $attemptId, int $generation, string $result, ?int $remoteId, ?int $httpStatus = null): bool
{
    if (($httpStatus !== null && ($httpStatus < 100 || $httpStatus > 599)) || !in_array($result, ['success','retry','rejected'], true) || ($result === 'success' && ($remoteId === null || $remoteId < 1))) { throw new InvalidArgumentException('Invalid synchronization result.'); }
    $db->begin_transaction();
    try {
        $stmt=$db->prepare('SELECT status,attempts FROM sync_records WHERE id=? FOR UPDATE'); $stmt->bind_param('i',$id); $stmt->execute(); $record=$stmt->get_result()->fetch_assoc();
        $stmt=$db->prepare('SELECT MAX(id) AS id FROM sync_attempts WHERE record_id=?'); $stmt->bind_param('i',$id); $stmt->execute(); $latest=(int)$stmt->get_result()->fetch_assoc()['id'];
        if (!$record || $record['status'] !== 'pending' || (int)$record['attempts'] !== $generation || $latest !== $attemptId) {
            $stale='superseded'; $stmt=$db->prepare("UPDATE sync_attempts SET result=? WHERE id=? AND record_id=? AND result='in_progress'"); $stmt->bind_param('sii',$stale,$attemptId,$id); $stmt->execute(); $db->commit(); return false;
        }
        $stmt=$db->prepare("UPDATE sync_attempts SET result=?,http_status=? WHERE id=? AND record_id=? AND result='in_progress'"); $stmt->bind_param('siii',$result,$httpStatus,$attemptId,$id); $stmt->execute();
        if ($stmt->affected_rows !== 1) { throw new RuntimeException('Synchronization attempt is no longer active.'); }
        if ($result==='success') {
            $stmt=$db->prepare("UPDATE sync_records SET status='synced',remote_id=?,next_attempt_at=NULL WHERE id=?"); $stmt->bind_param('ii',$remoteId,$id);
        } elseif ($result==='rejected' || $generation>=5) {
            $stmt=$db->prepare("UPDATE sync_records SET status='failed',next_attempt_at=NULL WHERE id=?"); $stmt->bind_param('i',$id);
        } else {
            $delay=min(3600,30*(2**($generation-1))); $stmt=$db->prepare('UPDATE sync_records SET next_attempt_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND) WHERE id=?'); $stmt->bind_param('ii',$delay,$id);
        }
        $stmt->execute(); $db->commit(); return true;
    } catch (Throwable $e) { $db->rollback(); throw $e; }
}
