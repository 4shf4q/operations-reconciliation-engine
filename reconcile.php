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
function importBank(mysqli $db, string $path, ?string $actor = null): void {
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
        $stmt=$db->prepare('INSERT INTO bank_entries (import_id,`row_number`,reference,currency,amount,business_date) VALUES (?,?,?,?,?,?)'); $line=1;
        while (($row=fgetcsv($file,4096,',','"','')) !== false) {
            $line++; if (count($row)!==4) { throw new InvalidArgumentException("Invalid row $line"); }
            [$date,$reference,$currency,$amount]=$row;
            if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/',$date)) { throw new InvalidArgumentException("Invalid date on row $line"); }
            $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if (!$parsed || $parsed->format('Y-m-d')!==$date) { throw new InvalidArgumentException("Invalid date on row $line"); }
            $reference=normalizedReference($reference); $currency=checkedCurrency($currency); $amount=checkedAmount($amount);
            $stmt->bind_param('iissss',$importId,$line,$reference,$currency,$amount,$date); $stmt->execute();
            if ($line % 500 === 0) { $free=disk_free_space($dataPath); if ($free===false || $free < 5 * 1024 ** 3 || $initialFree - $free >= 900 * 1024 ** 2) { throw new RuntimeException('Disk safety limit reached'); } }
        }
        if ($line === 1) { throw new InvalidArgumentException('CSV has no rows'); }
        if ($actor !== null) {
            $actor=trim($actor);
            if ($actor==='' || mb_strlen($actor)>100 || !mb_check_encoding($actor,'UTF-8')) { throw new InvalidArgumentException('Invalid actor.'); }
            $stmt=$db->prepare('INSERT INTO bank_import_actors (import_id,actor) VALUES (?,?)'); $stmt->bind_param('is',$importId,$actor); $stmt->execute();
        }
        if (hash_file('sha256', $path) !== $hash) { throw new RuntimeException('CSV changed during import'); }
        $db->commit(); fclose($file); echo 'Imported '.($line-1)." bank rows.\n";
    } catch (Throwable $e) { $db->rollback(); fclose($file); throw $e; }
}
function reconcileBank(mysqli $db, ?int $limit = null, ?int $importId = null): int {
    if ($limit !== null && ($limit < 1 || $limit > 3000)) { throw new InvalidArgumentException('Invalid matching limit'); }
    if ($importId !== null && $importId < 1) { throw new InvalidArgumentException('Invalid import'); }
    $sql="SELECT id FROM bank_entries WHERE status='pending'";
    if ($importId !== null) { $sql .= ' AND import_id=?'; }
    $sql .= ' ORDER BY id';
    if ($limit !== null) { $sql .= ' LIMIT ' . $limit; }
    $stmt=$db->prepare($sql);
    if ($importId !== null) { $stmt->bind_param('i',$importId); }
    $stmt->execute(); $result=$stmt->get_result(); $processed=0;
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
            $stmt=$db->prepare('INSERT INTO reconciliation_audit (bank_entry_id,deposit_id,action,created_at) VALUES (?,?,?,UTC_TIMESTAMP())'); $stmt->bind_param('iis',$id,$depositId,$action); $stmt->execute(); $db->commit(); $processed++;
        } catch (Throwable $e) { $db->rollback(); throw $e; }
    }
    return $processed;
}

