<?php

declare(strict_types=1);

/** Prefix dangerous text for spreadsheet readers; never alter numeric columns. */
function csvSafeText(?string $value): string
{
    $value = (string) $value;
    if (preg_match('/\A[\x00-\x20]*[=+\-@\t\r\n]/u', $value) === 1) {
        return "'" . $value;
    }
    return $value;
}

function writeCsvRow($stream, array $fields): void
{
    if (fputcsv($stream, $fields, ',', '"', '') === false) {
        throw new RuntimeException('CSV stream write failed');
    }
}

/** A null fetch means end of results; false is an error. */
function streamCollectionCsv($statement, $stream): void
{
    $statement->bind_result($id, $date, $branch, $customer, $status, $method, $amount);
    writeCsvRow($stream, ['id', 'date', 'branch', 'customer', 'status', 'method', 'amount']);
    while (true) {
        $result = $statement->fetch();
        if ($result === null) { break; }
        if ($result === false) { throw new RuntimeException('CSV result fetch failed'); }
        writeCsvRow($stream, [$id, $date, csvSafeText($branch), csvSafeText($customer), csvSafeText($status), csvSafeText($method), $amount]);
    }
}
