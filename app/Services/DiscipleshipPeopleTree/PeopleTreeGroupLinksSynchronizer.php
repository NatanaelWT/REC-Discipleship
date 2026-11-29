<?php

namespace App\Services\DiscipleshipPeopleTree;

use App\Models\DiscipleshipGroupPerson;

class PeopleTreeGroupLinksSynchronizer
{
    public function syncLeaderships(int $branchId, int $groupId, int $leaderId, int $assistantId): void
    {
        $activeLeaderships = DiscipleshipGroupPerson::query()
            ->where('branch_id', $branchId)
            ->where('discipleship_group_id', $groupId)
            ->where('role', '!=', 'member')
            ->where('status', 'active')
            ->whereNull('ended_on')
            ->lockForUpdate()
            ->orderBy('id')
            ->get();

        $hasActiveLeader = false;
        $hasActiveAssistant = false;
        $today = today_date();

        foreach ($activeLeaderships as $leadership) {
            $currentPersonId = (int) $leadership->person_id;
            $role = strtolower(trim((string) $leadership->role));
            $isAssistantRole = $role === 'co_leader' || $role === 'assistant';
            $targetPersonId = $isAssistantRole ? $assistantId : $leaderId;

            if ($targetPersonId > 0 && $currentPersonId === $targetPersonId) {
                if ($isAssistantRole && ! $hasActiveAssistant) {
                    $hasActiveAssistant = true;

                    continue;
                }
                if (! $isAssistantRole && ! $hasActiveLeader) {
                    $hasActiveLeader = true;

                    continue;
                }
            }

            $leadership->forceFill([
                'ended_on' => $today,
                'status' => 'closed',
                'end_reason' => 'changed_leadership',
            ])->save();
        }

        if ($leaderId > 0 && ! $hasActiveLeader) {
            DiscipleshipGroupPerson::query()->create([
                'branch_id' => $branchId,
                'discipleship_group_id' => $groupId,
                'person_id' => $leaderId,
                'role' => 'leader',
                'stage' => null,
                'status' => 'active',
                'started_on' => $today,
                'ended_on' => null,
                'end_reason' => null,
            ]);
        }

        if ($assistantId > 0 && ! $hasActiveAssistant) {
            DiscipleshipGroupPerson::query()->create([
                'branch_id' => $branchId,
                'discipleship_group_id' => $groupId,
                'person_id' => $assistantId,
                'role' => 'co_leader',
                'stage' => null,
                'status' => 'active',
                'started_on' => $today,
                'ended_on' => null,
                'end_reason' => null,
            ]);
        }
    }

    /**
     * @param  array<int, int>  $memberIds
     */
    public function syncMemberships(int $branchId, int $groupId, array $memberIds, string $stage): void
    {
        $memberIds = array_values(array_unique(array_filter(array_map('intval', $memberIds), static fn (int $id): bool => $id > 0)));
        $targetMemberMap = array_fill_keys($memberIds, true);
        $normalizedStage = normalize_dg_progress_value($stage) ?: 'DG 1';

        $activeMemberships = DiscipleshipGroupPerson::query()
            ->where('branch_id', $branchId)
            ->where('discipleship_group_id', $groupId)
            ->where('role', 'member')
            ->where('status', 'active')
            ->whereNull('ended_on')
            ->lockForUpdate()
            ->orderBy('id')
            ->get();

        $keptPersonIds = [];
        $today = today_date();

        foreach ($activeMemberships as $membership) {
            $personId = (int) $membership->person_id;
            if (! isset($targetMemberMap[$personId])) {
                $membership->forceFill([
                    'ended_on' => $today,
                    'status' => 'closed',
                    'end_reason' => 'removed_from_group',
                ])->save();

                continue;
            }

            $currentStage = normalize_dg_progress_value((string) $membership->stage);
            if ($currentStage !== $normalizedStage) {
                $membership->forceFill([
                    'ended_on' => $today,
                    'status' => 'closed',
                    'end_reason' => 'stage_transition',
                ])->save();

                continue;
            }

            if (isset($keptPersonIds[$personId])) {
                $membership->forceFill([
                    'ended_on' => $today,
                    'status' => 'closed',
                    'end_reason' => 'removed_from_group',
                ])->save();

                continue;
            }

            $keptPersonIds[$personId] = true;
        }

        foreach ($memberIds as $personId) {
            if (isset($keptPersonIds[$personId])) {
                continue;
            }

            DiscipleshipGroupPerson::query()->create([
                'branch_id' => $branchId,
                'discipleship_group_id' => $groupId,
                'person_id' => $personId,
                'role' => 'member',
                'stage' => $normalizedStage,
                'status' => 'active',
                'started_on' => $today,
                'ended_on' => null,
                'end_reason' => null,
            ]);
        }
    }
}
