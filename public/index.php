<?php

declare(strict_types=1);
require dirname(__DIR__) . '/queries.php';
require dirname(__DIR__) . '/charts.php';

// The report lived here before; keep its links working.
if (array_intersect(['from', 'to', 'status', 'method', 'page', 'export'], array_keys($_GET)) !== []) {
    header('Location: collections.php?' . http_build_query($_GET), true, 302);
    exit;
}

/** Runs a module query; null means its tables are not set up. */
function moduleData(callable $query): ?array
{
    try { return $query(); } catch (mysqli_sql_exception $e) { if ($e->getCode() === 1146) { return null; } throw $e; }
}

page('Overview', 'overview', 'Collections, synchronization, bank matching, assets and inventory at a glance.', function (): void {
    $db = database(config(), 'portfolio_ops_demo');
    $all = reportStatement($db, [], 'SELECT COUNT(*) AS count, COALESCE(SUM(c.amount),0) AS total')->get_result()->fetch_assoc();
    $trend = collectionTrend($db);
    $sync = moduleData(fn () => countByStatus($db, 'sync_records'));
    $bank = moduleData(fn () => countByStatus($db, 'bank_entries'));
    $transfers = moduleData(fn () => countByStatus($db, 'asset_transfers'));
    $items = moduleData(fn () => countByStatus($db, 'inventory_items'));
    $value = fn (?array $counts, ?string $status = null): string => $counts === null ? 'Not set up' : countText($status === null ? array_sum($counts) : ($counts[$status] ?? 0));
    ?>
    <section class="tiles" aria-label="Key figures">
        <?php
        tile('Collected amount', money($all['total']), countText($all['count']) . ' collections, all dates', 'collections.php');
        tile('Records synchronized', $value($sync, 'synced'), $sync === null ? '' : countText($sync['pending'] ?? 0) . ' pending, ' . countText($sync['failed'] ?? 0) . ' failed', 'sync.php');
        tile('Bank rows to review', $value($bank, 'review'), $bank === null ? '' : countText(array_sum($bank)) . ' imported', 'reconciliation.php?status=review');
        tile('Temporary assignments', $value($transfers, 'active'), 'Assets on loan now', 'assets.php?view=temporary');
        tile('Inventory items', $value($items), $items === null ? '' : countText($items['available'] ?? 0) . ' available', 'inventory.php');
        ?>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Collections by month</h2><?= textLink('collections.php', 'Open collections') ?><p>Last twelve months that contain data. The report does not store a currency.</p></div>
        <?php if ($trend === []) { emptyState('There are no collections yet. Run php bin/seed.php.'); } else {
            barChart('Collected amount by month and status', array_combine(array_map(fn ($month) => date('M y', strtotime($month . '-01')), array_keys($trend)), array_map(fn ($month) => [$month['posted'], $month['pending']], $trend)), ['Posted', 'Pending']); ?>
        <details><summary>Show as table</summary><?php table('Collected amount by month', ['Month' => '', 'Posted' => 'num', 'Pending' => 'num'], array_map(fn ($month, $row) => [h($month), money($row['posted']), money($row['pending'])], array_keys($trend), $trend)); ?></details>
        <?php } ?>
    </section>
    <div class="columns">
        <section class="panel">
            <div class="panel-head"><h2>Bank reconciliation</h2><?= textLink('reconciliation.php', 'Open reconciliation') ?></div>
            <?php if ($bank === null || $bank === []) { emptyState($bank === null ? 'This module is not set up.' : 'No bank rows have been imported.'); }
            else { splitBar('Bank rows by status', ['Verified' => ['part-good', $bank['verified'] ?? 0], 'Review' => ['part-warn', $bank['review'] ?? 0], 'Pending' => ['part-info', $bank['pending'] ?? 0], 'Dismissed' => ['part-plain', $bank['dismissed'] ?? 0]]);
                echo '<p class="muted">', ($bank['review'] ?? 0) > 0 ? countText($bank['review']) . ' rows need a decision. ' . textLink('reconciliation.php?status=review', 'Review them') : 'No rows need a decision.', '</p>'; } ?>
        </section>
        <section class="panel">
            <div class="panel-head"><h2>Latest job activity</h2><?= textLink('jobs.php', 'Open scheduled jobs') ?></div>
            <?php $jobs = moduleData(fn () => jobEvidence($db));
            if ($jobs === null) { emptyState('Not every module is set up.'); }
            else { table('Latest job activity', ['Job' => '', 'Last recorded change (UTC)' => 'nowrap'], [['Synchronization', utcTime($jobs['sync'])], ['Bank matching', utcTime($jobs['reconcile'])], ['Asset expiry', utcTime($jobs['expire'])], ['Inventory snapshot', utcTime($jobs['snapshot'])]]); } ?>
        </section>
    </div>
    <?php
});
