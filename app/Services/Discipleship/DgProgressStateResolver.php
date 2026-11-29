<?php

namespace App\Services\Discipleship;

use App\Models\DiscipleshipGroupPerson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class DgProgressStateResolver
{
    /** @var list<string> */
    public const COMPLETION_REASONS = [
        'continued_to_child_group',
        'group_completed',
        'stage_transition',
        'manual_completion',
    ];

    /**
     * @return list<string>
     */
    public static function manualStagesForRank(int $rank): array
    {
        return match ($rank) {
            1 => ['DG 1', 'DG 2', 'DG 3'],
            2 => ['DG 2', 'DG 3'],
            default => ['DG 3'],
        };
    }

    public static function completionReasonsSql(): string
    {
        return implode(', ', array_map(
            static fn (string $reason): string => "'".str_replace("'", "''", $reason)."'",
            self::COMPLETION_REASONS,
        ));
    }

    public static function membershipCompletionConditionSql(string $alias, int $rank): string
    {
        $reasons = self::completionReasonsSql();

        return match ($rank) {
            1 => "({$alias}.stage IN ('DG 2', 'DG 3') OR ({$alias}.stage = 'DG 1' AND {$alias}.end_reason IN ({$reasons})))",
            2 => "({$alias}.stage = 'DG 3' OR ({$alias}.stage = 'DG 2' AND {$alias}.end_reason IN ({$reasons})))",
            default => "({$alias}.stage = 'DG 3' AND {$alias}.end_reason IN ({$reasons}))",
        };
    }

    public static function completedStageExistsSql(
        string $personIdColumn,
        string $branchIdColumn,
        int $rank,
        string $groupAlias = 'completion_gp',
        string $manualAlias = 'completion_manual',
    ): string {
        $membershipCondition = self::membershipCompletionConditionSql($groupAlias, $rank);
        $manualStages = implode(', ', array_map(
            static fn (string $stage): string => "'".str_replace("'", "''", $stage)."'",
            self::manualStagesForRank($rank),
        ));

        return "(EXISTS (
            SELECT 1 FROM keanggotaan_kelompok_dg AS {$groupAlias}
            WHERE {$groupAlias}.person_id = {$personIdColumn}
              AND {$groupAlias}.branch_id = {$branchIdColumn}
              AND {$groupAlias}.role = 'member'
              AND {$membershipCondition}
        ) OR EXISTS (
            SELECT 1 FROM dg_manual AS {$manualAlias}
            WHERE {$manualAlias}.person_id = {$personIdColumn}
              AND {$manualAlias}.branch_id = {$branchIdColumn}
              AND {$manualAlias}.stage IN ({$manualStages})
        ))";
    }

    public static function applyCompletedStageFilter(
        Builder $query,
        string $personIdColumn,
        string $branchIdColumn,
        int $rank,
    ): void {
        $query->where(static function (Builder $completion) use ($personIdColumn, $branchIdColumn, $rank): void {
            $completion->whereExists(static function ($subquery) use ($personIdColumn, $branchIdColumn, $rank): void {
                $subquery->selectRaw('1')->from('keanggotaan_kelompok_dg as filter_gp')
                    ->whereColumn('filter_gp.person_id', $personIdColumn)
                    ->whereColumn('filter_gp.branch_id', $branchIdColumn)
                    ->where('filter_gp.role', 'member')
                    ->where(function ($condition) use ($rank): void {
                        if ($rank === 1) {
                            $condition->whereIn('filter_gp.stage', ['DG 2', 'DG 3'])
                                ->orWhere(fn ($q) => $q->where('filter_gp.stage', 'DG 1')->whereIn('filter_gp.end_reason', self::COMPLETION_REASONS));
                        } elseif ($rank === 2) {
                            $condition->where('filter_gp.stage', 'DG 3')
                                ->orWhere(fn ($q) => $q->where('filter_gp.stage', 'DG 2')->whereIn('filter_gp.end_reason', self::COMPLETION_REASONS));
                        } else {
                            $condition->where('filter_gp.stage', 'DG 3')->whereIn('filter_gp.end_reason', self::COMPLETION_REASONS);
                        }
                    });
            });
            $stages = self::manualStagesForRank($rank);
            $completion->orWhereExists(static function ($subquery) use ($personIdColumn, $branchIdColumn, $stages): void {
                $subquery->selectRaw('1')->from('dg_manual as manual_journey')
                    ->whereColumn('manual_journey.person_id', $personIdColumn)
                    ->whereColumn('manual_journey.branch_id', $branchIdColumn)
                    ->whereIn('manual_journey.stage', $stages);
            });
        });
    }

    /**
     * @param  Collection<int, DiscipleshipGroupPerson>  $links
     * @return array{
     *     filters:array<int, string>,
     *     steps:array<int, array{
     *         label:string,
     *         state:string,
     *         state_label:string,
     *         is_complete:bool,
     *         is_active:bool,
     *         is_recorded:bool
     *     }>,
     *     summary:string
     * }
     */
    public function resolve(Collection $links): array
    {
        $filters = [];
        $steps = [];
        $currentStage = '';
        $highestCompletedStage = '';

        foreach ([1 => 'DG 1', 2 => 'DG 2', 3 => 'DG 3'] as $rank => $stage) {
            $active = $links->contains(static fn (DiscipleshipGroupPerson $row): bool => $row->role === 'member'
                && $row->stage === $stage
                && $row->status === 'active'
                && $row->ended_on === null);
            $completed = $this->completedStage($links, $rank);
            $recorded = $links->contains(static fn (DiscipleshipGroupPerson $row): bool => $row->role === 'member'
                && $row->stage === $stage);

            $state = 'is-pending';
            $stateLabel = 'Belum';
            if ($completed) {
                $state = 'is-complete';
                $stateLabel = 'Selesai';
                $highestCompletedStage = $stage;
                $filters[] = 'complete_dg'.$rank;
            }
            if ($active) {
                $state = 'is-current';
                $stateLabel = 'Sedang';
                $currentStage = $stage;
                $filters[] = 'active_dg'.$rank;
            } elseif (! $completed && $recorded) {
                $state = 'is-stopped';
                $stateLabel = 'Terhenti';
            }

            $steps[] = [
                'label' => $stage,
                'state' => $state,
                'state_label' => $stateLabel,
                'is_complete' => $completed,
                'is_active' => $active,
                'is_recorded' => $recorded,
            ];
        }

        $summary = 'Belum memulai DG';
        if ($currentStage !== '') {
            $summary = 'Sedang menjalani '.$currentStage;
        } elseif ($highestCompletedStage !== '') {
            $summary = 'Terakhir menyelesaikan '.$highestCompletedStage;
        } elseif ($links->contains(static fn (DiscipleshipGroupPerson $row): bool => $row->role === 'member')) {
            $summary = 'Progres DG terhenti';
        }

        return [
            'filters' => array_values(array_unique($filters)),
            'steps' => $steps,
            'summary' => $summary,
        ];
    }

    /** @param Collection<int, DiscipleshipGroupPerson> $links */
    private function completedStage(Collection $links, int $rank): bool
    {
        return $links->contains(static function (DiscipleshipGroupPerson $row) use ($rank): bool {
            if ($row->role !== 'member') {
                return false;
            }

            $stageRank = match ($row->stage) {
                'DG 1' => 1,
                'DG 2' => 2,
                'DG 3' => 3,
                default => 0,
            };
            if ($stageRank > $rank) {
                return true;
            }

            return $stageRank === $rank && in_array($row->end_reason, self::COMPLETION_REASONS, true);
        });
    }
}
