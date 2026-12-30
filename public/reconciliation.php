<?php

declare(strict_types=1);
require dirname(__DIR__) . '/queries.php';
require dirname(__DIR__) . '/reconcile.php';
require dirname(__DIR__) . '/jobs.php';
require dirname(__DIR__) . '/ui.php';

const PAGE_ROWS = 25;
const UPLOAD_BYTES = 100 * 1024;

/** PHP keeps the upload in its own temporary folder and deletes it after the request. */
function importFromForm(): string
{
    $file = $_FILES['statement'] ?? null;
    if (!is_array($file) || is_array($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) { throw new InvalidArgumentException('Choose a CSV file.'); }
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > UPLOAD_BYTES) { throw new InvalidArgumentException('The file is larger than 100 KB. Import larger files from the command line.'); }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) { throw new InvalidArgumentException('The upload did not finish. Try again.'); }
    $db = database(config(), 'portfolio_ops_demo');
    lockReconciliation($db);
    ob_start();
    try {
        importBank($db, $file['tmp_name'], (string)currentUser());
        return trim(ob_get_contents()) . ' Run matching to compare them with deposits.';
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() === 1062) { throw new InvalidArgumentException('This file has already been imported. Nothing was changed.'); }
        throw $e;
    } finally {
        ob_end_clean();
    }
}

function matchFromForm(): string
{
    requireConfirmation();
    $db = database(config(), 'portfolio_ops_demo');
    $value=postText('import_id'); $importId=null;
    if ($value!=='') { if (!ctype_digit($value) || (int)$value<1) { throw new InvalidArgumentException('Invalid import.'); } $importId=(int)$value; }
    $result=runDemoJob($db,'bank_matching',(string)currentUser(),$importId,100);
    return countText($result['processed']) . ' bank rows processed (up to 100 per browser run).';
}

function reviewFromForm(): string
{
    $entry = postText('entry_id'); $decision = postText('decision'); $reason = postText('reason');
    if (!ctype_digit($entry) || (int) $entry < 1) { throw new InvalidArgumentException('Select a valid bank entry.'); }
    $deposit = null;
    if ($decision === 'verify') {
        $value = postText('deposit_id');
        if (!ctype_digit($value) || (int) $value < 1) { throw new InvalidArgumentException('Select a valid deposit.'); }
        $deposit = (int) $value;
    }
    $db = database(config(), 'portfolio_ops_demo');
    decideBankReview($db, (int) $entry, $deposit, $decision, (string) currentUser(), $reason);
    return 'Review decision recorded.';
}

function recheckFromForm(): string
{
    requireConfirmation();
    $db = database(config(), 'portfolio_ops_demo');
    return recheckBankReviews($db, (string) currentUser()) . ' eligible review rows verified.';
}

/** Option text for a bank row or a deposit in the review form. */
function reviewOption(array $row, int $selected = 0): void
{
    echo '<option value="', h((string) $row['id']), '"', (int) $row['id'] === $selected ? ' selected' : '', '>', h('#' . $row['id'] . '  ' . ($row['reference'] ?? 'No reference') . '  ' . $row['currency'] . ' ' . $row['amount']), '</option>';
}

