<?php

declare(strict_types=1);
require dirname(__DIR__) . '/jobs.php';
if (PHP_SAPI !== 'cli') { exit(1); }
try {
    $db=database(config(),'portfolio_ops_demo');
    $action=$argv[1] ?? '';
    if ($action !== 'run') { lockReconciliation($db); }
    if ($action==='import' && isset($argv[2])) { importBank($db,$argv[2],'CLI'); }
    elseif ($action==='deposit' && count($argv) === 5) {
        $reference=normalizedReference($argv[2]); $currency=checkedCurrency($argv[3]); $amount=checkedAmount($argv[4]);
        $stmt=$db->prepare('INSERT INTO deposits (reference,currency,amount,created_at) VALUES (?,?,?,UTC_TIMESTAMP())');
        $stmt->bind_param('sss',$reference,$currency,$amount); $stmt->execute(); echo "Deposit added.\n";
    }
    elseif ($action==='run') { $result=runDemoJob($db,'bank_matching','CLI'); echo 'Reconciliation processed ' . $result['processed'] . " rows (up to 3,000).\n"; }
    else { throw new InvalidArgumentException('Usage: php bin/reconcile.php import FILE | deposit REF CURRENCY AMOUNT | run'); }
    if ($action !== 'run') { $db->query("SELECT RELEASE_LOCK('portfolio_ops_demo_reconcile')"); }
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL); exit(1); }
