<?php

declare(strict_types=1);

require dirname(__DIR__) . '/config.php';

if (date_default_timezone_get() !== 'UTC') {
    fwrite(STDERR, "Timezone check failed\n");
    exit(1);
}
echo "UTC configuration check passed\n";
