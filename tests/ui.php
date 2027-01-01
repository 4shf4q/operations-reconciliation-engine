<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/queries.php';

/** Tests the screens over HTTP on its own temporary server, with its own sign-in. Removes the rows it adds. */
function checkUi(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

function startServer(string $password): array
{
    $probe = stream_socket_server('tcp://127.0.0.1:0'); $port = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1); fclose($probe);
    $environment = ['DEMO_USER' => 'tester', 'DEMO_PASSWORD_HASH' => password_hash($password, PASSWORD_DEFAULT)] + getenv();
    $log = tempnam(sys_get_temp_dir(), 'ops_ui_');
    $server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', dirname(__DIR__) . '/public'], [1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, null, $environment);
    for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) { usleep(100000); }
    return [$server, "http://127.0.0.1:$port/", $log];
}

/** @return array{status: int, headers: string, body: string} */
function request(string $path, ?array $post = null): array
{
    global $base, $browser;
    curl_setopt_array($browser, [CURLOPT_URL => $base . $path, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 20, CURLOPT_PROXY => '', CURLOPT_COOKIEFILE => '', CURLOPT_HTTPGET => true]);
    if ($post !== null) { curl_setopt($browser, CURLOPT_POSTFIELDS, $post); }
    $answer = (string) curl_exec($browser); $size = curl_getinfo($browser, CURLINFO_HEADER_SIZE);
    return ['status' => curl_getinfo($browser, CURLINFO_HTTP_CODE), 'headers' => substr($answer, 0, $size), 'body' => substr($answer, $size)];
}

function token(string $path): string
{
    checkUi(preg_match('/name="csrf" value="([0-9a-f]{64})"/', request($path)['body'], $match) === 1, "Form token on $path");
    return $match[1];
}

/** Sends an action with a valid token and returns the page shown afterwards. */
function act(string $path, array $fields): string
{
    $answer = request($path, $fields + ['csrf' => token($path)]);
    checkUi($answer['status'] === 303, "Action on $path returned {$answer['status']}");
    return request($path)['body'];
}

function sessionId(): string
{
    global $browser;
    foreach (curl_getinfo($browser, CURLINFO_COOKIELIST) as $cookie) { if (str_contains($cookie, "ops_demo\t")) { return substr(strrchr($cookie, "\t"), 1); } }
    return '';
}

