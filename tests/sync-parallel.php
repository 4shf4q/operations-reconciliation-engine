<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/config.php';
function localPort(): int { $s=stream_socket_server('tcp://127.0.0.1:0'); $port=(int)substr(strrchr(stream_socket_get_name($s,false),':'),1); fclose($s); return $port; }
$config=config(); $secret=$config['API_SECRET']; $suffix=bin2hex(random_bytes(8));
$body=json_encode(['external_ref'=>'parallel_'.$suffix,'idempotency_key'=>'parallelkey_'.$suffix,'payload'=>'synthetic'],JSON_THROW_ON_ERROR);
$servers=[]; $logs=[]; $handles=[]; $multi=curl_multi_init();
try {
    for ($i=0;$i<2;$i++) {
        $port=localPort(); $log=tempnam(sys_get_temp_dir(),'ops_remote_'); $logs[]=$log;
        $server=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,'-t',dirname(__DIR__).'/public'],[1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes); $servers[]=$server;
        $ready=false; for ($j=0;$j<50;$j++) { $probe=@fsockopen('127.0.0.1',$port); if ($probe) { fclose($probe); $ready=true; break; } usleep(100000); }
        if (!$ready) { throw new RuntimeException('Local server failed to start'); }
        $curl=curl_init('http://127.0.0.1:'.$port.'/remote.php');
        curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-API-Secret: '.$secret],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_PROXY=>'']);
        $handles[]=$curl; curl_multi_add_handle($multi,$curl);
    }
    do { $status=curl_multi_exec($multi,$active); if ($active) { curl_multi_select($multi,0.5); } } while ($active && $status===CURLM_OK);
    $ids=[];
    foreach ($handles as $curl) { $response=json_decode((string)curl_multi_getcontent($curl),true); if (curl_getinfo($curl,CURLINFO_HTTP_CODE)!==200 || !isset($response['id'])) { throw new RuntimeException('Parallel API request failed'); } $ids[]=$response['id']; }
    if ($ids[0]!==$ids[1]) { throw new RuntimeException('Duplicate requests returned different IDs'); }
    $remote=database($config,'portfolio_ops_remote_demo'); $stmt=$remote->prepare('SELECT COUNT(*) AS n FROM received_records WHERE idempotency_key=?'); $key='parallelkey_'.$suffix; $stmt->bind_param('s',$key); $stmt->execute();
    if ((int)$stmt->get_result()->fetch_assoc()['n']!==1) { throw new RuntimeException('Duplicate remote rows'); }
    echo "Two simultaneous API requests on separate servers returned one stable ID and one stored row. Synthetic fixture retained.\n";
} finally {
    foreach ($handles as $curl) { curl_multi_remove_handle($multi,$curl); }
    foreach ($servers as $server) { proc_terminate($server); proc_close($server); }
    foreach ($logs as $log) { @unlink($log); }
}
