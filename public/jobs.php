<?php

declare(strict_types=1);
require dirname(__DIR__) . '/queries.php';
require dirname(__DIR__) . '/ui.php';
require dirname(__DIR__) . '/jobs.php';

const JOB_NAMES = ['asset_expiry' => 'Asset expiry', 'inventory_snapshot' => 'Inventory snapshot', 'bank_matching' => 'Bank matching', 'sync' => 'Synchronization'];
const RUN_ROWS = 25;

function runJobFromForm(): string
{
    requireConfirmation();
    $job=postText('job'); $db=database(config(),'portfolio_ops_demo');
    $result=runDemoJob($db,$job,(string)currentUser(),null,100);
    return JOB_NAMES[$job] . ' finished. ' . runResult('success', $result['processed']) . '.';
}

function runResult(string $status, ?int $processed): string
{
    return match ($status) {
        'success' => $processed === 0 ? 'Nothing to do' : countText($processed) . ' processed',
        'failed' => 'Stopped by an error',
        default => 'Not finished',
    };
}

page('Scheduled jobs', 'jobs', 'Run a job by hand and see what earlier runs did. No scheduler is installed on this computer.', function (): void {
    handlePost(['run' => runJobFromForm(...)], 'jobs.php');
    $db=database(config(),'portfolio_ops_demo');
    $runs=selectRows($db,'SELECT job,actor,status,started_at,TIMESTAMPDIFF(SECOND,started_at,ended_at) AS seconds,processed FROM job_runs ORDER BY id DESC LIMIT ' . RUN_ROWS);
    ?>
    <div class="columns">
        <section class="panel">
            <div class="panel-head"><h2>Run a job now</h2><p>Each run is limited to 100 records and is recorded below.</p></div>
            <?php if (currentUser() === null) { signInHint('run jobs'); } else { ?>
            <form method="post" class="form">
                <?php csrfField('run') ?>
                <label>Job<select name="job"><option value="asset_expiry">Return overdue assets to their holders</option><option value="inventory_snapshot">Capture this month's inventory snapshot</option><option value="bank_matching">Match pending bank rows</option></select></label>
                <label class="check"><input type="checkbox" name="confirm" value="yes" required>Run the selected job now.</label>
                <div><button class="primary">Run job</button></div>
            </form>
            <?php } ?>
        </section>
        <section class="panel">
            <div class="panel-head"><h2>Run from the command line</h2><p>Synchronization can take minutes, so it runs only here.</p></div>
            <pre><code>php bin/jobs.php asset_expiry
php bin/jobs.php inventory_snapshot
php bin/reconcile.php run
php bin/sync.php run</code></pre>
            <p class="muted small">To schedule a job, create a task in Windows Task Scheduler that starts PHP with one of these scripts in the project folder.</p>
        </section>
    </div>
    <section class="panel">
        <div class="panel-head"><h2>Recent runs</h2><p>The latest <?= RUN_ROWS ?> runs. A run that was interrupted stays marked as running.</p></div>
        <?php table('Recent job runs, newest first', ['Job' => '', 'Status' => '', 'Result' => 'nowrap', 'Started by' => 'break', 'Started (UTC)' => 'nowrap', 'Duration' => 'num'], array_map(fn ($row) => [h(JOB_NAMES[$row['job']] ?? $row['job']), badge($row['status']), h(runResult($row['status'], $row['processed'] === null ? null : (int) $row['processed'])), h($row['actor']), utcTime($row['started_at']), $row['seconds'] === null ? '-' : ((int) $row['seconds'] === 0 ? 'Under 1 s' : countText($row['seconds']) . ' s')], $runs), 'No job has run yet.'); ?>
    </section>
    <?php
});
