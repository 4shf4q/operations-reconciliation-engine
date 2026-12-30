<?php

declare(strict_types=1);

/** Shared page frame. Expects $title, $intro, $active, $content and $flash from page(). */
$user = currentUser();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> - Operations &amp; Reconciliation Engine</title>
<link rel="icon" href="static/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="static/app.css">
<script src="static/app.js" defer></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header class="sidebar">
    <div class="brand">
        <img src="static/icon.svg" alt="" width="36" height="36">
        <p>Operations<span>Reconciliation Engine</span></p>
        <button class="menu-button" type="button" aria-expanded="false" aria-controls="menu"><?= icon('menu') ?><span class="sr-only">Menu</span></button>
    </div>
    <nav id="menu" aria-label="Main">
        <ul>
<?php foreach (NAVIGATION as $key => [$url, $label, $icon]): ?>
            <li><a href="<?= $url ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= icon($icon) ?><?= h($label) ?></a></li>
<?php endforeach ?>
        </ul>
        <div class="account">
<?php if ($user !== null): ?>
            <p>Signed in as <strong><?= h($user) ?></strong></p>
            <form method="post" action="logout.php"><?php csrfField('logout') ?><button>Sign out</button></form>
<?php else: ?>
            <p>Read-only view</p>
            <a class="button" href="login.php">Sign in</a>
<?php endif ?>
        </div>
    </nav>
</header>
<div class="workspace">
    <p class="demo-bar"><?= icon('info') ?>Local demo with synthetic data. All times are UTC.</p>
    <main id="main" tabindex="-1">
        <div class="page-head"><h1><?= h($title) ?></h1><p><?= h($intro) ?></p></div>
<?php if ($flash !== null) { notice($flash[0], '<p>' . h($flash[1]) . '</p>'); } ?>
        <?= $content ?>
    </main>
</div>
</body>
</html>
