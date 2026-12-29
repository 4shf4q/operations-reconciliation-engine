<?php

declare(strict_types=1);
require dirname(__DIR__) . '/report.php';
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
try {
    $filters = reportFilters($_GET);
    $rawPage = $_GET['page'] ?? '1';
    if (!is_string($rawPage) || !ctype_digit($rawPage) || (int) $rawPage < 1 || (int) $rawPage > 100000) { throw new InvalidArgumentException('Invalid page.'); }
    $page = (int) $rawPage; $db = database(config(), 'portfolio_ops_demo');
    $totals = reportStatement($db, $filters, 'SELECT COUNT(*) AS count, COALESCE(SUM(c.amount),0) AS total')->get_result()->fetch_assoc();
    $select = 'SELECT c.id, c.business_date, b.name AS branch, u.name AS customer, c.status, c.method, c.amount';
    if (($_GET['export'] ?? '') === 'csv') {
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="collections.csv"');
        $out = fopen('php://output', 'wb'); fputcsv($out, ['id','date','branch','customer','status','method','amount'], ',', '"', '');
        $stmt = reportStatement($db, $filters, $select); $stmt->bind_result($id,$date,$branch,$customer,$status,$method,$amount);
        while ($stmt->fetch()) { fputcsv($out, [$id,$date,$branch,$customer,$status,$method,$amount], ',', '"', ''); }
        fclose($out); exit;
    }
    $rows = reportStatement($db, $filters, $select, true, 50, ($page - 1) * 50)->get_result();
} catch (InvalidArgumentException $e) { http_response_code(400); exit(h($e->getMessage())); }
catch (Throwable $e) { http_response_code(500); exit('Unable to load report.'); }
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Collections</title></head><body>
<h1>Collections</h1><form method="get">From <input type="date" name="from" value="<?= h($filters['from'] ?? '') ?>"> To <input type="date" name="to" value="<?= h($filters['to'] ?? '') ?>"> Status <select name="status"><option value="">All</option><?php foreach (['posted','pending'] as $v): ?><option <?= ($filters['status'] ?? '') === $v ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach ?></select> Method <select name="method"><option value="">All</option><?php foreach (['cash','transfer'] as $v): ?><option <?= ($filters['method'] ?? '') === $v ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach ?></select><button>Filter</button></form>
<p><?= h((string)$totals['count']) ?> rows; total <?= h((string)$totals['total']) ?></p><p><a href="?<?= h(http_build_query(array_merge($filters,['export'=>'csv']))) ?>">Export CSV</a></p>
<table><thead><tr><th>ID</th><th>Date</th><th>Branch</th><th>Customer</th><th>Status</th><th>Method</th><th>Amount</th></tr></thead><tbody><?php while ($row = $rows->fetch_assoc()): ?><tr><?php foreach ($row as $v): ?><td><?= h((string)$v) ?></td><?php endforeach ?></tr><?php endwhile ?></tbody></table>
<p>Page <?= $page ?> <?php if ($page > 1): ?><a href="?<?= h(http_build_query(array_merge($filters,['page'=>$page-1]))) ?>">Previous</a><?php endif ?> <?php if ($page * 50 < (int)$totals['count']): ?><a href="?<?= h(http_build_query(array_merge($filters,['page'=>$page+1]))) ?>">Next</a><?php endif ?></p>
<label>Customer lookup <input id="search" autocomplete="off"></label><ul id="results"></ul><script>
let timer, sequence = 0; const input = document.getElementById('search'), list = document.getElementById('results');
input.addEventListener('input', () => { const current = ++sequence; clearTimeout(timer); list.replaceChildren(); const q = input.value.trim(); if (q.length < 3) return; timer = setTimeout(async () => { try { const response = await fetch('lookup.php?q=' + encodeURIComponent(q)); const rows = await response.json(); if (current !== sequence) return; for (const row of rows) { const li = document.createElement('li'); li.textContent = row.name; list.appendChild(li); } } catch (_) {} }, 250); });
</script></body></html>
