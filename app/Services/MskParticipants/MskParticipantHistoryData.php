<?php

namespace App\Services\MskParticipants;

use App\Models\DiscipleshipGroup;
use App\Models\DiscipleshipGroupPerson;
use App\Models\Person;
use App\Support\DiscipleshipPersonProfile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MskParticipantHistoryData
{
    public function hasActiveDgConnection(int $personId): bool
    {
        if ($personId < 1) {
            return false;
        }

        return DiscipleshipGroupPerson::query()
            ->where('person_id', $personId)
            ->whereNotNull('discipleship_group_id')
            ->where('status', 'active')
            ->whereNull('ended_on')
            ->exists();
    }

    /**
     * @param  array<int, array<string, mixed>>  $participants
     * @param  array<int, int>  $branchIds
     * @return array<string, array<string, mixed>>
     */
    public function forParticipants(array $participants, array $branchIds): array
    {
        $histories = [];
        $participantPersonIds = [];
        foreach ($participants as $participant) {
            $participantId = trim((string) ($participant['id'] ?? ''));
            if ($participantId === '') {
                continue;
            }
            $personId = (int) ($participant['member_id'] ?? 0);
            $histories[$participantId] = $this->emptyHistory($personId);
            if ($personId > 0) {
                $participantPersonIds[$participantId] = $personId;
            }
        }

        if ($participantPersonIds === [] || $branchIds === []) {
            return $histories;
        }

        $personIds = array_values(array_unique($participantPersonIds));
        $targetPeople = Person::query()
            ->whereIn('id', $personIds)
            ->get(['id', 'branch_id'])
            ->keyBy('id');
        $validPersonIds = $targetPeople->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        if ($validPersonIds === []) {
            return $histories;
        }

        $targetLinks = DiscipleshipGroupPerson::query()
            ->whereIn('branch_id', $branchIds)
            ->whereIn('person_id', $validPersonIds)
            ->get([
                'id', 'discipleship_group_id', 'person_id', 'role', 'stage', 'status',
                'started_on', 'ended_on', 'end_reason', 'created_at', 'updated_at',
            ]);
        $targetLinks = $targetLinks->merge($this->manualLinks($validPersonIds, $branchIds));
        $groupIds = $targetLinks->pluck('discipleship_group_id')->map(static fn ($id): int => (int) $id)->unique()->all();
        $groups = DiscipleshipGroup::query()
            ->whereIn('branch_id', $branchIds)
            ->whereIn('id', $groupIds)
            ->get(['id', 'stage'])
            ->keyBy('id');
        $allGroupLinks = $groupIds === []
            ? collect()
            : DiscipleshipGroupPerson::query()
                ->whereIn('branch_id', $branchIds)
                ->whereIn('discipleship_group_id', $groupIds)
                ->get([
                    'id', 'discipleship_group_id', 'person_id', 'role', 'stage', 'status',
                    'started_on', 'ended_on', 'end_reason', 'created_at', 'updated_at',
                ]);
        $relatedPersonIds = collect($validPersonIds)
            ->merge($allGroupLinks->pluck('person_id'))
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->all();
        $names = array_map(
            static fn (string $name): string => $name !== '' ? $name : '-',
            DiscipleshipPersonProfile::namesByPersonIds($relatedPersonIds),
        );

        $targetLinksByPerson = $targetLinks->groupBy(static fn (DiscipleshipGroupPerson $row): int => (int) $row->person_id);
        $allGroupLinksByGroup = $allGroupLinks->groupBy(static fn (DiscipleshipGroupPerson $row): int => (int) $row->discipleship_group_id);
        $validPersonIdMap = array_fill_keys($validPersonIds, true);

        foreach ($participantPersonIds as $participantId => $personId) {
            if (! isset($validPersonIdMap[$personId])) {
                continue;
            }
            $personLinks = $targetLinksByPerson->get($personId, collect());
            $histories[$participantId] = $this->history(
                $personId,
                $personLinks,
                $groups,
                $allGroupLinksByGroup,
                $names,
                $this->externalContextBranchId($personId, $targetPeople, $branchIds),
            );
        }

        return $histories;
    }

    /**
     * Resolve one already-authorized participant without querying the person a
     * second time. This keeps on-demand detail fragments within their query
     * budget while preserving the same history shape as the batch reader.
     *
     * @param  array<string, mixed>  $participant
     * @param  array<int, int>  $branchIds
     * @return array<string, mixed>
     */
    public function forKnownParticipant(array $participant, array $branchIds, int $personBranchId): array
    {
        $personId = (int) ($participant['member_id'] ?? 0);
        $branchIds = array_values(array_unique(array_filter(array_map('intval', $branchIds))));
        if ($personId < 1 || $branchIds === []) {
            return $this->emptyHistory($personId);
        }

        $allGroupLinks = DiscipleshipGroupPerson::query()
            ->whereIn('branch_id', $branchIds)
            ->whereIn('discipleship_group_id', function ($groups) use ($branchIds, $personId): void {
                $groups->select('person_groups.discipleship_group_id')
                    ->from('keanggotaan_kelompok_dg as person_groups')
                    ->whereIn('person_groups.branch_id', $branchIds)
                    ->where('person_groups.person_id', $personId)
                    ->whereNotNull('person_groups.discipleship_group_id');
            })
            ->get([
                'id', 'discipleship_group_id', 'person_id', 'role', 'stage', 'status',
                'started_on', 'ended_on', 'end_reason', 'created_at', 'updated_at',
            ]);
        $targetLinks = $allGroupLinks
            ->where('person_id', $personId)
            ->values()
            ->merge($this->manualLinks([$personId], $branchIds));
        $groupIds = $targetLinks->pluck('discipleship_group_id')
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->all();
        $groups = $groupIds === []
            ? collect()
            : DiscipleshipGroup::query()
                ->whereIn('branch_id', $branchIds)
                ->whereIn('id', $groupIds)
                ->get(['id', 'stage'])
                ->keyBy('id');
        $relatedPersonIds = collect([$personId])
            ->merge($allGroupLinks->pluck('person_id'))
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->all();
        $names = array_map(
            static fn (string $name): string => $name !== '' ? $name : '-',
            DiscipleshipPersonProfile::namesByPersonIds($relatedPersonIds),
        );
        $externalContextBranchId = count($branchIds) === 1
            && $personBranchId > 0
            && $branchIds[0] !== $personBranchId
                ? $branchIds[0]
                : 0;

        return $this->history(
            $personId,
            $targetLinks,
            $groups,
            $allGroupLinks->groupBy(static fn (DiscipleshipGroupPerson $row): int => (int) $row->discipleship_group_id),
            $names,
            $externalContextBranchId,
        );
    }

    /** @return array<string, mixed> */
    private function emptyHistory(int $personId): array
    {
        return [
            'linked' => false,
            'person_id' => $personId > 0 ? (string) $personId : '',
            'current_mentors' => [],
            'current_group_leaders' => [],
            'current_groups' => [],
            'current_stage' => '',
            'member_items' => [],
            'leader_items' => [],
            'is_external_context' => false,
        ];
    }

    /**
     * @param  Collection<int, Person>  $people
     * @param  array<int, int>  $branchIds
     */
    private function externalContextBranchId(int $personId, Collection $people, array $branchIds): int
    {
        $person = $people->get($personId);
        $personBranchId = $person instanceof Person ? (int) $person->branch_id : 0;
        $branchIds = array_values(array_unique(array_map(static fn (mixed $branchId): int => (int) $branchId, $branchIds)));

        return count($branchIds) === 1 && $personBranchId > 0 && $branchIds[0] !== $personBranchId
            ? $branchIds[0]
            : 0;
    }

    /**
     * @param  Collection<int, DiscipleshipGroupPerson>  $personLinks
     * @param  Collection<int, DiscipleshipGroup>  $groups
     * @param  Collection<int, Collection<int, DiscipleshipGroupPerson>>  $allGroupLinksByGroup
     * @param  array<int, string>  $names
     * @return array<string, mixed>
     */
    private function history(
        int $personId,
        Collection $personLinks,
        Collection $groups,
        Collection $allGroupLinksByGroup,
        array $names,
        int $externalContextBranchId,
    ): array {
        $currentGroupLeaders = [];
        $currentGroups = [];
        $currentStage = '';
        $memberItems = [];
        $leaderItems = [];

        foreach ($this->timelineLinks($personLinks) as $link) {
            $isManual = trim((string) ($link->source ?? '')) === 'manual';
            $groupId = (int) $link->discipleship_group_id;
            $group = $groups->get($groupId);
            $stage = normalize_dg_progress_value((string) ($link->stage ?? $group?->stage));
            $active = $this->isActive($link->status, $link->ended_on);
            $role = strtolower(trim((string) $link->role));
            $groupLinks = $allGroupLinksByGroup->get($groupId, collect());
            $labelLeader = $isManual
                ? null
                : $groupLinks
                    ->filter(static fn (DiscipleshipGroupPerson $row): bool => strtolower((string) $row->role) !== 'member')
                    ->sortByDesc(fn (DiscipleshipGroupPerson $row): string => ($this->isActive($row->status, $row->ended_on) ? '1' : '0').(string) ($row->updated_at ?? ''))
                    ->first();
            $groupName = $isManual
                ? 'Riwayat manual DG'
                : discipleship_group_display_label([
                    'progress' => $stage,
                    'leader_name' => $labelLeader ? ($names[(int) $labelLeader->person_id] ?? '') : '',
                ]);

            if ($role === 'member') {
                if ($active) {
                    $currentGroups[] = $groupName;
                    if ($labelLeader) {
                        $leaderName = trim((string) ($names[(int) $labelLeader->person_id] ?? ''));
                        if ($leaderName !== '') {
                            $currentGroupLeaders[] = $leaderName;
                        }
                    }
                    if ($this->stageRank($stage) > $this->stageRank($currentStage)) {
                        $currentStage = $stage;
                    }
                } elseif ($isManual && $this->stageRank($stage) > $this->stageRank($currentStage)) {
                    $currentStage = $stage;
                }
                $memberItems[] = [
                    'title' => $isManual ? ('Selesai '.($stage !== '' ? $stage : 'DG').' manual') : $groupName,
                    'stage' => $stage,
                    'role' => $isManual ? 'Manual' : 'Anggota',
                    'leader' => $labelLeader ? ($names[(int) $labelLeader->person_id] ?? '') : '',
                    'active' => $active,
                    'date' => $this->dateLabel($link->started_on, $link->ended_on),
                    'note' => $this->reasonLabel((string) $link->end_reason),
                    'sort_date' => (string) ($link->ended_on ?? $link->started_on ?? $link->updated_at ?? ''),
                ];

                continue;
            }

            $memberNames = $groupLinks
                ->filter(static fn (DiscipleshipGroupPerson $row): bool => strtolower((string) $row->role) === 'member')
                ->map(fn (DiscipleshipGroupPerson $row): string => $names[(int) $row->person_id] ?? '-')
                ->filter(static fn (string $name): bool => $name !== '-')->unique()->values()->all();
            $leaderItems[] = [
                'title' => $groupName,
                'stage' => $stage,
                'role' => $role === 'co_leader' ? 'Pendamping' : 'Pemimpin',
                'active' => $active,
                'date' => $this->dateLabel($link->started_on, $link->ended_on),
                'note' => $this->reasonLabel((string) $link->end_reason),
                'members' => $memberNames,
                'sort_date' => (string) ($link->ended_on ?? $link->started_on ?? $link->updated_at ?? ''),
            ];
        }

        $sort = function (array $left, array $right): int {
            $active = ((int) ($right['active'] ?? 0)) <=> ((int) ($left['active'] ?? 0));
            if ($active !== 0) {
                return $active;
            }

            $date = strcmp((string) ($right['sort_date'] ?? ''), (string) ($left['sort_date'] ?? ''));
            if ($date !== 0) {
                return $date;
            }

            $stage = $this->stageRank((string) ($right['stage'] ?? '')) <=> $this->stageRank((string) ($left['stage'] ?? ''));
            if ($stage !== 0) {
                return $stage;
            }

            return strcmp((string) ($right['title'] ?? ''), (string) ($left['title'] ?? ''));
        };
        usort($memberItems, $sort);
        usort($leaderItems, $sort);

        return [
            'linked' => true,
            'person_id' => (string) $personId,
            'current_mentors' => array_values(array_unique($currentGroupLeaders)),
            'current_group_leaders' => array_values(array_unique($currentGroupLeaders)),
            'current_groups' => array_values(array_unique($currentGroups)),
            'current_stage' => $currentStage,
            'member_items' => $memberItems,
            'leader_items' => $leaderItems,
            'is_external_context' => $externalContextBranchId > 0,
        ];
    }

    private function isActive(mixed $status, mixed $endDate): bool
    {
        return strtolower(trim((string) $status)) === 'active' && trim((string) $endDate) === '';
    }

    /**
     * @param  Collection<int, DiscipleshipGroupPerson>  $personLinks
     * @return Collection<int, DiscipleshipGroupPerson>
     */
    private function timelineLinks(Collection $personLinks): Collection
    {
        $activeMemberByGroup = [];
        foreach ($personLinks as $link) {
            if (! $this->isGroupMembershipLink($link) || ! $this->isActive($link->status, $link->ended_on)) {
                continue;
            }

            $key = $this->membershipGroupKey($link);
            if (! isset($activeMemberByGroup[$key]) || $this->compareMembershipRecency($link, $activeMemberByGroup[$key]) > 0) {
                $activeMemberByGroup[$key] = $link;
            }
        }

        if ($activeMemberByGroup === []) {
            return $personLinks->values();
        }

        return $personLinks
            ->filter(function (DiscipleshipGroupPerson $link) use ($activeMemberByGroup): bool {
                if (! $this->isGroupMembershipLink($link)) {
                    return true;
                }

                $activeLink = $activeMemberByGroup[$this->membershipGroupKey($link)] ?? null;

                return $activeLink === null || $this->sameTimelineLink($link, $activeLink);
            })
            ->values();
    }

    private function isGroupMembershipLink(DiscipleshipGroupPerson $link): bool
    {
        return trim((string) ($link->source ?? '')) !== 'manual'
            && strtolower(trim((string) $link->role)) === 'member'
            && (int) $link->discipleship_group_id > 0
            && (int) $link->person_id > 0;
    }

    private function membershipGroupKey(DiscipleshipGroupPerson $link): string
    {
        return (string) ((int) $link->person_id).'|'.(string) ((int) $link->discipleship_group_id);
    }

    private function compareMembershipRecency(DiscipleshipGroupPerson $left, DiscipleshipGroupPerson $right): int
    {
        foreach (['started_on', 'updated_at', 'id'] as $field) {
            $comparison = $field === 'id'
                ? ((int) $left->id <=> (int) $right->id)
                : strcmp(trim((string) $left->{$field}), trim((string) $right->{$field}));
            if ($comparison !== 0) {
                return $comparison;
            }
        }

        return 0;
    }

    private function sameTimelineLink(DiscipleshipGroupPerson $left, DiscipleshipGroupPerson $right): bool
    {
        $leftId = trim((string) $left->id);
        $rightId = trim((string) $right->id);
        if ($leftId !== '' && $rightId !== '') {
            return $leftId === $rightId;
        }

        return $left === $right;
    }

    private function stageRank(string $stage): int
    {
        return match (normalize_dg_progress_value($stage)) {
            'DG 3' => 3,
            'DG 2' => 2,
            'DG 1' => 1,
            default => 0,
        };
    }

    private function dateLabel(mixed $startDate, mixed $endDate): string
    {
        $start = normalize_ymd_date((string) $startDate);
        $end = normalize_ymd_date((string) $endDate);
        if ($start === '' && $end === '') {
            return '-';
        }

        return ($start !== '' ? format_indo_date($start) : '-').' - '.($end !== '' ? format_indo_date($end) : 'Sekarang');
    }

    private function reasonLabel(string $reason): string
    {
        return match (trim($reason)) {
            'continued_to_child_group', 'group_completed' => 'Kelompok selesai',
            'stage_transition' => 'Transisi tahap',
            'manual_completion' => 'Ditandai selesai tanpa kelompok/pemimpin',
            'group_archived' => 'Kelompok diarsipkan',
            'left_group' => 'Keluar dari kelompok',
            'removed_from_group' => 'Dikeluarkan dari kelompok',
            'person_archived' => 'Data peserta diarsipkan',
            'moved_group' => 'Pindah kelompok',
            default => trim($reason),
        };
    }

    /** @param array<int, int> $personIds */
    private function manualLinks(array $personIds, array $branchIds): Collection
    {
        return DB::table('dg_manual')
            ->whereIn('branch_id', $branchIds)
            ->whereIn('person_id', $personIds)
            ->orderBy('id')
            ->get()
            ->map(static function (object $row): DiscipleshipGroupPerson {
                $model = new DiscipleshipGroupPerson;
                $model->forceFill([
                    'id' => -1 * (int) $row->id,
                    'discipleship_group_id' => null,
                    'person_id' => (int) $row->person_id,
                    'role' => 'member',
                    'stage' => normalize_dg_progress_value((string) $row->stage),
                    'status' => 'completed',
                    'started_on' => $row->completed_on,
                    'ended_on' => $row->completed_on,
                    'end_reason' => 'manual_completion',
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'source' => 'manual',
                ]);

                return $model;
            });
    }
}
