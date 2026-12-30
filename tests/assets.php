<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/assets.php';
function checkAsset(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } }
try { assetDate("2024-01-01\0"); throw new RuntimeException('Invalid asset date accepted'); } catch (InvalidArgumentException $expected) {}
$db=database(config(),'portfolio_ops_demo');
$db->query('CREATE TEMPORARY TABLE assets (id INT PRIMARY KEY,name VARCHAR(100),holder VARCHAR(100),assignment_version INT DEFAULT 0) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE asset_transfers (id INT AUTO_INCREMENT PRIMARY KEY,asset_id INT,original_holder VARCHAR(100),temporary_holder VARCHAR(100),effective_date DATE,expiry_date DATE,assignment_version INT,status VARCHAR(20)) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE asset_audit (id INT AUTO_INCREMENT PRIMARY KEY,asset_id INT,transfer_id INT NULL,action VARCHAR(30),created_at DATETIME) ENGINE=InnoDB');
$db->query('CREATE TEMPORARY TABLE asset_audit_actors (asset_audit_id INT PRIMARY KEY,actor VARCHAR(100)) ENGINE=InnoDB');
$db->query("INSERT INTO assets (id,name,holder) VALUES (1,'A','Original'),(2,'B','Original'),(3,'C','Original')");
assetAction($db,'transfer',1,['Temporary','2024-01-01','2024-01-02'],'2024-01-01');
expireAssets($db,'2024-01-02'); checkAsset($db->query('SELECT holder FROM assets WHERE id=1')->fetch_row()[0]==='Temporary','Expiry day boundary');
assetAction($db,'extend',1,['2024-01-04'],'2024-01-02'); expireAssets($db,'2024-01-03');
checkAsset($db->query('SELECT holder FROM assets WHERE id=1')->fetch_row()[0]==='Temporary','Extension');
expireAssets($db,'2024-01-05'); expireAssets($db,'2024-01-05'); checkAsset($db->query('SELECT holder FROM assets WHERE id=1')->fetch_row()[0]==='Original','Expiry return');
assetAction($db,'transfer',2,['Temporary','2024-01-01','2024-01-02'],'2024-01-01'); assetAction($db,'return',2,[],'2024-01-01'); expireAssets($db,'2024-01-03');
checkAsset($db->query('SELECT holder FROM assets WHERE id=2')->fetch_row()[0]==='Original','Manual return');
assetAction($db,'transfer',3,['Temporary','2024-01-01','2024-01-02'],'2024-01-01'); assetAction($db,'assign',3,['New holder'],'2024-01-01'); expireAssets($db,'2024-01-03');
checkAsset($db->query('SELECT holder FROM assets WHERE id=3')->fetch_row()[0]==='New holder','Permanent reassignment');
$db->query("INSERT INTO assets (id,name,holder) VALUES (4,'D','Original')");
assetAction($db,'transfer',4,['  Temporary  ','2024-01-01','2024-01-02'],'2024-01-01');
checkAsset($db->query('SELECT holder FROM assets WHERE id=4')->fetch_row()[0]==='Temporary','Trimmed transfer holder');
try { assetAction($db,'extend',4,['2024-01-05'],'2024-01-10'); throw new RuntimeException('Past extension accepted'); } catch (InvalidArgumentException $expected) {}
assetAction($db,'assign',4,[' New holder '],'2024-01-10');
checkAsset($db->query('SELECT holder FROM assets WHERE id=4')->fetch_row()[0]==='New holder','Trimmed assigned holder');
assetAction($db,'assign',4,['Audited holder'],'2024-01-10','tester');
checkAsset((int)$db->query("SELECT COUNT(*) FROM asset_audit_actors WHERE actor='tester'")->fetch_row()[0]===1,'Asset actor audit');
echo "Expiry, extension, return, reassignment, validation and actor audit passed.\n";
