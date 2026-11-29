<?php

namespace App\Services\PublicMaterials;

use App\Enums\PublicMaterialMenuKey;
use App\Models\PublicMaterialFile;
use App\Services\Mutation\MutationLifecycle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

class PublicMaterialUploader
{
    private const MAX_BYTES = 50 * 1024 * 1024;

    public function __construct(
        private readonly MutationLifecycle $lifecycle,
    ) {}

    /**
     * @return array{ok:bool,error?:string,file?:PublicMaterialFile}
     */
    public function upload(PublicMaterialMenuKey $menu, ?UploadedFile $file, string $titleInput): array
    {
        if ($file === null || ! $file->isValid()) {
            return ['ok' => false, 'error' => 'missing_file'];
        }

        $size = (int) ($file->getSize() ?? 0);
        if ($size <= 0 || $size > self::MAX_BYTES) {
            return ['ok' => false, 'error' => 'file_too_large'];
        }

        $originalName = $this->cleanOriginalFileName((string) $file->getClientOriginalName());
        $extension = strtolower((string) $file->getClientOriginalExtension());
        if ($extension === '') {
            $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        }

        $allowedExtensions = secure_file_allowed_extensions();
        if ($extension === '' || ! isset($allowedExtensions[$extension]) || ! $this->hasValidFileContents($file, $extension)) {
            return ['ok' => false, 'error' => 'invalid_file_type'];
        }

        $folderPath = $menu->folder();
        $targetDir = public_material_folder_full_path($folderPath);
        File::ensureDirectoryExists($targetDir);

        $targetFileName = Str::uuid()->toString().'_'.date('YmdHis').'.'.$extension;
        $file->move($targetDir, $targetFileName);
        $fullPath = $targetDir.'/'.$targetFileName;
        @chmod($fullPath, 0644);
        $relativePath = public_material_file_relative_path($folderPath, $targetFileName);
        if ($relativePath === '' || ! is_file($fullPath)) {
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }

            return ['ok' => false, 'error' => 'upload_failed'];
        }

        if ($this->lifecycle->active()) {
            $this->lifecycle->onRollback(static function () use ($fullPath): void {
                if (is_file($fullPath)) {
                    @unlink($fullPath);
                }
            });
        }

        $title = $this->normalizeMaterialTitle(
            $titleInput,
            pathinfo($originalName, PATHINFO_FILENAME) ?: 'Materi',
            $extension,
        );
        $downloadName = $this->downloadNameForTitle($title, $extension);
        $sizeBytes = max(0, (int) @filesize($fullPath));
        $mimeType = detect_file_mime_type($fullPath);
        $sha256 = hash_file('sha256', $fullPath);

        try {
            $record = DB::transaction(static fn (): PublicMaterialFile => PublicMaterialFile::query()->create([
                'menu' => $menu->value,
                'title' => $title,
                'category_name' => null,
                'description' => null,
                'relative_path' => $relativePath,
                'original_file_name' => $downloadName,
                'size_bytes' => $sizeBytes,
                'mime_type' => $mimeType,
                'sha256' => $sha256,
                'text_content' => null,
                'text_extracted_at' => null,
                'text_extraction_error' => null,
            ]));
        } catch (Throwable $exception) {
            if (! $this->lifecycle->active() && is_file($fullPath)) {
                @unlink($fullPath);
            }

            throw $exception;
        }

        return ['ok' => true, 'file' => $record];
    }

    public function rename(PublicMaterialFile $churchFile, string $titleInput): bool
    {
        $path = sanitize_relative_upload_path((string) $churchFile->relative_path);
        $extension = secure_file_extension($path);
        $title = $this->normalizeMaterialTitle($titleInput, '', $extension);
        if ($title === '') {
            return false;
        }

        $churchFile->forceFill([
            'title' => $title,
            'original_file_name' => $this->downloadNameForTitle($title, $extension),
            'updated_at' => now(),
        ])->save();

        return true;
    }

    private function hasValidFileContents(UploadedFile $file, string $extension): bool
    {
        // ponytail: This verifies file structure, not malware; add quarantine scanning when infrastructure supports it.
        $path = (string) ($file->getRealPath() ?: '');
        $header = $path !== '' ? @file_get_contents($path, false, null, 0, 16) : false;
        if (! is_string($header)) {
            return false;
        }

        return match ($extension) {
            'pdf' => str_starts_with($header, '%PDF-'),
            'doc', 'xls', 'ppt' => str_starts_with($header, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"),
            'docx' => $this->hasValidZipContents($path, 'word/document.xml'),
            'xlsx' => $this->hasValidZipContents($path, 'xl/workbook.xml'),
            'pptx' => $this->hasValidZipContents($path, 'ppt/presentation.xml'),
            'jpg' => $this->hasValidImageContents($path, IMAGETYPE_JPEG),
            'png' => $this->hasValidImageContents($path, IMAGETYPE_PNG),
            'webp' => $this->hasValidImageContents($path, IMAGETYPE_WEBP),
            'gif' => $this->hasValidImageContents($path, IMAGETYPE_GIF),
            'zip' => $this->hasValidZipContents($path),
            'rar' => str_starts_with($header, "Rar!\x1A\x07\x00") || str_starts_with($header, "Rar!\x1A\x07\x01\x00"),
            'txt', 'csv' => ! str_contains($header, "\0"),
            default => false,
        };
    }

    private function hasValidImageContents(string $path, int $expectedType): bool
    {
        $size = @getimagesize($path);

        return is_array($size) && ($size[2] ?? null) === $expectedType;
    }

    private function hasValidZipContents(string $path, ?string $requiredEntry = null): bool
    {
        if (! class_exists(ZipArchive::class)) {
            return false;
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return false;
        }

        try {
            return $requiredEntry === null
                || ($zip->locateName('[Content_Types].xml', ZipArchive::FL_NOCASE) !== false
                    && $zip->locateName($requiredEntry, ZipArchive::FL_NOCASE) !== false);
        } finally {
            $zip->close();
        }
    }

    private function cleanOriginalFileName(string $name): string
    {
        $name = basename(str_replace('\\', '/', trim($name)));
        $name = preg_replace('/[\x00-\x1F\x7F"\\\\]+/', '_', $name) ?? '';

        return trim($name) !== '' ? trim($name) : 'materi';
    }

    private function normalizeMaterialTitle(string $value, string $fallback, string $extension): string
    {
        $title = trim($value);
        if ($title === '') {
            $title = trim($fallback);
        }
        if ($extension !== '' && preg_match('/\.'.preg_quote($extension, '/').'$/i', $title) === 1) {
            $title = trim((string) preg_replace('/\.'.preg_quote($extension, '/').'$/i', '', $title));
        }

        $title = preg_replace('/[\x00-\x1F\x7F"\\\\]+/', ' ', $title) ?? '';
        $title = trim((string) preg_replace('/\s+/', ' ', $title));
        if ($title === '') {
            return '';
        }

        return function_exists('mb_substr') ? mb_substr($title, 0, 180) : substr($title, 0, 180);
    }

    private function downloadNameForTitle(string $title, string $extension): string
    {
        $downloadName = trim($title);
        if ($downloadName === '') {
            $downloadName = 'materi';
        }
        if ($extension !== '' && preg_match('/\.'.preg_quote($extension, '/').'$/i', $downloadName) !== 1) {
            $downloadName .= '.'.$extension;
        }

        return function_exists('mb_substr') ? mb_substr($downloadName, 0, 240) : substr($downloadName, 0, 240);
    }
}
