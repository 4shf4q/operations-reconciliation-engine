<?php

declare(strict_types=1);
require dirname(__DIR__) . '/queries.php';
require dirname(__DIR__) . '/ui.php';

const INVENTORY_STATUSES = ['available', 'assigned', 'repair', 'retired'];

page('Inventory', 'inventory', 'Item counts by status now, compared with the stored monthly snapshots.', function (): void {
    $db = database(config(), 'portfolio_ops_demo');
    $current = countByStatus($db, 'inventory_items');
    $snapshots = [];
    foreach (selectRows($db, 'SELECT s.month_start, s.captured_at, c.status, c.item_count FROM (SELECT * FROM inventory_snapshots ORDER BY month_start DESC LIMIT 12) s JOIN inventory_snapshot_counts c ON c.snapshot_id=s.id ORDER BY s.month_start DESC') as $row) {
        $snapshots[$row['month_start']]['captured_at'] = $row['captured_at'];
        $snapshots[$row['month_start']][$row['status']] = (int) $row['item_count'];
    }
    $latest = reset($snapshots) ?: null;
    ?>
    <section class="panel">
        <div class="panel-head"><h2>Now and the latest snapshot</h2><p><?= $latest === null ? 'No snapshot has been captured yet.' : 'Snapshot of ' . h(substr((string) array_key_first($snapshots), 0, 7)) . ', captured ' . utcTime($latest['captured_at']) . ' UTC.' ?></p></div>
        <?php
        $change = function (string $status) use ($current, $latest): string {
            if ($latest === null) { return '-'; }
            $difference = ($current[$status] ?? 0) - ($latest[$status] ?? 0);
            return $difference === 0 ? 'No change' : sprintf('%+d', $difference);
        };
        table('Inventory by status', ['Status' => '', 'Now' => 'num', 'Snapshot' => 'num', 'Change' => 'num'],
            $current === [] ? [] : array_map(fn ($status) => [h(ucfirst($status)), countText($current[$status] ?? 0), $latest === null ? '-' : countText($latest[$status] ?? 0), $change($status)], INVENTORY_STATUSES), 'No inventory items have been added yet.');
        ?>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Monthly snapshots</h2><p>Up to twelve months.</p></div>
        <?php table('Monthly snapshots, newest first', ['Month' => 'nowrap', 'Available' => 'num', 'Assigned' => 'num', 'Repair' => 'num', 'Retired' => 'num', 'Captured (UTC)' => 'nowrap'],
            array_map(fn ($month, $row) => [h(substr($month, 0, 7)), ...array_map(fn ($status) => countText($row[$status] ?? 0), INVENTORY_STATUSES), utcTime($row['captured_at'])], array_keys($snapshots), $snapshots), 'No snapshot has been captured yet.'); ?>
        <p>The first run in a UTC month stores the counts at that moment, even if it runs late. Later runs in the same month change nothing, and a missed month is never filled in afterwards.</p>
        <p>Snapshots are captured from the command line:</p>
        <pre><code>php bin/inventory.php snapshot</code></pre>
    </section>
    <?php
});
