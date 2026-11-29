<?php

namespace App\Services\DiscipleshipPeopleTree;

use App\Models\DiscipleshipGroup;
use App\Models\DiscipleshipGroupPerson;
use App\Models\Person;
use App\Services\Branches\BranchCatalog;
use Illuminate\Support\Facades\DB;

class PeopleTreeGroupWriter
{
    public function __construct(
        private readonly BranchCatalog $branches,
        private readonly PeopleTreeGroupLinksSynchronizer $linksSynchronizer,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok:bool,error?:string,group_id?:int}
     */
    public function save(int $branchId, array $payload): array
    {
        $idRaw = trim((string) ($payload['id'] ?? ''));
        $leaderRaw = trim((string) ($payload['leader_id'] ?? ''));
        $assistantRaw = trim((string) ($payload['assistant_id'] ?? ''));
        $parentGroupRaw = trim((string) ($payload['parent_group_id'] ?? ''));
        $stage = normalize_dg_progress_value((string) ($payload['progress'] ?? '')) ?: 'DG 1';
        $notes = trim((string) ($payload['notes'] ?? ''));

        if (($idRaw !== '' && ! ctype_digit($idRaw))
            || ! ctype_digit($leaderRaw)
            || ($assistantRaw !== '' && ! ctype_digit($assistantRaw))
            || ($parentGroupRaw !== '' && ! ctype_digit($parentGroupRaw))) {
            return ['ok' => false, 'error' => 'invalid_group'];
        }

        $groupId = $idRaw !== '' ? (int) $idRaw : 0;
        $leaderId = (int) $leaderRaw;
        $assistantId = $assistantRaw !== '' ? (int) $assistantRaw : 0;
        $parentGroupId = $parentGroupRaw !== '' ? (int) $parentGroupRaw : 0;
        if ($leaderId < 1) {
            return ['ok' => false, 'error' => 'invalid_group'];
        }
        if ($assistantId === $leaderId) {
            $assistantId = 0;
        }

        $memberIdsProvided = array_key_exists('member_ids', $payload);
        $memberIds = $this->parseMemberIds($payload['member_ids'] ?? []);
        if ($memberIds === null) {
            return ['ok' => false, 'error' => 'invalid_group'];
        }

        $allowedLeaderBranchIds = $this->allowedLeaderBranchIds($branchId);
        if ($allowedLeaderBranchIds === []) {
            return ['ok' => false, 'error' => 'invalid_group'];
        }

        return DB::transaction(function () use (
            $branchId,
            $groupId,
            $leaderId,
            $assistantId,
            $parentGroupId,
            $stage,
            $notes,
            $memberIdsProvided,
            $memberIds,
            $allowedLeaderBranchIds,
        ): array {
            $leaderCheckIds = $assistantId > 0 ? [$leaderId, $assistantId] : [$leaderId];
            $validLeaderCount = Person::query()
                ->whereIn('branch_id', $allowedLeaderBranchIds)
                ->where('status', 'active')
                ->whereIn('id', $leaderCheckIds)
                ->lockForUpdate()
                ->count();
            if ($validLeaderCount !== count($leaderCheckIds)) {
                return ['ok' => false, 'error' => 'invalid_group'];
            }

            if ($memberIds !== []) {
                $validMemberCount = Person::query()
                    ->where('branch_id', $branchId)
                    ->where('status', 'active')
                    ->whereIn('id', $memberIds)
                    ->lockForUpdate()
                    ->count();
                if ($validMemberCount !== count($memberIds)) {
                    return ['ok' => false, 'error' => 'invalid_group'];
                }
            }

            $parentGroup = null;
            if ($parentGroupId > 0) {
                $parentGroup = DiscipleshipGroup::query()
                    ->where('branch_id', $branchId)
                    ->whereKey($parentGroupId)
                    ->lockForUpdate()
                    ->first();
                if (! $parentGroup instanceof DiscipleshipGroup
                    || strtolower(trim((string) $parentGroup->status)) !== 'active') {
                    return ['ok' => false, 'error' => 'invalid_group'];
                }

                $parentActiveMemberIds = array_fill_keys(
                    DiscipleshipGroupPerson::query()
                        ->where('branch_id', $branchId)
                        ->where('discipleship_group_id', $parentGroupId)
                        ->where('role', 'member')
                        ->where('status', 'active')
                        ->whereNull('ended_on')
                        ->lockForUpdate()
                        ->pluck('person_id')
                        ->map(static fn ($id): int => (int) $id)
                        ->all(),
                    true,
                );
                foreach ($memberIds as $memberId) {
                    if (! isset($parentActiveMemberIds[$memberId])) {
                        return ['ok' => false, 'error' => 'invalid_group'];
                    }
                }

                $parentStage = discipleship_group_stage_value($parentGroup);
                if ($parentStage === 'DG 1') {
                    $stage = 'DG 2';
                } elseif ($parentStage === 'DG 2') {
                    $stage = 'DG 3';
                } else {
                    return ['ok' => false, 'error' => 'invalid_group'];
                }
            }

            $existing = null;
            if ($groupId > 0) {
                $existing = DiscipleshipGroup::query()
                    ->where('branch_id', $branchId)
                    ->whereKey($groupId)
                    ->lockForUpdate()
                    ->first();
                if (! $existing instanceof DiscipleshipGroup) {
                    return ['ok' => false, 'error' => 'invalid_group'];
                }
            }

            $isNewGroup = ! $existing instanceof DiscipleshipGroup;
            $today = today_date();

            if ($isNewGroup) {
                $group = DiscipleshipGroup::query()->create([
                    'branch_id' => $branchId,
                    'status' => 'active',
                    'stage' => $stage,
                    'parent_group_id' => $parentGroupId > 0 ? $parentGroupId : null,
                    'source_group_id' => $parentGroupId > 0 ? $parentGroupId : null,
                    'initiated_by_person_id' => $parentGroupId > 0 ? $leaderId : null,
                    'multiplied_at' => $parentGroupId > 0 ? $today : null,
                    'notes' => $notes !== '' ? $notes : null,
                ]);
            } else {
                $group = $existing;
                $updates = [
                    'status' => 'active',
                    'stage' => $stage,
                    'notes' => $notes !== '' ? $notes : null,
                ];
                if ($parentGroupId > 0) {
                    $updates['parent_group_id'] = $parentGroupId;
                    if ($group->source_group_id === null) {
                        $updates['source_group_id'] = $parentGroupId;
                        $updates['initiated_by_person_id'] = $leaderId;
                        $updates['multiplied_at'] = $today;
                    }
                }
                $group->forceFill($updates)->save();
            }

            $savedGroupId = (int) $group->getKey();
            $this->linksSynchronizer->syncLeaderships($branchId, $savedGroupId, $leaderId, $assistantId);

            if (! $memberIdsProvided && ! $isNewGroup) {
                $memberIds = DiscipleshipGroupPerson::query()
                    ->where('branch_id', $branchId)
                    ->where('discipleship_group_id', $savedGroupId)
                    ->where('role', 'member')
                    ->where('status', 'active')
                    ->whereNull('ended_on')
                    ->lockForUpdate()
                    ->pluck('person_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }
            $this->linksSynchronizer->syncMemberships($branchId, $savedGroupId, $memberIds, $stage);

            if ($parentGroup instanceof DiscipleshipGroup && $isNewGroup) {
                $parentGroup->forceFill(['status' => 'completed'])->save();

                $parentActiveLinks = DiscipleshipGroupPerson::query()
                    ->where('branch_id', $branchId)
                    ->where('discipleship_group_id', $parentGroupId)
                    ->where('status', 'active')
                    ->whereNull('ended_on')
                    ->lockForUpdate()
                    ->get();

                foreach ($parentActiveLinks as $link) {
                    $link->forceFill([
                        'ended_on' => $today,
                        'status' => 'closed',
                        'end_reason' => 'continued_to_child_group',
                    ])->save();
                }
            }

            return ['ok' => true, 'group_id' => $savedGroupId];
        });
    }

    /**
     * @return list<int>|null
     */
    private function parseMemberIds(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return [];
        }

        $ids = [];
        foreach ($raw as $value) {
            $text = trim((string) $value);
            if ($text === '') {
                continue;
            }
            if (! ctype_digit($text) || (int) $text < 1) {
                return null;
            }
            $ids[(int) $text] = (int) $text;
        }

        return array_values($ids);
    }

    /** @return list<int> */
    private function allowedLeaderBranchIds(int $branchId): array
    {
        if ($this->branches->isInactiveId($branchId)) {
            return [$branchId];
        }

        return array_values(array_filter(array_map(
            static fn (array $option): int => (int) ($option['id'] ?? 0),
            $this->branches->options(),
        )));
    }
}
