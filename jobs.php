<?php

declare(strict_types=1);
require_once __DIR__ . '/assets.php';
require_once __DIR__ . '/inventory.php';
require_once __DIR__ . '/reconcile.php';

/** Run a fixed, bounded action and persist its result without logging exception messages. */
function runDemoJob(mysqli $db, string $job, string $actor, ?int $importId = null, int $matchLimit = 3000): array
{
    if ($matchLimit < 1 || $matchLimit > 3000) { throw new InvalidArgumentException('Invalid job limit.'); }
    $actor=trim($actor);
    if (!in_array($job,['asset_expiry','inventory_snapshot','bank_matching'],true) || $actor==='' || mb_strlen($actor)>100 || !mb_check_encoding($actor,'UTF-8')) { throw new InvalidArgumentException('Invalid job or actor.'); }
    $lock='portfolio_ops_job_'.$job;
    $stmt=$db->prepare('SELECT GET_LOCK(?,0)'); $stmt->bind_param('s',$lock); $stmt->execute();
    if ((int)$stmt->get_result()->fetch_row()[0]!==1) { throw new InvalidArgumentException('This job is already running.'); }
    try {
        $stmt=$db->prepare("INSERT INTO job_runs (job,actor,status,started_at) VALUES (?,?,'running',UTC_TIMESTAMP())"); $stmt->bind_param('ss',$job,$actor); $stmt->execute(); $id=$db->insert_id;
        try {
            if ($job==='asset_expiry') { $processed=expireAssets($db,gmdate('Y-m-d'),100,$actor); }
            elseif ($job==='inventory_snapshot') { $processed=snapshotInventory($db,new DateTimeImmutable('now',new DateTimeZone('UTC'))) ? 1 : 0; }
            else { lockReconciliation($db); try { $processed=reconcileBank($db,$matchLimit,$importId); } finally { $db->query("SELECT RELEASE_LOCK('portfolio_ops_demo_reconcile')"); } }
            $stmt=$db->prepare("UPDATE job_runs SET status='success',ended_at=UTC_TIMESTAMP(),processed=? WHERE id=?"); $stmt->bind_param('ii',$processed,$id); $stmt->execute();
            return ['id'=>$id,'processed'=>$processed];
        } catch (Throwable $e) {
            $stmt=$db->prepare("UPDATE job_runs SET status='failed',ended_at=UTC_TIMESTAMP(),error_code='job_failed' WHERE id=?"); $stmt->bind_param('i',$id); $stmt->execute();
            throw $e;
        }
    } finally { $stmt=$db->prepare('SELECT RELEASE_LOCK(?)'); $stmt->bind_param('s',$lock); $stmt->execute(); }
}