/** Resolve only a review row; callers cannot override ambiguous or unequal records. */
function decideBankReview(mysqli $db, int $entryId, ?int $depositId, string $action, string $actor, string $reason): void
{
    $actor = trim($actor); $reason = trim($reason);
    if ($entryId < 1 || !in_array($action, ['verify', 'dismiss'], true) || $actor === '' || mb_strlen($actor) > 100 || $reason === '' || mb_strlen($reason) > 500 || !mb_check_encoding($actor . $reason, 'UTF-8')) {
        throw new InvalidArgumentException('A valid decision, actor and reason are required.');
    }
    if (($action === 'verify' && ($depositId === null || $depositId < 1)) || ($action === 'dismiss' && $depositId !== null)) {
        throw new InvalidArgumentException('Select a deposit only when verifying.');
    }
    lockReconciliation($db);
    try {
        $db->begin_transaction();
        try {
            $stmt = $db->prepare('SELECT reference,currency,amount,status FROM bank_entries WHERE id=? FOR UPDATE');
            $stmt->bind_param('i', $entryId); $stmt->execute(); $entry = $stmt->get_result()->fetch_assoc();
            if (!$entry || $entry['status'] !== 'review') { throw new InvalidArgumentException('The bank entry is no longer awaiting review.'); }
            if ($action === 'verify') {
                if ($entry['reference'] === null) { throw new InvalidArgumentException('A reference is required for matching.'); }
                $stmt = $db->prepare('SELECT COUNT(*) AS n FROM bank_entries WHERE reference=?');
                $stmt->bind_param('s', $entry['reference']); $stmt->execute(); $bankCount = (int) $stmt->get_result()->fetch_assoc()['n'];
                $stmt = $db->prepare('SELECT id,currency,amount,status FROM deposits WHERE reference=? FOR UPDATE');
                $stmt->bind_param('s', $entry['reference']); $stmt->execute(); $deposits = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                if ($bankCount !== 1 || count($deposits) !== 1 || (int) $deposits[0]['id'] !== $depositId || $deposits[0]['status'] !== 'pending' || $deposits[0]['currency'] !== $entry['currency'] || $deposits[0]['amount'] !== $entry['amount']) {
                    throw new InvalidArgumentException('The selected deposit is ambiguous, unavailable or does not match exactly.');
                }
                $stmt = $db->prepare("UPDATE deposits SET status='verified' WHERE id=? AND status='pending'");
                $stmt->bind_param('i', $depositId); $stmt->execute();
                if ($stmt->affected_rows !== 1) { throw new RuntimeException('Deposit changed during review.'); }
                $status = 'verified'; $auditAction = 'manual_verified';
            } else { $status = 'dismissed'; $auditAction = 'dismissed'; }
            $stmt = $db->prepare('UPDATE bank_entries SET status=?,deposit_id=? WHERE id=? AND status=?');
            $previous = 'review'; $stmt->bind_param('siis', $status, $depositId, $entryId, $previous); $stmt->execute();
            if ($stmt->affected_rows !== 1) { throw new RuntimeException('Bank entry changed during review.'); }
            $stmt = $db->prepare('INSERT INTO reconciliation_audit (bank_entry_id,deposit_id,action,created_at) VALUES (?,?,?,UTC_TIMESTAMP())');
            $stmt->bind_param('iis', $entryId, $depositId, $auditAction); $stmt->execute();
            $stmt = $db->prepare('INSERT INTO bank_review_decisions (bank_entry_id,deposit_id,action,actor,reason,created_at) VALUES (?,?,?,?,?,UTC_TIMESTAMP())');
            $stmt->bind_param('iisss', $entryId, $depositId, $action, $actor, $reason); $stmt->execute();
            $db->commit();
        } catch (Throwable $e) { $db->rollback(); throw $e; }
    } finally { $db->query("SELECT RELEASE_LOCK('portfolio_ops_demo_reconcile')"); }
}

/** Recheck up to 100 reviewed rows with one unambiguous exact candidate. */
function recheckBankReviews(mysqli $db, string $actor): int
{
    $rows = $db->query("SELECT b.id, d.id AS deposit_id FROM bank_entries b JOIN deposits d ON d.reference=b.reference AND d.currency=b.currency AND d.amount=b.amount AND d.status='pending' WHERE b.status='review' ORDER BY b.id LIMIT 100")->fetch_all(MYSQLI_ASSOC);
    $verified = 0;
    foreach ($rows as $row) {
        try {
            decideBankReview($db, (int) $row['id'], (int) $row['deposit_id'], 'verify', $actor, 'Rechecked after deposit became available');
            $verified++;
        } catch (InvalidArgumentException $e) { continue; }
    }
    return $verified;
}
