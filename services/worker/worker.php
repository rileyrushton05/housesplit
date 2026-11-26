<?php

require_once __DIR__ . '/shared/bootstrap.php';
require_once __DIR__ . '/src/BillingRepository.php';
require_once __DIR__ . '/src/Billing.php';

const HEARTBEAT_FILE    = '/tmp/worker-heartbeat';
const WAIT_SECONDS      = 5;
const RUN_EVERY_SECONDS = 60;
const RETRY_SECONDS     = 3;

function logLine(string $message): void
{
    echo date('c') . " worker: $message\n";  // stdout, so docker logs shows it
}

// new connection each run so it recovers if the db restarts, errors are logged not fatal
function runBilling(string $reason): void
{
    try {
        $billing = new Billing(new BillingRepository(Database::connect()));
        [$cyclesMade, $nowOverdue] = $billing->run(date('Y-m-d'));

        logLine("$reason: made $cyclesMade cycles, $nowOverdue payments now overdue");
    } catch (Throwable $error) {
        logLine("$reason failed: " . $error->getMessage());
    }
}

// k8s has no depends_on so redis might not be up yet, keep retrying
// (and touch the heartbeat so the liveness check doesn't kill it)
function connectToRedis(): Redis
{
    while (true) {
        touch(HEARTBEAT_FILE);

        try {
            return RedisClient::connect();
        } catch (Throwable $error) {
            logLine('waiting for redis: ' . $error->getMessage());
            sleep(RETRY_SECONDS);
        }
    }
}

$redis = connectToRedis();
logLine('started');

$lastRun = 0;

while (true) {
    // for healthcheck.php
    touch(HEARTBEAT_FILE);

    // wait up to WAIT_SECONDS for a job from core-api
    $job = $redis->brPop([Queue::RECALC], WAIT_SECONDS);

    // runs on a job or once a minute, safe to repeat since it only makes missing cycles
    if ($job) {
        runBilling("job {$job[1]}");
        $lastRun = time();
    } elseif (time() - $lastRun >= RUN_EVERY_SECONDS) {
        runBilling('scheduled run');
        $lastRun = time();
    }
}
