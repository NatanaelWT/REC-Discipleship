<?php

namespace App\Services\Auth;

use App\Models\LoginAttempt;
use Carbon\CarbonImmutable;

class LoginAttemptLimiter
{
    private const WINDOW_SECONDS = 600;
    private const MAX_ATTEMPTS = 5;
    private const LOCK_SECONDS = 900;
    private const RETENTION_SECONDS = 172800;

    public function waitSeconds(string $ip, CarbonImmutable $now, string $username = ''): int
    {
        $this->prune($now);

        $attempt = $this->find($ip, $username);
        if (! $attempt instanceof LoginAttempt || $attempt->locked_until_at === null) {
            return 0;
        }

        if ($attempt->locked_until_at->lessThanOrEqualTo($now)) {
            return 0;
        }

        return max(0, (int) $now->diffInSeconds($attempt->locked_until_at, false));
    }

    public function clear(string $ip, string $username = ''): void
    {
        LoginAttempt::query()->where('attempt_key', $this->key($ip, $username))->delete();
    }

    public function registerFailure(string $ip, CarbonImmutable $now, string $username = ''): int
    {
        $this->prune($now);

        $attempt = $this->find($ip, $username);
        $count = max(0, (int) ($attempt?->failed_attempt_count ?? 0));
        $windowStartedAt = $attempt?->window_started_at !== null
            ? CarbonImmutable::parse($attempt->window_started_at)
            : null;
        $lockedUntilAt = $attempt?->locked_until_at !== null
            ? CarbonImmutable::parse($attempt->locked_until_at)
            : null;

        if ($lockedUntilAt !== null && $lockedUntilAt->greaterThan($now)) {
            $attempt->forceFill(['last_attempted_at' => $now])->save();

            return max(0, (int) $now->diffInSeconds($lockedUntilAt, false));
        }

        if ($windowStartedAt === null || $now->diffInSeconds($windowStartedAt, true) > self::WINDOW_SECONDS) {
            $count = 0;
            $windowStartedAt = $now;
        }

        $count++;
        if ($count >= self::MAX_ATTEMPTS) {
            $lockedUntilAt = $now->addSeconds(self::LOCK_SECONDS);
            $count = 0;
            $windowStartedAt = $now;
        } else {
            $lockedUntilAt = null;
        }

        LoginAttempt::query()->updateOrCreate(
            ['attempt_key' => $this->key($ip, $username)],
            [
                'failed_attempt_count' => $count,
                'window_started_at' => $windowStartedAt,
                'locked_until_at' => $lockedUntilAt,
                'last_attempted_at' => $now,
            ],
        );

        return $lockedUntilAt !== null ? max(0, (int) $now->diffInSeconds($lockedUntilAt, false)) : 0;
    }

    private function find(string $ip, string $username = ''): ?LoginAttempt
    {
        return LoginAttempt::query()->where('attempt_key', $this->key($ip, $username))->first();
    }

    private function prune(CarbonImmutable $now): void
    {
        $cutoff = $now->subSeconds(self::RETENTION_SECONDS);

        LoginAttempt::query()
            ->where(static function ($query) use ($cutoff): void {
                $query->where(static function ($empty): void {
                    $empty->whereNull('window_started_at')
                        ->whereNull('locked_until_at')
                        ->whereNull('last_attempted_at');
                })->orWhere(static function ($expired) use ($cutoff): void {
                    $expired->where(static function ($query) use ($cutoff): void {
                        $query->whereNull('window_started_at')
                            ->orWhere('window_started_at', '<', $cutoff);
                    })->where(static function ($query) use ($cutoff): void {
                        $query->whereNull('locked_until_at')
                            ->orWhere('locked_until_at', '<', $cutoff);
                    })->where(static function ($query) use ($cutoff): void {
                        $query->whereNull('last_attempted_at')
                            ->orWhere('last_attempted_at', '<', $cutoff);
                    });
                });
            })
            ->delete();
    }

    private function key(string $ip, string $username = ''): string
    {
        $normalizedUsername = strtolower(trim($username));
        $normalizedIp = trim($ip);

        return hash('sha256', $normalizedUsername !== '' ? $normalizedUsername.'|'.$normalizedIp : $normalizedIp);
    }
}
