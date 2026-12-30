<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/sync.php';
$db=database(config(),'portfolio_ops_demo');
if (($argv[1] ?? '') === '--stale') {
    echo "ready\n"; flush(); fgets(STDIN);
    echo finalizeSyncAttempt($db,(int)$argv[2],(int)$argv[3],1,'rejected',null) ? 'incorrect' : 'superseded';
    exit;
}
$suffix=bin2hex(random_bytes(8)); $ref='lease_race_'.$suffix; $key='lease_key_'.$suffix; $payload='synthetic';
$remote=database(config(),'portfolio_ops_remote_demo'); $hash=hash('sha256',$ref."\0".$payload);
$stmt=$remote->prepare('INSERT INTO received_records (external_ref,idempotency_key,payload,payload_hash,created_at) VALUES (?,?,?,?,UTC_TIMESTAMP())'); $stmt->bind_param('ssss',$ref,$key,$payload,$hash); $stmt->execute(); $remoteId=$remote->insert_id;
$stmt=$db->prepare("INSERT INTO sync_records (external_ref,idempotency_key,payload,status,attempts,next_attempt_at,created_at) VALUES (?,?,?,'pending',1,DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND),UTC_TIMESTAMP())"); $stmt->bind_param('sss',$ref,$key,$payload); $stmt->execute(); $id=$db->insert_id;
$stmt=$db->prepare("INSERT INTO sync_attempts (record_id,attempted_at,result) VALUES (?,UTC_TIMESTAMP(),'in_progress')"); $stmt->bind_param('i',$id); $stmt->execute(); $oldAttempt=$db->insert_id;
$process=proc_open([PHP_BINARY,__FILE__,'--stale',(string)$id,(string)$oldAttempt],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
if (trim((string)fgets($pipes[1]))!=='ready') { throw new RuntimeException('Worker did not start'); }
$stmt=$db->prepare('UPDATE sync_records SET attempts=2 WHERE id=?'); $stmt->bind_param('i',$id); $stmt->execute();
$stmt=$db->prepare("INSERT INTO sync_attempts (record_id,attempted_at,result) VALUES (?,UTC_TIMESTAMP(),'in_progress')"); $stmt->bind_param('i',$id); $stmt->execute(); $newAttempt=$db->insert_id;
if (!finalizeSyncAttempt($db,(int)$id,(int)$newAttempt,2,'success',(int)$remoteId)) { throw new RuntimeException('New attempt failed'); }
fwrite($pipes[0],"continue\n"); fclose($pipes[0]); $output=stream_get_contents($pipes[1]); $error=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($process);
if ($code!==0 || $error!=='' || trim($output)!=='superseded') { throw new RuntimeException('Old process was not superseded'); }
$stmt=$db->prepare('SELECT status,remote_id,attempts FROM sync_records WHERE id=?'); $stmt->bind_param('i',$id); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc();
if ($row['status']!=='synced' || (int)$row['remote_id']!==(int)$remoteId || (int)$row['attempts']!==2) { throw new RuntimeException('Stale worker changed the new result'); }
echo "Two-process stale worker finalization preserved the newer success. Synthetic fixture retained.\n";
