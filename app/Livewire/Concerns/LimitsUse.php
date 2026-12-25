<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\RateLimiter;

/** For buttons that send mail or call other companies' servers. */
trait LimitsUse
{
    /** True when it was used too often; the person is told when to try again. */
    protected function tooOften(string $what, int $times, int $seconds, string|int|null $by = null): bool
    {
        $key = $what.'|'.($by ?? auth()->id());
        if (! RateLimiter::tooManyAttempts($key, $times)) {
            RateLimiter::hit($key, $seconds);

            return false;
        }
        $wait = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
        $this->dispatch('notify', message: 'That was a lot in a short time. Try again in '.($wait > 90 ? ceil($wait / 60).' hours' : $wait.' '.str('minute')->plural($wait)).'.');

        return true;
    }
}
