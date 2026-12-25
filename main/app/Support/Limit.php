<?php

namespace App\Support;

use Illuminate\Cache\RateLimiter;

/** Counts tries, for example wrong passwords. */
class Limit
{
    public function __construct(private RateLimiter $limiter) {}

    /**
     * Counts one try on every key. Returns null, or the minutes to wait when one of them is over its limit.
     *
     * @param  array<string, int>  $limits  key => tries allowed
     */
    public function hit(array $limits, int $seconds): ?int
    {
        foreach ($limits as $key => $max) {
            $this->limiter->hit($key, $seconds);
        }
        foreach ($limits as $key => $max) {
            if ($this->limiter->attempts($key) > $max) {
                return max(1, (int) ceil($this->limiter->availableIn($key) / 60));
            }
        }

        return null;
    }

    public function clear(string $key): void
    {
        $this->limiter->clear($key);
    }

    /** Takes one try back. */
    public function forgive(string $key, int $seconds): void
    {
        $this->limiter->decrement($key, $seconds);
    }
}
