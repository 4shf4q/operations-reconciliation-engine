<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/report.php';
$db=database(config(),'portfolio_ops_demo');
echo 'PHP ',PHP_VERSION,'; MariaDB/MySQL ',$db->server_info,PHP_EOL;
echo 'Collections ',$db->query('SELECT COUNT(*) FROM collections')->fetch_row()[0],'; customers ',$db->query('SELECT COUNT(*) FROM customers')->fetch_row()[0],PHP_EOL;
$sql="EXPLAIN SELECT c.id,c.business_date,b.name,u.name,c.status,c.method,c.amount FROM collections c JOIN branches b ON b.id=c.branch_id JOIN customers u ON u.id=c.customer_id WHERE c.status='posted' ORDER BY c.business_date DESC,c.id DESC LIMIT 50";
echo "EXPLAIN posted report:\n"; $r=$db->query($sql); while ($row=$r->fetch_assoc()) { echo json_encode($row),PHP_EOL; }
$filters=reportFilters(['status'=>'posted']); $select='SELECT c.id, c.business_date, b.name AS branch, u.name AS customer, c.status, c.method, c.amount';
for ($i=0;$i<4;$i++) {
    $start=hrtime(true); $totals=reportStatement($db,$filters,'SELECT COUNT(*) AS count, COALESCE(SUM(c.amount),0) AS total')->get_result()->fetch_assoc();
    $rows=reportStatement($db,$filters,$select,true,50,0)->get_result()->fetch_all(MYSQLI_ASSOC);
    $elapsed=(hrtime(true)-$start)/1e6;
    echo ($i===0?'warmup':'warm run '.$i),': ',number_format($elapsed,3,'.',''),' ms, rows=',count($rows),', total=',json_encode($totals),PHP_EOL;
}
echo 'PHP peak allocated bytes ',memory_get_peak_usage(true),PHP_EOL;
