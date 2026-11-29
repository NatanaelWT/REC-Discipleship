<?php

namespace App\Http\Requests\MskParticipants;

use App\Services\Auth\CurrentUserContext;
use App\Services\Routing\AppPageRouteMap;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class MskParticipantWriteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $context = app(CurrentUserContext::class);

        return $context->isLoggedIn()
            && $context->canAccessPage('msk_classes')
            && $context->canUseAction($this->authorizationAction());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $batchMonthInput = trim((string) $this->input('batch_month', ''));

        return [
            'id' => (int) $this->input('id', 0),
            'person_id' => (int) $this->input('member_id', 0),
            'discipleship_person_id' => (int) $this->input('member_id', 0),
            'full_name' => trim((string) $this->input('full_name', '')),
            'gender' => normalize_member_gender_value((string) $this->input('gender', '')),
            'birth_date_input' => trim((string) $this->input('birth_date', '')),
            'birth_date' => normalize_ymd_date((string) $this->input('birth_date', '')),
            'birth_place' => trim((string) $this->input('birth_place', '')),
            'address' => trim((string) $this->input('address', '')),
            'email' => strtolower(trim((string) $this->input('email', ''))),
            'whatsapp' => trim((string) $this->input('whatsapp', '')),
            'notes' => trim((string) $this->input('notes', '')),
            'batch_month_input' => $batchMonthInput,
            'batch_month' => import_normalize_month_strict($batchMonthInput),
            'return_batch_month' => $this->returnBatchMonth(),
            'session_numbers' => normalize_msk_session_numbers($this->input('session_numbers', [])),
            'remove_photo_paths' => $this->normalizedPhotoPaths($this->input('remove_photo_paths', [])),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function payloadValidationError(array $payload): ?string
    {
        if (($payload['full_name'] ?? '') === '') {
            return 'missing_msk_name';
        }

        if (($payload['batch_month_input'] ?? '') === '' || ($payload['batch_month'] ?? '') === '') {
            return 'invalid_msk_batch_month';
        }

        if (($payload['birth_date_input'] ?? '') !== '' && ($payload['birth_date'] ?? '') === '') {
            return 'invalid_msk_birth_date';
        }

        if (($payload['email'] ?? '') !== '' && filter_var($payload['email'], FILTER_VALIDATE_EMAIL) === false) {
            return 'invalid_msk_email';
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function normalizedPhotoPaths(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $paths = [];
        foreach ($value as $path) {
            $safePath = sanitize_relative_upload_path((string) $path);
            if ($safePath !== '') {
                $paths[] = $safePath;
            }
        }

        return array_values(array_unique($paths));
    }

    private function returnBatchMonth(): string
    {
        $input = trim((string) $this->input('return_batch_month', ''));
        if ($input === '') {
            return '';
        }

        if (strtolower($input) === 'all') {
            return 'all';
        }

        return import_normalize_month_strict($input);
    }

    protected function failedAuthorization(): void
    {
        $context = app(CurrentUserContext::class);
        if (! $context->isLoggedIn()) {
            throw new HttpResponseException(redirect()->route('auth.login'));
        }

        throw new HttpResponseException(
            redirect(AppPageRouteMap::pageUrl($context->homePage(), ['error' => 'access_denied'])),
        );
    }

    abstract protected function authorizationAction(): string;
}
