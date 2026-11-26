<?php

// docker HEALTHCHECK, unhealthy if the heartbeat file hasn't been touched recently
const HEARTBEAT_FILE  = '/tmp/worker-heartbeat';
const MAX_AGE_SECONDS = 30;

if (!file_exists(HEARTBEAT_FILE)) {
    exit(1);
}

$ageSeconds = time() - filemtime(HEARTBEAT_FILE);
exit($ageSeconds < MAX_AGE_SECONDS ? 0 : 1);
