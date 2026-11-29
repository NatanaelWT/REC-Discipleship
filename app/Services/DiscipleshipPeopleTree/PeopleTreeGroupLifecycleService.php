<?php

namespace App\Services\DiscipleshipPeopleTree;

use App\Models\DiscipleshipGroup;
use App\Models\DiscipleshipGroupPerson;
use App\Models\Person;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

class PeopleTreeGroupLifecycleService
{
    public function __construct(
        private readonly PeopleTreeGroupLinksSynchronizer $linksSynchronizer,
    ) {}

    public function leaveGroup(int $branchId, int $personId, int $groupId): ?string
    {
        if ($personId < 1) {
            return 'invalid_person';
        }
        if ($groupId < 1) {
            return 'missing_group';
        }

        return DB::transaction(function () use ($branchId, $personId, $groupId): ?string {
            $person = Person::query()
                ->whereKey($personId)
                ->lockForUpdate()
                ->first(['id', 'branch_id']);
            if (! $person instanceof Person) {
                return 'invalid_person';
            }

            $isLeading = DiscipleshipGroupPerson::query()
                ->where('branch_id', $branchId)
                ->where('person_id', $personId)
                ->where('role', '!=', 'member')
                ->where('status', 'active')
                ->whereNull('ended_on')
                ->lockForUpdate()
                ->exists();
            if ($isLeading) {
                return 'in_use';
            }

            $activeMembership = DiscipleshipGroupPerson::query()
                ->where('branch_id', $branchId)
                ->where('discipleship_group_id', $groupId)
                ->where('person_id', $personId)
                ->where('role', 'member')
                ->where('status', 'active')
                ->whereNull('ended_on')
                ->lockForUpdate()
                ->orderBy('id')
                ->first();
            if (! $activeMembership instanceof DiscipleshipGroupPerson) {
                if ((int) $person->branch_id !== $branchId) {
                    $referencedInBranch = DiscipleshipGroupPerson::query()
                        ->where('branch_id', $branchId)
                        ->where('person_id', $personId)
                        ->exists();
                    if (! $referencedInBranch) {
                        return 'invalid_person';
                    }
                }

                return 'not_in_group';
            }

            $activeMembership->forceFill([
                'ended_on' => today_date(),
                'status' => 'closed',
                'end_reason' => 'left_group',
            ])->save();

            return null;
        });
    }

    public function archivePerson(int $branchId, int $personId): ?string
    {
        if ($personId < 1) {
            return 'invalid_person';
        }

        return DB::transaction(function () use ($branchId, $personId): ?string {
            $person = Person::query()
                ->where('branch_id', $branchId)
                ->whereKey($personId)
                ->lockForUpdate()
                ->first();
            if ($person instanceof Person) {
                $person->forceFill(['status' => 'inactive'])->save();
            }

            $activeLinks = DiscipleshipGroupPerson::query()
                ->where('branch_id', $branchId)
                ->where('person_id', $personId)
                ->where('status', 'active')
                ->whereNull('ended_on')
                ->lockForUpdate()
                ->get();

            $today = today_date();
            foreach ($activeLinks as $link) {
                $link->forceFill([
                    'ended_on' => $today,
                    'status' => 'closed',
                    'end_reason' => 'person_archived',
                ])->save();
            }

            return null;
        });
    }

    public function completeGroup(int $branchId, int $groupId): ?string
    {
        if ($groupId < 1) {
            return 'invalid_group';
        }

        return DB::transaction(function () use ($branchId, $groupId): ?string {
            $group = DiscipleshipGroup::query()
                ->where('branch_id', $branchId)
                ->whereKey($groupId)
                ->lockForUpdate()
                ->first();
            if (! $group instanceof DiscipleshipGroup) {
                return 'invalid_group';
            }
            if (strtolower(trim((string) $group->status)) !== 'active') {
                return 'group_not_active';
            }

            $group->forceFill(['status' => 'completed'])->save();

            $activeLinks = DiscipleshipGroupPerson::query()
                ->where('branch_id', $branchId)
                ->where('discipleship_group_id', $groupId)
                ->where('status', 'active')
                ->whereNull('ended_on')
                ->lockForUpdate()
                ->get();

            $today = today_date();
            foreach ($activeLinks as $link) {
                $link->forceFill([
                    'ended_on' => $today,
                    'status' => 'closed',
                    'end_reason' => 'group_completed',
                ])->save();
            }

            return null;
        });
    }

