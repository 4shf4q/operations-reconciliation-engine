<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/config.php';
$db=database(config(),'portfolio_ops_demo'); $dir=dirname(__DIR__).'/tmp';
if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) { throw new RuntimeException('Lock directory unavailable'); }
$lock=fopen($dir.'/sync-job.lock','c');
if ($lock===false || !flock($lock,LOCK_EX | LOCK_NB)) { throw new RuntimeException('Cannot acquire test lock'); }
try {
    $before=(int)$db->query("SELECT COUNT(*) FROM job_runs WHERE job='sync'")->fetch_row()[0];
    $proc=proc_open([PHP_BINARY,dirname(__DIR__).'/bin/sync.php','run'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $status=proc_close($proc);
    $after=(int)$db->query("SELECT COUNT(*) FROM job_runs WHERE job='sync'")->fetch_row()[0];
    if ($status===0 || !str_contains($err,'already running') || $before!==$after) { throw new RuntimeException('Sync job lock did not reject second process'); }
    echo "Sync job lock rejected a concurrent process without adding a run.\n";
} finally { flock($lock,LOCK_UN); fclose($lock); }
