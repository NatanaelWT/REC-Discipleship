<?php

namespace App\Services\Discipleship;

use App\Services\Auth\CurrentUserContext;
use App\Services\Branches\BranchCatalog;
use Illuminate\Http\Request;

class CurrentDiscipleshipScope
{
    /** @var array<int, array{id:int,slug:string,label:string}> */
    private array $optionsById = [];

    /** @var array<int, array{id:int,slug:string,label:string}> */
    private array $publicOptionsById = [];

    /** @var array<int, int> */
    private array $branchIds = [];

    private ?int $selectedBranchId = null;

    private bool $allBranches = false;

    private bool $readOnly = true;

    private ?Request $resolvedRequest = null;

    public function __construct(
        private readonly Request $request,
        private readonly CurrentUserContext $user,
        private readonly BranchCatalog $branches,
    ) {
        $this->ensureResolved($this->request);
    }

    /** @return array<int, int> */
    public function branchIds(): array
    {
        $this->ensureResolved();

        return $this->branchIds;
    }

    public function selectedBranchId(): ?int
    {
        $this->ensureResolved();

        return $this->selectedBranchId;
    }

    public function includesAllBranches(): bool
    {
        $this->ensureResolved();

        return $this->allBranches;
    }

    public function isReadOnly(): bool
    {
        $this->ensureResolved();

        return $this->readOnly;
    }

    public function allows(int $branchId): bool
    {
        $this->ensureResolved();

        return in_array($branchId, $this->branchIds, true);
    }

    public function selectedLabel(): string
    {
        $this->ensureResolved();

        if ($this->allBranches) {
            return 'Semua Cabang';
        }

        return $this->optionsById[$this->selectedBranchId ?? 0]['label'] ?? 'Tanpa cabang';
    }

    public function selectedSlug(): string
    {
        $this->ensureResolved();

        if ($this->allBranches) {
            return 'all';
        }

        return $this->optionsById[$this->selectedBranchId ?? 0]['slug'] ?? '';
    }

    /** @return array<int, array{id:int,slug:string,label:string}> */
    public function branchOptions(): array
    {
        $this->ensureResolved();

        return array_values($this->optionsById);
    }

    /** @return array<int, string> */
    public function branchSlugs(): array
    {
        $this->ensureResolved();

        $slugs = [];
        foreach ($this->branchIds as $branchId) {
            $slug = trim((string) ($this->optionsById[$branchId]['slug'] ?? ''));
            if ($slug !== '') {
                $slugs[] = $slug;
            }
        }

        return $slugs;
    }

    /** @return array<string, string> */
    public function branchLabelsBySlug(): array
    {
        $this->ensureResolved();

        $labels = [];
        foreach ($this->optionsById as $option) {
            $slug = trim((string) ($option['slug'] ?? ''));
            if ($slug === '') {
                continue;
            }
            $label = trim((string) ($option['label'] ?? ''));
            $labels[$slug] = $label !== '' ? $label : strtoupper($slug);
        }

        return $labels;
    }

    public function tabBranchId(?Request $request = null): int|string|null
    {
        $request ??= $this->currentRequest();
        $this->ensureResolved($request);
        if (! $request->query->has('branch_id') && ! $request->query->has('rekap_cabang')) {
            return null;
        }

        return $this->includesAllBranches()
            ? 'all'
            : $this->selectedBranchId();
    }

    /** @return array<int, array{id:int,slug:string,label:string}> */
    public function optionsById(): array
    {
        $this->ensureResolved();

        return $this->optionsById;
    }

    private function currentRequest(): Request
    {
        return app()->bound('request') && app('request') instanceof Request
            ? app('request')
            : $this->request;
    }

    private function ensureResolved(?Request $request = null): void
    {
        $activeRequest = $request ?? $this->currentRequest();
        if ($this->resolvedRequest === $activeRequest) {
            return;
        }

        $this->resolvedRequest = $activeRequest;
        $this->publicOptionsById = $this->branches->activeOptionsById();
        $this->optionsById = $this->user->isDeveloper()
            ? $this->branches->developerOptionsById()
            : $this->publicOptionsById;
        $this->readOnly = true;
        $this->resolve($activeRequest);
    }

    private function resolve(Request $request): void
    {
        if ($this->user->isDiscipleshipBranch()) {
            $branchId = $this->user->branchId();
            $this->selectedBranchId = $branchId !== null && isset($this->optionsById[$branchId]) ? $branchId : null;
            $this->branchIds = $this->selectedBranchId !== null ? [$this->selectedBranchId] : [];
            $this->allBranches = false;
            $this->readOnly = false;

            return;
        }

        $selected = $this->selectionFromRequest($request);
        if ($selected === null) {
            $stored = $request->session()->get('central_rekap_branch_id', 'all');
            $selected = is_numeric($stored) && isset($this->optionsById[(int) $stored]) ? (int) $stored : 'all';
        }

        if ($selected === 'all') {
            $this->selectedBranchId = null;
            $this->branchIds = array_map('intval', array_keys($this->publicOptionsById));
            $this->allBranches = true;
            $this->readOnly = true;

            return;
        }

        $this->selectedBranchId = $selected;
        $this->branchIds = [$selected];
        $this->allBranches = false;
        $this->readOnly = ! $this->user->isDeveloper();
    }

    private function selectionFromRequest(Request $request): int|string|null
    {
        if ($request->query->has('branch_id')) {
            $input = trim((string) $request->query('branch_id', 'all'));
            $selection = 'all';
            if ($input !== 'all' && ctype_digit($input) && isset($this->optionsById[(int) $input])) {
                $selection = (int) $input;
            }

            if ($request->session()->get('central_rekap_branch_id') !== $selection) {
                $request->session()->put('central_rekap_branch_id', $selection);
            }

            return $selection;
        }

        $legacyQuery = strtolower(trim((string) $request->query('rekap_cabang', '')));
        if ($legacyQuery !== '') {
            $branchId = $legacyQuery !== 'all'
                ? $this->branches->idForSlug($legacyQuery, $this->user->isDeveloper())
                : null;
            $selection = $branchId !== null && isset($this->optionsById[$branchId]) ? $branchId : 'all';

            if ($request->session()->get('central_rekap_branch_id') !== $selection) {
                $request->session()->put('central_rekap_branch_id', $selection);
            }

            return $selection;
        }

        return null;
    }
}
