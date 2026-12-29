<?php

declare(strict_types=1);
require dirname(__DIR__) . '/config.php';
if (PHP_SAPI !== 'cli') { exit(1); }
try {
    $config = config(); $db = database($config, 'portfolio_ops_demo');
    $secret = $config['API_SECRET'] ?? '';
    if (strlen($secret) < 32 || $secret === 'replace-with-a-local-secret') { throw new RuntimeException('Set a local API_SECRET of at least 32 characters.'); }
    $action = $argv[1] ?? '';
    if ($action === 'enqueue') {
        [$ref, $key, $payload] = [$argv[2] ?? '', $argv[3] ?? '', $argv[4] ?? ''];
        if (!preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $ref) || !preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $key) || strlen($payload) > 4000) { throw new RuntimeException('Invalid record.'); }
        $stmt = $db->prepare("INSERT INTO sync_records (external_ref,idempotency_key,payload,created_at) VALUES (?,?,?,UTC_TIMESTAMP())");
        $stmt->bind_param('sss', $ref, $key, $payload); $stmt->execute(); echo "Queued record.\n"; exit;
    }
    if ($action === 'requeue') {
        $ref = $argv[2] ?? '';
        $stmt = $db->prepare("UPDATE sync_records SET status='pending',attempts=0,next_attempt_at=NULL WHERE external_ref=? AND status='failed'");
        $stmt->bind_param('s', $ref); $stmt->execute();
        if ($stmt->affected_rows !== 1) { throw new RuntimeException('No failed record with this reference.'); }
        echo "Requeued record.\n"; exit;
    }
    if ($action !== 'run') { throw new RuntimeException('Usage: php bin/sync.php enqueue REF KEY PAYLOAD | run | requeue REF'); }
    $db->query("UPDATE sync_records SET status='failed',next_attempt_at=NULL WHERE status='pending' AND attempts >= 5 AND next_attempt_at <= UTC_TIMESTAMP()");
    $rows = $db->query("SELECT id FROM sync_records WHERE status='pending' AND attempts < 5 AND (next_attempt_at IS NULL OR next_attempt_at <= UTC_TIMESTAMP()) ORDER BY id LIMIT 100")->fetch_all(MYSQLI_ASSOC);
    foreach ($rows as $row) {
        $id = (int)$row['id'];
        $db->begin_transaction();
        $claim = $db->prepare("UPDATE sync_records SET attempts=attempts+1,next_attempt_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 MINUTE) WHERE id=? AND status='pending' AND attempts < 5 AND (next_attempt_at IS NULL OR next_attempt_at<=UTC_TIMESTAMP())");
        $claim->bind_param('i', $id); $claim->execute(); if ($claim->affected_rows !== 1) { $db->rollback(); continue; }
        $stmt=$db->prepare("INSERT INTO sync_attempts (record_id,attempted_at,result) VALUES (?,UTC_TIMESTAMP(),'in_progress')"); $stmt->bind_param('i',$id); $stmt->execute(); $attemptId=$db->insert_id; $db->commit();
        $stmt = $db->prepare('SELECT external_ref,idempotency_key,payload,attempts FROM sync_records WHERE id=?'); $stmt->bind_param('i', $id); $stmt->execute(); $record=$stmt->get_result()->fetch_assoc();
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
        $db->begin_transaction();
        $stmt=$db->prepare('UPDATE sync_attempts SET result=? WHERE id=?'); $stmt->bind_param('si',$result,$attemptId); $stmt->execute();
        if ($success) {
            $remoteId=$response['id']; $stmt=$db->prepare("UPDATE sync_records SET status='synced',remote_id=?,next_attempt_at=NULL WHERE id=?"); $stmt->bind_param('ii',$remoteId,$id);
        } elseif ($result === 'rejected' || (int)$record['attempts'] >= 5) {
            $stmt=$db->prepare("UPDATE sync_records SET status='failed',next_attempt_at=NULL WHERE id=?"); $stmt->bind_param('i',$id);
        } else {
            $delay = min(3600, 30 * (2 ** ((int)$record['attempts'] - 1))); $stmt=$db->prepare('UPDATE sync_records SET next_attempt_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? SECOND) WHERE id=?'); $stmt->bind_param('ii',$delay,$id);
        }
        $stmt->execute(); $db->commit();
        echo "Record $id: $result\n";
    }
} catch (Throwable $e) { if (isset($db)) { $db->rollback(); } fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1); }
