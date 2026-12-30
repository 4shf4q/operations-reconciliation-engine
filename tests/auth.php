<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/auth.php';
$db=database(config(),'portfolio_ops_demo');
$db->query('CREATE TEMPORARY TABLE login_throttle (id INT PRIMARY KEY, failures INT, window_start DATETIME, locked_until DATETIME NULL) ENGINE=InnoDB');
$db->query('INSERT INTO login_throttle VALUES (1,0,UTC_TIMESTAMP(),NULL)');
$login=['user'=>'tester','hash'=>password_hash('local-test-password',PASSWORD_DEFAULT)];
for ($i=0;$i<5;$i++) { if (authenticateDemo($db,$login,'tester','wrong')) { throw new RuntimeException('Bad password accepted'); } }
try { authenticateDemo($db,$login,'tester','local-test-password'); throw new RuntimeException('Lockout not enforced'); } catch (PageError $e) { if ($e->getCode()!==429) { throw $e; } }
$db->query('UPDATE login_throttle SET locked_until=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND),window_start=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 2 MINUTE) WHERE id=1');
if (!authenticateDemo($db,$login,'tester','local-test-password')) { throw new RuntimeException('Sign-in recovery failed'); }
if ((int)$db->query('SELECT failures FROM login_throttle')->fetch_row()[0]!==0) { throw new RuntimeException('Counter not reset'); }
echo "Persistent sign-in throttle, lockout and recovery passed.\n";
