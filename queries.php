<?php

declare(strict_types=1);
require_once __DIR__ . '/report.php';

/** Read-only queries for the screens. Every list is limited to one page. */

/** @return array{0: int, 1: list<array<string, mixed>>} total rows and the rows of one page */
function pagedRows(mysqli $db, string $columns, string $from, string $orderBy, array $values, int $page, int $perPage): array
{
    $total = (int) selectRows($db, "SELECT COUNT(*) AS n FROM $from", $values)[0]['n'];
    $rows = selectRows($db, "SELECT $columns FROM $from ORDER BY $orderBy LIMIT ? OFFSET ?", [...$values, $perPage, ($page - 1) * $perPage]);
    return [$total, $rows];
}

function selectRows(mysqli $db, string $sql, array $values = []): array
{
    $stmt = $db->prepare($sql);
    if ($values !== []) { $stmt->bind_param(implode('', array_map(fn ($value) => is_int($value) ? 'i' : 's', $values)), ...$values); }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function likePrefix(string $text): string
{
    return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text) . '%';
}

/** @param array<string, string> $filters column => value; empty values are ignored */
function whereEqual(array $filters): array
{
    $filters = array_filter($filters, fn ($value) => $value !== '');
    $sql = implode('', array_map(fn ($column) => " AND $column=?", array_keys($filters)));
    return ['1=1' . $sql, array_values($filters)];
}

/** @return array<string, int> status => number of rows */
function countByStatus(mysqli $db, string $table): array
{
    return array_map('intval', array_column(selectRows($db, "SELECT status, COUNT(*) AS n FROM $table GROUP BY status"), 'n', 'status'));
}

/** Posted and pending amounts for the last twelve months that contain data. */
function collectionTrend(mysqli $db): array
{
    $latest = selectRows($db, 'SELECT MAX(business_date) AS d FROM collections')[0]['d'];
    if ($latest === null) { return []; }
    $from = (new DateTimeImmutable($latest))->modify('first day of this month')->modify('-11 months')->format('Y-m-d');
    $months = [];
    foreach (selectRows($db, "SELECT DATE_FORMAT(business_date,'%Y-%m') AS month, status, SUM(amount) AS total FROM collections WHERE business_date>=? GROUP BY month, status ORDER BY month", [$from]) as $row) {
        $months[$row['month']] ??= ['posted' => '0.00', 'pending' => '0.00'];
        $months[$row['month']][$row['status']] = $row['total'];
    }
    return $months;
}

function customerPage(mysqli $db, string $prefix, int $page, int $perPage): array
{
    [$total, $customers] = pagedRows($db, 'id, name', "customers WHERE name LIKE ? ESCAPE '!'", 'name, id', [likePrefix($prefix)], $page, $perPage);
    if ($customers === []) { return [$total, []]; }
    $ids = array_map('intval', array_column($customers, 'id'));
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $totals = array_column(selectRows($db, "SELECT customer_id, COUNT(*) AS n, SUM(amount) AS total, MAX(business_date) AS latest FROM collections WHERE customer_id IN ($marks) GROUP BY customer_id", $ids), null, 'customer_id');
    foreach ($customers as &$customer) { $customer += $totals[$customer['id']] ?? ['n' => 0, 'total' => '0.00', 'latest' => null]; }
    return [$total, $customers];
}

/** Bank entries with what is needed to explain their status. */
function bankEntryPage(mysqli $db, array $filters, int $page, int $perPage): array
{
    [$where, $values] = whereEqual($filters);
    return pagedRows($db, "e.id, e.import_id, e.row_number, e.business_date, e.reference, e.currency, e.amount, e.status, e.deposit_id,
        (SELECT COUNT(*) FROM bank_entries x WHERE x.reference=e.reference) AS same_reference,
        (SELECT COUNT(*) FROM deposits d WHERE d.reference=e.reference) AS deposits,
        (SELECT CONCAT_WS('|',d.currency,d.amount,d.status) FROM deposits d WHERE d.reference=e.reference ORDER BY d.id LIMIT 1) AS first_deposit", "bank_entries e WHERE $where", 'e.id DESC', $values, $page, $perPage);
}

/** Explains an entry from the data as it is now; the matching run does not store a reason. */
function bankEntryReason(array $entry): string
{
    if ($entry['status'] === 'pending') { return 'Waiting for the next matching run.'; }
    if ($entry['status'] === 'dismissed') { return 'Dismissed by an authorized reviewer; see review decisions.'; }
    if ($entry['status'] === 'verified') { return 'Reference, currency and amount match deposit ' . $entry['deposit_id'] . '.'; }
    if ($entry['reference'] === null) { return 'The bank row has no reference.'; }
    if ((int) $entry['same_reference'] > 1) { return 'The reference appears in ' . $entry['same_reference'] . ' bank rows.'; }
    if ((int) $entry['deposits'] === 0) { return 'No deposit has this reference.'; }
    if ((int) $entry['deposits'] > 1) { return $entry['deposits'] . ' deposits share this reference.'; }
    [$currency, $amount, $status] = explode('|', $entry['first_deposit']);
    if ($currency !== $entry['currency']) { return "Currency differs: the deposit is in $currency."; }
    if ($amount !== $entry['amount']) { return "Amount differs: the deposit is $amount."; }
    if ($status !== 'pending') { return 'The matching deposit is already verified.'; }
    return 'A matching deposit was added after this entry was processed.';
}

/** Latest stored evidence of each job, taken from the records the job writes. */
function jobEvidence(mysqli $db): array
{
    $latest = fn (string $sql): ?string => selectRows($db, $sql)[0]['t'];
    return [
        'sync' => $latest('SELECT MAX(attempted_at) AS t FROM sync_attempts'),
        'reconcile' => $latest('SELECT MAX(created_at) AS t FROM reconciliation_audit'),
        'expire' => $latest("SELECT MAX(created_at) AS t FROM asset_audit WHERE action='expire'"),
        'snapshot' => $latest('SELECT MAX(captured_at) AS t FROM inventory_snapshots'),
    ];
}
