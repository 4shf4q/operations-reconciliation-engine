<?php

declare(strict_types=1);
require dirname(__DIR__) . '/queries.php';
require dirname(__DIR__) . '/sync.php';
require dirname(__DIR__) . '/ui.php';

const PAGE_ROWS = 25;
const ATTEMPT_MEANING = [
    'success' => 'System B stored the record and returned its ID.',
    'retry' => 'No valid answer: timeout, server error, wrong secret or malformed response.',
    'rejected' => 'System B refused the request as invalid or conflicting.',
    'in_progress' => 'Started, no result stored yet. The lease ends after two minutes.',
];

function enqueueFromForm(): string
{
    $reference = postText('reference'); $payload = postText('payload');
    if ($payload === '') { throw new InvalidArgumentException('Enter a payload.'); }
    if (!preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $reference)) { throw new InvalidArgumentException('Use 1 to 100 letters, digits, hyphens or underscores for the reference.'); }
    if (strlen($payload) > 4000) { throw new InvalidArgumentException('The payload is longer than 4,000 bytes.'); }
    try {
        enqueueSync(database(config(), 'portfolio_ops_demo'), $reference, 'ui_' . bin2hex(random_bytes(16)), $payload, (string)currentUser());
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() === 1062) { throw new InvalidArgumentException('This reference is already in the queue.'); }
        throw $e;
    }
    return "Record $reference is queued. Run the worker to send it.";
}

function requeueFromForm(): string
{
    requireConfirmation();
    $reference = postText('reference');
    requeueSync(database(config(), 'portfolio_ops_demo'), $reference, (string)currentUser());
    return "Record $reference is due again.";
}

function nextStep(array $record): string
{
    if ($record['status'] !== 'pending') { return '<span class="muted">-</span>'; }
    return $record['next_attempt_at'] === null ? 'Due now' : 'After ' . utcTime($record['next_attempt_at']);
}

function syncDetail(mysqli $db, int $id): void
{
    $record = selectRows($db, 'SELECT * FROM sync_records WHERE id=?', [$id])[0] ?? throw new PageError('This record does not exist.', 404);
    $attempts = selectRows($db, 'SELECT attempted_at, result, http_status FROM sync_attempts WHERE record_id=? ORDER BY id DESC LIMIT 50', [$id]);
    $remote = selectRows(database(config(), 'portfolio_ops_remote_demo'), 'SELECT id, payload_hash, created_at FROM received_records WHERE external_ref=?', [$record['external_ref']])[0] ?? null;
    $payload = mb_substr(preg_replace('/[^\P{C}\n\t]/u', '?', $record['payload']) ?? '', 0, 500);
    ?>
    <?php backLink('sync.php', 'All records') ?>
    <div class="columns">
        <section class="panel">
            <div class="panel-head"><h2>System A record</h2><?= badge($record['status']) ?></div>
            <dl class="facts">
                <dt>Reference</dt><dd><?= h($record['external_ref']) ?></dd>
                <dt>Created</dt><dd><?= utcTime($record['created_at']) ?></dd>
                <dt>Attempts</dt><dd><?= h((string) $record['attempts']) ?> of 5</dd>
                <dt>Next attempt</dt><dd><?= nextStep($record) ?></dd>
            </dl>
            <h3>Payload</h3>
            <pre><code><?= h($payload) ?></code></pre>
            <p class="muted"><?= countText(strlen($record['payload'])) ?> bytes. At most 500 characters are shown; control characters appear as question marks.</p>
        </section>
        <section class="panel">
            <h2>System B record (simulated)</h2>
            <?php if ($remote === null) { emptyState('System B has no record with this reference.'); } else { ?>
            <dl class="facts">
                <dt>Remote ID</dt><dd><?= h((string) $remote['id']) ?></dd>
                <dt>Received</dt><dd><?= utcTime($remote['created_at']) ?></dd>
                <dt>Content hash</dt><dd><code><?= h(substr($remote['payload_hash'], 0, 16)) ?>...</code></dd>
                <dt>Known to System A</dt><dd><?= (int) $record['remote_id'] === (int) $remote['id'] ? 'Yes, the IDs match' : 'Not confirmed yet' ?></dd>
            </dl>
            <?php } ?>
        </section>
    </div>
    <section class="panel">
        <h2>Attempts</h2>
        <?php table('Attempts, newest first', ['Time (UTC)' => 'nowrap', 'Result' => '', 'HTTP status' => 'nowrap', 'Meaning' => ''], array_map(fn ($row) => [utcTime($row['attempted_at']), badge(str_replace('_', ' ', $row['result'])), h((string)($row['http_status'] ?? '-')), h(ATTEMPT_MEANING[$row['result']] ?? '')], $attempts), 'This record has not been sent yet.'); ?>
        <p class="muted">A dash means that no HTTP status was stored. Response bodies and secrets are never stored.</p>
    </section>
    <?php if ($record['status'] === 'failed'): ?>
    <section class="panel">
        <div class="panel-head"><h2>Requeue this record</h2><p>Resets the attempt counter. The same idempotency key is used, so System B cannot store the record twice.</p></div>
        <?php if (currentUser() === null) { signInHint('requeue this record'); } else { ?>
        <form method="post" class="form">
            <?php csrfField('requeue') ?><input type="hidden" name="reference" value="<?= h($record['external_ref']) ?>">
            <label class="check"><input type="checkbox" name="confirm" value="yes" required>The cause of the failure is fixed.</label>
            <div><button class="primary">Requeue record</button></div>
        </form>
        <?php } ?>
    </section>
    <?php endif;
}

