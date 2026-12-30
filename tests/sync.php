<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/config.php';
function checkSync(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function remote(array $payload, string $secret): array {
    $c=curl_init('http://127.0.0.1:18880/remote.php');
    curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload),CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-API-Secret: '.$secret],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>5,CURLOPT_PROXY=>'']);
    $body=curl_exec($c); return [curl_getinfo($c,CURLINFO_HTTP_CODE),json_decode((string)$body,true)];
}
$config=config(); $db=database($config,'portfolio_ops_demo'); $suffix=bin2hex(random_bytes(8));
$data=['external_ref'=>'test_'.$suffix,'idempotency_key'=>'key_'.$suffix,'payload'=>'synthetic'];
[$status,$first]=remote($data,'wrong'); checkSync($status===401,'Unauthorized');
[$status,$first]=remote($data,$config['API_SECRET']); checkSync($status===200 && isset($first['id']),'First delivery');
[$status,$second]=remote($data,$config['API_SECRET']); checkSync($status===200 && $first===$second,'Duplicate delivery');
$data['payload']='different'; [$status]=remote($data,$config['API_SECRET']); checkSync($status===409,'Conflicting key');
$caseKey='CaseKey_'.$suffix;
[$status,$upper]=remote(['external_ref'=>'upper_'.$suffix,'idempotency_key'=>$caseKey,'payload'=>'synthetic'],$config['API_SECRET']);
checkSync($status===200,'Uppercase key insert');
[$status,$lower]=remote(['external_ref'=>'lower_'.$suffix,'idempotency_key'=>strtolower($caseKey),'payload'=>'synthetic'],$config['API_SECRET']);
checkSync($status===200 && $upper['id']!==$lower['id'],'Case-sensitive idempotency keys');
echo "Authentication, duplicate, conflict and case-sensitive keys passed.\n";
