<?php

declare(strict_types=1);
require dirname(__DIR__) . '/sync.php';
if (PHP_SAPI !== 'cli') { exit(1); }
try {
    $config = config(); $db = database($config, 'portfolio_ops_demo');
    $secret = $config['API_SECRET'] ?? '';
    if (strlen($secret) < 32 || $secret === 'replace-with-a-local-secret') { throw new RuntimeException('Set a local API_SECRET of at least 32 characters.'); }
    $action = $argv[1] ?? '';
    if ($action === 'enqueue') {
        [$ref, $key, $payload] = [$argv[2] ?? '', $argv[3] ?? '', $argv[4] ?? ''];
        enqueueSync($db, $ref, $key, $payload, 'CLI'); echo "Queued record.\n"; exit;
    }
    if ($action === 'requeue') {
        requeueSync($db, $argv[2] ?? '', 'CLI');
        echo "Requeued record.\n"; exit;
    }
    if ($action !== 'run') { throw new RuntimeException('Usage: php bin/sync.php enqueue REF KEY PAYLOAD | run | requeue REF'); }
    $lockDir=dirname(__DIR__).'/tmp';
    if (!is_dir($lockDir) && !mkdir($lockDir,0700,true) && !is_dir($lockDir)) { throw new RuntimeException('Cannot create local job lock directory.'); }
    $jobLock=fopen($lockDir.'/sync-job.lock','c');
    if ($jobLock===false || !flock($jobLock,LOCK_EX | LOCK_NB)) { throw new RuntimeException('Synchronization job is already running.'); }
    $job='sync'; $actor='CLI';
    $stmt=$db->prepare("INSERT INTO job_runs (job,actor,status,started_at) VALUES (?,?,'running',UTC_TIMESTAMP())"); $stmt->bind_param('ss',$job,$actor); $stmt->execute(); $jobRun=$db->insert_id; $processed=0;
    $db->query("UPDATE sync_records SET status='failed',next_attempt_at=NULL WHERE status='pending' AND attempts >= 5 AND next_attempt_at <= UTC_TIMESTAMP() ORDER BY id LIMIT 100");
    $processed=$db->affected_rows; $remaining=100-$processed; $rows=[];
    if ($remaining > 0) { $rows=$db->query("SELECT id FROM sync_records WHERE status='pending' AND attempts < 5 AND (next_attempt_at IS NULL OR next_attempt_at <= UTC_TIMESTAMP()) ORDER BY id LIMIT $remaining")->fetch_all(MYSQLI_ASSOC); }
    foreach ($rows as $row) {
        $id = (int)$row['id'];
        $db->begin_transaction();
        $claim = $db->prepare("UPDATE sync_records SET attempts=attempts+1,next_attempt_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 MINUTE) WHERE id=? AND status='pending' AND attempts < 5 AND (next_attempt_at IS NULL OR next_attempt_at<=UTC_TIMESTAMP())");
        $claim->bind_param('i', $id); $claim->execute(); if ($claim->affected_rows !== 1) { $db->rollback(); continue; }
        $stmt=$db->prepare("INSERT INTO sync_attempts (record_id,attempted_at,result) VALUES (?,UTC_TIMESTAMP(),'in_progress')"); $stmt->bind_param('i',$id); $stmt->execute(); $attemptId=$db->insert_id;
        $stmt = $db->prepare('SELECT external_ref,idempotency_key,payload,attempts FROM sync_records WHERE id=?'); $stmt->bind_param('i', $id); $stmt->execute(); $record=$stmt->get_result()->fetch_assoc();
        $db->commit();
        $payload = json_encode(['external_ref'=>$record['external_ref'],'idempotency_key'=>$record['idempotency_key'],'payload'=>$record['payload']], JSON_THROW_ON_ERROR);
        $curl = curl_init('http://127.0.0.1:18880/remote.php');
        $headers = ['Content-Type: application/json','X-API-Secret: ' . $secret];
        if (getenv('DEMO_TEST_MODE') === '1' && in_array(getenv('SYNC_TEST_FAILURE'), ['timeout','malformed'], true)) { $headers[] = 'X-Demo-Failure: ' . getenv('SYNC_TEST_FAILURE'); }
        if (getenv('DEMO_TEST_MODE') === '1' && getenv('SYNC_TEST_FAILURE') === 'unauthorized') { $headers[1] = 'X-API-Secret: wrong'; }
        curl_setopt_array($curl, [CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_TIMEOUT=>5,CURLOPT_PROXY=>'']);
        $body = curl_exec($curl); $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $response = is_string($body) ? json_decode($body,true) : null;
        $success = $status === 200 && is_array($response) && isset($response['id'],$response['external_ref']) && is_int($response['id']) && $response['id'] > 0 && $response['external_ref'] === $record['external_ref'];
        $result = $success ? 'success' : ($status === 400 || $status === 409 ? 'rejected' : 'retry');
        $remoteId = $success ? $response['id'] : null;
        if (!finalizeSyncAttempt($db,$id,(int)$attemptId,(int)$record['attempts'],$result,$remoteId,$status >= 100 && $status <= 599 ? $status : null)) { $result='superseded'; }
        $processed++;
        echo "Record $id: $result\n";
    }
    $stmt=$db->prepare("UPDATE job_runs SET status='success',ended_at=UTC_TIMESTAMP(),processed=? WHERE id=?"); $stmt->bind_param('ii',$processed,$jobRun); $stmt->execute();
} catch (Throwable $e) {
    if (isset($db)) { $db->rollback(); }
    if (isset($jobRun)) {
        try { $stmt=$db->prepare("UPDATE job_runs SET status='failed',ended_at=UTC_TIMESTAMP(),error_code='job_failed' WHERE id=?"); $stmt->bind_param('i',$jobRun); $stmt->execute(); } catch (Throwable $ignored) {}
        fwrite(STDERR,"Synchronization job failed; check the local job history.\n");
    } else { fwrite(STDERR,$e->getMessage() . PHP_EOL); }
    exit(1);
} finally { if (isset($jobLock) && is_resource($jobLock)) { flock($jobLock,LOCK_UN); fclose($jobLock); } }
