<?php

namespace App\Services\DiscipleshipPeopleTree;

use App\Models\DgManualCompletion;
use App\Models\DiscipleshipGroup;
use App\Models\DiscipleshipGroupPerson;
use App\Models\Person;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PeopleTreePersonWriter
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok:bool,error?:string,person_id?:int,person_ids?:list<int>}
     */
    public function save(int $branchId, array $payload): array
    {
        $idRaw = trim((string) ($payload['id'] ?? ''));
        if ($idRaw !== '') {
            return $this->saveSingle($branchId, $payload);
        }

        $memberIds = $this->payloadMemberIds($payload);
        if ($memberIds === []) {
            return $this->saveExternal($branchId, $payload);
        }

        if (count($memberIds) === 1) {
            $singlePayload = $payload;
            $singlePayload['member_id'] = (string) $memberIds[0];
            unset($singlePayload['member_ids']);

            return $this->saveSingle($branchId, $singlePayload);
        }

        $createdPersonIds = [];
        $firstError = '';
        $skippedOnlyExists = true;
        foreach ($memberIds as $memberId) {
            $singlePayload = $payload;
            $singlePayload['member_id'] = (string) $memberId;
            unset($singlePayload['member_ids']);

            $result = $this->saveSingle($branchId, $singlePayload);
            if (! empty($result['ok'])) {
                $createdPersonId = (int) ($result['person_id'] ?? 0);
                if ($createdPersonId > 0) {
                    $createdPersonIds[] = $createdPersonId;
                }

                continue;
            }

            $errorCode = trim((string) ($result['error'] ?? 'save_failed'));
            if ($errorCode !== 'member_exists') {
                $skippedOnlyExists = false;
            }
            if ($firstError === '') {
                $firstError = $errorCode;
            }
        }

        if ($createdPersonIds !== []) {
            return [
                'ok' => true,
                'person_ids' => $createdPersonIds,
            ];
        }

        if ($skippedOnlyExists) {
            return ['ok' => false, 'error' => 'member_exists'];
        }

        return ['ok' => false, 'error' => $firstError !== '' ? $firstError : 'save_failed'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok:bool,error?:string,person_id?:int}
     */
    private function saveSingle(int $branchId, array $payload): array
    {
        $idRaw = trim((string) ($payload['id'] ?? ''));
        $memberIdRaw = trim((string) ($payload['member_id'] ?? ''));
        $groupIdRaw = trim((string) ($payload['group_id'] ?? ''));
        $notes = trim((string) ($payload['notes'] ?? ''));

        $editingId = ctype_digit($idRaw) ? (int) $idRaw : 0;
        $requestedMemberId = ctype_digit($memberIdRaw) ? (int) $memberIdRaw : 0;
        $groupId = ctype_digit($groupIdRaw) ? (int) $groupIdRaw : 0;
        if ($groupIdRaw !== '' && $groupId < 1) {
            return ['ok' => false, 'error' => 'invalid_group'];
        }

        $targetPersonId = $editingId > 0 ? $editingId : $requestedMemberId;
        if ($targetPersonId < 1) {
            return ['ok' => false, 'error' => 'member_not_complete'];
        }

        return DB::transaction(function () use ($branchId, $editingId, $targetPersonId, $groupId, $notes): array {
            $person = Person::query()
                ->where('branch_id', $branchId)
                ->whereKey($targetPersonId)
                ->lockForUpdate()
                ->first();
            if (! $person instanceof Person || ! msk_is_complete($person->toViewArray())) {
                return ['ok' => false, 'error' => 'member_not_complete'];
            }

            $personId = (int) $person->getKey();
            $personStatus = strtolower(trim((string) ($person->status ?? 'active')));

            if ($editingId < 1 && $personStatus === 'active' && $this->isReferencedInBranchTree($branchId, $personId)) {
                return ['ok' => false, 'error' => 'member_exists'];
            }

            if (trim((string) $person->full_name) === '') {
                return ['ok' => false, 'error' => 'invalid_member'];
            }

            $group = null;
            if ($groupId > 0) {
                $group = DiscipleshipGroup::query()
                    ->where('branch_id', $branchId)
                    ->whereKey($groupId)
                    ->lockForUpdate()
                    ->first();
                if (! $group instanceof DiscipleshipGroup) {
                    return ['ok' => false, 'error' => 'invalid_group'];
                }

                $isLeadingTargetGroup = DiscipleshipGroupPerson::query()
                    ->where('branch_id', $branchId)
                    ->where('discipleship_group_id', $groupId)
                    ->where('person_id', $personId)
                    ->where('role', '!=', 'member')
                    ->where('status', 'active')
                    ->whereNull('ended_on')
                    ->lockForUpdate()
                    ->exists();
                if ($isLeadingTargetGroup) {
                    return ['ok' => false, 'error' => 'leader_cannot_join_own_group'];
                }
            }

            $person->forceFill([
                'full_name' => (string) $person->full_name,
                'status' => 'active',
                'notes' => $notes !== '' ? $notes : null,
            ])->save();

            $activeMemberships = DiscipleshipGroupPerson::query()
                ->where('branch_id', $branchId)
                ->where('person_id', $personId)
                ->where('role', 'member')
                ->where('status', 'active')
                ->whereNull('ended_on')
                ->lockForUpdate()
                ->get();

            $today = today_date();
            $activeInTargetGroup = null;
            foreach ($activeMemberships as $membership) {
                if ($groupId > 0 && (int) $membership->discipleship_group_id === $groupId && $activeInTargetGroup === null) {
                    $activeInTargetGroup = $membership;

                    continue;
                }

                $membership->forceFill([
                    'ended_on' => $today,
                    'status' => 'closed',
                    'end_reason' => $groupId > 0 ? 'moved_group' : 'removed_from_group',
                ])->save();
            }

            if ($group instanceof DiscipleshipGroup) {
                $groupStage = discipleship_group_stage_value($group) ?: 'DG 1';
                if ($activeInTargetGroup instanceof DiscipleshipGroupPerson) {
                    $currentStage = normalize_dg_progress_value((string) $activeInTargetGroup->stage);
                    if ($currentStage !== $groupStage) {
                        $activeInTargetGroup->forceFill([
                            'ended_on' => $today,
                            'status' => 'closed',
                            'end_reason' => 'stage_transition',
                        ])->save();
                        $activeInTargetGroup = null;
                    }
                }

                if (! $activeInTargetGroup instanceof DiscipleshipGroupPerson) {
                    DiscipleshipGroupPerson::query()->create([
                        'branch_id' => $branchId,
                        'discipleship_group_id' => $groupId,
                        'person_id' => $personId,
                        'role' => 'member',
                        'stage' => $groupStage,
                        'status' => 'active',
                        'started_on' => $today,
                        'ended_on' => null,
                        'end_reason' => null,
                    ]);
                }
            }

            return ['ok' => true, 'person_id' => $personId];
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok:bool,error?:string,person_id?:int}
     */
    private function saveExternal(int $branchId, array $payload): array
    {
        $groupId = trim((string) ($payload['group_id'] ?? ''));
        $fullName = trim((string) ($payload['full_name'] ?? ''));
        $notes = trim((string) ($payload['notes'] ?? ''));

        if ($groupId !== '') {
            return ['ok' => false, 'error' => 'missing_member'];
        }
        if ($fullName === '') {
            return ['ok' => false, 'error' => 'missing_person_name'];
        }

        return DB::transaction(static function () use ($branchId, $fullName, $notes): array {
            $person = Person::query()->create([
                'branch_id' => $branchId,
                'full_name' => $fullName,
                'status' => 'active',
                'notes' => $notes !== '' ? $notes : null,
                'journey_bridge_status' => 'belum',
                'session_numbers' => [],
                'photos' => [],
            ]);

            return ['ok' => true, 'person_id' => (int) $person->getKey()];
        });
    }

    private function isReferencedInBranchTree(int $branchId, int $personId): bool
    {
        if (DiscipleshipGroupPerson::query()
            ->where('branch_id', $branchId)
            ->where('person_id', $personId)
            ->exists()) {
            return true;
        }

        if (DiscipleshipGroup::query()
            ->where('branch_id', $branchId)
            ->where('initiated_by_person_id', $personId)
            ->exists()) {
            return true;
        }

        if (Schema::hasTable('dg_manual') && DgManualCompletion::query()
            ->where('branch_id', $branchId)
            ->where('person_id', $personId)
            ->exists()) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<int>
     */
    private function payloadMemberIds(array $payload): array
    {
        $ids = [];
        $input = $payload['member_ids'] ?? [];
        if (is_array($input)) {
            foreach ($input as $value) {
                $raw = trim((string) $value);
                if (ctype_digit($raw) && (int) $raw > 0) {
                    $ids[(int) $raw] = (int) $raw;
                }
            }
        }

        $single = trim((string) ($payload['member_id'] ?? ''));
        if (ctype_digit($single) && (int) $single > 0) {
            $ids[(int) $single] = (int) $single;
        }

        return array_values($ids);
    }
}
