<?php

declare(strict_types=1);
require_once __DIR__ . '/auth.php';

const NAVIGATION = [
    'overview' => ['index.php', 'Overview', 'grid'],
    'collections' => ['collections.php', 'Collections', 'coins'],
    'customers' => ['customers.php', 'Customers', 'users'],
    'sync' => ['sync.php', 'API synchronization', 'sync'],
    'reconciliation' => ['reconciliation.php', 'Bank reconciliation', 'bank'],
    'assets' => ['assets.php', 'Assets', 'box'],
    'inventory' => ['inventory.php', 'Inventory', 'layers'],
    'jobs' => ['jobs.php', 'Scheduled jobs', 'clock'],
    'health' => ['health.php', 'System health', 'pulse'],
    'evidence' => ['evidence.php', 'Technical evidence', 'file'],
];

const ICONS = [
    'grid' => 'M4 4h6v7H4zM14 4h6v4h-6zM14 12h6v8h-6zM4 15h6v5H4z',
    'coins' => 'M4 7c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3zM4 7v5c0 1.7 3.6 3 8 3s8-1.3 8-3V7M4 12v5c0 1.7 3.6 3 8 3s8-1.3 8-3v-5',
    'users' => 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 4.5a3.5 3.5 0 0 1 0 6M18 14.5c1.8.9 3 2.9 3 5.5',
    'sync' => 'M4 12a8 8 0 0 1 14-5.3L20 9M20 4v5h-5M20 12a8 8 0 0 1-14 5.3L4 15M4 20v-5h5',
    'bank' => 'M3 9l9-5 9 5H3zM5 9v8M10 9v8M14 9v8M19 9v8M3 20h18',
    'box' => 'M4 8l8-4 8 4v8l-8 4-8-4V8zM4 8l8 4 8-4M12 12v8',
    'layers' => 'M12 4l9 5-9 5-9-5 9-5zM3 14l9 5 9-5',
    'clock' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2',
    'pulse' => 'M3 12h4l3-7 4 14 3-7h4',
    'file' => 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6',
    'check' => 'M5 12.5l4.5 4.5L19 7.5',
    'alert' => 'M12 4l9 16H3zM12 10v4M12 17v.5',
    'info' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 11v5M12 7.5v.5',
    'cross' => 'M6 6l12 12M18 6L6 18',
    'menu' => 'M4 7h16M4 12h16M4 17h16',
    'back' => 'M19 12H5M11 6l-6 6 6 6',
    'download' => 'M12 4v11M7 11l5 5 5-5M4 20h16',
    'search' => 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM16 16l5 5',
];

/** Status text => [badge color, icon]. The text is always shown next to the color. */
const STATUS_STYLES = [
    'posted' => ['good', 'check'], 'synced' => ['good', 'check'], 'success' => ['good', 'check'], 'verified' => ['good', 'check'], 'ok' => ['good', 'check'], 'returned' => ['good', 'check'],
    'pending' => ['info', 'clock'], 'in progress' => ['info', 'clock'], 'temporary' => ['info', 'clock'], 'active' => ['info', 'clock'], 'running' => ['info', 'clock'],
    'review' => ['warn', 'alert'], 'retry' => ['warn', 'alert'], 'overdue' => ['warn', 'alert'], 'not set up' => ['warn', 'alert'],
    'failed' => ['bad', 'cross'], 'rejected' => ['bad', 'cross'], 'unavailable' => ['bad', 'cross'],
    'dismissed' => ['plain', 'cross'],
];

function h(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function icon(string $name): string
{
    return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="' . ICONS[$name] . '"/></svg>';
}

function badge(string $status): string
{
    [$color, $icon] = STATUS_STYLES[$status] ?? ['plain', 'info'];
    return '<span class="badge badge-' . $color . '">' . icon($icon) . h($status === 'ok' ? 'OK' : ucfirst($status)) . '</span>';
}

/** Groups thousands without converting the decimal string to a float. */
function money(string $amount): string
{
    [$whole, $cents] = explode('.', $amount . '.00');
    return number_format((int) $whole) . '.' . $cents;
}

function countText(int|string $number): string
{
    return number_format((int) $number);
}

function utcTime(?string $time): string
{
    return $time === null ? '<span class="muted">-</span>' : '<time>' . h(substr($time, 0, 16)) . '</time>';
}

function textLink(string $url, string $text): string
{
    return '<a href="' . h($url) . '">' . h($text) . '</a>';
}

function backLink(string $url, string $text): void
{
    echo '<p><a class="back" href="', h($url), '">', icon('back'), h($text), '</a></p>';
}

function queryText(string $key, int $maximum = 100): string
{
    $value = $_GET[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $maximum) { throw new InvalidArgumentException('Invalid ' . $key . '.'); }
    return trim($value);
}

function queryChoice(string $key, array $allowed): string
{
    $value = queryText($key);
    if ($value !== '' && !in_array($value, $allowed, true)) { throw new InvalidArgumentException('Invalid ' . $key . '.'); }
    return $value;
}

function queryNumber(string $key, int $default, int $maximum = 100000): int
{
    $value = $_GET[$key] ?? (string) $default;
    if (!is_string($value) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $value) || (int) $value > $maximum) { throw new InvalidArgumentException('Invalid ' . $key . '.'); }
    return (int) $value;
}

