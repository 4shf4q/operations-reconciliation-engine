<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/reconcile.php';
function checkReconcile(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$db=database(config(),'portfolio_ops_demo');
$db->query('CREATE TEMPORARY TABLE deposits (id INT AUTO_INCREMENT PRIMARY KEY, reference VARCHAR(100), currency CHAR(3), amount DECIMAL(12,2), status VARCHAR(20)) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE bank_imports (id INT AUTO_INCREMENT PRIMARY KEY, content_hash CHAR(64) UNIQUE, imported_at DATETIME) ENGINE=InnoDB');
$db->query("CREATE TEMPORARY TABLE bank_entries (id INT AUTO_INCREMENT PRIMARY KEY, import_id INT, `row_number` INT, reference VARCHAR(100), currency CHAR(3), amount DECIMAL(12,2), business_date DATE, status VARCHAR(20) DEFAULT 'pending', deposit_id INT UNIQUE) ENGINE=InnoDB");
$db->query('CREATE TEMPORARY TABLE reconciliation_audit (id INT AUTO_INCREMENT PRIMARY KEY, bank_entry_id INT, deposit_id INT NULL, action VARCHAR(30), created_at DATETIME) ENGINE=InnoDB');
$db->query("INSERT INTO deposits (reference,currency,amount,status) VALUES ('MATCH1','USD',10.00,'pending'),('AMOUNT1','USD',11.00,'pending'),('CURRENCY1','USD',12.00,'pending'),('AMBIG1','USD',13.00,'pending'),('AMBIG1','USD',13.00,'pending'),('DUP1','USD',14.00,'pending')");
$path=tempnam(sys_get_temp_dir(),'ops_test_');
try {
    file_put_contents($path,"date,reference,currency,amount\n2024-01-01,match-1,USD,10.00\n2024-01-01,amount1,USD,10.00\n2024-01-01,currency1,EUR,12.00\n2024-01-01,ambig1,USD,13.00\n2024-01-01,dup1,USD,14.00\n2024-01-01,dup1,USD,14.00\n2024-01-01,,USD,1.00\n");
    importBank($db,$path);
    try { importBank($db,$path); throw new RuntimeException('Duplicate import accepted'); } catch (mysqli_sql_exception $e) { checkReconcile($e->getCode()===1062,'Duplicate import error'); }
    reconcileBank($db); reconcileBank($db);
    $rows=$db->query('SELECT status,deposit_id FROM bank_entries ORDER BY id')->fetch_all(MYSQLI_ASSOC);
    checkReconcile(count($rows)===7 && $rows[0]['status']==='verified' && (int)$rows[0]['deposit_id']===1,'Exact match');
    for ($i=1;$i<7;$i++) { checkReconcile($rows[$i]['status']==='review' && $rows[$i]['deposit_id']===null,'Unsafe verification'); }
    checkReconcile((int)$db->query('SELECT COUNT(*) FROM reconciliation_audit')->fetch_row()[0]===7,'Repeat run audit');
    file_put_contents($path,"date,reference,currency,amount\n2024-01-01,BAD,USD,not-money\n");
    try { importBank($db,$path); throw new RuntimeException('Invalid CSV accepted'); } catch (InvalidArgumentException $e) {}
    checkReconcile((int)$db->query('SELECT COUNT(*) FROM bank_imports')->fetch_row()[0]===1,'Invalid import transaction');
    file_put_contents($path,"date,reference,currency,amount\n2024-01-01\0,BAD,USD,1.00\n");
    try { importBank($db,$path); throw new RuntimeException('NUL date accepted'); } catch (InvalidArgumentException $e) {}
    echo "Exact, duplicate import, missing reference, mismatch, ambiguous, duplicate entries and repeat execution passed.\n";
} finally { unlink($path); }
