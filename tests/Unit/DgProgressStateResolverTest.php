<?php

namespace Tests\Unit;

use App\Models\DiscipleshipGroupPerson;
use App\Services\Discipleship\DgProgressStateResolver;
use Tests\TestCase;

class DgProgressStateResolverTest extends TestCase
{
    public function test_leader_rows_do_not_mark_member_dg_stages_as_completed(): void
    {
        $leaderRow = new DiscipleshipGroupPerson;
        $leaderRow->forceFill([
            'role' => 'leader',
            'stage' => 'DG 3',
            'status' => 'completed',
            'end_reason' => 'group_completed',
        ]);

        $resolved = (new DgProgressStateResolver)->resolve(collect([$leaderRow]));

        $this->assertSame([], $resolved['filters']);
        $this->assertSame('Belum memulai DG', $resolved['summary']);
        foreach ($resolved['steps'] as $step) {
            $this->assertFalse($step['is_complete']);
            $this->assertFalse($step['is_active']);
            $this->assertSame('Belum', $step['state_label']);
        }
    }

    public function test_completed_stage_sql_always_filters_member_role_and_includes_manual_completion(): void
    {
        $sql = DgProgressStateResolver::completedStageExistsSql('people.id', 'people.branch_id', 1);

        $this->assertStringContainsString("completion_gp.role = 'member'", $sql);
        $this->assertStringContainsString("'manual_completion'", $sql);
        $this->assertStringContainsString('FROM dg_manual AS completion_manual', $sql);
    }
}
