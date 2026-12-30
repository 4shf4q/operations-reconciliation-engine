<?php

declare(strict_types=1);
require_once __DIR__ . '/config.php';

const SESSION_IDLE_SECONDS = 1800;

/** Error with an HTTP status and a message that is safe to show. */
class PageError extends RuntimeException {}

/** Sign-in details come from the environment or .env; null means sign-in is not set up. */
function demoLogin(): ?array
{
    $config = config();
    $user = getenv('DEMO_USER') ?: ($config['DEMO_USER'] ?? '');
    $hash = getenv('DEMO_PASSWORD_HASH') ?: ($config['DEMO_PASSWORD_HASH'] ?? '');
    return $user !== '' && $hash !== '' ? ['user' => $user, 'hash' => $hash] : null;
}

function startDemoSession(): void
{
    session_name('ops_demo');
    session_start(['use_strict_mode' => 1, 'use_only_cookies' => 1, 'cookie_httponly' => 1, 'cookie_samesite' => 'Strict']);
    if (isset($_SESSION['user']) && time() - ($_SESSION['last_seen'] ?? 0) > SESSION_IDLE_SECONDS) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = time();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function currentUser(): ?string
{
    return $_SESSION['user'] ?? null;
}

function signIn(string $user, string $password): bool
{
    $login = demoLogin();
    if ($login === null) { throw new PageError('Sign-in is not set up.', 503); }
    $passwordOk = password_verify($password, $login['hash']);
    if (!hash_equals($login['user'], $user) || !$passwordOk) {
        usleep(500000);
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['user'] = $user;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return true;
}

function signOut(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

function checkCsrf(): void
{
    if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { throw new PageError('The submitted form is too large.', 413); }
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) { throw new PageError('The form has expired. Reload the page and try again.', 403); }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = [$type, $message];
}

function redirectTo(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

/**
 * Runs one allowlisted browser action, then redirects so a reload cannot repeat it.
 *
 * @param array<string, callable(): string> $actions action name => function returning the success message
 */
function handlePost(array $actions, string $returnTo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
    checkCsrf();
    if (currentUser() === null) { throw new PageError('Sign in to use this action.', 403); }
    $action = $_POST['action'] ?? '';
    if (!is_string($action) || !isset($actions[$action])) { throw new PageError('Unknown action.', 400); }
    try {
        flash('success', $actions[$action]());
    } catch (InvalidArgumentException $e) {
        flash('error', $e->getMessage());
    }
    redirectTo($returnTo);
}

function postText(string $key): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) { throw new InvalidArgumentException('Invalid ' . $key . '.'); }
    return trim($value);
}

function requireConfirmation(): void
{
    if (($_POST['confirm'] ?? '') !== 'yes') { throw new InvalidArgumentException('Tick the confirmation box first.'); }
}
