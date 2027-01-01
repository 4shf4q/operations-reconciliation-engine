<?php

declare(strict_types=1);
require_once __DIR__ . '/config.php';

function reportFilters(array $input): array
{
    $filters = [];
    foreach (['from', 'to'] as $key) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || ($value !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value))) { throw new InvalidArgumentException('Invalid date.'); }
        if ($value !== '') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (!$date || $date->format('Y-m-d') !== $value) { throw new InvalidArgumentException('Invalid date.'); }
            $filters[$key] = $value;
        }
    }
    if (isset($filters['from'], $filters['to']) && $filters['from'] > $filters['to']) { throw new InvalidArgumentException('Invalid date range.'); }
    foreach (['status' => ['posted', 'pending'], 'method' => ['cash', 'transfer']] as $key => $allowed) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || ($value !== '' && !in_array($value, $allowed, true))) { throw new InvalidArgumentException('Invalid ' . $key . '.'); }
        if ($value !== '') { $filters[$key] = $value; }
    }
    return $filters;
}

function reportStatement(mysqli $db, array $filters, string $select, bool $paged = false, int $limit = 50, int $offset = 0): mysqli_stmt
{
    $where = ' WHERE 1=1';
    $values = [];
    foreach (['from' => 'c.business_date >= ?', 'to' => 'c.business_date <= ?', 'status' => 'c.status = ?', 'method' => 'c.method = ?'] as $key => $clause) {
        if (isset($filters[$key])) { $where .= ' AND ' . $clause; $values[] = $filters[$key]; }
    }
    // Totals use no branch or customer column. MySQL does not drop unused joins itself.
    $joins = preg_match('/\b[bu]\./', $select . $where) ? ' LEFT JOIN branches b ON b.id=c.branch_id LEFT JOIN customers u ON u.id=c.customer_id' : '';
    $sql = $select . ' FROM collections c' . $joins . $where;
    if ($paged) { $sql .= ' ORDER BY c.business_date DESC, c.id DESC LIMIT ? OFFSET ?'; $values[] = $limit; $values[] = $offset; }
    elseif (str_starts_with($select, 'SELECT c.')) { $sql .= ' ORDER BY c.business_date DESC, c.id DESC'; }
    $stmt = $db->prepare($sql);
    if ($values !== []) {
        $types = str_repeat('s', count($values) - ($paged ? 2 : 0)) . ($paged ? 'ii' : '');
        $stmt->bind_param($types, ...$values);
    }
    $stmt->execute();
    return $stmt;
}