/**
 * Prints a table. Cells must already be escaped HTML.
 *
 * @param array<string, string> $columns heading => CSS class
 * @param iterable<list<string>> $rows
 */
function table(string $caption, array $columns, iterable $rows, string $empty = 'Nothing to show.'): void
{
    $headings = array_keys($columns); $classes = array_values($columns); $body = '';
    foreach ($rows as $row) {
        $body .= '<tr>';
        foreach ($row as $i => $cell) { $body .= '<td class="' . $classes[$i] . '" data-label="' . h($headings[$i]) . '">' . $cell . '</td>'; }
        $body .= '</tr>';
    }
    if ($body === '') { emptyState($empty); return; }
    echo '<div class="table-wrap"><table><caption class="sr-only">', h($caption), '</caption><thead><tr>';
    foreach ($columns as $heading => $class) { echo '<th scope="col" class="', $class, '">', h($heading), '</th>'; }
    echo '</tr></thead><tbody>', $body, '</tbody></table></div>';
}

function emptyState(string $message): void
{
    echo '<div class="empty">', icon('info'), '<p>', h($message), '</p></div>';
}

function notice(string $type, string $html): void
{
    $icon = ['success' => 'check', 'error' => 'alert', 'info' => 'info'][$type];
    echo '<div class="notice notice-', $type, '" role="', $type === 'error' ? 'alert' : 'status', '">', icon($icon), '<div>', $html, '</div></div>';
}

function tile(string $label, string $value, string $note = '', string $url = ''): void
{
    echo '<div class="tile"><p class="tile-label">', h($label), '</p><p class="tile-value">', h($value), '</p>';
    if ($note !== '') { echo '<p class="tile-note">', h($note), '</p>'; }
    if ($url !== '') { echo '<a class="tile-link" href="', h($url), '">Open<span class="sr-only"> ', h($label), '</span></a>'; }
    echo '</div>';
}

/** @param list<string> $options */
function selectField(string $name, string $label, array $options, string $selected): void
{
    echo '<label>', h($label), '<select name="', $name, '"><option value="">All</option>';
    foreach ($options as $option) { echo '<option value="', h($option), '"', $option === $selected ? ' selected' : '', '>', h(ucfirst($option)), '</option>'; }
    echo '</select></label>';
}

function pager(int $total, int $page, int $perPage, array $filters): void
{
    if ($total === 0) { return; }
    $pages = (int) ceil($total / $perPage);
    $url = fn (int $target): string => '?' . h(http_build_query(array_filter($filters, fn ($value) => $value !== '') + ['page' => $target]));
    echo '<nav class="pager" aria-label="Pages"><p>';
    if ($page > $pages) { echo 'Page ', countText($page), ' does not exist. <a href="', $url(1), '">Go to page 1</a></p></nav>'; return; }
    echo countText(($page - 1) * $perPage + 1), '-', countText(min($total, $page * $perPage)), ' of ', countText($total), '</p><div>';
    if ($page > 1) { echo '<a class="button" href="', $url($page - 1), '" rel="prev">Previous</a>'; }
    echo '<span>Page ', countText($page), ' of ', countText($pages), '</span>';
    if ($page < $pages) { echo '<a class="button" href="', $url($page + 1), '" rel="next">Next</a>'; }
    echo '</div></nav>';
}

function csrfField(string $action): void
{
    echo '<input type="hidden" name="csrf" value="', h($_SESSION['csrf']), '"><input type="hidden" name="action" value="', h($action), '">';
}

function signInHint(string $action): void
{
    echo '<p class="muted">', textLink('login.php', 'Sign in'), ' to ', h($action), '.</p>';
}

/** Rejects other computers and sends the headers shared by every page. */
function guardRequest(): void
{
    if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) { http_response_code(403); exit('Local demo only.'); }
    header("Content-Security-Policy: default-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
}

/** Logs the error type and place, never its message: messages can contain data. */
function logError(Throwable $e): void
{
    error_log('ops-demo: ' . $e::class . ' code ' . $e->getCode() . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
}

/** Runs the page body, turns errors into safe messages and prints the shared layout. */
function page(string $title, string $active, string $intro, callable $body): void
{
    ini_set('display_errors', '0');
    guardRequest();
    $error = null; $status = 200;
    ob_start();
    try {
        startDemoSession();
        $body();
    } catch (InvalidArgumentException $e) {
        [$status, $error] = [400, $e->getMessage()];
    } catch (PageError $e) {
        [$status, $error] = [$e->getCode(), $e->getMessage()];
    } catch (mysqli_sql_exception $e) {
        logError($e);
        [$status, $error] = $e->getCode() === 1146 ? [503, 'The tables for this module do not exist yet. Run its schema command and php bin/migrate.php, as described in README.md.'] : [500, 'The database could not complete this request.'];
    } catch (Throwable $e) {
        logError($e);
        [$status, $error] = [500, 'This page could not be loaded.'];
    }
    $content = ob_get_clean();
    if ($status !== 200) { http_response_code($status); }
    if ($error !== null) {
        ob_start();
        notice('error', '<p><strong>' . h($error) . '</strong></p><p>' . textLink(NAVIGATION[$active][0] ?? 'index.php', 'Back to ' . (NAVIGATION[$active][1] ?? 'Overview')) . '</p>');
        $content = ob_get_clean();
    }
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    require __DIR__ . '/layout.php';
}