page('Bank reconciliation', 'reconciliation', 'A bank row is verified only when its reference is unique and the currency and amount are exactly equal to one deposit.', function (): void {
    handlePost(['import' => importFromForm(...), 'match' => matchFromForm(...), 'review' => reviewFromForm(...), 'recheck' => recheckFromForm(...)], 'reconciliation.php');
    $db = database(config(), 'portfolio_ops_demo');
    $status = queryChoice('status', ['pending', 'verified', 'review', 'dismissed']); $page = queryNumber('page', 1);
    $currency = strtoupper(queryText('currency', 3)); $reference = queryText('reference');
    $selected = isset($_GET['entry']) ? queryNumber('entry', 1, 4294967295) : 0;
    $import = isset($_GET['import']) && $_GET['import'] !== '' ? (string) queryNumber('import', 1, 4294967295) : '';
    if ($currency !== '') { checkedCurrency($currency); }
    $counts = countByStatus($db, 'bank_entries');
    $deposits = countByStatus($db, 'deposits');
    [$total, $entries] = bankEntryPage($db, ['e.status' => $status, 'e.currency' => $currency, 'e.import_id' => $import, 'e.reference' => $reference === '' ? '' : (string) normalizedReference($reference)], $page, PAGE_ROWS);
    $reviewDeposits = selectRows($db, "SELECT id,reference,currency,amount FROM deposits WHERE status='pending' ORDER BY id DESC LIMIT 100");
    $reviewEntries = selectRows($db, "SELECT id,reference,currency,amount FROM bank_entries WHERE status='review' ORDER BY id DESC LIMIT 100");
    $decisions = selectRows($db, 'SELECT e.reference, d.deposit_id, d.action, d.actor, d.reason, d.created_at FROM bank_review_decisions d JOIN bank_entries e ON e.id=d.bank_entry_id ORDER BY d.id DESC LIMIT 10');
    $imports = selectRows($db, "SELECT i.id, i.imported_at, COUNT(e.id) AS n, SUM(e.status='verified') AS verified, SUM(e.status='review') AS review, SUM(e.status='pending') AS pending FROM (SELECT id, imported_at FROM bank_imports ORDER BY id DESC LIMIT 10) i LEFT JOIN bank_entries e ON e.import_id=i.id GROUP BY i.id, i.imported_at ORDER BY i.id DESC");
    ?>
    <section class="tiles" aria-label="Bank rows by status">
        <?php tile('Verified', countText($counts['verified'] ?? 0), 'Exact unique match'); tile('Review', countText($counts['review'] ?? 0), 'Needs a decision'); tile('Pending', countText($counts['pending'] ?? 0), 'Not matched yet'); tile('Dismissed', countText($counts['dismissed'] ?? 0), 'Closed with a reason'); tile('Open deposits', countText($deposits['pending'] ?? 0), 'Not verified yet'); ?>
    </section>
    <section class="panel">
        <h2>Bank rows</h2>
        <form method="get" class="filters">
            <?php selectField('status', 'Status', ['pending', 'verified', 'review', 'dismissed'], $status) ?>
            <label>Reference<input name="reference" maxlength="100" value="<?= h($reference) ?>"></label>
            <label>Currency<input name="currency" maxlength="3" value="<?= h($currency) ?>" placeholder="USD"></label>
            <label>Import<input name="import" inputmode="numeric" maxlength="10" value="<?= h($import) ?>"></label>
            <button class="primary">Apply filters</button>
            <?php if ($status . $reference . $currency . $import !== ''): ?><a class="button" href="reconciliation.php">Clear</a><?php endif ?>
        </form>
        <?php
        table('Bank rows, newest first', ['Import' => 'num', 'Row' => 'num', 'Date' => 'nowrap', 'Reference' => 'break', 'Amount' => 'num', 'Status' => '', 'Reason' => ''],
            array_map(fn ($row) => [h((string) $row['import_id']), h((string) $row['row_number']), h($row['business_date']), h($row['reference'] ?? '-'), money($row['amount']) . ' ' . h($row['currency']), badge($row['status']), '<span>' . h(bankEntryReason($row)) . ($row['status'] === 'review' && currentUser() !== null ? ' <a class="nowrap" href="?entry=' . $row['id'] . '#review">Decide<span class="sr-only"> on row ' . h((string) $row['row_number']) . '</span></a>' : '') . '</span>'], $entries),
            $counts === [] ? 'No bank rows have been imported yet.' : 'No bank rows match these filters.');
        pager($total, $page, PAGE_ROWS, ['status' => $status, 'reference' => $reference, 'currency' => $currency, 'import' => $import]);
        ?>
    </section>
    <div class="columns">
        <section class="panel" id="review">
            <div class="panel-head"><h2>Review a bank row</h2><p>Verify an exact, unique match or dismiss the row. The imported values never change, and your name and reason are recorded.</p></div>
            <?php if (currentUser() === null) { signInHint('review bank rows'); } elseif ($reviewEntries === []) { emptyState('No bank rows need a decision.'); } else { ?>
            <form method="post" class="form">
                <?php csrfField('review') ?>
                <label>Bank row<select name="entry_id" required><option value="">Select a row</option><?php foreach ($reviewEntries as $entry) { reviewOption($entry, $selected); } ?></select></label>
                <label>Decision<select name="decision" data-switch><option value="verify">Verify an exact match</option><option value="dismiss">Dismiss the row</option></select></label>
                <label data-for="verify">Matching deposit<select name="deposit_id"><option value="">Select a deposit</option><?php foreach ($reviewDeposits as $deposit) { reviewOption($deposit); } ?></select></label>
                <label>Reason<input name="reason" maxlength="500" required></label>
                <p class="muted small">The lists show the latest 100 rows and open deposits.</p>
                <div><button class="primary">Record decision</button></div>
            </form>
            <?php } ?>
        </section>
        <div class="stack">
            <section class="panel">
                <div class="panel-head"><h2>Match pending rows</h2><p>Compares up to 100 pending rows with open deposits. Every result is recorded and cannot be undone.</p></div>
                <?php if (currentUser() === null) { signInHint('run matching'); } else { ?>
                <form method="post" class="form">
                    <?php csrfField('match') ?>
                    <label>Import<select name="import_id"><option value="">All imports</option><?php foreach ($imports as $row): ?><option value="<?= h((string) $row['id']) ?>">Import <?= h((string) $row['id']) ?>, <?= countText($row['pending'] ?? 0) ?> pending</option><?php endforeach ?></select></label>
                    <label class="check"><input type="checkbox" name="confirm" value="yes" required>Match these rows now.</label>
                    <div><button class="primary">Run matching</button></div>
                </form>
                <?php } ?>
            </section>
            <section class="panel">
                <div class="panel-head"><h2>Recheck late deposits</h2><p>Verifies up to 100 review rows whose exact deposit was added after matching.</p></div>
                <?php if (currentUser() === null) { signInHint('recheck review rows'); } else { ?>
                <form method="post" class="form">
                    <?php csrfField('recheck') ?>
                    <label class="check"><input type="checkbox" name="confirm" value="yes" required>Recheck the review rows now.</label>
                    <div><button>Recheck review rows</button></div>
                </form>
                <?php } ?>
            </section>
        </div>
    </div>
    <section class="panel">
        <div class="panel-head"><h2>Recent decisions</h2><p>The latest ten manual decisions and rechecks.</p></div>
        <?php table('Recent decisions, newest first', ['Reference' => 'break', 'Decision' => '', 'Deposit' => 'num', 'Decided by' => 'break', 'Reason' => 'break', 'Recorded (UTC)' => 'nowrap'], array_map(fn ($row) => [h($row['reference'] ?? 'No reference'), badge($row['action'] === 'verify' ? 'verified' : 'dismissed'), h((string) ($row['deposit_id'] ?? '-')), h($row['actor']), h($row['reason']), utcTime($row['created_at'])], $decisions), 'No decisions have been recorded yet.'); ?>
    </section>
    <div class="columns">
        <section class="panel">
            <div class="panel-head"><h2>Import a bank file</h2><p>CSV with the columns date, reference, currency and amount, up to 100 KB. One invalid row rejects the whole file.</p></div>
            <?php if (currentUser() === null) { signInHint('import a file'); } else { ?>
            <form method="post" enctype="multipart/form-data" class="form">
                <?php csrfField('import') ?>
                <label>CSV file<input type="file" name="statement" accept=".csv,text/csv" required></label>
                <div><button class="primary">Import file</button></div>
            </form>
            <?php } ?>
            <p><a href="static/sample-bank.csv" download>Download a synthetic sample file</a></p>
        </section>
        <section class="panel">
            <h2>Latest imports</h2>
            <?php table('Latest ten imports', ['Import' => 'num', 'Imported (UTC)' => 'nowrap', 'Rows' => 'num', 'Verified' => 'num', 'Review' => 'num'],
                array_map(fn ($row) => [textLink('reconciliation.php?import=' . $row['id'], (string) $row['id']), utcTime($row['imported_at']), countText($row['n']), countText($row['verified'] ?? 0), countText($row['review'] ?? 0)], $imports), 'No file has been imported yet.'); ?>
        </section>
    </div>
    <?php
});
