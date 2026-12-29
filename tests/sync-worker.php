<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/config.php';
function checkWorker(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function worker(): void {
    $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__).'/bin/sync.php').' run';
    passthru($command,$code); checkWorker($code===0,'Worker exited nonzero');
}
$db=database(config(),'portfolio_ops_demo');
foreach (['timeout','malformed'] as $failure) {
    $suffix=bin2hex(random_bytes(8)); $ref='worker_'.$suffix; $key='workerkey_'.$suffix; $payload='synthetic';
    $stmt=$db->prepare('INSERT INTO sync_records (external_ref,idempotency_key,payload,created_at) VALUES (?,?,?,UTC_TIMESTAMP())'); $stmt->bind_param('sss',$ref,$key,$payload); $stmt->execute(); $id=$db->insert_id;
    putenv('DEMO_TEST_MODE=1'); putenv('SYNC_TEST_FAILURE='.$failure); worker(); putenv('SYNC_TEST_FAILURE');
    $stmt=$db->prepare('SELECT status,attempts FROM sync_records WHERE id=?'); $stmt->bind_param('i',$id); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc();
    checkWorker($row['status']==='pending' && (int)$row['attempts']===1,$failure.' retry state');
    if ($failure==='timeout') { sleep(3); }
    $stmt=$db->prepare('UPDATE sync_records SET next_attempt_at=UTC_TIMESTAMP() WHERE id=?'); $stmt->bind_param('i',$id); $stmt->execute(); worker();
    $stmt=$db->prepare('SELECT status,attempts,remote_id FROM sync_records WHERE id=?'); $stmt->bind_param('i',$id); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc();
    checkWorker($row['status']==='synced' && (int)$row['attempts']===2 && (int)$row['remote_id']>0,$failure.' recovery');
}
echo "Timeout after commit and malformed response recovery passed.\n";
