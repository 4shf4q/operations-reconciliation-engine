<?php

declare(strict_types=1);
require dirname(__DIR__) . '/config.php';
header('Content-Type: application/json; charset=utf-8');
function respond(int $status, array $body): void { http_response_code($status); echo json_encode($body); exit; }
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) { respond(403, ['error'=>'local only']); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond(405, ['error'=>'method']); }
try {
    $config = config(); $secret = $config['API_SECRET'] ?? '';
    if (strlen($secret) < 32 || $secret === 'replace-with-a-local-secret') { respond(503, ['error'=>'configuration']); }
    $provided = $_SERVER['HTTP_X_API_SECRET'] ?? '';
    if (!is_string($provided) || !hash_equals($secret, $provided)) { respond(401, ['error'=>'unauthorized']); }
    $body = file_get_contents('php://input', false, null, 0, 16385);
    if ($body === false || strlen($body) > 16384) { respond(400, ['error'=>'invalid payload']); }
    $data = json_decode($body, true);
    if (!is_array($data) || !isset($data['external_ref'], $data['idempotency_key'], $data['payload']) || !is_string($data['external_ref']) || !is_string($data['idempotency_key']) || !is_string($data['payload']) || !preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $data['external_ref']) || !preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $data['idempotency_key']) || strlen($data['payload']) > 4000) { respond(400, ['error'=>'invalid payload']); }
    $db = database($config, 'portfolio_ops_remote_demo');
    $hash = hash('sha256', $data['external_ref'] . "\0" . $data['payload']);
    $stmt = $db->prepare('INSERT INTO received_records (external_ref,idempotency_key,payload,payload_hash,created_at) VALUES (?,?,?,?,UTC_TIMESTAMP())');
    $stmt->bind_param('ssss', $data['external_ref'], $data['idempotency_key'], $data['payload'], $hash);
    try { $stmt->execute(); $id = $db->insert_id; }
    catch (mysqli_sql_exception $e) {
        if ($e->getCode() !== 1062) { throw $e; }
        $stmt = $db->prepare('SELECT id,payload_hash FROM received_records WHERE idempotency_key=?');
        $stmt->bind_param('s', $data['idempotency_key']); $stmt->execute(); $row = $stmt->get_result()->fetch_assoc();
        if (!$row || !hash_equals($row['payload_hash'], $hash)) { respond(409, ['error'=>'conflict']); }
        $id = $row['id'];
    }
    if (getenv('DEMO_TEST_MODE') === '1' && ($_SERVER['HTTP_X_DEMO_FAILURE'] ?? '') === 'timeout') { sleep(7); }
    if (getenv('DEMO_TEST_MODE') === '1' && ($_SERVER['HTTP_X_DEMO_FAILURE'] ?? '') === 'malformed') { echo '{'; exit; }
    respond(200, ['id'=>(int)$id, 'external_ref'=>$data['external_ref']]);
} catch (Throwable $e) { respond(500, ['error'=>'server']); }
