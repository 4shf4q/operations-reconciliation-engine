<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
if (($argv[1] ?? '') === '--worker') {
    $_SERVER['REMOTE_ADDR']=$argv[2]; $_GET['q']=$argv[3];
    ob_start();
    register_shutdown_function(function (): void { $body=ob_get_contents(); ob_end_clean(); echo json_encode(['status'=>http_response_code() ?: 200,'body'=>$body]); });
    require dirname(__DIR__) . '/public/lookup.php';
    exit;
}
function lookupWorker(string $address,string $query): array {
    $process=proc_open([PHP_BINARY,__FILE__,'--worker',$address,$query],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $output=stream_get_contents($pipes[1]); $error=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process)!==0 || $error!=='') { throw new RuntimeException('Lookup test process failed'); }
    return json_decode($output,true,512,JSON_THROW_ON_ERROR);
}
$remote=lookupWorker('203.0.113.9','Customer 00001');
if ($remote['status']!==403 || $remote['body']!=='[]') { throw new RuntimeException('Non-loopback lookup allowed'); }
$local=lookupWorker('127.0.0.1','Customer 00001');
if ($local['status']!==200 || !str_contains($local['body'],'Customer 00001')) { throw new RuntimeException('Local lookup failed'); }
echo "Non-loopback lookup rejected; local lookup passed.\n";
