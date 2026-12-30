<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/reconcile.php';
function checkReview(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$db=database(config(),'portfolio_ops_demo');
$db->query('CREATE TEMPORARY TABLE deposits (id INT AUTO_INCREMENT PRIMARY KEY, reference VARCHAR(100), currency CHAR(3), amount DECIMAL(12,2), status VARCHAR(20)) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE bank_entries (id INT PRIMARY KEY, reference VARCHAR(100), currency CHAR(3), amount DECIMAL(12,2), status VARCHAR(20), deposit_id INT UNIQUE NULL) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE reconciliation_audit (id INT AUTO_INCREMENT PRIMARY KEY, bank_entry_id INT, deposit_id INT NULL, action VARCHAR(30), created_at DATETIME) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE bank_review_decisions (id INT AUTO_INCREMENT PRIMARY KEY, bank_entry_id INT, deposit_id INT NULL, action VARCHAR(20), actor VARCHAR(100), reason VARCHAR(500), created_at DATETIME) ENGINE=InnoDB');
$db->query("INSERT INTO bank_entries VALUES (1,'EXACT','USD',10.00,'review',NULL),(2,'LATE','USD',15.00,'review',NULL),(3,'AMBIG','USD',20.00,'review',NULL),(4,'DISMISS','USD',5.00,'review',NULL),(5,'MISMATCH','USD',10.00,'review',NULL)");
$db->query("INSERT INTO deposits VALUES (1,'EXACT','USD',10.00,'pending'),(2,'AMBIG','USD',20.00,'pending'),(3,'AMBIG','USD',20.00,'pending'),(4,'MISMATCH','EUR',10.00,'pending')");
foreach ([[3,2],[5,4]] as [$entry,$deposit]) { try { decideBankReview($db,$entry,$deposit,'verify','tester','test'); throw new RuntimeException('Unsafe match accepted'); } catch (InvalidArgumentException $expected) {} }
decideBankReview($db,1,1,'verify','tester','exact review');
try { decideBankReview($db,1,1,'verify','tester','duplicate'); throw new RuntimeException('Duplicate accepted'); } catch (InvalidArgumentException $expected) {}
decideBankReview($db,4,null,'dismiss','tester','duplicate statement');
$db->query("INSERT INTO deposits VALUES (5,'LATE','USD',15.00,'pending')");
checkReview(recheckBankReviews($db,'tester')===1,'Late match failed');
checkReview(recheckBankReviews($db,'tester')===0,'Repeat changed records');
$rows=$db->query('SELECT id,status,deposit_id FROM bank_entries ORDER BY id')->fetch_all(MYSQLI_ASSOC);
checkReview($rows[0]['status']==='verified' && (int)$rows[0]['deposit_id']===1,'Manual match');
checkReview($rows[1]['status']==='verified' && (int)$rows[1]['deposit_id']===5,'Late match');
checkReview($rows[2]['status']==='review' && $rows[3]['status']==='dismissed' && $rows[4]['status']==='review','Unsafe review state');
checkReview((int)$db->query('SELECT COUNT(*) FROM bank_review_decisions')->fetch_row()[0]===3,'Decision audit count');
checkReview((int)$db->query("SELECT COUNT(*) FROM deposits WHERE status='verified'")->fetch_row()[0]===2,'Rollback on invalid matches');
echo "Review decisions, duplicate submission, mismatch, ambiguity, dismissal, late recheck and rollback passed.\n";
