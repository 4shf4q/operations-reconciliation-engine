<?php

declare(strict_types=1);
require dirname(__DIR__) . '/ui.php';

page('Sign in', '', 'Needed only for actions that change demo data. All screens can be read without it.', function (): void {
    if (currentUser() !== null) { redirectTo('index.php'); }
    if (demoLogin() === null) {
        notice('info', '<p><strong>Sign-in is not set up.</strong></p><p>Run <code>php bin/create-login.php NAME</code> in the project folder and add the two printed lines to <code>.env</code>.</p>');
        return;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        $user = $_POST['user'] ?? ''; $password = $_POST['password'] ?? '';
        if (is_string($user) && is_string($password) && signIn($user, $password)) { flash('success', 'You are signed in.'); redirectTo('index.php'); }
        http_response_code(401);
        notice('error', '<p>The name or password is wrong.</p>');
    }
    ?>
    <section class="panel panel-narrow">
        <form method="post" class="form">
            <?php csrfField('login') ?>
            <label>Name<input name="user" autocomplete="username" required></label>
            <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
            <div><button class="primary">Sign in</button></div>
        </form>
    </section>
    <?php
});
