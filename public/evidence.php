<?php

declare(strict_types=1);
require dirname(__DIR__) . '/ui.php';

page('Technical evidence', 'evidence', 'How the project works, what was measured and what is still open. Values are copied from the reports in docs/.', function (): void {
    ?>
    <section class="panel">
        <h2>Architecture</h2>
        <ol class="steps">
            <li><strong>Browser screens</strong> are plain PHP in <code>public/</code>. They read one page of data at a time.</li>
            <li><strong>Module functions</strong> (<code>report.php</code>, <code>sync.php</code>, <code>reconcile.php</code>, <code>assets.php</code>, <code>inventory.php</code>, <code>jobs.php</code>) hold the rules. Screens and commands share them.</li>
            <li><strong>Command-line jobs</strong> in <code>bin/</code> do the long work. The browser can run small, limited jobs, but never a command.</li>
            <li><strong>System A database</strong> stores all modules. <strong>System B</strong> is a simulated API with its own database on the same computer.</li>
        </ol>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Report benchmark</h2><p>Median warm times before and after the query change, on 100,000 synthetic collections. PHP 8.6.1, MariaDB 10.4.11, a shared Windows computer. The two versions were run alternately. Measured before the new screens were added. These are not production figures.</p></div>
        <?php table('Benchmark results in milliseconds', ['Measurement' => '', 'Runs each' => 'num', 'Baseline ms' => 'num', 'Optimized ms' => 'num'], [
            ['Totals and first page, posted, SQL', '9', '504.9', '55.6'],
            ['First page, posted, HTTP', '5', '623.4', '59.2'],
            ['Page 1000, posted, HTTP', '5', '798.6', '200.4'],
            ['One month, first page, HTTP', '5', '115.5', '17.2'],
            ['CSV of 50,000 rows, HTTP', '5', '950.8', '293.9'],
        ]); ?>
        <p>The optimized query reads collections in date order through an existing index. The old one started from branches and sorted every match. A new covering index was tested and rejected, because it made reads and inserts slower. Two later runs of the optimized query alone had medians of 108.8 ms and 163.2 ms, so times vary with load. On MySQL 9.7.4 that change made no measurable difference, because MySQL kept two joins that the totals do not need. The report now leaves them out. Later measurements are in docs/DATABASE_OPTIMIZER_COMPARISON.md and should not be combined with these.</p>
    </section>
    <div class="columns">
        <section class="panel">
            <h2>Main review findings, all fixed</h2>
            <ul class="steps">
                <li>Project files could be read through a parent web server.</li>
                <li>Report queries sorted every matching row.</li>
                <li>A wrong API secret failed records for good. It is now retried, and failed records can be requeued.</li>
                <li>The database could change invalid text without an error. Strict mode now rejects it.</li>
                <li>A late worker could overwrite a newer synchronization result. It is now ignored.</li>
                <li>Spreadsheet formulas in exported text are now neutralized.</li>
            </ul>
        </section>
        <section class="panel">
            <h2>Automated tests</h2>
            <ul class="steps">
                <li>Report filters, injection attempts, totals, paging and query plans</li>
                <li>Idempotent delivery, timeout after commit, malformed answers and requeue</li>
                <li>Exact matching, review decisions and two reviewers at once</li>
                <li>Two processes sending, synchronizing and capturing snapshots together</li>
                <li>Asset expiry, extension, return and reassignment</li>
                <li>UTC month boundaries and unchangeable snapshots</li>
                <li>Job history, limits and failures</li>
                <li>Screens, sign-in limits, form tokens, uploads and error pages</li>
            </ul>
        </section>
    </div>
    <section class="panel">
        <h2>Known limits</h2>
        <ul class="steps">
            <li>This is a local demo with synthetic data. It has not been prepared for production use.</li>
            <li>No scheduler is installed. Late deposits are matched only when someone runs a recheck.</li>
            <li>A job that is interrupted stays marked as running.</li>
            <li>The tests with two processes cover chosen moments, not every possible order of events.</li>
            <li>Cold-cache times have not been tested.</li>
            <li>Totals read every matching row and deep pages still sort, so both slow down as data grows.</li>
        </ul>
    </section>
    <section class="panel">
        <h2>Contributions</h2>
        <p>Codex wrote the first version and its verification report. Claude Code reviewed and optimized it and built these screens. Codex then added review decisions, job history and audited actions, and Claude Code polished the interface. Both are AI tools. The project owner set the goals and states that they reviewed the codebase on 2027-01-02.</p>
    </section>
    <?php
});
