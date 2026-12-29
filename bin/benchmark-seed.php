<?php

declare(strict_types=1);
require dirname(__DIR__) . '/config.php';
if (PHP_SAPI !== 'cli') { exit(1); }
try {
    $db=database(config(),'portfolio_ops_demo');
    $count=(int)$db->query('SELECT COUNT(*) FROM collections')->fetch_row()[0];
    if ($count===100000) { echo "Benchmark rows already present.\n"; exit; }
    if ($count!==10000 || (int)$db->query('SELECT COUNT(*) FROM customers')->fetch_row()[0]!==14000) { throw new RuntimeException('Expected original 10,000-row seed; refusing to append.'); }
    $path=$db->query('SELECT @@datadir')->fetch_row()[0]; $initial=disk_free_space($path);
    if ($initial===false || $initial < 6 * 1024 ** 3) { throw new RuntimeException('Insufficient database drive space'); }
    $stmt=$db->prepare('INSERT INTO collections (branch_id,customer_id,business_date,status,method,amount) VALUES (?,?,?,?,?,?)');
    $db->begin_transaction();
    for ($i=10001;$i<=100000;$i++) {
        $branch=($i%10)+1; $customer=($i%14000)+1; $date=gmdate('Y-m-d',strtotime('2024-01-01 UTC')+($i%730)*86400);
        $status=$i%2===0?'posted':'pending'; $method=$i%3===0?'cash':'transfer'; $amount=sprintf('%d.%02d',($i%1000)+1,$i%100);
        $stmt->bind_param('iissss',$branch,$customer,$date,$status,$method,$amount); $stmt->execute();
        if ($i%500===0) {
            $db->commit(); $free=disk_free_space($path);
            if ($free===false || $free < 5 * 1024 ** 3 || $initial-$free >= 900 * 1024 ** 2) { throw new RuntimeException('Disk safety limit reached; partial data retained.'); }
            $db->begin_transaction();
        }
    }
    $db->commit(); echo "Collections: 100000. Data-drive free bytes before=$initial after=$free.\n";
} catch (Throwable $e) { if (isset($db)) { $db->rollback(); } fwrite(STDERR,$e->getMessage().PHP_EOL); exit(1); }
