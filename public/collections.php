<?php

declare(strict_types=1);
require dirname(__DIR__) . '/report.php';
require dirname(__DIR__) . '/ui.php';

const REPORT_COLUMNS = 'SELECT c.id, c.business_date, b.name AS branch, u.name AS customer, c.status, c.method, c.amount';
const PAGE_ROWS = 50;

/** Streams the filtered report row by row, without a session or page layout. */
function exportCsv(): never
{
    ini_set('display_errors', '0');
    guardRequest();
    try {
        $filters = reportFilters($_GET);
        $db = database(config(), 'portfolio_ops_demo'); // keep the connection open while rows are streamed
        $stmt = reportStatement($db, $filters, REPORT_COLUMNS);
        $stmt->bind_result($id, $date, $branch, $customer, $status, $method, $amount);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="collections.csv"');
        $out = fopen('php://output', 'wb');
        fputcsv($out, ['id', 'date', 'branch', 'customer', 'status', 'method', 'amount'], ',', '"', '');
        while ($stmt->fetch()) { fputcsv($out, [$id, $date, $branch, $customer, $status, $method, $amount], ',', '"', ''); }
        fclose($out);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        echo h($e->getMessage());
    } catch (Throwable $e) {
        logError($e);
        http_response_code(500);
        echo 'Unable to export the report.';
    }
    exit;
}

if (($_GET['export'] ?? '') === 'csv') { exportCsv(); }

page('Collections', 'collections', 'Filter collections by date, status and method, and download the result.', function (): void {
    $filters = reportFilters($_GET);
    $page = queryNumber('page', 1);
    $db = database(config(), 'portfolio_ops_demo');
    $totals = reportStatement($db, $filters, 'SELECT COUNT(*) AS count, COALESCE(SUM(c.amount),0) AS total')->get_result()->fetch_assoc();
    $rows = reportStatement($db, $filters, REPORT_COLUMNS, true, PAGE_ROWS, ($page - 1) * PAGE_ROWS)->get_result();
    ?>
    <section class="panel">
        <h2 class="sr-only">Filters</h2>
        <form method="get" class="filters">
            <label>From<input type="date" name="from" value="<?= h($filters['from'] ?? '') ?>"></label>
            <label>To<input type="date" name="to" value="<?= h($filters['to'] ?? '') ?>"></label>
            <?php selectField('status', 'Status', ['posted', 'pending'], $filters['status'] ?? ''); selectField('method', 'Method', ['cash', 'transfer'], $filters['method'] ?? ''); ?>
            <button class="primary">Apply filters</button>
            <?php if ($filters !== []): ?><a class="button" href="collections.php">Clear</a><?php endif ?>
        </form>
    </section>
    <section class="tiles" aria-label="Totals for these filters">
        <?php tile('Collections', countText($totals['count'])); tile('Total amount', money($totals['total'])); ?>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Results</h2><a class="button" href="?<?= h(http_build_query($filters + ['export' => 'csv'])) ?>"><?= icon('download') ?>Download CSV</a></div>
        <?php
        table('Collections, newest first', ['ID' => 'num', 'Date' => 'nowrap', 'Branch' => '', 'Customer' => '', 'Status' => '', 'Method' => '', 'Amount' => 'num'],
            array_map(fn ($row) => [h((string) $row['id']), h($row['business_date']), h($row['branch']), h($row['customer']), badge($row['status']), h(ucfirst($row['method'])), money($row['amount'])], $rows->fetch_all(MYSQLI_ASSOC)),
            (int) $totals['count'] === 0 ? 'No collections match these filters.' : 'This page has no rows.');
        pager((int) $totals['count'], $page, PAGE_ROWS, $filters);
        ?>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Find a customer</h2><p>Shows up to 100 customers whose name starts with your text.</p></div>
        <div class="form">
            <label>Customer name<input id="lookup" type="search" autocomplete="off" maxlength="100" placeholder="Customer 00123" aria-describedby="lookup-status"></label>
            <p id="lookup-status" class="muted" role="status">Type at least three characters.</p>
            <ul id="lookup-results" class="lookup-results"></ul>
        </div>
        <noscript><p>The quick search needs JavaScript. Use the <a href="customers.php">customer directory</a> instead.</p></noscript>
    </section>
    <?php
});
