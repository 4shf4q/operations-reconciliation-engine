<?php

declare(strict_types=1);
require_once __DIR__ . '/config.php';

function enqueueSync(mysqli $db, string $reference, string $key, string $payload): void
{
    if (!preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $reference) || !preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $key) || strlen($payload) > 4000) { throw new InvalidArgumentException('Invalid record.'); }
    $stmt = $db->prepare('INSERT INTO sync_records (external_ref,idempotency_key,payload,created_at) VALUES (?,?,?,UTC_TIMESTAMP())');
    $stmt->bind_param('sss', $reference, $key, $payload); $stmt->execute();
}

function requeueSync(mysqli $db, string $reference): void
{
    $stmt = $db->prepare("UPDATE sync_records SET status='pending',attempts=0,next_attempt_at=NULL WHERE external_ref=? AND status='failed'");
    $stmt->bind_param('s', $reference); $stmt->execute();
    if ($stmt->affected_rows !== 1) { throw new InvalidArgumentException('No failed record with this reference.'); }
}
