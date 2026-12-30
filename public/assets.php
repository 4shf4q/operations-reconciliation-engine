<?php

declare(strict_types=1);
require dirname(__DIR__) . '/queries.php';
require dirname(__DIR__) . '/ui.php';
require dirname(__DIR__) . '/assets.php';

const PAGE_ROWS = 25;

function transferBadge(?string $expiry): string
{
    if ($expiry === null) { return '<span class="muted">Permanent</span>'; }
    return badge($expiry < gmdate('Y-m-d') ? 'overdue' : 'temporary');
}

function assetActionFromForm(): string
{
    $id=postText('asset_id'); $operation=postText('operation');
    if (!ctype_digit($id) || (int)$id < 1 || !in_array($operation,['transfer','extend','return','assign'],true)) { throw new InvalidArgumentException('Invalid asset or action.'); }
    $args=[];
    if ($operation==='transfer') { $args=[postText('holder'),gmdate('Y-m-d'),postText('expiry')]; }
    elseif ($operation==='extend') { $args=[postText('expiry')]; }
    elseif ($operation==='assign') { $args=[postText('holder')]; }
    $db=database(config(),'portfolio_ops_demo');
    assetAction($db,$operation,(int)$id,$args,gmdate('Y-m-d'),(string)currentUser());
    return 'Asset action recorded.';
}
function assetDetail(mysqli $db, int $id): void
{
    $asset = selectRows($db, 'SELECT id, name, holder FROM assets WHERE id=?', [$id])[0] ?? throw new PageError('This asset does not exist.', 404);
    $transfers = selectRows($db, 'SELECT original_holder, temporary_holder, effective_date, expiry_date, status FROM asset_transfers WHERE asset_id=? ORDER BY id DESC LIMIT 50', [$id]);
    $audit = selectRows($db, 'SELECT a.action, a.created_at, x.actor FROM asset_audit a LEFT JOIN asset_audit_actors x ON x.asset_audit_id=a.id WHERE a.asset_id=? ORDER BY a.id DESC LIMIT 50', [$id]);
    echo '<p>', textLink('assets.php', 'All assets'), '</p><section class="tiles" aria-label="Asset">';
    tile('Asset', $asset['name'], 'ID ' . $asset['id']);
    tile('Current holder', $asset['holder']);
    echo '</section><section class="panel"><h2>Temporary transfers</h2>';
    table('Transfers, newest first', ['From' => '', 'To' => '', 'Start' => 'nowrap', 'Last day' => 'nowrap', 'Status' => ''],
        array_map(fn ($row) => [h($row['original_holder']), h($row['temporary_holder']), h($row['effective_date']), h($row['expiry_date']), $row['status'] === 'active' ? transferBadge($row['expiry_date']) : badge($row['status'])], $transfers), 'This asset has never been lent.');
    echo '</section><section class="panel"><h2>Audit history</h2>';
    table('Audit history, newest first', ['Recorded (UTC)' => 'nowrap', 'Action' => '', 'Actor' => ''], array_map(fn ($row) => [utcTime($row['created_at']), h(ucfirst($row['action'])), h($row['actor'] ?? 'CLI or earlier')], $audit), 'No changes are recorded for this asset.');
    echo '</section><section class="panel"><h2>Change assignment</h2>';
    if (currentUser() === null) { signInHint('change asset assignments'); }
    else {
        echo '<form method="post" class="form">'; csrfField('asset-action');
        echo '<input type="hidden" name="asset_id" value="', h((string)$id), '">';
        echo '<label>Action<select name="operation"><option value="transfer">Temporary transfer</option><option value="extend">Extend transfer</option><option value="return">Return transfer</option><option value="assign">Permanent assignment</option></select></label>';
        echo '<label>Holder (transfer or assignment)<input name="holder" maxlength="100"></label><label>Last day UTC (transfer or extension)<input name="expiry" type="date"></label><div><button class="primary">Record action</button></div></form>';
    }
    echo '</section>';
}

page('Assets', 'assets', 'Current holders and temporary assignments, with the history of each asset.', function (): void {
    $return = 'assets.php';
    if (isset($_POST['asset_id']) && is_string($_POST['asset_id']) && ctype_digit($_POST['asset_id'])) { $return .= '?id=' . (int)$_POST['asset_id']; }
    handlePost(['asset-action' => assetActionFromForm(...)], $return);
    $db = database(config(), 'portfolio_ops_demo');
    if (isset($_GET['id'])) { assetDetail($db, queryNumber('id', 1, 4294967295)); return; }
    $view = queryChoice('view', ['temporary', 'overdue']); $page = queryNumber('page', 1); $today = gmdate('Y-m-d');
    $from = "assets a LEFT JOIN asset_transfers t ON t.asset_id=a.id AND t.status='active' WHERE " . ['' => '1=1', 'temporary' => 't.id IS NOT NULL', 'overdue' => 't.expiry_date < ?'][$view];
    [$total, $assets] = pagedRows($db, 'a.id, a.name, a.holder, t.original_holder, t.expiry_date', $from, 'a.id', $view === 'overdue' ? [$today] : [], $page, PAGE_ROWS);
    ?>
    <section class="panel">
        <form method="get" class="filters"><?php selectField('view', 'Show', ['temporary', 'overdue'], $view) ?><button class="primary">Apply filter</button></form>
        <?php
        table('Assets', ['Asset' => '', 'Current holder' => '', 'Assignment' => '', 'Returns to' => '', 'Last day (UTC)' => 'nowrap'],
            array_map(fn ($row) => [textLink('assets.php?id=' . $row['id'], $row['name']), h($row['holder']), transferBadge($row['expiry_date']), h($row['original_holder'] ?? '-'), h($row['expiry_date'] ?? '-')], $assets), $view === '' ? 'No assets have been created yet.' : 'No assets in this view.');
        pager($total, $page, PAGE_ROWS, ['view' => $view]);
        ?>
    </section>
    <section class="panel">
        <h2>How dates work</h2>
        <p>The last day is included and ends at midnight UTC. Today is <?= $today ?> in UTC. An assignment is overdue when its last day has passed but the expiry job has not run yet. The job never overwrites a later permanent assignment.</p>
        <p>You can also change assets from the command line:</p>
        <pre><code>php bin/assets.php transfer ID HOLDER <?= $today ?> LAST-DAY
php bin/assets.php extend ID LAST-DAY
php bin/assets.php return ID
php bin/assets.php assign ID HOLDER
php bin/assets.php expire</code></pre>
    </section>
    <?php
});