page('API synchronization', 'sync', 'System A sends each record to a simulated System B on this computer, with an idempotency key and up to five attempts.', function (): void {
    $id = isset($_GET['id']) ? queryNumber('id', 1, 4294967295) : null;
    handlePost(['enqueue' => enqueueFromForm(...), 'requeue' => requeueFromForm(...)], 'sync.php' . ($id === null ? '' : '?id=' . $id));
    $db = database(config(), 'portfolio_ops_demo');
    if ($id !== null) { syncDetail($db, $id); return; }
    $status = queryChoice('status', ['pending', 'synced', 'failed']); $page = queryNumber('page', 1);
    $counts = countByStatus($db, 'sync_records');
    [$where, $values] = whereEqual(['status' => $status]);
    [$total, $records] = pagedRows($db, 'id, external_ref, status, attempts, remote_id, next_attempt_at, created_at', "sync_records WHERE $where", 'id DESC', $values, $page, PAGE_ROWS);
    ?>
    <section class="tiles" aria-label="Queue totals">
        <?php tile('Pending', countText($counts['pending'] ?? 0), 'Waiting for the worker'); tile('Synced', countText($counts['synced'] ?? 0), 'Confirmed by System B'); tile('Failed', countText($counts['failed'] ?? 0), 'Rejected or five attempts used'); ?>
    </section>
    <section class="panel">
        <h2>Queue</h2>
        <form method="get" class="filters"><?php selectField('status', 'Status', ['pending', 'synced', 'failed'], $status) ?><button class="primary">Apply filter</button><?php if ($status !== ''): ?><a class="button" href="sync.php">Clear</a><?php endif ?></form>
        <?php
        table('Synchronization records, newest first', ['Reference' => 'break', 'Status' => '', 'Attempts' => 'num', 'Remote ID' => 'num', 'Next attempt (UTC)' => 'nowrap', 'Created (UTC)' => 'nowrap'],
            array_map(fn ($row) => [textLink('sync.php?id=' . $row['id'], $row['external_ref']), badge($row['status']), h((string) $row['attempts']), h((string) ($row['remote_id'] ?? '-')), nextStep($row), utcTime($row['created_at'])], $records), 'No records with this status.');
        pager($total, $page, PAGE_ROWS, ['status' => $status]);
        ?>
    </section>
    <div class="columns">
        <section class="panel">
            <div class="panel-head"><h2>Queue a demo record</h2><p>Adds a record to System A. Nothing is sent until the worker runs.</p></div>
            <?php if (currentUser() === null) { signInHint('queue a record'); } else { ?>
            <form method="post" class="form">
                <?php csrfField('enqueue') ?>
                <label>Reference<input name="reference" required maxlength="100" pattern="[A-Za-z0-9_\-]+" placeholder="DEMO-1001"></label>
                <label>Payload (synthetic text)<textarea name="payload" required maxlength="4000"></textarea></label>
                <div><button class="primary">Queue record</button></div>
            </form>
            <?php } ?>
        </section>
        <section class="panel">
            <div class="panel-head"><h2>Send due records</h2><p>The worker runs from the command line, because sending up to 100 records can take minutes. It needs the local server on port 18880.</p></div>
            <pre><code>php bin/sync.php run</code></pre>
        </section>
    </div>
    <?php
});
