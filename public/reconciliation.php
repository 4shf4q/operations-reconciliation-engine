<?php

declare(strict_types=1);
require dirname(__DIR__) . '/queries.php';
require dirname(__DIR__) . '/reconcile.php';
require dirname(__DIR__) . '/ui.php';

const PAGE_ROWS = 25;
const UPLOAD_BYTES = 100 * 1024;
const BROWSER_MATCH_LIMIT = 3000;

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
        importBank($db, $file['tmp_name']);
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
    $pending = countByStatus($db, 'bank_entries')['pending'] ?? 0;
    if ($pending === 0) { throw new InvalidArgumentException('No bank rows are waiting.'); }
    if ($pending > BROWSER_MATCH_LIMIT) { throw new InvalidArgumentException('Too many rows for the browser. Run php bin/reconcile.php run.'); }
    lockReconciliation($db);
    reconcileBank($db);
    return countText($pending) . ' bank rows processed.';
}

page('Bank reconciliation', 'reconciliation', 'A bank row is verified only when its reference is unique and the currency and amount are exactly equal to one deposit.', function (): void {
    handlePost(['import' => importFromForm(...), 'match' => matchFromForm(...)], 'reconciliation.php');
    $db = database(config(), 'portfolio_ops_demo');
    $status = queryChoice('status', ['pending', 'verified', 'review']); $page = queryNumber('page', 1);
    $currency = strtoupper(queryText('currency', 3)); $reference = queryText('reference');
    $import = isset($_GET['import']) && $_GET['import'] !== '' ? (string) queryNumber('import', 1, 4294967295) : '';
    if ($currency !== '') { checkedCurrency($currency); }
    $counts = countByStatus($db, 'bank_entries');
    $deposits = countByStatus($db, 'deposits');
    [$total, $entries] = bankEntryPage($db, ['e.status' => $status, 'e.currency' => $currency, 'e.import_id' => $import, 'e.reference' => $reference === '' ? '' : (string) normalizedReference($reference)], $page, PAGE_ROWS);
    $imports = selectRows($db, "SELECT i.id, i.imported_at, COUNT(e.id) AS n, SUM(e.status='verified') AS verified, SUM(e.status='review') AS review, SUM(e.status='pending') AS pending FROM (SELECT id, imported_at FROM bank_imports ORDER BY id DESC LIMIT 10) i LEFT JOIN bank_entries e ON e.import_id=i.id GROUP BY i.id, i.imported_at ORDER BY i.id DESC");
    ?>
    <section class="tiles" aria-label="Bank rows by status">
        <?php tile('Verified', countText($counts['verified'] ?? 0), 'Exact unique match'); tile('Review', countText($counts['review'] ?? 0), 'Needs a decision'); tile('Pending', countText($counts['pending'] ?? 0), 'Not matched yet'); tile('Open deposits', countText($deposits['pending'] ?? 0), 'Recorded, not verified yet'); ?>
    </section>
    <section class="panel">
        <h2>Bank rows</h2>
        <form method="get" class="filters">
            <?php selectField('status', 'Status', ['pending', 'verified', 'review'], $status) ?>
            <label>Reference<input name="reference" maxlength="100" value="<?= h($reference) ?>"></label>
            <label>Currency<input name="currency" maxlength="3" value="<?= h($currency) ?>" placeholder="USD"></label>
            <label>Import<input name="import" inputmode="numeric" maxlength="10" value="<?= h($import) ?>"></label>
            <button class="primary">Apply filters</button><a class="button" href="reconciliation.php">Clear</a>
        </form>
        <?php
        table('Bank rows, newest first', ['Import' => 'num', 'Row' => 'num', 'Date' => 'nowrap', 'Reference' => 'break', 'Amount' => 'num', 'Currency' => '', 'Status' => '', 'Reason' => ''],
            array_map(fn ($row) => [h((string) $row['import_id']), h((string) $row['row_number']), h($row['business_date']), h($row['reference'] ?? '-'), money($row['amount']), h($row['currency']), badge($row['status']), h(bankEntryReason($row))], $entries),
            $counts === [] ? 'No bank rows have been imported yet.' : 'No bank rows match these filters.');
        pager($total, $page, PAGE_ROWS, ['status' => $status, 'reference' => $reference, 'currency' => $currency, 'import' => $import]);
        ?>
        <p class="muted">Reasons are worked out from the current data. Rows in review cannot be resolved here yet; the original bank data is never changed.</p>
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
            <div class="panel-head"><h2>Match pending rows</h2><p>Verified deposits are marked and every decision is audited. There is no undo.</p></div>
            <?php if (currentUser() === null) { signInHint('run matching'); } else { ?>
            <form method="post" class="form">
                <?php csrfField('match') ?>
                <label class="check"><input type="checkbox" name="confirm" value="yes" required>Process all <?= countText($counts['pending'] ?? 0) ?> pending rows.</label>
                <div><button class="primary">Run matching</button></div>
            </form>
            <?php } ?>
        </section>
    </div>
    <section class="panel">
        <h2>Latest imports</h2>
        <?php table('Latest ten imports', ['Import' => 'num', 'Imported (UTC)' => 'nowrap', 'Rows' => 'num', 'Verified' => 'num', 'Review' => 'num', 'Pending' => 'num'],
            array_map(fn ($row) => [textLink('reconciliation.php?import=' . $row['id'], (string) $row['id']), utcTime($row['imported_at']), countText($row['n']), countText($row['verified'] ?? 0), countText($row['review'] ?? 0), countText($row['pending'] ?? 0)], $imports), 'No file has been imported yet.'); ?>
    </section>
    <?php
});
