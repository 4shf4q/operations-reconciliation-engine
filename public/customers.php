<?php

declare(strict_types=1);
require dirname(__DIR__) . '/queries.php';
require dirname(__DIR__) . '/ui.php';

const PAGE_ROWS = 25;

function customerDetail(mysqli $db, int $id, int $page): void
{
    $customer = selectRows($db, 'SELECT id, name FROM customers WHERE id=?', [$id])[0] ?? throw new PageError('This customer does not exist.', 404);
    $summary = selectRows($db, 'SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS total, MIN(business_date) AS first, MAX(business_date) AS latest FROM collections WHERE customer_id=?', [$id])[0];
    $rows = selectRows($db, 'SELECT c.id, c.business_date, b.name AS branch, c.status, c.method, c.amount FROM collections c LEFT JOIN branches b ON b.id=c.branch_id WHERE c.customer_id=? ORDER BY c.business_date DESC, c.id DESC LIMIT ? OFFSET ?', [$id, PAGE_ROWS, ($page - 1) * PAGE_ROWS]);
    echo '<p>', textLink('customers.php', 'All customers'), '</p><section class="tiles" aria-label="Customer totals">';
    tile('Customer', $customer['name'], 'ID ' . $customer['id']);
    tile('Collections', countText($summary['n']), $summary['first'] === null ? '' : $summary['first'] . ' to ' . $summary['latest']);
    tile('Total amount', money($summary['total']));
    echo '</section><section class="panel"><h2>Collection history</h2>';
    table('Collection history, newest first', ['ID' => 'num', 'Date' => 'nowrap', 'Branch' => '', 'Status' => '', 'Method' => '', 'Amount' => 'num'],
        array_map(fn ($row) => [h((string) $row['id']), h($row['business_date']), h($row['branch']), badge($row['status']), h(ucfirst($row['method'])), money($row['amount'])], $rows), 'This customer has no collections on this page.');
    pager((int) $summary['n'], $page, PAGE_ROWS, ['id' => $id]);
    echo '</section>';
}

page('Customers', 'customers', 'Search the synthetic customer directory and open a collection history.', function (): void {
    $page = queryNumber('page', 1);
    $db = database(config(), 'portfolio_ops_demo');
    if (isset($_GET['id'])) { customerDetail($db, queryNumber('id', 1, 4294967295), $page); return; }
    $search = queryText('q');
    [$total, $customers] = customerPage($db, $search, $page, PAGE_ROWS);
    ?>
    <section class="panel">
        <form method="get" class="filters" role="search">
            <label>Name starts with<input type="search" name="q" maxlength="100" value="<?= h($search) ?>"></label>
            <button class="primary"><?= icon('search') ?>Search</button>
            <?php if ($search !== ''): ?><a class="button" href="customers.php">Clear</a><?php endif ?>
        </form>
        <?php
        table('Customers by name', ['ID' => 'num', 'Customer' => '', 'Collections' => 'num', 'Total amount' => 'num', 'Latest collection' => 'nowrap'],
            array_map(fn ($row) => [h((string) $row['id']), textLink('customers.php?id=' . $row['id'], $row['name']), countText($row['n']), money($row['total']), h($row['latest'] ?? '-')], $customers),
            $total === 0 ? 'No customer name starts with this text.' : 'This page has no rows.');
        pager($total, $page, PAGE_ROWS, ['q' => $search]);
        ?>
    </section>
    <?php
});
