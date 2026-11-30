<?php

namespace App\Services\DgMeetingReports;

class DgMeetingReportRecapViewModel
{
    /**
     * @param  array<int, array<string, mixed>>  $people
     * @param  array<int, array<string, mixed>>  $groups
     * @param  array<int, array<string, mixed>>  $dgMeetingReports
     * @return array<string, mixed>
     */
    public function build(array $people, array $groups, array $dgMeetingReports): array
    {
        $peopleById = index_by_id($people);
        $currentGroupProgressById = [];
        foreach ($groups as $groupRow) {
            if (! is_array($groupRow)) {
                continue;
            }
            $groupId = trim((string) ($groupRow['id'] ?? ''));
            if ($groupId === '') {
                continue;
            }
            $groupProgress = normalize_dg_progress_value((string) ($groupRow['progress'] ?? ''));
            $currentGroupProgressById[$groupId] = $groupProgress !== '' ? $groupProgress : 'DG 1';
        }

        $reportsPrepared = $this->prepareReports($dgMeetingReports, $currentGroupProgressById);

        $groupSummaries = [];
        $groupMemberFirstNamesByFilterKey = [];
        foreach ($groups as $groupRow) {
            if (! is_array($groupRow)) {
                continue;
            }
            $groupId = trim((string) ($groupRow['id'] ?? ''));
            $groupName = trim((string) ($groupRow['name'] ?? '')) ?: 'Kelompok';
            $leaderId = trim((string) ($groupRow['leader_id'] ?? ''));
            $leaderName = person_label($peopleById, $leaderId, '-');
            $leaderKey = $leaderId !== '' ? $leaderId : strtolower($leaderName);
            if ($leaderKey === '') {
                $leaderKey = 'leader_unknown';
            }

            $groupKey = $groupId !== '' ? $groupId : strtolower($groupName.'|'.$leaderKey);
            if ($groupKey === '') {
                $groupKey = 'group_unknown_'.$leaderKey;
            }

            $memberFirstNames = $this->memberFirstNames($groupRow['member_ids'] ?? [], $peopleById);
            $groupMembersLabel = $memberFirstNames !== [] ? implode(', ', $memberFirstNames) : 'Belum ada anggota';

            $groupFilterKey = $this->reportGroupFilterKey([
                'group_id' => $groupId,
                'group_name' => $groupName,
                'leader_id' => $leaderId,
                'leader_name' => $leaderName,
            ]);
            $groupMemberFirstNamesByFilterKey[$groupFilterKey] = $groupMembersLabel;

            $progressLabel = $this->normalizeProgressLabel((string) ($groupRow['progress'] ?? ''));
            if (! isset($groupSummaries[$groupKey])) {
                $groupSummaries[$groupKey] = [
                    'group_key' => $groupKey,
                    'group_id' => $groupId,
                    'name' => $groupName,
                    'leader_id' => $leaderId,
                    'members_label' => $groupMembersLabel,
                    'leader_name' => $leaderName,
                    'progress' => $progressLabel,
                    'report_count' => 0,
                    'last_meeting_date' => '',
                    'last_material_topic' => '',
                    'last_report_created_at' => '',
                ];
            } elseif ((string) ($groupSummaries[$groupKey]['progress'] ?? '') === '' && $progressLabel !== '') {
                $groupSummaries[$groupKey]['progress'] = $progressLabel;
            }
        }

        $groupReportRowsByKey = [];
        $calendarRowsByDate = [];
        $calendarRowsByMonth = [];
        $calendarByMonth = [];
        $calendarMaxMonth = '';

        foreach ($reportsPrepared as $row) {
            $leaderId = trim((string) ($row['leader_id'] ?? ''));
            $leaderName = trim((string) ($row['leader_name'] ?? '')) ?: '-';
            $leaderKey = $leaderId !== '' ? $leaderId : strtolower($leaderName);
            if ($leaderKey === '') {
                $leaderKey = 'leader_unknown';
            }

            $groupId = trim((string) ($row['group_id'] ?? ''));
            $groupName = trim((string) ($row['group_name'] ?? '')) ?: 'Kelompok';
            $groupKey = $groupId !== '' ? $groupId : strtolower($groupName.'|'.$leaderKey);
            if ($groupKey === '') {
                $groupKey = 'group_unknown_'.$leaderKey;
            }

            if (! isset($groupSummaries[$groupKey])) {
                $groupSummaries[$groupKey] = [
                    'group_key' => $groupKey,
                    'group_id' => $groupId,
                    'name' => $groupName,
                    'leader_id' => $leaderId,
                    'members_label' => 'Belum ada anggota',
                    'leader_name' => $leaderName,
                    'progress' => $this->normalizeProgressLabel((string) ($row['group_progress'] ?? '')),
                    'report_count' => 0,
                    'last_meeting_date' => '',
                    'last_material_topic' => '',
                    'last_report_created_at' => '',
                ];
            } elseif ((string) ($groupSummaries[$groupKey]['leader_name'] ?? '') === '-' && $leaderName !== '-') {
                $groupSummaries[$groupKey]['leader_name'] = $leaderName;
            }
            if ((string) ($groupSummaries[$groupKey]['group_id'] ?? '') === '' && $groupId !== '') {
                $groupSummaries[$groupKey]['group_id'] = $groupId;
            }
            if ((string) ($groupSummaries[$groupKey]['leader_id'] ?? '') === '' && $leaderId !== '') {
                $groupSummaries[$groupKey]['leader_id'] = $leaderId;
            }

            $groupSummaries[$groupKey]['report_count']++;
            $meetingDate = trim((string) ($row['meeting_date'] ?? ''));
            $reportCreatedAt = (string) ($row['created_at'] ?? '');
            $materialTopic = trim((string) ($row['material_topic'] ?? ''));
            $latestMeetingDate = (string) ($groupSummaries[$groupKey]['last_meeting_date'] ?? '');
            $latestCreatedAt = (string) ($groupSummaries[$groupKey]['last_report_created_at'] ?? '');
            $isLatestReport = false;
            if ($meetingDate !== '') {
                if ($latestMeetingDate === '' || strcmp($meetingDate, $latestMeetingDate) > 0) {
                    $isLatestReport = true;
                } elseif ($meetingDate === $latestMeetingDate && strcmp($reportCreatedAt, $latestCreatedAt) > 0) {
                    $isLatestReport = true;
                }
            }
            if ($isLatestReport) {
                $groupSummaries[$groupKey]['last_meeting_date'] = $meetingDate;
                $groupSummaries[$groupKey]['last_report_created_at'] = $reportCreatedAt;
                $groupSummaries[$groupKey]['last_material_topic'] = $materialTopic;
            } elseif ((string) ($groupSummaries[$groupKey]['last_material_topic'] ?? '') === '' && $materialTopic !== '') {
                $groupSummaries[$groupKey]['last_material_topic'] = $materialTopic;
            }
            if ($groupSummaries[$groupKey]['progress'] === '') {
                $candidateProgress = $this->normalizeProgressLabel((string) ($row['group_progress'] ?? ''));
                if ($candidateProgress !== '') {
                    $groupSummaries[$groupKey]['progress'] = $candidateProgress;
                }
            }

            $filterKey = $this->reportGroupFilterKey($row);
            $groupFirstNamesLabel = trim((string) ($groupMemberFirstNamesByFilterKey[$filterKey] ?? 'Belum ada anggota')) ?: 'Belum ada anggota';
            $modalRow = $this->formatModalRow($row, $leaderName, $groupFirstNamesLabel);
            $groupReportRowsByKey[$filterKey][] = $modalRow;

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $meetingDate) === 1) {
                $monthKey = substr($meetingDate, 0, 7);
                $dayKey = substr($meetingDate, 8, 2);

                $calendarRowsByDate[$meetingDate][] = $modalRow;
                $calendarRowsByMonth[$monthKey][] = $modalRow;

                if ($calendarMaxMonth === '' || strcmp($monthKey, $calendarMaxMonth) > 0) {
                    $calendarMaxMonth = $monthKey;
                }
                if (! isset($calendarByMonth[$monthKey][$dayKey])) {
                    $calendarByMonth[$monthKey][$dayKey] = [
                        'count' => 0,
                        'leaders' => [],
                    ];
                }
                $calendarByMonth[$monthKey][$dayKey]['count']++;
                if ($leaderName !== '' && ! in_array($leaderName, $calendarByMonth[$monthKey][$dayKey]['leaders'], true)) {
                    $calendarByMonth[$monthKey][$dayKey]['leaders'][] = $leaderName;
                }
            }
        }

        $groupRows = array_values($groupSummaries);
        usort($groupRows, function (array $left, array $right): int {
            $rankA = $this->progressRank((string) ($left['progress'] ?? ''));
            $rankB = $this->progressRank((string) ($right['progress'] ?? ''));
            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            return strcasecmp((string) ($left['leader_name'] ?? ''), (string) ($right['leader_name'] ?? ''));
        });

        $progressFilterCounts = ['all' => count($groupRows), 'dg1' => 0, 'dg2' => 0, 'dg3' => 0];
        $formattedGroupRows = [];
        foreach ($groupRows as $groupRow) {
            $progressLabel = $this->normalizeProgressLabel((string) ($groupRow['progress'] ?? ''));
            $progressKey = strtolower(str_replace(' ', '', $progressLabel));
            if (isset($progressFilterCounts[$progressKey])) {
                $progressFilterCounts[$progressKey]++;
            }

            $displayProgress = $progressLabel !== '' ? $progressLabel : '-';
            $progressClass = match ($displayProgress) {
                'DG 1' => 'is-dg1',
                'DG 2' => 'is-dg2',
                'DG 3' => 'is-dg3',
                default => 'is-neutral',
            };
            $lastMeetingDate = trim((string) ($groupRow['last_meeting_date'] ?? ''));
            $reportGroupKey = $this->reportGroupFilterKey([
                'group_id' => $groupRow['group_id'] ?? '',
                'group_name' => $groupRow['name'] ?? '',
                'leader_id' => $groupRow['leader_id'] ?? '',
                'leader_name' => $groupRow['leader_name'] ?? '',
            ]);

            $formattedGroupRows[] = [
                'group_key' => (string) ($groupRow['group_key'] ?? ''),
                'group_id' => (string) ($groupRow['group_id'] ?? ''),
                'report_group_key' => $reportGroupKey,
                'name' => (string) ($groupRow['name'] ?? 'Kelompok'),
                'leader_id' => (string) ($groupRow['leader_id'] ?? ''),
                'leader_name' => trim((string) ($groupRow['leader_name'] ?? '-')) ?: '-',
                'members_label' => trim((string) ($groupRow['members_label'] ?? '')) ?: 'Belum ada anggota',
                'progress' => $displayProgress,
                'progress_class' => $progressClass,
                'progress_filter' => strtolower(str_replace(' ', '', $displayProgress)),
                'last_material_label' => trim((string) ($groupRow['last_material_topic'] ?? '')) ?: '-',
                'last_meeting_date' => $lastMeetingDate,
                'last_meeting_label' => $lastMeetingDate !== '' ? format_indo_date($lastMeetingDate) : '-',
                'report_count' => (int) ($groupRow['report_count'] ?? 0),
            ];
        }

        return [
            'group_rows' => $formattedGroupRows,
            'progress_filter_counts' => $progressFilterCounts,
            'calendar_by_month' => $calendarByMonth,
            'default_calendar_month' => $calendarMaxMonth !== '' ? $calendarMaxMonth : date('Y-m'),
            'group_report_rows_by_key' => $groupReportRowsByKey,
            'calendar_rows_by_date' => $calendarRowsByDate,
            'calendar_rows_by_month' => $calendarRowsByMonth,
        ];
    }

    /**
     * @param  array<string, mixed>  $recap
     * @return array{title: string, meta: string, rows: array<int, array<string, mixed>>, empty_message: string}|null
     */
    public function detail(array $recap, string $scope, string $key): ?array
    {
        $scope = strtolower(trim($scope));
        $key = trim($key);
        if ($key === '') {
            return null;
        }

        if ($scope === 'group') {
            $groupMeta = null;
            foreach (($recap['group_rows'] ?? []) as $groupRow) {
                if (is_array($groupRow) && (string) ($groupRow['report_group_key'] ?? '') === $key) {
                    $groupMeta = $groupRow;
                    break;
                }
            }
            if ($groupMeta === null) {
                return null;
            }

            $rows = is_array($recap['group_report_rows_by_key'][$key] ?? null)
                ? $recap['group_report_rows_by_key'][$key]
                : [];
            $leaderName = (string) ($groupMeta['leader_name'] ?? 'Kelompok');
            $progress = (string) ($groupMeta['progress'] ?? '-');
            $members = (string) ($groupMeta['members_label'] ?? 'Belum ada anggota');

            return [
                'title' => 'Laporan Kelompok - '.$leaderName,
                'meta' => $progress.' | '.$members,
                'rows' => $rows,
                'empty_message' => 'Belum ada laporan untuk kelompok ini.',
            ];
        }

        if ($scope === 'month') {
            if (preg_match('/^\d{4}-\d{2}$/', $key) !== 1) {
                return null;
            }

            $rows = is_array($recap['calendar_rows_by_month'][$key] ?? null)
                ? $recap['calendar_rows_by_month'][$key]
                : [];

            return [
                'title' => 'Laporan Bulan '.format_indo_month($key),
                'meta' => 'Daftar laporan pertemuan DG pada bulan aktif.',
                'rows' => $rows,
                'empty_message' => 'Belum ada laporan pada bulan ini.',
            ];
        }

        if ($scope === 'date') {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $key) !== 1) {
                return null;
            }

            $rows = is_array($recap['calendar_rows_by_date'][$key] ?? null)
                ? $recap['calendar_rows_by_date'][$key]
                : [];

            return [
                'title' => 'Laporan Tanggal '.format_indo_date($key),
                'meta' => 'Daftar laporan pertemuan DG pada tanggal ini.',
                'rows' => $rows,
                'empty_message' => 'Belum ada laporan pada tanggal ini.',
            ];
        }

        return null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $dgMeetingReports
     * @param  array<string, string>  $currentGroupProgressById
     * @return array<int, array<string, mixed>>
     */
    private function prepareReports(array $dgMeetingReports, array $currentGroupProgressById): array
    {
        $reportsPrepared = [];
        foreach ($dgMeetingReports as $index => $report) {
            if (! is_array($report)) {
                continue;
            }

            $reportId = trim((string) ($report['id'] ?? '')) ?: 'dg_report_row_'.(string) $index;
            $leaderId = trim((string) ($report['leader_id'] ?? ''));
            $leaderName = trim((string) ($report['leader_name'] ?? '')) ?: '-';
            $groupId = trim((string) ($report['group_id'] ?? ''));
            $groupName = trim((string) ($report['group_name'] ?? '')) ?: 'Kelompok';
            $groupProgress = normalize_dg_progress_value((string) ($report['group_progress'] ?? '')) ?: 'DG 1';
            $currentGroupProgress = $groupId !== '' ? trim((string) ($currentGroupProgressById[$groupId] ?? '')) : '';
            if ($groupId !== '' && $groupProgress !== '' && $currentGroupProgress !== '' && $groupProgress !== $currentGroupProgress) {
                // Hide report from recap when group has moved to a different DG progress.
                continue;
            }

            $absentMemberNames = $this->uniqueStrings($report['absent_member_names'] ?? []);
            $rawAbsentMemberIds = is_array($report['absent_member_ids'] ?? null) ? $report['absent_member_ids'] : [];
            $absentMemberCount = count($absentMemberNames) > 0 ? count($absentMemberNames) : count($rawAbsentMemberIds);

            $sharingOpenness = null;
            $sharingRaw = $report['sharing_openness'] ?? null;
            if (is_numeric($sharingRaw)) {
                $sharingValue = (int) $sharingRaw;
                if ($sharingValue >= 1 && $sharingValue <= 10) {
                    $sharingOpenness = $sharingValue;
                }
            }

            $meditationMinTimes = dg_progress_min_share_times($groupProgress);
            $meditationMinRaw = $report['meditation_min_times'] ?? null;
            if (is_numeric($meditationMinRaw) && (int) $meditationMinRaw > 0) {
                $meditationMinTimes = (int) $meditationMinRaw;
            }

            $reportsPrepared[] = [
                'id' => $reportId,
                'leader_id' => $leaderId,
                'leader_name' => $leaderName,
                'group_id' => $groupId,
                'group_name' => $groupName,
                'group_progress' => $groupProgress,
                'meeting_date' => normalize_ymd_date((string) ($report['meeting_date'] ?? '')),
                'material_topic' => trim((string) ($report['material_topic'] ?? '')) ?: '-',
                'absent_member_names' => $absentMemberNames,
                'absent_member_count' => $absentMemberCount,
                'absence_reason' => trim((string) ($report['absence_reason'] ?? '')),
                'quality_prepare' => parse_bool_value($report['quality_prepare'] ?? false),
                'quality_pray' => parse_bool_value($report['quality_pray'] ?? false),
                'quality_share_meditation' => parse_bool_value($report['quality_share_meditation'] ?? false),
                'quality_relational' => parse_bool_value($report['quality_relational'] ?? false),
                'sharing_openness' => $sharingOpenness,
                'meditation_sharer_names' => $this->uniqueStrings($report['meditation_sharer_names'] ?? []),
                'meditation_min_times' => $meditationMinTimes,
                'additional_notes' => trim((string) ($report['additional_notes'] ?? '')),
                'meeting_photos' => $this->normalizePhotos($report['meeting_photos'] ?? []),
                'created_at' => (string) ($report['created_at'] ?? ''),
            ];
        }

        usort($reportsPrepared, static function (array $left, array $right): int {
            $cmpDate = strcmp((string) ($right['meeting_date'] ?? ''), (string) ($left['meeting_date'] ?? ''));
            if ($cmpDate !== 0) {
                return $cmpDate;
            }
            $cmpCreated = strcmp((string) ($right['created_at'] ?? ''), (string) ($left['created_at'] ?? ''));
            if ($cmpCreated !== 0) {
                return $cmpCreated;
            }

            return strcmp((string) ($right['id'] ?? ''), (string) ($left['id'] ?? ''));
        });

        return $reportsPrepared;
    }

    /**
     * @param  array<string, mixed>  $reportRow
     * @return array<string, mixed>
     */
    private function formatModalRow(array $reportRow, string $leaderName, string $groupFirstNamesLabel): array
    {
        $meetingDate = trim((string) ($reportRow['meeting_date'] ?? ''));
        $absentMemberNames = is_array($reportRow['absent_member_names'] ?? null) ? $reportRow['absent_member_names'] : [];
        $absentMemberCount = (int) ($reportRow['absent_member_count'] ?? 0);
        $absenceReason = trim((string) ($reportRow['absence_reason'] ?? ''));

        if ($absentMemberCount <= 0) {
            $absentLabel = '-';
            $absentReasonLabel = '';
        } elseif ($absentMemberNames !== []) {
            $absentLabel = implode(', ', $absentMemberNames);
            $absentReasonLabel = $absenceReason;
        } else {
            $absentLabel = (string) $absentMemberCount.' anggota';
            $absentReasonLabel = $absenceReason;
        }

        $meditationSharerNames = is_array($reportRow['meditation_sharer_names'] ?? null) ? $reportRow['meditation_sharer_names'] : [];
        $meditationMinTimes = max(1, (int) ($reportRow['meditation_min_times'] ?? 2));
        $meditationLabel = $meditationSharerNames !== [] ? implode(', ', $meditationSharerNames) : '-';
        $meditationMetaLabel = $meditationSharerNames !== [] ? 'Minimal '.$meditationMinTimes.' kali' : '';

        $sharingLabel = ($reportRow['sharing_openness'] ?? null) !== null
            ? ((string) ((int) $reportRow['sharing_openness'])).' / 10'
            : '-';

        $qualityTags = [];
        if (parse_bool_value($reportRow['quality_prepare'] ?? false)) {
            $qualityTags[] = 'Persiapan Materi';
        }
        if (parse_bool_value($reportRow['quality_pray'] ?? false)) {
            $qualityTags[] = 'Mendoakan Anggota';
        }
        if (parse_bool_value($reportRow['quality_share_meditation'] ?? false)) {
            $qualityTags[] = 'Share Meditasi';
        }
        if (parse_bool_value($reportRow['quality_relational'] ?? false)) {
            $qualityTags[] = 'Komunikasi Relasional';
        }

        $meetingPhotos = is_array($reportRow['meeting_photos'] ?? null) ? $reportRow['meeting_photos'] : [];

        return [
            'meeting_date' => $meetingDate !== '' ? format_indo_date($meetingDate) : '-',
            'leader_name' => $leaderName,
            'group_label' => $groupFirstNamesLabel,
            'group_progress' => trim((string) ($reportRow['group_progress'] ?? '')),
            'material_topic' => trim((string) ($reportRow['material_topic'] ?? '-')) ?: '-',
            'absent_label' => $absentLabel,
            'absent_reason_label' => $absentReasonLabel,
            'sharing_label' => $sharingLabel,
            'quality_tags' => $qualityTags,
            'meditation_label' => $meditationLabel,
            'meditation_meta_label' => $meditationMetaLabel,
            'notes_label' => trim((string) ($reportRow['additional_notes'] ?? '-')) ?: '-',
            'meeting_photos' => $meetingPhotos,
        ];
    }

    /**
     * @param  mixed  $memberIds
     * @param  array<string, array<string, mixed>>  $peopleById
     * @return array<int, string>
     */
    private function memberFirstNames(mixed $memberIds, array $peopleById): array
    {
        if (! is_array($memberIds)) {
            return [];
        }

        $firstNames = [];
        $seen = [];
        foreach ($memberIds as $memberIdRaw) {
            $memberId = trim((string) $memberIdRaw);
            if ($memberId === '' || isset($seen[$memberId])) {
                continue;
            }
            $seen[$memberId] = true;
            $memberName = trim(person_label($peopleById, $memberId, ''));
            if ($memberName === '' || $memberName === '-') {
                continue;
            }
            $firstName = $this->extractFirstName($memberName);
            if ($firstName !== '') {
                $firstNames[] = $firstName;
            }
        }

        return $firstNames;
    }

    private function extractFirstName(string $fullName): string
    {
        $fullName = trim($fullName);
        if ($fullName === '') {
            return '';
        }
        $parts = preg_split('/\s+/', $fullName);

        return is_array($parts) && isset($parts[0]) ? trim((string) $parts[0]) : '';
    }

    private function normalizeProgressLabel(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('/^DG\s*([1-3])$/i', $value, $match) === 1) {
            return 'DG '.$match[1];
        }
        if (preg_match('/^[1-3]$/', $value) === 1) {
            return 'DG '.$value;
        }

        return $value;
    }

    private function progressRank(string $progress): int
    {
        return match ($this->normalizeProgressLabel($progress)) {
            'DG 1' => 1,
            'DG 2' => 2,
            'DG 3' => 3,
            default => 9,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function reportLeaderFilterKey(array $row): string
    {
        $leaderId = trim((string) ($row['leader_id'] ?? ''));
        if ($leaderId !== '') {
            return 'id:'.$leaderId;
        }
        $leaderName = trim((string) ($row['leader_name'] ?? '')) ?: '-';

        return 'name:'.$leaderName;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function reportGroupFilterKey(array $row): string
    {
        $groupId = trim((string) ($row['group_id'] ?? ''));
        if ($groupId !== '') {
            return 'id:'.$groupId;
        }
        $groupName = trim((string) ($row['group_name'] ?? 'Kelompok')) ?: 'Kelompok';

        return 'name:'.$groupName.'|'.$this->reportLeaderFilterKey($row);
    }

    /**
     * @param  mixed  $items
     * @return array<int, string>
     */
    private function uniqueStrings(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $result = [];
        foreach ($items as $item) {
            $value = trim((string) $item);
            if ($value !== '' && ! in_array($value, $result, true)) {
                $result[] = $value;
            }
        }

        return $result;
    }

    /**
     * @param  mixed  $rawPhotos
     * @return array<int, array{path: string, name: string}>
     */
    private function normalizePhotos(mixed $rawPhotos): array
    {
        if (! is_array($rawPhotos)) {
            return [];
        }

        $photos = [];
        $seenPaths = [];
        foreach ($rawPhotos as $photoIndex => $photoItem) {
            $photoPath = '';
            $photoName = '';
            if (is_array($photoItem)) {
                $photoPath = (string) ($photoItem['path'] ?? '');
                $photoName = (string) ($photoItem['name'] ?? '');
            } elseif (is_string($photoItem)) {
                $photoPath = $photoItem;
            }
            $safePhotoPath = sanitize_relative_upload_path($photoPath);
            if ($safePhotoPath === '' || isset($seenPaths[$safePhotoPath])) {
                continue;
            }
            $photos[] = [
                'path' => $safePhotoPath,
                'name' => trim($photoName) ?: 'Foto '.(string) ($photoIndex + 1),
            ];
            $seenPaths[$safePhotoPath] = true;
        }

        return $photos;
    }
}