    public function reactivateGroup(int $branchId, int $groupId): ?string
    {
        if ($groupId < 1) {
            return 'invalid_group';
        }

        return DB::transaction(function () use ($branchId, $groupId): ?string {
            $group = DiscipleshipGroup::query()
                ->where('branch_id', $branchId)
                ->whereKey($groupId)
                ->lockForUpdate()
                ->first();
            if (! $group instanceof DiscipleshipGroup) {
                return 'invalid_group';
            }
            if (strtolower(trim((string) $group->status)) !== 'completed') {
                return 'group_not_completed';
            }

            $hasChild = DiscipleshipGroup::query()
                ->where('branch_id', $branchId)
                ->where('id', '!=', $groupId)
                ->where(static function ($query) use ($groupId): void {
                    $query->where('parent_group_id', $groupId)
                        ->orWhere('source_group_id', $groupId);
                })
                ->lockForUpdate()
                ->exists();
            if ($hasChild) {
                return 'group_has_child';
            }

            $groupStage = discipleship_group_stage_value($group);
            $effectiveStage = $groupStage !== '' ? $groupStage : 'DG 1';

            $group->forceFill(['status' => 'active'])->save();

            $groupLinks = DiscipleshipGroupPerson::query()
                ->where('branch_id', $branchId)
                ->where('discipleship_group_id', $groupId)
                ->lockForUpdate()
                ->orderBy('id')
                ->get();

            $leadershipRows = $groupLinks->filter(
                static fn (DiscipleshipGroupPerson $row): bool => strtolower(trim((string) $row->role)) !== 'member',
            );
            $membershipRows = $groupLinks->filter(
                static fn (DiscipleshipGroupPerson $row): bool => strtolower(trim((string) $row->role)) === 'member',
            );

            $leaderId = 0;
            $assistantId = 0;
            $latestLeaderSort = '';
            $latestAssistantSort = '';
            foreach ($leadershipRows as $leadership) {
                $personId = (int) $leadership->person_id;
                if ($personId < 1) {
                    continue;
                }
                $role = strtolower(trim((string) $leadership->role));
                $sortDate = $this->periodSortKey($leadership);
                if ($role === 'co_leader' || $role === 'assistant') {
                    if ($assistantId < 1 || strcmp($sortDate, $latestAssistantSort) > 0) {
                        $assistantId = $personId;
                        $latestAssistantSort = $sortDate;
                    }
                } elseif ($leaderId < 1 || strcmp($sortDate, $latestLeaderSort) > 0) {
                    $leaderId = $personId;
                    $latestLeaderSort = $sortDate;
                }
            }

            $leaderRestoreRow = null;
            $assistantRestoreRow = null;
            foreach ($leadershipRows as $leadership) {
                if (trim((string) $leadership->end_reason) !== 'group_completed') {
                    continue;
                }
                $personId = (int) $leadership->person_id;
                $role = strtolower(trim((string) $leadership->role));
                $sortDate = $this->periodSortKey($leadership);
                if (($role === 'co_leader' || $role === 'assistant') && $personId === $assistantId) {
                    if ($assistantRestoreRow === null || strcmp($sortDate, $latestAssistantSort) >= 0) {
                        $assistantRestoreRow = $leadership;
                    }

                    continue;
                }
                if ($role !== 'co_leader' && $role !== 'assistant' && $personId === $leaderId) {
                    if ($leaderRestoreRow === null || strcmp($sortDate, $latestLeaderSort) >= 0) {
                        $leaderRestoreRow = $leadership;
                    }
                }
            }

            if ($leaderRestoreRow instanceof DiscipleshipGroupPerson) {
                $leaderRestoreRow->forceFill([
                    'ended_on' => null,
                    'status' => 'active',
                    'end_reason' => null,
                ])->save();
            }
            if ($assistantRestoreRow instanceof DiscipleshipGroupPerson) {
                $assistantRestoreRow->forceFill([
                    'ended_on' => null,
                    'status' => 'active',
                    'end_reason' => null,
                ])->save();
            }
            $this->linksSynchronizer->syncLeaderships($branchId, $groupId, $leaderId, $assistantId);

            $completedMemberIds = $membershipRows
                ->filter(static fn (DiscipleshipGroupPerson $row): bool => trim((string) $row->end_reason) === 'group_completed' && (int) $row->person_id > 0)
                ->pluck('person_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            $busyPersonIds = $completedMemberIds === []
                ? []
                : array_fill_keys(
                    DiscipleshipGroupPerson::query()
                        ->where('branch_id', $branchId)
                        ->where('discipleship_group_id', '!=', $groupId)
                        ->whereIn('person_id', $completedMemberIds)
                        ->where('role', 'member')
                        ->where('status', 'active')
                        ->whereNull('ended_on')
                        ->lockForUpdate()
                        ->pluck('person_id')
                        ->map(static fn ($id): int => (int) $id)
                        ->all(),
                    true,
                );

            /** @var array<int, DiscipleshipGroupPerson> $restoreMembershipRows */
            $restoreMembershipRows = [];
            /** @var array<int, string> $restoreMembershipSorts */
            $restoreMembershipSorts = [];
            foreach ($membershipRows as $membership) {
                $personId = (int) $membership->person_id;
                if ($personId < 1 || trim((string) $membership->end_reason) !== 'group_completed') {
                    continue;
                }
                if (isset($busyPersonIds[$personId])) {
                    continue;
                }
                $sortDate = $this->periodSortKey($membership);
                if (! isset($restoreMembershipRows[$personId]) || strcmp($sortDate, $restoreMembershipSorts[$personId]) >= 0) {
                    $restoreMembershipRows[$personId] = $membership;
                    $restoreMembershipSorts[$personId] = $sortDate;
                }
            }

            $restoreMemberIds = [];
            foreach ($restoreMembershipRows as $personId => $membershipRow) {
                $membershipRow->forceFill([
                    'ended_on' => null,
                    'status' => 'active',
                    'end_reason' => null,
                    'stage' => $effectiveStage,
                ])->save();
                $restoreMemberIds[] = $personId;
            }
            $this->linksSynchronizer->syncMemberships($branchId, $groupId, $restoreMemberIds, $effectiveStage);

            return null;
        });
    }

    private function periodSortKey(DiscipleshipGroupPerson $row): string
    {
        foreach ([$row->ended_on, $row->started_on, $row->updated_at] as $value) {
            if ($value instanceof DateTimeInterface) {
                return $value->format('Y-m-d');
            }
            $text = trim((string) $value);
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }
}
