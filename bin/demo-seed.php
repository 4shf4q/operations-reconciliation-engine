<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/reconcile.php';
require dirname(__DIR__) . '/assets.php';
require dirname(__DIR__) . '/inventory.php';

/** Small synthetic data set for the bank, asset and inventory screens. Runs only while those tables are empty. */
try {
    $db = database(config(), 'portfolio_ops_demo');
    foreach (['deposits', 'bank_imports', 'assets', 'inventory_items', 'inventory_snapshots'] as $table) {
        if ((int) $db->query("SELECT COUNT(*) FROM $table")->fetch_row()[0] !== 0) { throw new RuntimeException("$table is not empty; nothing was added."); }
    }

    lockReconciliation($db);
    $deposits = [
        ['INV2001', 'USD', '1250.00'], ['INV2002', 'USD', '89.90'], ['INV2003', 'EUR', '430.25'], ['INV2004', 'USD', '2100.00'], ['INV2005', 'GBP', '75.50'], ['INV2006', 'USD', '640.00'],
        ['INV2007', 'USD', '310.00'], ['INV2008', 'USD', '95.00'], ['INV2009', 'USD', '500.00'], ['INV2009', 'USD', '500.00'], ['INV2010', 'USD', '45.00'],
        ['INV2101', 'USD', '410.00'], ['INV2102', 'USD', '87.35'], ['INV2103', 'EUR', '1200.00'],
    ];
    $stmt = $db->prepare('INSERT INTO deposits (reference,currency,amount,created_at) VALUES (?,?,?,UTC_TIMESTAMP())');
    foreach ($deposits as $deposit) { $stmt->bind_param('sss', ...$deposit); $stmt->execute(); }
    $file = tempnam(sys_get_temp_dir(), 'ops_demo_');
    try {
        // Six exact matches, then: wrong amount, wrong currency, two deposits, repeated reference, unknown, missing.
        file_put_contents($file, "date,reference,currency,amount\n2026-12-14,INV-2001,USD,1250.00\n2026-12-14,INV-2002,USD,89.90\n2026-12-15,INV-2003,EUR,430.25\n2026-12-15,INV-2004,USD,2100.00\n2026-12-16,INV-2005,GBP,75.50\n2026-12-16,INV-2006,USD,640.00\n2026-12-17,INV-2007,USD,301.00\n2026-12-17,INV-2008,EUR,95.00\n2026-12-18,INV-2009,USD,500.00\n2026-12-18,INV-2010,USD,45.00\n2026-12-18,INV-2010,USD,45.00\n2026-12-19,INV-2098,USD,18.75\n2026-12-19,,USD,22.00\n");
        importBank($db, $file);
    } finally { unlink($file); }
    reconcileBank($db);

    $today = gmdate('Y-m-d');
    $day = fn (int $offset): string => gmdate('Y-m-d', time() + $offset * 86400);
    $stmt = $db->prepare('INSERT INTO assets (name,holder) VALUES (?,?)');
    $ids = [];
    foreach (['Laptop 01', 'Laptop 02', 'Laptop 03', 'Projector 01', 'Projector 02', 'Label printer 01', 'Tablet 01', 'Tablet 02', 'Camera 01', 'Scanner 01'] as $i => $name) {
        $holder = 'Demo Team ' . ['North', 'South', 'East'][$i % 3]; $stmt->bind_param('ss', $name, $holder); $stmt->execute(); $ids[$name] = $db->insert_id;
    }
    assetAction($db, 'transfer', $ids['Laptop 02'], ['Demo Team East', $today, $day(7)], $today);
    assetAction($db, 'transfer', $ids['Projector 01'], ['Demo Events', $today, $day(2)], $today);
    assetAction($db, 'extend', $ids['Projector 01'], [$day(5)], $today);
    assetAction($db, 'transfer', $ids['Tablet 01'], ['Demo Training', $today, $day(3)], $today);
    assetAction($db, 'return', $ids['Tablet 01'], [], $today);
    assetAction($db, 'transfer', $ids['Camera 01'], ['Demo Events', $day(-10), $day(-8)], $day(-10));
    expireAssets($db, $today);
    assetAction($db, 'transfer', $ids['Scanner 01'], ['Demo Audit', $day(-6), $day(-2)], $day(-6)); // left overdue for the next expiry run
    assetAction($db, 'assign', $ids['Laptop 03'], ['Demo Team North'], $today);

    $stmt = $db->prepare('INSERT INTO inventory_items (name,status) VALUES (?,?)');
    $add = function (int $from, int $to, string $status) use ($stmt): void { for ($i = $from; $i <= $to; $i++) { $name = sprintf('Demo item %03d', $i); $stmt->bind_param('ss', $name, $status); $stmt->execute(); } };
    $add(1, 24, 'available'); $add(25, 36, 'assigned'); $add(37, 41, 'repair'); $add(42, 44, 'retired');
    snapshotInventory($db, new DateTimeImmutable('now', new DateTimeZone('UTC')));
    $add(45, 48, 'available'); $add(49, 49, 'repair'); // added after the snapshot, so the comparison shows a difference
    echo "Demo data added: 14 deposits, 13 bank rows, 10 assets, 49 items and one snapshot.\n";
} catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1); }
