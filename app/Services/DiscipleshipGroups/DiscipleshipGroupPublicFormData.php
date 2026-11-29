<?php

namespace App\Services\DiscipleshipGroups;

use App\Models\DiscipleshipGroup;
use App\Models\DiscipleshipGroupPerson;
use App\Models\Person;

class DiscipleshipGroupPublicFormData
{
    /**
     * @return array{leaders: array<int, array<string, mixed>>, groups: array<int, array<string, mixed>>, group_map: array<int, array<string, mixed>>}
     */
    public function forBranch(string $branchCode): array
    {
        $branchCode = normalize_public_branch_code($branchCode);
        $branchId = $branchCode !== '' ? branch_id_from_slug($branchCode) : null;
        if ($branchCode === '' || $branchId === null) {
            return ['leaders' => [], 'groups' => [], 'group_map' => []];
        }

        $groupsById = [];
        $leadersById = [];

        $this->activeGroupsQuery($branchId)
            ->orderBy('stage')
            ->orderBy('id')
            ->get()
            ->each(function (DiscipleshipGroup $group) use ($branchCode, &$groupsById, &$leadersById): void {
                $row = $this->formatGroupRow($group, $branchCode);
                if ($row === null) {
                    return;
                }

                $leadersById[$row['leader_id']] ??= [
                    'id' => $row['leader_id'],
                    'name' => $row['leader_name'],
                ];
                $groupsById[$row['id']] = $row;
            });

        $leaders = array_values($leadersById);
        usort($leaders, static fn (array $a, array $b): int => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));

        $groups = array_values($groupsById);
        usort($groups, static function (array $a, array $b): int {
            $leaderCompare = strcasecmp((string) ($a['leader_name'] ?? ''), (string) ($b['leader_name'] ?? ''));
            if ($leaderCompare !== 0) {
                return $leaderCompare;
            }

            $groupCompare = strcasecmp((string) ($a['progress'] ?? ''), (string) ($b['progress'] ?? ''));
            if ($groupCompare !== 0) {
                return $groupCompare;
            }

            return strcmp((string) ($a['id'] ?? ''), (string) ($b['id'] ?? ''));
        });

        $groupMap = [];
        foreach ($groups as $groupRow) {
            $groupId = (int) ($groupRow['id'] ?? 0);
            if ($groupId > 0) {
                $groupMap[$groupId] = $groupRow;
            }
        }

