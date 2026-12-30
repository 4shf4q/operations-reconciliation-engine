<?php

declare(strict_types=1);
require dirname(__DIR__) . '/queries.php';
require dirname(__DIR__) . '/ui.php';
require dirname(__DIR__) . '/jobs.php';

function runJobFromForm(): string
{
    requireConfirmation();
    $job=postText('job'); $db=database(config(),'portfolio_ops_demo');
    $result=runDemoJob($db,$job,(string)currentUser(),null,100);
    return 'Job completed. Processed ' . $result['processed'] . '.';
}

page('Scheduled jobs', 'jobs', 'Run bounded local jobs and inspect their recorded results.', function (): void {
    handlePost(['run' => runJobFromForm(...)], 'jobs.php');
    $db=database(config(),'portfolio_ops_demo');
    $runs=selectRows($db,'SELECT job,actor,status,started_at,ended_at,processed,error_code FROM job_runs ORDER BY id DESC LIMIT 50');
    notice('info','<p>No scheduler is installed. Synchronization runs from the CLI; bank matching is also available on its module page.</p>');
    ?>
    <section class="panel"><h2>Run a bounded job</h2>
        <?php if (currentUser() === null) { signInHint('run jobs'); } else { ?>
        <form method="post" class="form"><?php csrfField('run') ?>
            <label>Job<select name="job"><option value="asset_expiry">Expire up to 100 asset transfers</option><option value="inventory_snapshot">Capture the current monthly inventory snapshot</option><option value="bank_matching">Match up to 100 bank rows</option></select></label>
            <label class="check"><input type="checkbox" name="confirm" value="yes" required>Run the selected job now.</label><div><button class="primary">Run job</button></div>
        </form><?php } ?>
        <p>Expiry handles at most 100 transfers and browser bank matching at most 100 rows per run. Snapshot repeats do not overwrite the month. A running entry can remain if its process is interrupted.</p>
    </section>
    <section class="panel"><h2>Recent job runs</h2>
        <?php table('Recent job runs', ['Job'=>'','Actor'=>'','Status'=>'','Started (UTC)'=>'nowrap','Ended (UTC)'=>'nowrap','Processed'=>'num','Error'=>''], array_map(fn ($row) => [h($row['job']),h($row['actor']),badge($row['status']),utcTime($row['started_at']),utcTime($row['ended_at']),h((string)($row['processed'] ?? '-')),h($row['error_code'] ?? '-')],$runs),'No tracked runs yet.'); ?>
    </section>
    <section class="panel"><h2>Manual and scheduled commands</h2>
        <pre><code>php bin/jobs.php asset_expiry
php bin/jobs.php inventory_snapshot
php bin/sync.php run
php bin/reconcile.php run</code></pre>
        <p>Use Windows Task Scheduler with the PHP executable as the program, the relevant script and action as arguments, and the project directory as the start folder. No schedule is created automatically. Sync may run for minutes and is intentionally CLI-only.</p>
    </section>
    <?php
});
