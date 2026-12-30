<?php

declare(strict_types=1);
require_once __DIR__ . '/config.php';
function normalizedReference(string $value): ?string {
    $value = strtoupper(trim($value));
    $value = str_replace([' ', '-'], '', $value);
    if ($value === '') { return null; }
    if (!preg_match('/\A[A-Z0-9]{1,100}\z/', $value)) { throw new InvalidArgumentException('Invalid reference'); }
    return $value;
}
function checkedAmount(string $amount): string {
    if (!preg_match('/\A(?:0|[1-9][0-9]{0,9})\.[0-9]{2}\z/', $amount) || $amount === '0.00') { throw new InvalidArgumentException('Invalid amount'); }
    return $amount;
}
function checkedCurrency(string $currency): string {
    if (!preg_match('/\A[A-Z]{3}\z/', $currency)) { throw new InvalidArgumentException('Invalid currency'); }
    return $currency;
}
/** Only one import or matching run at a time; the lock ends with the connection. */
function lockReconciliation(mysqli $db): void {
    $lock=$db->query("SELECT GET_LOCK('portfolio_ops_demo_reconcile',0)")->fetch_row();
    if ((int)$lock[0] !== 1) { throw new InvalidArgumentException('Another reconciliation process is running'); }
}
function importBank(mysqli $db, string $path): void {
    if (!is_file($path) || filesize($path) > 50 * 1024 * 1024) { throw new RuntimeException('CSV missing or exceeds 50 MB'); }
    $dataPath=$db->query('SELECT @@datadir')->fetch_row()[0]; $initialFree=disk_free_space($dataPath);
    if ($initialFree===false || $initialFree < 6 * 1024 ** 3) { throw new RuntimeException('Insufficient database drive space'); }
    $hash=hash_file('sha256',$path); $file=fopen($path,'rb');
    if ($hash === false || $file === false) { throw new RuntimeException('Cannot read CSV'); }
    $db->begin_transaction();
    try {
        $header=fgetcsv($file, 4096, ',', '"', '');
        if ($header !== ['date','reference','currency','amount']) { throw new InvalidArgumentException('Invalid CSV header'); }
        $stmt=$db->prepare('INSERT INTO bank_imports (content_hash,imported_at) VALUES (?,UTC_TIMESTAMP())'); $stmt->bind_param('s',$hash); $stmt->execute(); $importId=$db->insert_id;
        $stmt=$db->prepare('INSERT INTO bank_entries (import_id,row_number,reference,currency,amount,business_date) VALUES (?,?,?,?,?,?)'); $line=1;
        while (($row=fgetcsv($file,4096,',','"','')) !== false) {
            $line++; if (count($row)!==4) { throw new InvalidArgumentException("Invalid row $line"); }
            [$date,$reference,$currency,$amount]=$row; $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if (!$parsed || $parsed->format('Y-m-d')!==$date) { throw new InvalidArgumentException("Invalid date on row $line"); }
            $reference=normalizedReference($reference); $currency=checkedCurrency($currency); $amount=checkedAmount($amount);
            $stmt->bind_param('iissss',$importId,$line,$reference,$currency,$amount,$date); $stmt->execute();
            if ($line % 500 === 0) { $free=disk_free_space($dataPath); if ($free===false || $free < 5 * 1024 ** 3 || $initialFree - $free >= 900 * 1024 ** 2) { throw new RuntimeException('Disk safety limit reached'); } }
        }
        if ($line === 1) { throw new InvalidArgumentException('CSV has no rows'); }
        if (hash_file('sha256', $path) !== $hash) { throw new RuntimeException('CSV changed during import'); }
        $db->commit(); fclose($file); echo 'Imported '.($line-1)." bank rows.\n";
    } catch (Throwable $e) { $db->rollback(); fclose($file); throw $e; }
}
function reconcileBank(mysqli $db): void {
    $result=$db->query("SELECT id FROM bank_entries WHERE status='pending' ORDER BY id");
    while ($entry=$result->fetch_assoc()) {
        $id=(int)$entry['id']; $db->begin_transaction();
        try {
            $stmt=$db->prepare('SELECT reference,currency,amount,status FROM bank_entries WHERE id=? FOR UPDATE'); $stmt->bind_param('i',$id); $stmt->execute(); $bank=$stmt->get_result()->fetch_assoc();
            if (!$bank || $bank['status'] !== 'pending') { $db->rollback(); continue; }
            $depositId=null; $action='review';
            if ($bank['reference'] !== null) {
                $stmt=$db->prepare('SELECT COUNT(*) AS n FROM bank_entries WHERE reference=?'); $stmt->bind_param('s',$bank['reference']); $stmt->execute(); $bankCount=(int)$stmt->get_result()->fetch_assoc()['n'];
                $stmt=$db->prepare('SELECT id,currency,amount,status FROM deposits WHERE reference=? FOR UPDATE'); $stmt->bind_param('s',$bank['reference']); $stmt->execute(); $deposits=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                if ($bankCount===1 && count($deposits)===1 && $deposits[0]['status']==='pending' && $deposits[0]['currency']===$bank['currency'] && $deposits[0]['amount']===$bank['amount']) {
                    $depositId=(int)$deposits[0]['id']; $action='verified';
                    $stmt=$db->prepare("UPDATE deposits SET status='verified' WHERE id=? AND status='pending'"); $stmt->bind_param('i',$depositId); $stmt->execute();
                    if ($stmt->affected_rows!==1) { throw new RuntimeException('Deposit changed'); }
                }
            }
            $stmt=$db->prepare('UPDATE bank_entries SET status=?,deposit_id=? WHERE id=?'); $stmt->bind_param('sii',$action,$depositId,$id); $stmt->execute();
            $stmt=$db->prepare('INSERT INTO reconciliation_audit (bank_entry_id,deposit_id,action,created_at) VALUES (?,?,?,UTC_TIMESTAMP())'); $stmt->bind_param('iis',$id,$depositId,$action); $stmt->execute(); $db->commit();
        } catch (Throwable $e) { $db->rollback(); throw $e; }
    }
}
