<?php

declare(strict_types=1);
require dirname(__DIR__) . '/ui.php';

page('Sign out', '', 'End the local demo session.', function (): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirectTo('index.php'); }
    checkCsrf();
    signOut();
    redirectTo('index.php');
});
