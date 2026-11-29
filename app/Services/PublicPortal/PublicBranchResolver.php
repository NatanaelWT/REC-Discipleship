<?php

namespace App\Services\PublicPortal;

use Illuminate\Http\Request;

class PublicBranchResolver
{
    /**
     * @return array{branch:string,error_key:?string,error_code:?string}
     */
    public function resolve(Request $request): array
    {
        $branchRaw = trim((string) $request->input('public_cabang', ''));
        if ($branchRaw === '') {
            if (is_logged_in()) {
                $candidateBranch = current_user_branch();
                if (! is_known_public_branch_code($candidateBranch)) {
                    return [
                        'branch' => '',
                        'error_key' => 'public_cabang',
                        'error_code' => 'invalid_branch',
                    ];
                }

                return [
                    'branch' => $candidateBranch,
                    'error_key' => null,
                    'error_code' => null,
                ];
            }

            return [
                'branch' => '',
                'error_key' => 'public_cabang_missing',
                'error_code' => 'missing_branch',
            ];
        }

        if (! is_known_public_branch_code($branchRaw)) {
            return [
                'branch' => '',
                'error_key' => 'public_cabang',
                'error_code' => 'invalid_branch',
            ];
        }

        return [
            'branch' => normalize_public_branch_code($branchRaw),
            'error_key' => null,
            'error_code' => null,
        ];
    }
}
