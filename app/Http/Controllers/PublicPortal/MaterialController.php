<?php

namespace App\Http\Controllers\PublicPortal;

use App\Enums\PublicMaterialMenuKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublicMaterials\ShowPublicMaterialRequest;
use App\Models\PublicMaterialFile;
use App\Services\PublicMaterials\PublicMaterialCatalog;
use App\Services\PublicMaterials\PublicMaterialUploader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MaterialController extends Controller
{
    public function redirectToMenu(ShowPublicMaterialRequest $request): RedirectResponse
    {
        $menuKey = $request->materialMenuKey();
        if ($menuKey === '') {
            return redirect()->route('home');
        }

        return redirect()->route('materials.show', ['menu' => $menuKey]);
    }

    public function show(
        ShowPublicMaterialRequest $request,
        PublicMaterialCatalog $catalog,
    ): RedirectResponse|View {
        $menu = $catalog->menu($request->materialMenuKey());
        if (! $menu instanceof PublicMaterialMenuKey) {
            return redirect()->route('home');
        }

        $materialRows = $catalog->filesForMenu($menu);

        return view('public.materials.index', [
            'settings' => ['church_name' => app_church_name()],
            'menu' => $menu->value,
            'menuLabel' => $menu->label(),
            'menuSubtitle' => $menu->subtitle(),
            'menuFolder' => $menu->folder(),
            'materialRows' => $materialRows,
            'canManageMaterials' => can_manage_public_materials(),
            'materialStatus' => trim((string) $request->query('material_status', '')),
            'materialError' => trim((string) $request->query('material_error', '')),
        ]);
    }

    public function upload(
        Request $request,
        string $menu,
        PublicMaterialUploader $uploader,
    ): RedirectResponse {
        if (! can_manage_public_materials()) {
            abort(403, 'Akses tidak diizinkan.');
        }

        $menu = PublicMaterialMenuKey::fromKey($menu);
        if (! $menu instanceof PublicMaterialMenuKey) {
            abort(404, 'Menu tidak ditemukan.');
        }

        $result = $uploader->upload(
            $menu,
            $request->file('material_file'),
            (string) $request->input('title', ''),
        );
        if (empty($result['ok'])) {
            return $this->redirectToMaterialMenu($menu, [
                'material_error' => (string) ($result['error'] ?? 'upload_failed'),
            ]);
        }

        return $this->redirectToMaterialMenu($menu, ['material_status' => 'uploaded']);
    }

    public function rename(
        Request $request,
        string $menu,
        PublicMaterialFile $churchFile,
        PublicMaterialUploader $uploader,
    ): RedirectResponse {
        if (! can_manage_public_materials()) {
            abort(403, 'Akses tidak diizinkan.');
        }

        $menu = PublicMaterialMenuKey::fromKey($menu);
        if (! $menu instanceof PublicMaterialMenuKey || (string) ($churchFile->menu ?? '') !== $menu->value) {
            abort(404, 'File tidak ditemukan.');
        }

        if (! $uploader->rename($churchFile, (string) $request->input('title', ''))) {
            return $this->redirectToMaterialMenu($menu, ['material_error' => 'missing_title']);
        }

        return $this->redirectToMaterialMenu($menu, ['material_status' => 'renamed']);
    }

    /**
     * @param  array<string, string>  $query
     */
    private function redirectToMaterialMenu(PublicMaterialMenuKey $menu, array $query = []): RedirectResponse
    {
        return redirect()->route('materials.show', array_merge(['menu' => $menu->value], $query));
    }
}
