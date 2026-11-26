<?php

// docker HEALTHCHECK, exit 0 = healthy, 1 = unhealthy
require_once __DIR__ . '/bootstrap.php';

[, $status] = Health::check('healthcheck');
exit($status === 200 ? 0 : 1);
