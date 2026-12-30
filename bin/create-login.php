<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
$user = $argv[1] ?? '';
if (!preg_match('/\A[A-Za-z0-9_-]{1,50}\z/', $user)) { fwrite(STDERR, "Usage: php bin/create-login.php NAME\n"); exit(1); }
fwrite(STDERR, 'Password, at least 10 characters (shown while typing): ');
$password = rtrim((string) fgets(STDIN), "\r\n");
if (strlen($password) < 10 || strlen($password) > 72) { fwrite(STDERR, "Use 10 to 72 characters.\n"); exit(1); }
fwrite(STDERR, "\nAdd these lines to .env:\n");
echo 'DEMO_USER=', $user, PHP_EOL, 'DEMO_PASSWORD_HASH=', password_hash($password, PASSWORD_DEFAULT), PHP_EOL;
