<?php

declare(strict_types=1);
require dirname(__DIR__) . '/jobs.php';
if (PHP_SAPI !== 'cli') { exit(1); }
try {
    $db=database(config(),'portfolio_ops_demo'); $action=$argv[1] ?? ''; $today=gmdate('Y-m-d');
    if ($action==='create' && count($argv)===4) {
        $name=trim($argv[2]); $holder=trim($argv[3]); if ($name==='' || $holder==='' || mb_strlen($name)>100 || mb_strlen($holder)>100) { throw new InvalidArgumentException('Invalid asset'); }
        $stmt=$db->prepare('INSERT INTO assets (name,holder) VALUES (?,?)'); $stmt->bind_param('ss',$name,$holder); $stmt->execute(); echo 'Created asset '.$db->insert_id.PHP_EOL;
    } elseif ($action==='expire') { $result=runDemoJob($db,'asset_expiry','CLI'); echo 'Expiry processed ' . $result['processed'] . " assets (up to 100).\n"; }
    elseif (in_array($action,['transfer','assign','extend','return'],true) && isset($argv[2]) && ctype_digit($argv[2])) { assetAction($db,$action,(int)$argv[2],array_slice($argv,3),$today); echo "Asset updated.\n"; }
    else { throw new InvalidArgumentException('Usage: assets.php create NAME HOLDER | transfer ID HOLDER TODAY EXPIRY | extend ID EXPIRY | return ID | assign ID HOLDER | expire'); }
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL); exit(1); }
