<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/report.php';
function check(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
check(date_default_timezone_get() === 'UTC', 'Timezone');
foreach ([['from'=>'2024-02-30'], ['from'=>"2024-01-01\0"], ['from'=>'2024-02-02','to'=>'2024-01-01'], ['status'=>"posted' OR 1=1 --"], ['method'=>[]]] as $bad) {
    try { reportFilters($bad); throw new RuntimeException('Invalid filter accepted'); } catch (InvalidArgumentException $expected) {}
}
$db = database(config(), 'portfolio_ops_demo');
$db->query("CREATE TEMPORARY TABLE strict_check (name VARCHAR(5))");
foreach (["\xFF", "too long"] as $bad) {
    try { $stmt = $db->prepare("INSERT INTO strict_check VALUES (?)"); $stmt->bind_param("s", $bad); $stmt->execute(); throw new RuntimeException("Invalid text accepted"); } catch (mysqli_sql_exception $expected) {}
}
$db->query('CREATE TEMPORARY TABLE branches (id INT PRIMARY KEY, name VARCHAR(100))');
$db->query('CREATE TEMPORARY TABLE customers (id INT PRIMARY KEY, name VARCHAR(100))');
$db->query('CREATE TEMPORARY TABLE collections (id INT PRIMARY KEY, branch_id INT, customer_id INT, business_date DATE, status VARCHAR(20), method VARCHAR(20), amount DECIMAL(12,2))');
$db->query("INSERT INTO branches VALUES (1,'A')");
$db->query("INSERT INTO customers VALUES (1,'Test')");
$db->query("INSERT INTO collections VALUES (1,1,1,'2024-01-01','posted','cash',12.50),(2,1,1,'2024-01-01','posted','cash',5.25),(3,1,1,'2024-01-02','pending','transfer',1.00)");
$filters = reportFilters(['status'=>'posted']);
$total = reportStatement($db,$filters,'SELECT COUNT(*) AS count, COALESCE(SUM(c.amount),0) AS total')->get_result()->fetch_assoc();
check((int)$total['count'] === 2 && $total['total'] === '17.75', 'Filtered totals');
$select = 'SELECT c.id, c.business_date, b.name AS branch, u.name AS customer, c.status, c.method, c.amount';
$first = reportStatement($db,$filters,$select,true,1,0)->get_result()->fetch_assoc();
$second = reportStatement($db,$filters,$select,true,1,1)->get_result()->fetch_assoc();
check((int)$first['id'] === 2 && (int)$second['id'] === 1, 'Stable pagination');
$empty = reportStatement($db,reportFilters(['from'=>'2025-01-01']),$select,true,50,0)->get_result();
check($empty->num_rows === 0, 'Empty results');
$rows = reportStatement($db,$filters,$select)->get_result(); $sum = 0;
while ($row = $rows->fetch_assoc()) { $sum += (int) round((float)$row['amount'] * 100); }
check($sum === 1775, 'Export query totals');
$plan = reportStatement($db,$filters,"EXPLAIN FORMAT=TRADITIONAL $select",true)->get_result()->fetch_all(MYSQLI_ASSOC);
check($plan[0]["table"] === "c", "Page query must start from collections");
$plan = reportStatement($db,$filters,"EXPLAIN FORMAT=TRADITIONAL SELECT COUNT(*), SUM(c.amount)")->get_result()->fetch_all(MYSQLI_ASSOC);
check(count($plan) === 1 && $plan[0]["table"] === "c", "Totals must read collections only");
$totals = 'SELECT COUNT(*) AS count, COALESCE(SUM(c.amount),0) AS total';
$none = reportStatement($db,reportFilters(['from'=>'2025-01-01']),$totals)->get_result()->fetch_assoc();
check((int)$none['count'] === 0 && (float)$none['total'] === 0.0, 'Empty totals');
// The real table forbids missing and NULL relations. Totals and rows must still agree if they occur.
$db->query("INSERT INTO collections VALUES (4,99,1,'2024-02-01','posted','cash',3.00),(5,1,NULL,'2024-02-02','posted','cash',4.00)");
$orphans = reportFilters(['from'=>'2024-02-01']);
$rows = reportStatement($db,$orphans,$select)->get_result()->fetch_all(MYSQLI_ASSOC);
$total = reportStatement($db,$orphans,$totals)->get_result()->fetch_assoc();
check(count($rows) === 2 && (int)$total['count'] === 2 && $total['total'] === '7.00', 'Missing related records');
check($rows[0]['customer'] === null && $rows[0]['branch'] === 'A' && $rows[1]['branch'] === null && $rows[1]['customer'] === 'Test', 'Missing related names');
echo "UTC, filter validation, injection, totals, ordering, pagination, empty results, missing related records, export query and query plans passed.\n";
