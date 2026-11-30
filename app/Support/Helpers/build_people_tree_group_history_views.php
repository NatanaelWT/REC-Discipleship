<?php

function build_people_tree_group_history_views(array $model, array $peopleById, array $dgMeetingReports = []): array
{
    $groupsById = [];
    foreach (($model['discipleship_groups'] ?? []) as $groupRow) {
        if (! is_array($groupRow)) {
            continue;
        }
        $groupId = trim((string) ($groupRow['id'] ?? ''));
        if ($groupId === '') {
            continue;
        }
        $groupsById[$groupId] = $groupRow;
    }

    $membershipsByGroupId = [];
    foreach (($model['group_memberships'] ?? []) as $membershipRow) {
        if (! is_array($membershipRow)) {
            continue;
        }
        $groupId = trim((string) ($membershipRow['group_id'] ?? ''));
        if ($groupId === '') {
            continue;
        }
        $membershipsByGroupId[$groupId][] = $membershipRow;
    }

    $leadershipsByGroupId = [];
    foreach (($model['group_leaderships'] ?? []) as $leadershipRow) {
        if (! is_array($leadershipRow)) {
            continue;
        }
        $groupId = trim((string) ($leadershipRow['group_id'] ?? ''));
        if ($groupId === '') {
            continue;
        }
        $leadershipsByGroupId[$groupId][] = $leadershipRow;
    }

    $reportsByGroupId = [];
    foreach ($dgMeetingReports as $reportRow) {
        if (! is_array($reportRow)) {
            continue;
        }
        $groupId = trim((string) ($reportRow['group_id'] ?? ''));
        if ($groupId === '') {
            continue;
        }
        $reportsByGroupId[$groupId][] = $reportRow;
    }

    $personName = static function (string $personId) use ($peopleById): string {
        $label = trim((string) ($peopleById[$personId]['name'] ?? ''));

        return $label !== '' ? $label : '-';
    };
    $textLabel = static function (string $value, string $fallback = '-'): string {
        $value = trim($value);

        return $value !== '' ? ucwords(str_replace('_', ' ', $value)) : $fallback;
    };
    $groupStatusLabel = static function (string $status): string {
        $status = strtolower(trim($status));
        if ($status === 'completed') {
            return 'Selesai';
        }
        if ($status === 'archived' || $status === 'closed' || $status === 'inactive') {
            return 'Tidak Aktif';
        }

        return 'Aktif';
    };
    $reasonLabel = static function (string $reason): string {
        $reason = trim($reason);

        return match ($reason) {
            'continued_to_child_group' => 'Kelompok selesai, lanjut ke kelompok berikutnya',
            'group_archived' => 'Kelompok diarsipkan',
            'group_completed' => 'Kelompok selesai',
            'stage_transition' => 'Transisi tahap',
            'removed_from_group' => 'Dikeluarkan dari kelompok',
            'moved_group' => 'Pindah kelompok',
            'left_group' => 'Keluar dari kelompok',
            default => $reason !== '' ? ucwords(str_replace('_', ' ', $reason)) : '-',
        };
    };
    $compactDateLabel = static function (array $row): string {
        $startDate = normalize_ymd_date((string) ($row['start_date'] ?? ''));
        $endDate = normalize_ymd_date((string) ($row['end_date'] ?? ''));
        if ($startDate === '' && $endDate === '') {
            return '-';
        }
        $startLabel = $startDate !== '' ? format_short_indo_date($startDate) : '-';
        $endLabel = $endDate !== '' ? format_short_indo_date($endDate) : 'Sekarang';

        return $startDate !== '' && $endDate !== '' && $startDate === $endDate
            ? $startLabel
            : $startLabel.' - '.$endLabel;
    };
    $rosterMetaLabel = static function (array $parts): string {
        $filtered = [];
        foreach ($parts as $part) {
            $part = trim((string) $part);
            if ($part !== '') {
                $filtered[] = $part;
            }
        }

        return implode(' - ', $filtered);
    };
    $rosterSortToken = static function (array $row): string {
        $endDate = normalize_ymd_date((string) ($row['end_date'] ?? ''));
        $startDate = normalize_ymd_date((string) ($row['start_date'] ?? ''));
        $updatedAt = trim((string) ($row['updated_at'] ?? ''));
        $createdAt = trim((string) ($row['created_at'] ?? ''));
        $rowId = trim((string) ($row['id'] ?? ''));
        $rowId = ctype_digit($rowId) ? str_pad($rowId, 12, '0', STR_PAD_LEFT) : $rowId;

        return implode('|', [$endDate, $startDate, $updatedAt, $createdAt, $rowId]);
    };
    $dedupeRosterRows = static function (array $rows, string $personKey) use ($rosterSortToken): array {
        $selectedByPersonId = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $personId = trim((string) ($row[$personKey] ?? ''));
            if ($personId === '') {
                continue;
            }
            if (! isset($selectedByPersonId[$personId])) {
                $selectedByPersonId[$personId] = $row;
                continue;
            }
            $candidateActive = dgv2_is_current_period($row);
            $selectedActive = dgv2_is_current_period($selectedByPersonId[$personId]);
            if ($candidateActive && ! $selectedActive) {
                $selectedByPersonId[$personId] = $row;
                continue;
            }
            if ($candidateActive === $selectedActive && strcmp($rosterSortToken($row), $rosterSortToken($selectedByPersonId[$personId])) >= 0) {
                $selectedByPersonId[$personId] = $row;
            }
        }

        return array_values($selectedByPersonId);
    };
    $normalizeReportPersonNames = static function (mixed $value): array {
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return [];
            }
            $value = explode(',', $value);
        }
        if (! is_array($value)) {
            return [];
        }
        $names = [];
        foreach ($value as $row) {
            $name = is_array($row)
                ? trim((string) ($row['name'] ?? $row['full_name'] ?? $row['label'] ?? ''))
                : trim((string) $row);
            if ($name !== '' && ! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return $names;
    };
    $reportPersonNames = static function (mixed $personIds, mixed $fallbackNames = []) use ($personName, $normalizeReportPersonNames): string {
        $names = [];
        if (is_array($personIds)) {
            foreach ($personIds as $personId) {
                $personId = trim((string) $personId);
                if ($personId === '') {
                    continue;
                }
                $name = $personName($personId);
                if ($name !== '-' && ! in_array($name, $names, true)) {
                    $names[] = $name;
                }
            }
        }
        foreach ($normalizeReportPersonNames($fallbackNames) as $name) {
            if (! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return $names !== [] ? implode(', ', $names) : '-';
    };
    $isTruthy = static fn (mixed $value): bool => in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'ya'], true);
    $stagePillClass = static fn (string $stage): string => match (normalize_dg_progress_value($stage)) {
        'DG 1' => 'is-dg1',
        'DG 2' => 'is-dg2',
        'DG 3' => 'is-dg3',
        default => 'is-neutral',
    };

    $views = [];
    foreach ($groupsById as $groupId => $groupRow) {
        $groupStatus = strtolower(trim((string) ($groupRow['status'] ?? 'active')));
        $groupStage = discipleship_group_stage_value($groupRow) ?: 'DG 1';
        $groupNotes = trim((string) ($groupRow['notes'] ?? ''));

        $leadershipRows = $leadershipsByGroupId[$groupId] ?? [];
        usort($leadershipRows, static function (array $a, array $b): int {
            $dateA = trim((string) ($a['start_date'] ?? $a['created_at'] ?? ''));
            $dateB = trim((string) ($b['start_date'] ?? $b['created_at'] ?? ''));

            return $dateA !== $dateB
                ? strcmp($dateA, $dateB)
                : strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? ''));
        });

        $membershipRows = $membershipsByGroupId[$groupId] ?? [];
        usort($membershipRows, static function (array $a, array $b): int {
            $dateA = trim((string) ($a['start_date'] ?? $a['created_at'] ?? ''));
            $dateB = trim((string) ($b['start_date'] ?? $b['created_at'] ?? ''));

            return $dateA !== $dateB
                ? strcmp($dateA, $dateB)
                : strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? ''));
        });

        $leaderNames = [];
        foreach ($leadershipRows as $leadershipRow) {
            $leaderPersonId = trim((string) ($leadershipRow['leader_person_id'] ?? ''));
            if ($leaderPersonId === '') {
                continue;
            }
            $label = $personName($leaderPersonId);
            if ($label !== '-' && ! in_array($label, $leaderNames, true)) {
                $leaderNames[] = $label;
            }
        }

        $groupName = discipleship_group_display_label([
            'progress' => $groupStage,
            'leader_name' => $leaderNames[0] ?? '',
        ]);

        $leadershipItems = [];
        foreach ($dedupeRosterRows($leadershipRows, 'leader_person_id') as $leadershipRow) {
            $leaderPersonId = trim((string) ($leadershipRow['leader_person_id'] ?? ''));
            $role = $textLabel((string) ($leadershipRow['role'] ?? 'leader'));
            $isActive = dgv2_is_current_period($leadershipRow);
            $reasonChange = trim((string) ($leadershipRow['reason_change'] ?? ''));
            $leadershipItems[] = [
                'name' => $personName($leaderPersonId),
                'meta' => $rosterMetaLabel([$role, $isActive ? 'Aktif' : '', $compactDateLabel($leadershipRow)]),
                'note' => $reasonChange !== '' ? $reasonLabel($reasonChange) : '',
            ];
        }

        $membershipItems = [];
        foreach ($dedupeRosterRows($membershipRows, 'person_id') as $membershipRow) {
            $memberPersonId = trim((string) ($membershipRow['person_id'] ?? ''));
            $stage = normalize_dg_progress_value((string) ($membershipRow['stage'] ?? ''));
            $role = $textLabel((string) ($membershipRow['role'] ?? 'anggota'));
            $isActive = dgv2_is_current_period($membershipRow);
            $reasonEnd = trim((string) ($membershipRow['reason_end'] ?? ''));
            $membershipItems[] = [
                'name' => $personName($memberPersonId),
                'meta' => $rosterMetaLabel([$stage, $role, $isActive ? 'Masih aktif' : '', $compactDateLabel($membershipRow)]),
                'note' => $reasonEnd !== '' ? $reasonLabel($reasonEnd) : '',
            ];
        }

        $reportRows = $reportsByGroupId[$groupId] ?? [];
        usort($reportRows, static fn (array $a, array $b): int => strcmp((string) ($b['meeting_date'] ?? ''), (string) ($a['meeting_date'] ?? '')));
        $latestReport = $reportRows[0] ?? null;
        $latestReportDate = is_array($latestReport) ? normalize_ymd_date((string) ($latestReport['meeting_date'] ?? '')) : '';

        $reportItems = [];
        foreach ($reportRows as $reportRow) {
            $meetingDate = normalize_ymd_date((string) ($reportRow['meeting_date'] ?? ''));
            $progress = normalize_dg_progress_value((string) ($reportRow['group_progress'] ?? ''));
            $absentNames = $reportPersonNames($reportRow['absent_member_ids'] ?? [], $reportRow['absent_member_names'] ?? []);
            $meditationSharerNames = $reportPersonNames($reportRow['meditation_sharer_ids'] ?? [], $reportRow['meditation_sharer_names'] ?? []);
            $createdAt = trim((string) ($reportRow['created_at'] ?? ''));
            $sharingScore = is_numeric($reportRow['sharing_openness'] ?? null) ? (int) $reportRow['sharing_openness'] : 0;

            $qualityTags = [];
            if ($isTruthy($reportRow['quality_prepare'] ?? 'false')) {
                $qualityTags[] = 'Persiapan Materi';
            }
            if ($isTruthy($reportRow['quality_pray'] ?? 'false')) {
                $qualityTags[] = 'Mendoakan Anggota';
            }
            if ($isTruthy($reportRow['quality_share_meditation'] ?? 'false')) {
                $qualityTags[] = 'Share Meditasi';
            }
            if ($isTruthy($reportRow['quality_relational'] ?? 'false')) {
                $qualityTags[] = 'Komunikasi Relasional';
            }

            $photos = is_array($reportRow['meeting_photos'] ?? null) ? $reportRow['meeting_photos'] : [];
            $photoLinks = [];
            foreach (array_values(array_slice($photos, 0, 3)) as $photoIndex => $photo) {
                if (! is_array($photo)) {
                    continue;
                }
                $path = trim((string) ($photo['path'] ?? ''));
                $name = trim((string) ($photo['name'] ?? '')) ?: 'Foto jurnal';
                $url = function_exists('secure_upload_url') ? secure_upload_url($path, false, $name) : '';
                if ($url !== '') {
                    $photoLinks[] = [
                        'url' => $url,
                        'name' => $name,
                        'label' => 'Lihat foto '.(string) ($photoIndex + 1),
                    ];
                }
            }

            $reportItems[] = [
                'meeting_date_label' => $meetingDate !== '' ? format_indo_date($meetingDate) : '-',
                'progress' => $progress,
                'stage_pill_class' => $progress !== '' ? $stagePillClass($progress) : '',
                'created_at_label' => $createdAt !== '' ? format_datetime_id($createdAt) : '',
                'material_topic' => trim((string) ($reportRow['material_topic'] ?? '')) ?: '-',
                'absent_label' => $absentNames !== '-' ? $absentNames : 'Tidak ada',
                'absence_reason' => trim((string) ($reportRow['absence_reason'] ?? '')),
                'quality_tags' => $qualityTags,
                'sharing_label' => $sharingScore >= 1 && $sharingScore <= 10 ? ((string) $sharingScore).' / 10' : '-',
                'meditation_sharer_names' => $meditationSharerNames,
                'meditation_min_times' => max(0, (int) ($reportRow['meditation_min_times'] ?? 0)),
                'additional_notes' => trim((string) ($reportRow['additional_notes'] ?? '')) ?: '-',
                'photo_count' => count($photos),
                'photo_links' => $photoLinks,
            ];
        }

        $views[$groupId] = [
            'title' => 'Riwayat Kelompok',
            'content' => view('partials.people_tree_group_history_content', [
                'groupName' => $groupName,
                'groupStage' => $groupStage,
                'groupStatusText' => $groupStatusLabel($groupStatus),
                'reportCount' => count($reportItems),
                'latestReportDateLabel' => $latestReportDate !== '' ? format_indo_date($latestReportDate) : '-',
                'groupNotes' => $groupNotes,
                'leadershipItems' => $leadershipItems,
                'membershipItems' => $membershipItems,
                'reportItems' => $reportItems,
            ])->render(),
        ];
    }

    return $views;
}
