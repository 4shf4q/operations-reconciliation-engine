<?php

declare(strict_types=1);
require dirname(__DIR__) . '/queries.php';
require dirname(__DIR__) . '/ui.php';

page('Scheduled jobs', 'jobs', 'Four repeat-safe commands and the latest evidence that each one changed something.', function (): void {
    $jobs = jobEvidence(database(config(), 'portfolio_ops_demo'));
    notice('info', '<p><strong>This project does not install a scheduler.</strong></p><p>Each job runs only when you start it or schedule it yourself, for example with Windows Task Scheduler. This page cannot tell whether an outside schedule exists.</p>');
    $rows = [
        ['Send due records', 'php bin/sync.php run', 'Every minute', $jobs['sync']],
        ['Match bank rows', 'php bin/reconcile.php run', 'After each import', $jobs['reconcile']],
        ['End expired assignments', 'php bin/assets.php expire', 'Daily after 00:00 UTC', $jobs['expire']],
        ['Capture inventory snapshot', 'php bin/inventory.php snapshot', 'Monthly, first day UTC', $jobs['snapshot']],
    ];
    ?>
    <section class="panel">
        <h2>Jobs</h2>
        <?php table('Scheduled jobs', ['Job' => '', 'Command' => '', 'Suggested schedule' => '', 'Last recorded change (UTC)' => 'nowrap'], array_map(fn ($job) => [h($job[0]), '<code>' . h($job[1]) . '</code>', h($job[2]), $job[3] === null ? 'None recorded' : utcTime($job[3])], $rows)); ?>
        <p class="muted">Times come from the records each job writes. A run that found nothing to do leaves no trace, and failed runs are not stored.</p>
    </section>
    <?php
});
