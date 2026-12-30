<?php

declare(strict_types=1);
require dirname(__DIR__) . '/queries.php';
require dirname(__DIR__) . '/ui.php';
require dirname(__DIR__) . '/jobs.php';

const INVENTORY_STATUSES = ['available', 'assigned', 'repair', 'retired'];

function addInventoryFromForm(): string
{
    $db=database(config(),'portfolio_ops_demo');
    addInventoryItem($db,postText('name'),postText('status'),(string)currentUser());
    return 'Inventory item added.';
}
function snapshotFromForm(): string
{
    requireConfirmation(); $db=database(config(),'portfolio_ops_demo');
    $result=runDemoJob($db,'inventory_snapshot',(string)currentUser());
    return $result['processed'] === 1 ? 'Snapshot captured.' : 'This month already has a snapshot; it was not changed.';
}
page('Inventory', 'inventory', 'Item counts by status now, compared with the stored monthly snapshots.', function (): void {
    handlePost(['add' => addInventoryFromForm(...), 'snapshot' => snapshotFromForm(...)], 'inventory.php');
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
    </section>
    <div class="columns">
        <section class="panel">
            <div class="panel-head"><h2>Add an item</h2><p>The new item changes the counts for now, not the stored snapshots.</p></div>
            <?php if (currentUser() === null) { signInHint('add an item'); } else { ?>
            <form method="post" class="form">
                <?php csrfField('add') ?>
                <label>Item name<input name="name" maxlength="100" required></label>
                <label>Status<select name="status"><?php foreach (INVENTORY_STATUSES as $value): ?><option value="<?= h($value) ?>"><?= h(ucfirst($value)) ?></option><?php endforeach ?></select></label>
                <div><button class="primary">Add item</button></div>
            </form>
            <?php } ?>
        </section>
        <section class="panel">
            <div class="panel-head"><h2>Capture this month</h2><p>The first run in a UTC month stores the counts at that moment, even if it runs late. Later runs in the same month change nothing, and a missed month is never filled in afterwards.</p></div>
            <?php if (currentUser() === null) { signInHint('capture a snapshot'); } else { ?>
            <form method="post" class="form">
                <?php csrfField('snapshot') ?>
                <label class="check"><input type="checkbox" name="confirm" value="yes" required>Capture the counts for <?= gmdate('F Y') ?>.</label>
                <div><button class="primary">Capture snapshot</button></div>
            </form>
            <?php } ?>
            <details><summary>Command-line equivalent</summary><pre><code>php bin/inventory.php snapshot</code></pre></details>
        </section>
    </div>
    <?php
});
