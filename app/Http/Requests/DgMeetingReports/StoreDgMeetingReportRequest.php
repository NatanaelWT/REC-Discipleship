<?php

namespace App\Http\Requests\DgMeetingReports;

use App\Services\DgMeetingReports\DgMeetingReportFormData;
use App\Services\DiscipleshipGroups\DiscipleshipGroupPublicFormData;
use App\Services\PublicPortal\PublicBranchResolver;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreDgMeetingReportRequest extends FormRequest
{
    private string $publicBranch = '';

    /**
     * @var array<string, mixed>
     */
    private array $groupRow = [];

    /**
     * @var array<string, string>
     */
    private array $groupMemberMap = [];

    /**
     * @var array<int, int>
     */
    private array $absentMemberIds = [];

    /**
     * @var array<int, int>
     */
    private array $meditationSharerIds = [];

    private string $meetingDate = '';

    private string $materialLabel = '';

    private string $groupProgress = 'DG 1';

    private int $meditationMinTimes = 2;

    private int $sharingOpennessScore = 0;

    private ?int $leaderPersonId = null;

    private ?int $discipleshipGroupId = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $routeBranch = trim((string) $this->route('branch', ''));
        if (trim((string) $this->input('public_cabang', '')) === '' && $routeBranch !== '') {
            $this->merge(['public_cabang' => $routeBranch]);
        }

        $oldInput = $this->input();
        unset($oldInput['meeting_photos']);
        session()->put('public_dg_report_old', $oldInput);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $resolvedBranch = app(PublicBranchResolver::class)->resolve($this);
            if ($resolvedBranch['error_key'] !== null) {
                $validator->errors()->add($resolvedBranch['error_key'], (string) $resolvedBranch['error_code']);

                return;
            }
            $this->publicBranch = $resolvedBranch['branch'];

            session()->put('public_dg_report_old.public_cabang', $this->publicBranch);

            $publicFormData = app(DiscipleshipGroupPublicFormData::class);
            $materialOptions = app(DgMeetingReportFormData::class)->materialOptions();
            $leaderId = $this->leaderId();
            $groupId = $this->groupId();

            $selectedGroup = $groupId > 0 ? $publicFormData->groupForBranch($this->publicBranch, $groupId) : null;
            if ($selectedGroup !== null && (int) ($selectedGroup['leader_id'] ?? 0) === $leaderId && $leaderId > 0) {
                $this->groupRow = $selectedGroup;
            } elseif (! $publicFormData->branchHasActiveGroup($this->publicBranch)) {
                $this->addFirstError($validator, 'Belum ada Kelompok DG yang bisa dipilih.');
            } elseif ($leaderId < 1 || ! $publicFormData->branchHasActiveLeader($this->publicBranch, $leaderId)) {
                $this->addFirstError($validator, 'Pilih nama pemimpin DG terlebih dahulu.');
            } elseif ($selectedGroup === null) {
                $this->addFirstError($validator, 'Pilih kelompok DG terlebih dahulu.');
            } else {
                $this->groupRow = $selectedGroup;
                $groupLeaderId = (int) ($this->groupRow['leader_id'] ?? 0);
                if ($groupLeaderId < 1 || $groupLeaderId !== $leaderId) {
                    $this->addFirstError($validator, 'Kelompok yang dipilih tidak sesuai dengan pemimpin DG.');
                }
            }

            $this->meetingDate = normalize_ymd_date((string) $this->input('meeting_date', ''));
            if (! $this->hasReportError($validator) && $this->meetingDate === '') {
                $this->addFirstError($validator, 'Tanggal pelaksanaan tidak valid.');
            }

            $materialTopic = trim((string) $this->input('material_topic', ''));
            $materialTopicOther = trim((string) $this->input('material_topic_other', ''));
            if (! $this->hasReportError($validator) && ! in_array($materialTopic, $materialOptions, true)) {
                $this->addFirstError($validator, 'Pilih materi DG yang dibahas.');
            }
            if (! $this->hasReportError($validator) && $materialTopic === 'Lainnya' && $materialTopicOther === '') {
                $this->addFirstError($validator, 'Isi materi DG pada kolom lainnya.');
            }
            $this->materialLabel = $materialTopic === 'Lainnya' ? $materialTopicOther : $materialTopic;

            if ($this->groupRow !== []) {
                $this->groupProgress = normalize_dg_progress_value((string) ($this->groupRow['progress'] ?? ''));
                if ($this->groupProgress === '') {
                    $this->groupProgress = 'DG 1';
                }
                $this->meditationMinTimes = dg_progress_min_share_times($this->groupProgress);
                $this->groupMemberMap = $this->memberMapForGroup($this->groupRow);
            }

            $this->absentMemberIds = $this->filteredMemberIds($this->input('absent_member_ids', []));
            if (! $this->hasReportError($validator) && $this->absentMemberIds !== [] && $this->absenceReason() === '') {
                $this->addFirstError($validator, 'Isi alasan anggota DG yang tidak hadir.');
            }

            $sharingOpennessRaw = trim((string) $this->input('sharing_openness', ''));
            $sharingOpenness = is_numeric($sharingOpennessRaw) ? (int) $sharingOpennessRaw : 0;
            if (! $this->hasReportError($validator) && ($sharingOpenness < 1 || $sharingOpenness > 10)) {
                $this->addFirstError($validator, 'Isi nilai sharing kelompok dari 1 sampai 10.');
            }
            $this->sharingOpennessScore = $sharingOpenness;

            $this->meditationSharerIds = $this->filteredMemberIds($this->input('meditation_sharer_ids', []));
            $this->leaderPersonId = $this->groupRow !== [] ? ((int) ($this->groupRow['leader_id'] ?? 0) ?: null) : null;
            $this->discipleshipGroupId = $this->groupRow !== [] ? ((int) ($this->groupRow['id'] ?? 0) ?: null) : null;
        });
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($validator->errors()->has('public_cabang_missing')) {
            throw new HttpResponseException(redirect()->route('public.dg.branch'));
        }

        if ($validator->errors()->has('public_cabang')) {
            throw new HttpResponseException(redirect()->route('public.dg.branch', ['error' => 'invalid_branch']));
        }

        session()->put('public_dg_report_error', $validator->errors()->first('public_dg_report_error'));

        $branch = $this->publicBranch;
        if ($branch === '') {
            $branchRaw = trim((string) $this->input('public_cabang', ''));
            if ($branchRaw !== '' && is_known_public_branch_code($branchRaw)) {
                $branch = normalize_public_branch_code($branchRaw);
            }
        }

        if ($branch === '') {
            throw new HttpResponseException(redirect()->route('public.dg.branch'));
        }

        throw new HttpResponseException(
            redirect()->route('public.dg.report', ['branch' => $branch])->withErrors($validator),
        );
    }

    public function publicBranch(): string
    {
        return $this->publicBranch;
    }

    public function leaderId(): int
    {
        return (int) $this->input('leader_id', 0);
    }

    public function groupId(): int
    {
        return (int) $this->input('group_id', 0);
    }

    public function leaderPersonId(): ?int
    {
        return $this->leaderPersonId;
    }

    public function discipleshipGroupId(): ?int
    {
        return $this->discipleshipGroupId;
    }

    /**
     * @return array<string, mixed>
     */
    public function groupRow(): array
    {
        return $this->groupRow;
    }

    public function leaderName(): ?string
    {
        return $this->nullableText($this->groupRow['leader_name'] ?? null);
    }

    public function groupProgress(): string
    {
        return $this->groupProgress;
    }

    public function meetingDate(): string
    {
        return $this->meetingDate;
    }

    public function materialLabel(): string
    {
        return $this->materialLabel;
    }

    public function absenceReason(): ?string
    {
        return $this->nullableText($this->input('absence_reason', ''));
    }

    public function additionalNotes(): ?string
    {
        return $this->nullableText($this->input('additional_notes', ''));
    }

    public function preparedMaterial(): bool
    {
        return parse_bool_value($this->input('quality_prepare', false));
    }

    public function prayedForMembers(): bool
    {
        return parse_bool_value($this->input('quality_pray', false));
    }

    public function sharedMeditation(): bool
    {
        return parse_bool_value($this->input('quality_share_meditation', false));
    }

    public function relationallyContacted(): bool
    {
        return parse_bool_value($this->input('quality_relational', false));
    }

    public function sharingOpennessScore(): int
    {
        return $this->sharingOpennessScore;
    }

    public function meditationMinTimes(): int
    {
        return $this->meditationMinTimes;
    }

    /**
     * @return array<int, int>
     */
    public function absentMemberIds(): array
    {
        return $this->absentMemberIds;
    }

    /**
     * @return array<int, int>
     */
    public function meditationSharerIds(): array
    {
        return $this->meditationSharerIds;
    }

    public function memberName(int $personId): ?string
    {
        return $this->nullableText($this->groupMemberMap[$personId] ?? null);
    }

    private function addFirstError(Validator $validator, string $message): void
    {
        if (! $this->hasReportError($validator)) {
            $validator->errors()->add('public_dg_report_error', $message);
        }
    }

    private function hasReportError(Validator $validator): bool
    {
        return $validator->errors()->has('public_dg_report_error');
    }

    /**
     * @param  array<string, mixed>  $groupRow
     * @return array<string, string>
     */
    private function memberMapForGroup(array $groupRow): array
    {
        $members = $groupRow['members'] ?? [];
        if (! is_array($members)) {
            return [];
        }

        $memberMap = [];
        foreach ($members as $memberRow) {
            if (! is_array($memberRow)) {
                continue;
            }

            $memberId = (int) ($memberRow['id'] ?? 0);
            $memberName = trim((string) ($memberRow['name'] ?? ''));
            if ($memberId > 0 && $memberName !== '') {
                $memberMap[$memberId] = $memberName;
            }
        }

        return $memberMap;
    }

    /**
     * @return array<int, int>
     */
    private function filteredMemberIds(mixed $rawIds): array
    {
        if (! is_array($rawIds)) {
            return [];
        }

        $ids = [];
        foreach ($rawIds as $memberId) {
            $memberId = (int) $memberId;
            if ($memberId < 1 || ! isset($this->groupMemberMap[$memberId]) || in_array($memberId, $ids, true)) {
                continue;
            }

            $ids[] = $memberId;
        }

        return $ids;
    }

    private function nullableText(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
