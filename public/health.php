<?php

declare(strict_types=1);
require dirname(__DIR__) . '/queries.php';
require dirname(__DIR__) . '/ui.php';

const MODULE_TABLES = [
    'Collections' => ['branches', 'customers', 'collections'],
    'Synchronization' => ['sync_records', 'sync_attempts', 'sync_action_audit'],
    'Reconciliation' => ['deposits', 'bank_imports', 'bank_entries', 'reconciliation_audit', 'bank_review_decisions', 'bank_import_actors'],
    'Assets' => ['assets', 'asset_transfers', 'asset_audit', 'asset_audit_actors'],
    'Inventory' => ['inventory_items', 'inventory_snapshots', 'inventory_snapshot_counts', 'inventory_action_audit'],
    'Jobs and sign-in' => ['job_runs', 'login_throttle'],
];

/** @return array{0: ?mysqli, 1: string} connection and status */
function databaseStatus(string $name): array
{
    try { return [database(config(), $name), 'ok']; } catch (Throwable $e) { logError($e); return [null, 'unavailable']; }
}

page('System health', 'health', 'What this page could check just now. It never shows credentials or file paths.', function (): void {
    [$db, $local] = databaseStatus('portfolio_ops_demo');
    [, $remote] = databaseStatus('portfolio_ops_remote_demo');
    $extensions = array_map(fn ($name) => [h('PHP extension ' . $name), badge(extension_loaded($name) ? 'ok' : 'unavailable'), 'Required'], ['mysqli', 'curl', 'mbstring', 'session']);
    $secret = strlen(config()['API_SECRET'] ?? '') >= 32;
    $rows = [
        ['PHP', badge(PHP_VERSION_ID >= 80100 ? 'ok' : 'unavailable'), h(PHP_VERSION)],
        ...$extensions,
        ['System A database', badge($local), $db === null ? 'Start MySQL or MariaDB and check .env.' : h(strtok($db->server_info, '-'))],
        ['System B database', badge($remote), 'Simulated remote system'],
        ['API secret', badge($secret ? 'ok' : 'not set up'), $secret ? 'Set, value hidden' : 'Set API_SECRET in .env.'],
        ['Demo sign-in', badge(demoLogin() !== null ? 'ok' : 'not set up'), demoLogin() !== null ? 'Set, value hidden' : 'Actions are disabled until it is set up.'],
        ['Failure simulation', h(getenv('DEMO_TEST_MODE') === '1' ? 'On' : 'Off'), 'Used only by the automated tests'],
    ];
    ?>
    <div class="columns">
    <section class="panel"><h2>Environment</h2><?php table('Environment checks', ['Check' => '', 'Status' => '', 'Detail' => ''], $rows); ?></section>
    <section class="panel">
        <h2>Module tables</h2>
        <?php if ($db === null) { emptyState('Tables cannot be checked while the database is unavailable.'); } else {
            $existing = array_column(selectRows($db, 'SELECT TABLE_NAME AS name FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE()'), 'name');
            table('Module tables', ['Module' => '', 'Status' => '', 'Tables found' => 'num'], array_map(fn ($module, $tables) => [h($module), badge(array_diff($tables, $existing) === [] ? 'ok' : 'not set up'), count(array_intersect($tables, $existing)) . ' of ' . count($tables)], array_keys(MODULE_TABLES), MODULE_TABLES));
        } ?>
    </section>
    </div>
    <?php
});
