<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/config.php';
function checkWorker(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function worker(string $arguments='run'): void {
    $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__).'/bin/sync.php').' '.$arguments;
    passthru($command,$code); checkWorker($code===0,'Worker exited nonzero');
}
$db=database(config(),'portfolio_ops_demo');
foreach (['timeout','malformed','unauthorized'] as $failure) {
    $suffix=bin2hex(random_bytes(8)); $ref='worker_'.$suffix; $key='workerkey_'.$suffix; $payload='synthetic';
    $stmt=$db->prepare('INSERT INTO sync_records (external_ref,idempotency_key,payload,created_at) VALUES (?,?,?,UTC_TIMESTAMP())'); $stmt->bind_param('sss',$ref,$key,$payload); $stmt->execute(); $id=$db->insert_id;
    putenv('DEMO_TEST_MODE=1'); putenv('SYNC_TEST_FAILURE='.$failure); worker(); putenv('SYNC_TEST_FAILURE');
    $stmt=$db->prepare('SELECT status,attempts FROM sync_records WHERE id=?'); $stmt->bind_param('i',$id); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc();
    checkWorker($row['status']==='pending' && (int)$row['attempts']===1,$failure.' retry state');
    $stmt=$db->prepare('SELECT http_status FROM sync_attempts WHERE record_id=? ORDER BY id DESC LIMIT 1'); $stmt->bind_param('i',$id); $stmt->execute(); $http=$stmt->get_result()->fetch_assoc()['http_status'];
    if ($failure==='timeout') { checkWorker($http===null,'Timeout HTTP status'); }
    elseif ($failure==='unauthorized') { checkWorker((int)$http===401,'Unauthorized HTTP status'); }
    else { checkWorker((int)$http===200,'Malformed response HTTP status'); }
    if ($failure==='timeout') { sleep(3); }
    $stmt=$db->prepare('UPDATE sync_records SET next_attempt_at=UTC_TIMESTAMP() WHERE id=?'); $stmt->bind_param('i',$id); $stmt->execute(); worker();
    $stmt=$db->prepare('SELECT status,attempts,remote_id FROM sync_records WHERE id=?'); $stmt->bind_param('i',$id); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc();
    checkWorker($row['status']==='synced' && (int)$row['attempts']===2 && (int)$row['remote_id']>0,$failure.' recovery');
}
function syncState(mysqli $db,int $id): array { return $db->query("SELECT status,attempts FROM sync_records WHERE id=$id")->fetch_row(); }
$ref='requeue_'.bin2hex(random_bytes(8)); $payload=str_repeat("\x01",4000);
$stmt=$db->prepare('INSERT INTO sync_records (external_ref,idempotency_key,payload,created_at) VALUES (?,?,?,UTC_TIMESTAMP())'); $stmt->bind_param('sss',$ref,$ref,$payload); $stmt->execute(); $id=$db->insert_id;
worker(); checkWorker(syncState($db,$id)==['failed',1],'Invalid request must not be retried');
$db->query("UPDATE sync_records SET payload='synthetic' WHERE id=$id");
worker("requeue $ref"); checkWorker(syncState($db,$id)==['pending',0],'Requeue');
worker(); checkWorker(syncState($db,$id)==['synced',1],'Requeued record synchronizes');
echo "Timeout after commit, malformed response, wrong secret, invalid request and requeue passed.\n";
