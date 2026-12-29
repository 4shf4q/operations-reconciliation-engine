<?php

declare(strict_types=1);
require dirname(__DIR__) . '/config.php';
if (PHP_SAPI !== 'cli') { exit(1); }
try {
    $config = config();
    if (($config['DB_NAME'] ?? '') !== 'portfolio_ops_demo') { throw new RuntimeException('Unexpected database name.'); }
    $db = database($config, $config['DB_NAME']);
    foreach (['branches', 'customers', 'collections'] as $table) {
        $count = (int) $db->query("SELECT COUNT(*) FROM `$table`")->fetch_row()[0];
        if ($count !== 0) { throw new RuntimeException("$table is not empty; refusing to seed."); }
    }
    $dataPath = $db->query('SELECT @@datadir')->fetch_row()[0];
    $free = disk_free_space($dataPath);
    if ($free === false || $free < 6 * 1024 * 1024 * 1024) { throw new RuntimeException('Insufficient free space or unable to inspect database drive.'); }
    $initialFree = $free;
    function checkSpace(string $path, float $initialFree): void
    {
        $free = disk_free_space($path);
        if ($free === false || $free < 5 * 1024 ** 3 || $initialFree - $free >= 900 * 1024 ** 2) {
            throw new RuntimeException('Disk safety limit reached; seeding stopped.');
        }
    }
    $db->begin_transaction();
    $branch = $db->prepare('INSERT INTO branches (name) VALUES (?)');
    for ($i = 1; $i <= 10; $i++) { $name = sprintf('Branch %02d', $i); $branch->bind_param('s', $name); $branch->execute(); }
    $db->commit();
    $db->begin_transaction();
    $customer = $db->prepare('INSERT INTO customers (name) VALUES (?)');
    for ($i = 1; $i <= 14000; $i++) { $name = sprintf('Customer %05d', $i); $customer->bind_param('s', $name); $customer->execute(); if ($i % 500 === 0) { $db->commit(); checkSpace($dataPath, $initialFree); $db->begin_transaction(); } }
    $collection = $db->prepare('INSERT INTO collections (branch_id, customer_id, business_date, status, method, amount) VALUES (?, ?, ?, ?, ?, ?)');
    for ($i = 1; $i <= 10000; $i++) {
        $branchId = ($i % 10) + 1; $customerId = ($i % 14000) + 1;
        $date = gmdate('Y-m-d', strtotime('2024-01-01 UTC') + ($i % 730) * 86400);
        $status = $i % 2 === 0 ? 'posted' : 'pending'; $method = $i % 3 === 0 ? 'cash' : 'transfer';
        $amount = sprintf('%d.%02d', ($i % 1000) + 1, $i % 100);
        $collection->bind_param('iissss', $branchId, $customerId, $date, $status, $method, $amount);
        $collection->execute();
        if ($i % 500 === 0) { $db->commit(); checkSpace($dataPath, $initialFree); $db->begin_transaction(); }
    }
    $db->commit();
    echo "Seeded 10 branches, 14000 customers and 10000 collections (deterministic seed).\n";
} catch (Throwable $e) {
    if (isset($db)) { $db->rollback(); }
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
