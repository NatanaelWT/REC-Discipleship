<?php

namespace App\Http\Controllers\Discipleship;

use App\Http\Controllers\Controller;
use App\Http\Requests\DiscipleshipTargets\UpdateDiscipleshipTargetRequest;
use App\Services\Auth\CurrentUserContext;
use App\Services\Branches\BranchCatalog;
use App\Services\Discipleship\CurrentDiscipleshipScope;
use App\Services\DiscipleshipTargets\DiscipleshipTargetReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TargetController extends Controller
{
    public function index(
        Request $request,
        DiscipleshipTargetReader $targetReader,
        CurrentDiscipleshipScope $scope,
        CurrentUserContext $userContext,
        BranchCatalog $branches,
    ): View {
        $showAllBranches = $scope->includesAllBranches();
        $targetBranchId = $scope->selectedBranchId();
        $activeBranch = $scope->selectedSlug();
        $canManageTargets = $userContext->canUseAction('save_discipleship_targets');
        $canEditBranchTargets = ! $showAllBranches && $targetBranchId !== null && $canManageTargets;

        return view('discipleship.targets.index', [
            'settings' => ['church_name' => app_church_name()],
            'saved' => $request->query->has('saved'),
            'centralReadOnly' => ! $canEditBranchTargets,
            'canManageTargets' => $canManageTargets,
            'canEditBranchTargets' => $canEditBranchTargets,
            'targetBranchId' => $targetBranchId,
            'showAllBranches' => $showAllBranches,
            'targets' => $showAllBranches ? [] : $targetReader->formValuesForBranch($activeBranch),
            'activeBranchLabel' => $scope->selectedLabel(),
            'branchTargetRows' => $showAllBranches ? $this->branchTargetRows($targetReader, $branches) : [],
        ]);
    }

    public function update(
        UpdateDiscipleshipTargetRequest $request,
        DiscipleshipTargetReader $targetReader,
        CurrentUserContext $userContext,
    ): RedirectResponse {
        $targetBranchId = $request->targetBranchId();
        $targetReader->saveBranch($request->targetBranchSlug(), $request->targetValues());

        $redirectParams = ['saved' => 1];
        if ($userContext->isDiscipleshipCentral() && $targetBranchId !== null) {
            if ($request->hasSession()) {
                $request->session()->put('central_rekap_branch_id', $targetBranchId);
            }
            $redirectParams = [
                'branch_id' => $targetBranchId,
                'saved' => 1,
            ];
        }

        return redirect()->route('discipleship.targets', $redirectParams);
    }

    /**
     * @return array<int, array{branch_id:?int, branch_code:string, branch_label:string, targets:array<string, int>}>
     */
    private function branchTargetRows(DiscipleshipTargetReader $targetReader, BranchCatalog $branches): array
    {
        $branchOptions = public_dg_branch_options();
        $branchCodes = array_map(
            static fn (array $option): string => normalize_public_branch_code((string) ($option['code'] ?? '')),
            $branchOptions,
        );
        $targetsByBranch = $targetReader->formValuesForBranches($branchCodes);

        return array_map(static function (array $option) use ($targetsByBranch, $branches): array {
            $branchCode = normalize_public_branch_code((string) ($option['code'] ?? ''));

            return [
                'branch_id' => $branches->idForSlug($branchCode, false),
                'branch_code' => $branchCode,
                'branch_label' => trim((string) ($option['label'] ?? strtoupper($branchCode))),
                'targets' => $targetsByBranch[$branchCode] ?? [],
            ];
        }, $branchOptions);
    }
}
