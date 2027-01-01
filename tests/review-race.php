<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/reconcile.php';
$db=database(config(),'portfolio_ops_demo');
if (($argv[1] ?? '') === '--worker') {
    try { decideBankReview($db,(int)$argv[2],(int)$argv[3],'verify','race-test','synthetic race'); echo 'verified'; }
    catch (InvalidArgumentException $e) { echo 'rejected'; }
    exit;
}
$reference='RACE'.strtoupper(bin2hex(random_bytes(8))); $hash=hash('sha256',$reference);
$stmt=$db->prepare('INSERT INTO bank_imports (content_hash,imported_at) VALUES (?,UTC_TIMESTAMP())'); $stmt->bind_param('s',$hash); $stmt->execute(); $import=$db->insert_id;
$stmt=$db->prepare("INSERT INTO bank_entries (import_id,`row_number`,reference,currency,amount,business_date,status) VALUES (?,1,?,'USD',11.00,'2024-01-01','review')"); $stmt->bind_param('is',$import,$reference); $stmt->execute(); $entry=$db->insert_id;
$stmt=$db->prepare("INSERT INTO deposits (reference,currency,amount,status,created_at) VALUES (?,'USD',11.00,'pending',UTC_TIMESTAMP())"); $stmt->bind_param('s',$reference); $stmt->execute(); $deposit=$db->insert_id;
$command=[PHP_BINARY,__FILE__,'--worker',(string)$entry,(string)$deposit]; $spec=[1=>['pipe','w'],2=>['pipe','w']];
$first=proc_open($command,$spec,$pipes1); $second=proc_open($command,$spec,$pipes2);
$out1=stream_get_contents($pipes1[1]); $err1=stream_get_contents($pipes1[2]); fclose($pipes1[1]); fclose($pipes1[2]); $code1=proc_close($first);
$out2=stream_get_contents($pipes2[1]); $err2=stream_get_contents($pipes2[2]); fclose($pipes2[1]); fclose($pipes2[2]); $code2=proc_close($second);
if ($code1!==0 || $code2!==0 || $err1!=='' || $err2!=='' || substr_count($out1.$out2,'verified')!==1 || substr_count($out1.$out2,'rejected')!==1) { throw new RuntimeException('Concurrent decisions did not produce one winner'); }
$stmt=$db->prepare('SELECT COUNT(*) AS n FROM bank_review_decisions WHERE bank_entry_id=?'); $stmt->bind_param('i',$entry); $stmt->execute();
if ((int)$stmt->get_result()->fetch_assoc()['n']!==1) { throw new RuntimeException('Concurrent audit count mismatch'); }
echo "Concurrent review: one verification, one rejection, one audit. Synthetic fixture retained.\n";
