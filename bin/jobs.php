<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/jobs.php';
try {
    $job=$argv[1] ?? ''; $result=runDemoJob(database(config(),'portfolio_ops_demo'),$job,'CLI');
    echo "Job {$result['id']} completed; processed {$result['processed']}.\n";
} catch (Throwable $e) { fwrite(STDERR,"Job failed; check configuration and job history.\n"); exit(1); }
