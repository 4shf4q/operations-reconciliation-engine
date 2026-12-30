<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/csv.php';
function checkCsv(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
foreach (['=1+1', '+cmd', '-cmd', '@cmd', "\tcmd", " \t=1", "\rX", "\nX"] as $text) {
    checkCsv(csvSafeText($text) === "'" . $text, 'Formula text must be prefixed');
}
checkCsv(csvSafeText('Customer 1') === 'Customer 1', 'Ordinary text changed');
class CsvFixture {
    private int $position = 0;
    private array $targets = [];
    public function bind_result(&...$values): void { foreach ($values as &$value) { $this->targets[] = &$value; } }
    public function fetch(): ?bool {
        if ($this->position++ === 0) { $row = [1, '2024-01-01', '=formula', 'Customer', 'posted', 'cash', '-12.50']; foreach ($row as $i => $value) { $this->targets[$i] = $value; } return true; }
        return false;
    }
}
$stream = fopen('php://temp', 'w+b');
try { streamCollectionCsv(new CsvFixture(), $stream); throw new RuntimeException('Failed fetch was accepted'); } catch (RuntimeException $e) { checkCsv($e->getMessage() === 'CSV result fetch failed', 'Unexpected error'); }
rewind($stream); $csv = stream_get_contents($stream); fclose($stream);
checkCsv(str_contains($csv, "'=formula"), 'Formula was not escaped');
checkCsv(str_contains($csv, '-12.50'), 'Numeric amount changed');
echo "CSV formula text, numeric values and fetch-failure checks passed.\n";