        return [
            'leaders' => $leaders,
            'groups' => $groups,
            'group_map' => $groupMap,
        ];
    }

    public function branchHasActiveGroup(string $branchCode): bool
    {
        $branchCode = normalize_public_branch_code($branchCode);
        $branchId = $branchCode !== '' ? branch_id_from_slug($branchCode) : null;
        if ($branchId === null) {
            return false;
        }

        return DiscipleshipGroup::query()
            ->where('branch_id', $branchId)
            ->where('status', 'active')
            ->whereExists(static function ($query) use ($branchId): void {
                $query->selectRaw('1')
                    ->from('keanggotaan_kelompok_dg as gp')
                    ->join('orang as p', 'p.id', '=', 'gp.person_id')
                    ->whereColumn('gp.discipleship_group_id', 'kelompok_dg.id')
                    ->where('gp.branch_id', $branchId)
                    ->where('gp.role', '!=', 'member')
                    ->where('gp.status', 'active')
                    ->whereRaw("TRIM(COALESCE(p.full_name, '')) <> ''");
            })
            ->exists();
    }

    public function branchHasActiveLeader(string $branchCode, int $leaderId): bool
    {
        if ($leaderId < 1) {
            return false;
        }

        $branchCode = normalize_public_branch_code($branchCode);
        $branchId = $branchCode !== '' ? branch_id_from_slug($branchCode) : null;
        if ($branchId === null) {
            return false;
        }

        return DiscipleshipGroupPerson::query()
            ->from('keanggotaan_kelompok_dg as gp')
            ->join('kelompok_dg as g', 'g.id', '=', 'gp.discipleship_group_id')
            ->join('orang as p', 'p.id', '=', 'gp.person_id')
            ->where('gp.branch_id', $branchId)
            ->where('g.branch_id', $branchId)
            ->where('g.status', 'active')
            ->where('gp.person_id', $leaderId)
            ->where('gp.role', '!=', 'member')
            ->where('gp.status', 'active')
            ->whereRaw("TRIM(COALESCE(p.full_name, '')) <> ''")
            ->exists();
    }

    /**
     * Load only the single active group needed to validate a public submission.
     *
     * @return array<string, mixed>|null
     */
    public function groupForBranch(string $branchCode, int $groupId): ?array
    {
        if ($groupId < 1) {
            return null;
        }

        $branchCode = normalize_public_branch_code($branchCode);
        $branchId = $branchCode !== '' ? branch_id_from_slug($branchCode) : null;
        if ($branchCode === '' || $branchId === null) {
            return null;
        }

        $group = $this->activeGroupsQuery($branchId)
            ->whereKey($groupId)
            ->first();

        return $group instanceof DiscipleshipGroup
            ? $this->formatGroupRow($group, $branchCode)
            : null;
    }

    private function activeGroupsQuery(int $branchId)
    {
        return DiscipleshipGroup::query()
            ->select(['id', 'branch_id', 'status', 'stage'])
            ->with([
                'leaderships' => static fn ($query) => $query
                    ->select(['id', 'discipleship_group_id', 'person_id', 'role', 'status'])
                    ->where('status', 'active'),
                'leaderships.person:id,branch_id,full_name',
                'memberships' => static fn ($query) => $query
                    ->select(['id', 'discipleship_group_id', 'person_id', 'role', 'status'])
                    ->where('status', 'active'),
                'memberships.person:id,branch_id,full_name',
            ])
            ->where('branch_id', $branchId)
            ->where('status', 'active');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function formatGroupRow(DiscipleshipGroup $group, string $branchCode): ?array
    {
        $groupId = (int) $group->getKey();
        $leader = $this->leaderForGroup($group);
        if ($leader === null) {
            return null;
        }

        $leaderId = (int) $leader->getKey();
        $leaderName = trim((string) $leader->full_name);
        $leaderBranchCode = normalize_public_branch_code((string) $leader->branch_code);
        if ($leaderBranchCode !== '' && $leaderBranchCode !== $branchCode) {
            $leaderName = append_branch_suffix($leaderName, public_branch_label($leaderBranchCode));
        }
        if ($leaderId < 1 || $leaderName === '') {
            return null;
        }

        $members = $this->memberRows($group);
        $progress = discipleship_group_stage_value($group) ?: 'DG 1';
        $groupLabel = discipleship_group_display_label([
            'progress' => $progress,
            'leader_name' => $leaderName,
        ]);

        return [
            'id' => $groupId,
            'leader_id' => $leaderId,
            'leader_name' => $leaderName,
            'name' => $groupLabel,
            'label' => $groupLabel,
            'stage' => $progress,
            'progress' => $progress,
            'members' => $members,
        ];
    }

    private function leaderForGroup(DiscipleshipGroup $group): ?Person
    {
        $leaderships = $group->leaderships
            ->filter(static fn (object $leadership): bool => strtolower(trim((string) $leadership->status)) === 'active');

        $leader = $leaderships
            ->first(static fn (object $leadership): bool => strtolower(trim((string) $leadership->role)) === 'leader')
            ?? $leaderships->first();

        if (is_object($leader) && $leader->person instanceof Person) {
            return $leader->person;
        }

        $membershipLeader = $group->memberships
            ->filter(static fn (object $membership): bool => strtolower(trim((string) $membership->status)) === 'active')
            ->first(static fn (object $membership): bool => strtolower(trim((string) $membership->role)) === 'leader');

        return is_object($membershipLeader) && $membershipLeader->person instanceof Person
            ? $membershipLeader->person
            : null;
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function memberRows(DiscipleshipGroup $group): array
    {
        $members = [];
        foreach ($group->memberships as $membership) {
            if (! is_object($membership)) {
                continue;
            }

            if (strtolower(trim((string) $membership->status)) !== 'active') {
                continue;
            }

            if (! $membership->person instanceof Person) {
                continue;
            }

            $memberId = (int) $membership->person->getKey();
            $memberName = trim((string) $membership->person->full_name);
            if ($memberId < 1 || $memberName === '') {
                continue;
            }

            $members[$memberId] = [
                'id' => $memberId,
                'name' => $memberName,
            ];
        }

        $rows = array_values($members);
        usort($rows, static fn (array $a, array $b): int => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));

        return $rows;
    }
}
