<?php

namespace Tests\Feature;

use App\Services\Discipleship\DiscipleshipReadCache;
use Tests\TestCase;

class DiscipleshipReadCacheTest extends TestCase
{
    public function test_invalidating_one_branch_keeps_other_branch_cache_warm(): void
    {
        $cache = app(DiscipleshipReadCache::class);
        $branchOneBuilds = 0;
        $branchTwoBuilds = 0;

        $cache->remember('scope-test', [1], function () use (&$branchOneBuilds): int {
            return ++$branchOneBuilds;
        });
        $cache->remember('scope-test', [2], function () use (&$branchTwoBuilds): int {
            return ++$branchTwoBuilds;
        });
        $cache->invalidateBranches([1]);

        $cache->remember('scope-test', [1], function () use (&$branchOneBuilds): int {
            return ++$branchOneBuilds;
        });
        $cache->remember('scope-test', [2], function () use (&$branchTwoBuilds): int {
            return ++$branchTwoBuilds;
        });

        $this->assertSame(2, $branchOneBuilds);
        $this->assertSame(1, $branchTwoBuilds);
    }

    public function test_degraded_build_is_not_cached(): void
    {
        $cache = app(DiscipleshipReadCache::class);
        $builds = 0;

        $first = $cache->remember('degraded-test', [1], function () use ($cache, &$builds): string {
            $builds++;
            $cache->markDegraded();

            return 'fallback';
        });

        $second = $cache->remember('degraded-test', [1], function () use (&$builds): string {
            $builds++;

            return 'recovered';
        });

        $third = $cache->remember('degraded-test', [1], function () use (&$builds): string {
            $builds++;

            return 'should-not-run';
        });

        $this->assertSame('fallback', $first);
        $this->assertSame('recovered', $second);
        $this->assertSame('recovered', $third);
        $this->assertSame(2, $builds);
    }
}
