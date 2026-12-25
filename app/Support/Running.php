<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/** Do the two background programs run? Without them pages wait forever, and nobody would know why. */
class Running
{
    private static int $told = 0;

    /** The queue worker says that it is there: between jobs often, and before a job for as long as the job may take. */
    public static function worker(int $seconds = 90): void
    {
        if ($seconds > 90 || time() - self::$told > 20) {
            self::$told = $seconds > 90 ? 0 : time();
            Cache::put('running-worker', true, $seconds);
        }
    }

    public static function scheduler(): void
    {
        Cache::put('running-scheduler', true, 300);
    }

    /** What to tell an owner or admin, or null when all is well. */
    public static function problem(): ?string
    {
        if (config('queue.default') === 'sync') {
            return null;
        }
        $off = array_keys(array_filter([
            'the background worker (writes and publishes pages, checks websites)' => ! Cache::has('running-worker'),
            'the scheduler (daily sheets, weekly checks, reports)' => ! Cache::has('running-scheduler'),
        ]));

        return $off ? 'Not running on the server: '.implode(' and ', $off).'. Work waits until it is started.' : null;
    }
}
