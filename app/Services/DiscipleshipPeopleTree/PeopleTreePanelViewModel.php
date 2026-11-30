<?php

namespace App\Services\DiscipleshipPeopleTree;

use Illuminate\Http\Request;

class PeopleTreePanelViewModel
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function build(array $data, Request $request): array
    {
        $centralReadOnly = is_effective_central_discipleship_readonly();
        $people = is_array($data['people'] ?? null) ? $data['people'] : [];
        $members = is_array($data['members'] ?? null) ? $data['members'] : [];
        $mskClasses = is_array($data['mskClasses'] ?? null) ? $data['mskClasses'] : [];
        $groups = is_array($data['groups'] ?? null) ? $data['groups'] : [];
        $discipleshipV2Model = is_array($data['discipleshipV2Model'] ?? null) ? $data['discipleshipV2Model'] : [];
        $progressOptions = is_array($data['progressOptions'] ?? null) ? $data['progressOptions'] : ['DG 1', 'DG 2', 'DG 3'];
        $rootLeaderId = (string) ($data['rootLeaderId'] ?? 'virtual_injil');
        $rootLeaderName = (string) ($data['rootLeaderName'] ?? 'Injil');

        $branchRouteParams = current_user_branch_id() !== null
            ? ['branch_id' => current_user_branch_id()]
            : [];
        $rawUrls = is_array($data['peopleTreeUrls'] ?? null) ? $data['peopleTreeUrls'] : [];
        $urls = [
            'save_person' => (string) ($rawUrls['save_person'] ?? route('discipleship.tree.people.save', $branchRouteParams)),
            'delete_person' => (string) ($rawUrls['delete_person'] ?? route('discipleship.tree.people.delete', $branchRouteParams)),
            'save_group' => (string) ($rawUrls['save_group'] ?? route('discipleship.tree.groups.save', $branchRouteParams)),
            'delete_group' => (string) ($rawUrls['delete_group'] ?? route('discipleship.tree.groups.delete', ['group' => '__id__'] + $branchRouteParams)),
            'move_person_group' => (string) ($rawUrls['move_person_group'] ?? route('discipleship.tree.groups.move', $branchRouteParams)),
            'leave_person_group' => (string) ($rawUrls['leave_person_group'] ?? route('discipleship.tree.groups.leave', $branchRouteParams)),
            'complete_group' => (string) ($rawUrls['complete_group'] ?? route('discipleship.tree.groups.complete', $branchRouteParams)),
            'reactivate_group' => (string) ($rawUrls['reactivate_group'] ?? route('discipleship.tree.groups.reactivate', $branchRouteParams)),
            'export_dot' => (string) ($rawUrls['export_dot'] ?? route('discipleship.tree.export-dot', $branchRouteParams)),
            'person_detail' => (string) ($rawUrls['person_detail'] ?? route('discipleship.tree.people.detail', ['person' => '__id__'] + $branchRouteParams)),
            'group_detail' => (string) ($rawUrls['group_detail'] ?? route('discipleship.tree.groups.detail', ['group' => '__id__'] + $branchRouteParams)),
        ];

        $peopleSorted = $people;
        usort($peopleSorted, static fn (array $a, array $b): int => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));

        $leaderCandidatesSorted = is_array($data['leaderCandidates'] ?? null) ? $data['leaderCandidates'] : $people;
        usort($leaderCandidatesSorted, static fn (array $a, array $b): int => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));

        $completedMskSorted = completed_msk_person_sources($mskClasses);
        usort($completedMskSorted, static fn (array $a, array $b): int => strcasecmp((string) ($a['full_name'] ?? ''), (string) ($b['full_name'] ?? '')));

        $memberToPersonId = [];
        foreach ($people as $personRow) {
            if (! is_array($personRow)) {
                continue;
            }
            $personRowId = trim((string) ($personRow['id'] ?? ''));
            $personMemberId = trim((string) ($personRow['member_id'] ?? ''));
            if ($personRowId === '' || $personMemberId === '' || isset($memberToPersonId[$personMemberId])) {
                continue;
            }
            $memberToPersonId[$personMemberId] = $personRowId;
        }

        $peopleById = index_by_id($people);
        $treeRootConfigs = [];
        $branchRootConfigByCode = [];
        $selectedCentralBranch = null;
        if ($centralReadOnly) {
            $selectedCentralBranch = isset($data['centralSelectedBranch'])
                ? normalize_central_recap_branch((string) $data['centralSelectedBranch'])
                : central_recap_selected_branch();
            foreach (central_recap_branch_options() as $branchOption) {
                $branchCode = normalize_central_recap_branch((string) ($branchOption['code'] ?? 'all'));
                if ($branchCode === 'all') {
                    continue;
                }
                if ($selectedCentralBranch !== 'all' && $branchCode !== $selectedCentralBranch) {
                    continue;
                }
                $branchLabel = trim((string) ($branchOption['label'] ?? strtoupper($branchCode))) ?: strtoupper($branchCode);
                $branchRootId = $rootLeaderId.'__'.$branchCode;
                $branchRootConfig = [
                    'id' => $branchRootId,
                    'branch_code' => $branchCode,
                    'branch_label' => $branchLabel,
                ];
                $treeRootConfigs[] = $branchRootConfig;
                $branchRootConfigByCode[$branchCode] = $branchRootConfig;
                $peopleById[$branchRootId] = [
                    'id' => $branchRootId,
                    'name' => $branchLabel,
                    'phone' => '',
                    'role' => 'Leader',
                    'notes' => 'Akar pemuridan cabang '.$branchLabel,
                    'kampus' => '',
                    'jurusan' => '',
                    'pekerjaan' => '',
                    'parent_ids' => [],
                    'branch_code' => $branchCode,
                    'branch_label' => $branchLabel,
                ];
            }
        }
        if ($treeRootConfigs === []) {
            $treeRootConfigs[] = [
                'id' => $rootLeaderId,
                'branch_code' => normalize_user_branch(current_user_branch()),
                'branch_label' => $rootLeaderName,
            ];
            $peopleById[$rootLeaderId] = [
                'id' => $rootLeaderId,
                'name' => $rootLeaderName,
                'phone' => '',
                'role' => 'Leader',
                'notes' => 'Pemimpin utama',
                'kampus' => '',
                'jurusan' => '',
                'pekerjaan' => '',
                'parent_ids' => [],
            ];
        }

        $sourceGroupBranchById = [];
        foreach (($discipleshipV2Model['discipleship_groups'] ?? []) as $sourceGroupRow) {
            if (! is_array($sourceGroupRow)) {
                continue;
            }
            $sourceGroupId = trim((string) ($sourceGroupRow['id'] ?? ''));
            if ($sourceGroupId !== '') {
                $sourceGroupBranchById[$sourceGroupId] = normalize_user_branch((string) ($sourceGroupRow['branch_code'] ?? ''));
            }
        }

        $treeGroups = build_people_tree_group_rows($discipleshipV2Model, $peopleById);
        $groupAssignedPersonIds = [];
        $leaderContextRootByPersonId = [];
        $groupsByLeader = [];
        foreach ($treeGroups as $groupRow) {
            if (! is_array($groupRow)) {
                continue;
            }
            $groupLeaderId = trim((string) ($groupRow['leader_id'] ?? ''));
            $groupId = trim((string) ($groupRow['id'] ?? ''));
            $groupBranchCode = $centralReadOnly && $groupId !== '' ? (string) ($sourceGroupBranchById[$groupId] ?? '') : '';
            if ($centralReadOnly && $groupLeaderId !== '' && $groupBranchCode !== '' && isset($branchRootConfigByCode[$groupBranchCode])) {
                $leaderContextRootByPersonId[$groupLeaderId] = (string) ($branchRootConfigByCode[$groupBranchCode]['id'] ?? '');
            }
            if ($groupLeaderId !== '') {
                $groupsByLeader[$groupLeaderId][] = $groupRow;
            }
            $groupMemberIds = $groupRow['member_ids'] ?? [];
            if (! is_array($groupMemberIds)) {
                continue;
            }
            foreach ($groupMemberIds as $groupMemberIdRaw) {
                $groupMemberId = trim((string) $groupMemberIdRaw);
                if ($groupMemberId !== '') {
                    $groupAssignedPersonIds[$groupMemberId] = true;
                }
            }
        }

        $childrenMap = [];
        foreach ($people as $personRow) {
            if (! is_array($personRow)) {
                continue;
            }
            $personRowId = trim((string) ($personRow['id'] ?? ''));
            if ($personRowId === '') {
                continue;
            }
            $personBranchCode = normalize_user_branch((string) ($personRow['branch_code'] ?? current_user_branch()));
            $rootParentId = $rootLeaderId;
            if ($centralReadOnly) {
                $contextRootId = trim((string) ($leaderContextRootByPersonId[$personRowId] ?? ''));
                $branchRootConfig = $contextRootId !== '' && isset($peopleById[$contextRootId])
                    ? ['id' => $contextRootId]
                    : ($branchRootConfigByCode[$personBranchCode] ?? null);
                if (! is_array($branchRootConfig)) {
                    continue;
                }
                $rootParentId = (string) ($branchRootConfig['id'] ?? $rootLeaderId);
            }
            $parentIds = get_parent_ids($personRow);
            $primaryParent = trim((string) ($parentIds[0] ?? ''));
            if (
                $centralReadOnly
                && $primaryParent !== ''
                && (
                    ! isset($peopleById[$primaryParent])
                    || normalize_user_branch((string) ($peopleById[$primaryParent]['branch_code'] ?? '')) !== $personBranchCode
                )
                && ! isset($leaderContextRootByPersonId[$personRowId])
            ) {
                $primaryParent = '';
            }
            if ($primaryParent === '') {
                if (isset($groupAssignedPersonIds[$personRowId])) {
                    continue;
                }
                $primaryParent = $rootParentId;
            }
            $childrenMap[$primaryParent][] = $personRow;
        }

        $dotExportBranch = normalize_user_branch(current_user_branch());
        $dotExportDisabled = false;
        if ($centralReadOnly) {
            $dotExportBranch = $selectedCentralBranch ?? central_recap_selected_branch();
            $dotExportDisabled = $dotExportBranch === 'all';
        }

        $editGroupOptions = [];
        $groupUpgradeSources = [];
        if (! $centralReadOnly) {
            $editGroupOptions = $this->buildEditGroupOptions($groups, $peopleById);
            $groupUpgradeSources = $this->buildGroupUpgradeSources($discipleshipV2Model, $peopleById);
        }

        return [
            'centralReadOnly' => $centralReadOnly,
            'urls' => $urls,
            'errorAlert' => $this->resolveErrorAlert($request, $rootLeaderName),
            'successAlerts' => $this->resolveSuccessAlerts($request),
            'editId' => (string) $request->query('edit', ''),
            'rootLeaderId' => $rootLeaderId,
            'progressOptions' => $progressOptions,
            'completedMskPlaceholder' => '- Pilih Peserta MSK 12/12 -',
            'peopleSorted' => $peopleSorted,
            'leaderCandidatesSorted' => $leaderCandidatesSorted,
            'completedMskSorted' => $completedMskSorted,
            'memberToPersonId' => $memberToPersonId,
            'peopleById' => $peopleById,
            'treeRootConfigs' => $treeRootConfigs,
            'childrenMap' => $childrenMap,
            'groupsByLeader' => $groupsByLeader,
            'membersById' => index_by_id($members),
            'dotExportBranch' => $dotExportBranch,
            'dotExportDisabled' => $dotExportDisabled,
            'editGroupOptions' => $editGroupOptions,
            'groupUpgradeSources' => $groupUpgradeSources,
        ];
    }

    private function resolveErrorAlert(Request $request, string $rootLeaderName): ?string
    {
        $error = (string) $request->query('error', '');
        if ($error === '') {
            return null;
        }

        if ($error === 'member_in_group') {
            $conflict = trim((string) $request->query('conflict', ''));

            return $conflict !== ''
                ? 'Anggota sudah bergabung di kelompok lain: '.$conflict.'.'
                : 'Anggota sudah bergabung di kelompok lain.';
        }

        if ($error === 'reserved_name') {
            return 'Nama "'.$rootLeaderName.'" sudah dipakai sebagai leader utama.';
        }

        $moveErrors = [
            'same_group',
            'invalid_source_group',
            'invalid_target_group',
            'target_group_inactive',
            'target_group_stage_mismatch',
            'member_not_in_source_group',
        ];
        if (in_array($error, $moveErrors, true)) {
            return 'Perpindahan kelompok tidak valid. Muat ulang halaman lalu pilih kelompok aktif lain.';
        }

        $messages = [
            'in_use' => 'Orang masih memimpin kelompok aktif.',
            'missing_parent' => 'Pilih leader kelompok terlebih dahulu.',
            'invalid_parent' => 'Leader kelompok tidak valid.',
            'missing_member' => 'Pilih peserta MSK terlebih dahulu.',
            'invalid_member' => 'Data peserta MSK tidak valid.',
            'member_exists' => 'Peserta MSK sudah terdaftar di DG.',
            'member_not_complete' => 'Peserta MSK harus sudah menyelesaikan 12 sesi.',
            'leader_cannot_join_own_group' => 'Leader tidak dapat menjadi anggota kelompok sendiri.',
            'missing_person_name' => 'Nama peserta DG wajib diisi.',
            'invalid_person' => 'Data peserta DG tidak valid.',
            'invalid_group' => 'Data kelompok tidak valid.',
            'dot_export_branch_required' => 'Pilih satu cabang terlebih dahulu sebelum export DOT.',
            'dot_export_failed' => 'Export DOT gagal dibuat.',
            'missing_group' => 'Tambah anggota harus melalui kelompok.',
            'root_locked' => 'Leader utama tidak bisa dihapus.',
            'not_in_group' => 'Orang tersebut tidak sedang berada di kelompok yang dipilih.',
            'group_not_active' => 'DG ini sudah tidak aktif atau sudah selesai.',
            'group_not_completed' => 'Hanya DG yang berstatus selesai yang bisa diaktifkan kembali.',
            'group_has_child' => 'DG ini sudah memiliki DG lanjutan sehingga tidak bisa diaktifkan kembali.',
        ];

        return $messages[$error] ?? null;
    }

    /**
     * @return array<int, string>
     */
    private function resolveSuccessAlerts(Request $request): array
    {
        $map = [
            'left_group' => 'Orang berhasil dikeluarkan dari DG tersebut dan tetap tersedia untuk bergabung ke DG lain.',
            'person_archived' => 'Data anggota berhasil dinonaktifkan dari pohon aktif. Riwayat pemuridannya tetap tersimpan.',
            'group_completed' => 'DG berhasil ditandai selesai dan sekarang sudah tidak aktif lagi.',
            'group_deleted' => 'Kelompok beserta jurnal dan hubungannya berhasil dihapus. Data orang tetap tersimpan.',
            'group_reactivated' => 'DG berhasil diaktifkan kembali.',
            'member_moved' => 'Anggota berhasil dipindahkan. Riwayat kelompok sebelumnya tetap tersimpan.',
        ];

        $alerts = [];
        foreach ($map as $key => $message) {
            if ($request->query->has($key)) {
                $alerts[] = $message;
            }
        }

        return $alerts;
    }

    /**
     * @param  array<int, array<string, mixed>>  $groups
     * @param  array<string, array<string, mixed>>  $peopleById
     * @return array<int, array{id: string, leader_id: string, label: string}>
     */
    private function buildEditGroupOptions(array $groups, array $peopleById): array
    {
        $options = [];
        foreach ($groups as $existingGroup) {
            if (! is_array($existingGroup)) {
                continue;
            }
            $existingGroupId = trim((string) ($existingGroup['id'] ?? ''));
            if ($existingGroupId === '') {
                continue;
            }
            $existingGroupLeaderId = trim((string) ($existingGroup['leader_id'] ?? ''));
            $existingGroupLeader = trim((string) ($existingGroup['leader_name'] ?? ''));
            $existingGroupProgress = trim((string) ($existingGroup['progress'] ?? ''));
            $existingMemberIds = $existingGroup['member_ids'] ?? [];
            $existingMemberFirstNames = [];
            if (is_array($existingMemberIds)) {
                foreach ($existingMemberIds as $existingMemberId) {
                    $existingMemberId = trim((string) $existingMemberId);
                    if ($existingMemberId === '' || ! isset($peopleById[$existingMemberId])) {
                        continue;
                    }
                    $existingMemberName = trim((string) ($peopleById[$existingMemberId]['name'] ?? ''));
                    if ($existingMemberName === '') {
                        continue;
                    }
                    $parts = preg_split('/\s+/', $existingMemberName) ?: [];
                    $firstName = trim((string) ($parts[0] ?? ''));
                    if ($firstName !== '') {
                        $existingMemberFirstNames[] = $firstName;
                    }
                }
            }
            $existingMemberLabel = $existingMemberFirstNames !== [] ? implode(', ', $existingMemberFirstNames) : '-';
            $options[] = [
                'id' => $existingGroupId,
                'leader_id' => $existingGroupLeaderId,
                'label' => $existingGroupLeader.' | '.$existingGroupProgress.' | '.$existingMemberLabel,
            ];
        }

        return $options;
    }

    /**
     * @param  array<string, mixed>  $discipleshipV2Model
     * @param  array<string, array<string, mixed>>  $peopleById
     * @return array<int, array<string, mixed>>
     */
    private function buildGroupUpgradeSources(array $discipleshipV2Model, array $peopleById): array
    {
        $membershipsByGroupId = [];
        foreach (($discipleshipV2Model['group_memberships'] ?? []) as $membershipRecord) {
            if (! is_array($membershipRecord)) {
                continue;
            }
            $groupId = trim((string) ($membershipRecord['group_id'] ?? ''));
            if ($groupId !== '') {
                $membershipsByGroupId[$groupId][] = $membershipRecord;
            }
        }

        $leadershipsByGroupId = [];
        foreach (($discipleshipV2Model['group_leaderships'] ?? []) as $leadershipRecord) {
            if (! is_array($leadershipRecord)) {
                continue;
            }
            $groupId = trim((string) ($leadershipRecord['group_id'] ?? ''));
            if ($groupId !== '') {
                $leadershipsByGroupId[$groupId][] = $leadershipRecord;
            }
        }

        $sources = [];
        foreach (($discipleshipV2Model['discipleship_groups'] ?? []) as $groupRecord) {
            if (! is_array($groupRecord)) {
                continue;
            }
            $existingGroupId = trim((string) ($groupRecord['id'] ?? ''));
            if ($existingGroupId === '') {
                continue;
            }
            $existingGroupProgress = discipleship_group_stage_value($groupRecord) ?: 'DG 1';
            $existingGroupName = trim((string) ($groupRecord['name'] ?? ''))
                ?: discipleship_group_display_label(['progress' => $existingGroupProgress]);
            $existingGroupStatus = strtolower(trim((string) ($groupRecord['status'] ?? 'active')));

            $leaderName = '-';
            $latestLeaderSort = '';
            foreach (($leadershipsByGroupId[$existingGroupId] ?? []) as $leadershipRecord) {
                if (! is_array($leadershipRecord)) {
                    continue;
                }
                $leaderPersonId = trim((string) ($leadershipRecord['leader_person_id'] ?? ''));
                if ($leaderPersonId === '' || ! isset($peopleById[$leaderPersonId])) {
                    continue;
                }
                $sortDate = trim((string) ($leadershipRecord['end_date'] ?? ''))
                    ?: (trim((string) ($leadershipRecord['start_date'] ?? ''))
                    ?: trim((string) ($leadershipRecord['updated_at'] ?? $leadershipRecord['created_at'] ?? '')));
                if ($latestLeaderSort !== '' && $sortDate !== '' && strcmp($sortDate, $latestLeaderSort) < 0) {
                    continue;
                }
                $leaderName = trim((string) ($peopleById[$leaderPersonId]['name'] ?? '')) ?: '-';
                $latestLeaderSort = $sortDate;
            }

            $memberRows = [];
            $memberNameParts = [];
            $seenMemberIds = [];
            foreach (($membershipsByGroupId[$existingGroupId] ?? []) as $membershipRecord) {
                if (! is_array($membershipRecord)) {
                    continue;
                }
                $existingMemberId = trim((string) ($membershipRecord['person_id'] ?? ''));
                if ($existingMemberId === '' || isset($seenMemberIds[$existingMemberId]) || ! isset($peopleById[$existingMemberId])) {
                    continue;
                }
                $existingMemberName = trim((string) ($peopleById[$existingMemberId]['name'] ?? ''));
                if ($existingMemberName === '') {
                    continue;
                }
                $seenMemberIds[$existingMemberId] = true;
                $memberRows[] = [
                    'id' => $existingMemberId,
                    'name' => $existingMemberName,
                ];
                $pieces = preg_split('/\s+/', $existingMemberName) ?: [];
                $firstName = trim((string) ($pieces[0] ?? ''));
                if ($firstName !== '') {
                    $memberNameParts[] = $firstName;
                }
            }

            $normalizedProgress = normalize_dg_progress_value($existingGroupProgress) ?: 'DG 1';
            $sources[] = [
                'id' => $existingGroupId,
                'name' => $existingGroupName,
                'leader_name' => $leaderName,
                'progress' => $existingGroupProgress,
                'status' => $existingGroupStatus,
                'status_label' => in_array($existingGroupStatus, ['completed', 'inactive', 'archived', 'closed', 'finished'], true) ? 'Nonaktif' : 'Aktif',
                'member_rows' => $memberRows,
                'member_label' => $memberNameParts !== [] ? implode(', ', $memberNameParts) : '-',
                'payload_json' => json_encode([
                    'group_id' => $existingGroupId,
                    'progress' => $normalizedProgress,
                    'status' => $existingGroupStatus,
                    'members' => $memberRows,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}',
            ];
        }

        usort($sources, static fn (array $left, array $right): int => strcasecmp((string) ($left['leader_name'] ?? ''), (string) ($right['leader_name'] ?? '')));

        return $sources;
    }
}