$password = bin2hex(random_bytes(12)); $reference = 'uitest_' . bin2hex(random_bytes(6)); $bankReference = strtoupper(bin2hex(random_bytes(6)));
$db = database(config(), 'portfolio_ops_demo');
$depositId = null; $assetId = null; $inventoryId = null; $sentinelImport = null; $csv = tempnam(sys_get_temp_dir(), 'ops_ui_');
[$server, $base, $log] = startServer($password); $browser = curl_init();
$hashes = [];
$upload = function (string $content) use ($csv, &$hashes): string {
    file_put_contents($csv, $content); $hashes[] = hash('sha256', $content);
    return act('reconciliation.php', ['action' => 'import', 'statement' => new CURLFile($csv, 'text/csv', 'bank.csv')]);
};
try {
    // Every screen, with its security headers
    foreach (['index', 'collections', 'customers', 'sync', 'reconciliation', 'assets', 'inventory', 'jobs', 'health', 'evidence', 'login'] as $screen) {
        $answer = request("$screen.php");
        checkUi($answer['status'] === 200 && str_contains($answer['body'], '</html>') && !str_contains($answer['body'], 'notice-error'), "Screen $screen");
        checkUi(str_contains($answer['headers'], "default-src 'self'") && str_contains($answer['headers'], 'nosniff'), "Headers of $screen");
        preg_match_all('/href="([a-z]+\.php|static\/[a-z.-]+)[^"]*"/', $answer['body'], $links);
        foreach (array_unique($links[1]) as $link) { checkUi(is_file(dirname(__DIR__) . "/public/$link"), "Dead link $link on $screen"); }
    }

    // Filters, paging, errors and old links
    checkUi(str_contains(request('index.php?status=posted&page=2')['headers'], 'Location: collections.php?status=posted&page=2'), 'Old report link');
    foreach (['collections.php?status=bad', 'collections.php?from=2024-02-30', 'collections.php?page=0', 'collections.php?page[]=1', 'collections.php?export=csv&status=bad', 'customers.php?id=x', 'customers.php?q=%ff', 'sync.php?status=bad', 'reconciliation.php?currency=12', 'reconciliation.php?import=-1', 'assets.php?view=bad'] as $path) { checkUi(request($path)['status'] === 400, "Expected 400 for $path"); }
    foreach (['customers.php?id=4000000000', 'sync.php?id=4000000000', 'assets.php?id=4000000000'] as $path) { checkUi(request($path)['status'] === 404, "Expected 404 for $path"); }
    checkUi(str_contains(request('collections.php?from=1990-01-01&to=1990-01-02')['body'], 'No collections match these filters.'), 'Empty report');
    checkUi(str_contains(request('collections.php?page=99999')['body'], 'does not exist'), 'Page past the end');
    $escaped = request('customers.php?q=' . urlencode('"><script>alert(1)</script>'))['body'];
    checkUi(!str_contains($escaped, '<script>alert') && str_contains($escaped, '&lt;script&gt;'), 'Escaped search text');
    checkUi(str_contains(request('customers.php?q=%25')['body'], 'No customer name starts'), 'Wildcard is literal');

    // The CSV has the same rows and total as the report
    $filter = ['from' => '2025-01-01', 'to' => '2025-01-31', 'status' => 'posted'];
    $expected = reportStatement($db, $filter, 'SELECT COUNT(*) AS n, COALESCE(SUM(c.amount),0) AS total')->get_result()->fetch_assoc();
    $lines = explode("\n", trim(request('collections.php?export=csv&' . http_build_query($filter))['body'])); $cents = 0;
    foreach (array_slice($lines, 1) as $line) { $cents += (int) str_replace('.', '', substr(strrchr($line, ','), 1)); }
    checkUi(count($lines) - 1 === (int) $expected['n'] && $cents === (int) str_replace('.', '', $expected['total']), 'CSV matches the report');

    // Writes need a token and a signed-in user
    checkUi(request('sync.php', ['action' => 'enqueue', 'reference' => $reference, 'payload' => 'x'])['status'] === 403, 'Missing token');
    $token = token('login.php');
    foreach (['sync.php' => 'enqueue', 'reconciliation.php' => 'match'] as $path => $action) { checkUi(request($path, ['csrf' => $token, 'action' => $action, 'reference' => $reference, 'payload' => 'x', 'confirm' => 'yes'])['status'] === 403, "Signed-out action on $path"); }
    checkUi(request('login.php', ['csrf' => $token, 'user' => 'tester', 'password' => 'wrong'])['status'] === 401, 'Wrong password');
    $before = sessionId();
    checkUi(request('login.php', ['csrf' => $token, 'user' => 'tester', 'password' => $password])['status'] === 303, 'Sign in');
    checkUi($before !== '' && sessionId() !== $before, 'New session ID after sign-in');
    checkUi(request('sync.php', ['csrf' => $token, 'action' => 'enqueue'])['status'] === 403, 'Old token after sign-in');
    checkUi(request('sync.php', ['csrf' => token('sync.php'), 'action' => 'run'])['status'] === 400, 'Unknown action');

    // Synchronization actions
    checkUi(str_contains(act('sync.php', ['action' => 'enqueue', 'reference' => 'bad ref', 'payload' => 'x']), 'Use 1 to 100 letters'), 'Invalid reference');
    checkUi(str_contains(act('sync.php', ['action' => 'enqueue', 'reference' => $reference, 'payload' => '<b>synthetic</b>']), "Record $reference is queued"), 'Queue a record');
    checkUi(str_contains(act('sync.php', ['action' => 'enqueue', 'reference' => $reference, 'payload' => 'x']), 'already in the queue'), 'Repeated reference');
    $id = selectRows($db, 'SELECT id FROM sync_records WHERE external_ref=?', [$reference])[0]['id'];
    checkUi(selectRows($db,"SELECT COUNT(*) AS n FROM sync_action_audit WHERE record_id=? AND action='enqueue' AND actor='tester'",[$id])[0]['n'] == 1,'Enqueue actor audit');
    checkUi(str_contains(request("sync.php?id=$id")['body'], '&lt;b&gt;synthetic'), 'Escaped payload');
    checkUi(str_contains(act('sync.php', ['action' => 'requeue', 'reference' => $reference]), 'Tick the confirmation box'), 'Confirmation');
    checkUi(str_contains(act('sync.php', ['action' => 'requeue', 'reference' => $reference, 'confirm' => 'yes']), 'No failed record'), 'Requeue only failed records');
    $stmt = $db->prepare("UPDATE sync_records SET status='failed',attempts=5 WHERE id=?"); $stmt->bind_param('i', $id); $stmt->execute();
    checkUi(str_contains(act('sync.php', ['action' => 'requeue', 'reference' => $reference, 'confirm' => 'yes']), 'is due again'), 'Requeue');
    checkUi(selectRows($db,"SELECT COUNT(*) AS n FROM sync_action_audit WHERE record_id=? AND action='requeue' AND actor='tester'",[$id])[0]['n'] == 1,'Requeue actor audit');

    // Bank import and matching
    $header = "date,reference,currency,amount\n"; $row = "2026-01-01,$bankReference,USD,1.00\n";
    checkUi(str_contains($upload("wrong\n"), 'Invalid CSV header'), 'Invalid file');
    checkUi(str_contains($upload($header . $row . "2026-01-01,$bankReference,USD,1\n"), 'Invalid amount'), 'Invalid row');
    checkUi(selectRows($db, 'SELECT COUNT(*) AS n FROM bank_entries WHERE reference=?', [$bankReference])[0]['n'] == 0, 'A rejected file leaves no rows');
    checkUi(str_contains($upload($header . str_repeat($row, 4000)), 'larger than 100 KB'), 'Large file');
    checkUi(str_contains($upload($header . $row), 'Imported 1 bank rows.'), 'Import');
    checkUi(selectRows($db,"SELECT COUNT(*) AS n FROM bank_import_actors a JOIN bank_entries e ON e.import_id=a.import_id WHERE e.reference=? AND a.actor='tester'",[$bankReference])[0]['n'] == 1,'Import actor audit');
    checkUi(str_contains($upload($header . $row), 'already been imported'), 'Repeated import');
    $testImport=selectRows($db, 'SELECT import_id FROM bank_entries WHERE reference=?', [$bankReference])[0]['import_id'];
    $sentinelHash=hash('sha256','sentinel_'.bin2hex(random_bytes(12)));
    $stmt=$db->prepare('INSERT INTO bank_imports (content_hash,imported_at) VALUES (?,UTC_TIMESTAMP())'); $stmt->bind_param('s',$sentinelHash); $stmt->execute(); $sentinelImport=$db->insert_id;
    $stmt=$db->prepare("INSERT INTO bank_entries (import_id,`row_number`,reference,currency,amount,business_date,status) VALUES (?,1,'SENTINEL','USD',1.00,'2024-01-01','pending')"); $stmt->bind_param('i',$sentinelImport); $stmt->execute();
    checkUi(str_contains(act('reconciliation.php', ['action' => 'match']), 'Tick the confirmation box'), 'Matching needs confirmation');
    checkUi(str_contains(act('reconciliation.php', ['action' => 'match', 'confirm' => 'yes', 'import_id' => (string)$testImport]), 'bank rows processed'), 'Matching');
    checkUi(selectRows($db,"SELECT status FROM bank_entries WHERE import_id=?",[$sentinelImport])[0]['status']==='pending','Other pending import remains unchanged');
    checkUi(str_contains(request("reconciliation.php?reference=$bankReference")['body'], 'No deposit has this reference.'), 'Reason');

    // A signed-in reviewer selects an exact late deposit and provides a reason.
    $stmt = $db->prepare("INSERT INTO deposits (reference,currency,amount,status,created_at) VALUES (?,'USD',1.00,'pending',UTC_TIMESTAMP())");
    $stmt->bind_param('s', $bankReference); $stmt->execute(); $depositId = $db->insert_id;
    $entry = selectRows($db, 'SELECT id FROM bank_entries WHERE reference=?', [$bankReference])[0]['id'];
    checkUi(str_contains(request("reconciliation.php?entry=$entry")['body'], '<option value="' . $entry . '" selected>'), 'Decide link selects the row');
    checkUi(request('reconciliation.php?entry=x')['status'] === 400, 'Invalid entry');
    checkUi(request('reconciliation.php', ['action'=>'review','entry_id'=>$entry,'decision'=>'verify','deposit_id'=>$depositId,'reason'=>'Exact test'])['status'] === 403, 'Review requires CSRF');
    checkUi(str_contains(act('reconciliation.php', ['action'=>'review','entry_id'=>$entry,'decision'=>'verify','deposit_id'=>$depositId,'reason'=>'Exact test']), 'Review decision recorded'), 'Review decision');
    checkUi(selectRows($db, 'SELECT COUNT(*) AS n FROM bank_review_decisions WHERE bank_entry_id=? AND actor=?', [$entry,'tester'])[0]['n'] == 1, 'Review audit actor');
    checkUi(str_contains(act('reconciliation.php', ['action'=>'review','entry_id'=>$entry,'decision'=>'verify','deposit_id'=>$depositId,'reason'=>'Repeat']), 'no longer awaiting review'), 'Duplicate review rejected');
    // Asset and inventory actions require a valid signed-in session and CSRF token.
    $assetName='UI asset '.bin2hex(random_bytes(6));
    $stmt=$db->prepare("INSERT INTO assets (name,holder) VALUES (?,'Original')"); $stmt->bind_param('s',$assetName); $stmt->execute(); $assetId=$db->insert_id;
    $assetPath="assets.php?id=$assetId"; $form=request($assetPath)['body'];
    checkUi(str_contains($form,'value="transfer"') && !str_contains($form,'value="extend"'),'Only possible asset actions');
    checkUi(request($assetPath,['action'=>'asset-action','asset_id'=>$assetId,'operation'=>'assign','holder'=>'Test'])['status']===403,'Asset CSRF');
    checkUi(str_contains(act($assetPath,['action'=>'asset-action','asset_id'=>$assetId,'operation'=>'assign','holder'=>' Test holder ']),'Asset action recorded'),'Asset assignment');
    checkUi(selectRows($db,'SELECT x.actor FROM asset_audit a JOIN asset_audit_actors x ON x.asset_audit_id=a.id WHERE a.asset_id=?',[$assetId])[0]['actor']==='tester','Asset actor');
    $inventoryName='UI item '.bin2hex(random_bytes(6));
    checkUi(request('inventory.php',['action'=>'add','name'=>$inventoryName,'status'=>'repair'])['status']===403,'Inventory CSRF');
    checkUi(str_contains(act('inventory.php',['action'=>'add','name'=>$inventoryName,'status'=>'repair']),'Inventory item added'),'Inventory add');
    $inventoryId=(int)selectRows($db,'SELECT id FROM inventory_items WHERE name=?',[$inventoryName])[0]['id'];
    checkUi(selectRows($db,'SELECT actor FROM inventory_action_audit WHERE item_id=?',[$inventoryId])[0]['actor']==='tester','Inventory actor');
    checkUi(str_contains(act('jobs.php',['action'=>'run','job'=>'inventory_snapshot']),'Tick the confirmation box'),'Job confirmation');
    checkUi(request('jobs.php',['action'=>'run','job'=>'inventory_snapshot'])['status']===403,'Job CSRF');
    // Signing out
    request('logout.php'); checkUi(str_contains(request('index.php')['body'], 'Signed in as'), 'GET does not sign out');
    checkUi(request('logout.php', ['csrf' => token('index.php'), 'action' => 'logout'])['status'] === 303, 'Sign out');
    checkUi(str_contains(request('index.php')['body'], 'Read-only view'), 'Signed out');
    checkUi(!preg_match('/PHP (Warning|Notice|Deprecated|Fatal)/', file_get_contents($log)), 'PHP messages in the server log');
    echo "Screens, headers, links, filters, CSV, sign-in, form tokens, sync actions, bank import and sign-out passed.\n";
} finally {
    proc_terminate($server); proc_close($server); @unlink($csv); @unlink($log);
    $stmt = $db->prepare('DELETE a FROM sync_action_audit a JOIN sync_records r ON r.id=a.record_id WHERE r.external_ref=?'); $stmt->bind_param('s', $reference); $stmt->execute();
    $stmt = $db->prepare('DELETE FROM sync_records WHERE external_ref=?'); $stmt->bind_param('s', $reference); $stmt->execute();
    foreach (array_unique($hashes) as $hash) {
        foreach (selectRows($db, 'SELECT id FROM bank_imports WHERE content_hash=?', [$hash]) as $import) {
            foreach (['DELETE d FROM bank_review_decisions d JOIN bank_entries e ON e.id=d.bank_entry_id WHERE e.import_id=?', 'DELETE a FROM reconciliation_audit a JOIN bank_entries e ON e.id=a.bank_entry_id WHERE e.import_id=?', 'DELETE FROM bank_entries WHERE import_id=?', 'DELETE FROM bank_import_actors WHERE import_id=?', 'DELETE FROM bank_imports WHERE id=?'] as $sql) { $stmt = $db->prepare($sql); $stmt->bind_param('i', $import['id']); $stmt->execute(); }
        }
    }
    if ($sentinelImport !== null) { $stmt=$db->prepare('DELETE FROM bank_entries WHERE import_id=?'); $stmt->bind_param('i',$sentinelImport); $stmt->execute(); $stmt=$db->prepare('DELETE FROM bank_imports WHERE id=?'); $stmt->bind_param('i',$sentinelImport); $stmt->execute(); }
    if ($assetId !== null) { $stmt=$db->prepare('DELETE x FROM asset_audit_actors x JOIN asset_audit a ON a.id=x.asset_audit_id WHERE a.asset_id=?'); $stmt->bind_param('i',$assetId); $stmt->execute(); $stmt=$db->prepare('DELETE FROM asset_audit WHERE asset_id=?'); $stmt->bind_param('i',$assetId); $stmt->execute(); $stmt=$db->prepare('DELETE FROM assets WHERE id=?'); $stmt->bind_param('i',$assetId); $stmt->execute(); }
    if ($inventoryId !== null) { $stmt=$db->prepare('DELETE FROM inventory_action_audit WHERE item_id=?'); $stmt->bind_param('i',$inventoryId); $stmt->execute(); $stmt=$db->prepare('DELETE FROM inventory_items WHERE id=?'); $stmt->bind_param('i',$inventoryId); $stmt->execute(); }
    if ($depositId !== null) { $stmt=$db->prepare('DELETE FROM deposits WHERE id=?'); $stmt->bind_param('i',$depositId); $stmt->execute(); }
}
