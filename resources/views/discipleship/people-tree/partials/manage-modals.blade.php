@php
    $urls = is_array($panel['urls'] ?? null) ? $panel['urls'] : [];
    $editId = (string) ($panel['editId'] ?? '');
    $rootLeaderId = (string) ($panel['rootLeaderId'] ?? 'virtual_injil');
    $progressOptions = is_array($panel['progressOptions'] ?? null) ? $panel['progressOptions'] : ['DG 1', 'DG 2', 'DG 3'];
    $completedMskPlaceholder = (string) ($panel['completedMskPlaceholder'] ?? '- Pilih Peserta MSK 12/12 -');
    $completedMskSorted = is_array($panel['completedMskSorted'] ?? null) ? $panel['completedMskSorted'] : [];
    $memberToPersonId = is_array($panel['memberToPersonId'] ?? null) ? $panel['memberToPersonId'] : [];
    $leaderCandidatesSorted = is_array($panel['leaderCandidatesSorted'] ?? null) ? $panel['leaderCandidatesSorted'] : [];
    $editGroupOptions = is_array($panel['editGroupOptions'] ?? null) ? $panel['editGroupOptions'] : [];
    $groupUpgradeSources = is_array($panel['groupUpgradeSources'] ?? null) ? $panel['groupUpgradeSources'] : [];

    $peopleModalBodyHtml = view('discipleship.people-tree.partials.people-modal-body', [
        'savePersonUrl' => (string) ($urls['save_person'] ?? ''),
        'completedMskPlaceholder' => $completedMskPlaceholder,
        'completedMskSorted' => $completedMskSorted,
        'memberToPersonId' => $memberToPersonId,
        'editGroupOptions' => $editGroupOptions,
    ])->render();

    $groupModalBodyHtml = view('discipleship.people-tree.partials.group-modal-body', [
        'saveGroupUrl' => (string) ($urls['save_group'] ?? ''),
        'leaderCandidatesSorted' => $leaderCandidatesSorted,
        'rootLeaderId' => $rootLeaderId,
        'progressOptions' => $progressOptions,
        'groupUpgradeSources' => $groupUpgradeSources,
    ])->render();

    $moveGroupModalBodyHtml = view('discipleship.people-tree.partials.move-group-modal-body', [
        'moveGroupUrl' => (string) ($urls['move_person_group'] ?? ''),
        'groupUpgradeSources' => $groupUpgradeSources,
    ])->render();
@endphp

@include('partials.modal', [
    'id' => 'people-modal',
    'size' => 'standard',
    'modalAttrs' => [
        'data-modal' => true,
        'data-edit-id' => $editId,
    ],
    'title' => 'Modal',
    'titleAttrs' => ['data-modal-title' => true],
    'closeAttrs' => ['data-modal-close' => true],
    'bodyHtml' => $peopleModalBodyHtml,
])

@include('partials.modal', [
    'id' => 'group-modal',
    'size' => 'standard',
    'modalAttrs' => ['data-group-modal' => true],
    'title' => 'Kelompok',
    'titleAttrs' => ['data-group-title' => true],
    'closeAttrs' => ['data-group-close' => true],
    'bodyHtml' => $groupModalBodyHtml,
])

@include('partials.modal', [
    'id' => 'move-group-modal',
    'size' => 'standard',
    'modalAttrs' => ['data-tree-v2-move-group-modal' => true],
    'title' => 'Pindah Kelompok',
    'titleAttrs' => ['data-tree-v2-move-group-title' => true],
    'closeAttrs' => ['data-tree-v2-move-group-close' => true],
    'bodyHtml' => $moveGroupModalBodyHtml,
])

<div class="is-hidden" data-group-member-sources>
  @foreach ($groupUpgradeSources as $existingGroup)
    @php $existingGroupId = trim((string) ($existingGroup['id'] ?? '')); @endphp
    @if ($existingGroupId !== '')
      <script type="application/json" data-group-member-source="{{ $existingGroupId }}">{!! (string) ($existingGroup['payload_json'] ?? '{}') !!}</script>
    @endif
  @endforeach
</div>

@include('partials.modal', [
    'id' => 'tree-v2-action-modal',
    'size' => 'compact',
    'modalAttrs' => ['data-tree-v2-action-modal' => true],
    'cardClass' => 'tree-v2-action-modal-card',
    'title' => 'Aksi',
    'titleAttrs' => ['data-tree-v2-action-title' => true],
    'closeAttrs' => ['data-tree-v2-action-close' => true],
    'bodyHtml' => '<div class="modal-actions tree-v2-action-buttons">'
        .'<button class="btn ghost" type="button" data-tree-v2-action-do="view_history">Lihat History</button>'
        .'<button class="btn" type="button" data-tree-v2-action-do="edit_group">Edit Kelompok</button>'
        .'<button class="btn" type="button" data-tree-v2-action-do="add_group">Tambah Kelompok</button>'
        .'<button class="btn" type="button" data-tree-v2-action-do="add_member">Tambah Anggota</button>'
        .'<button class="btn" type="button" data-tree-v2-action-do="edit_person">Edit Orang</button>'
        .'<button class="btn danger" type="button" data-tree-v2-action-do="leave_group">Keluar dari DG Ini</button>'
        .'<button class="btn danger" type="button" data-tree-v2-action-do="delete_person">Hapus Data Anggota</button>'
        .'<button class="btn secondary" type="button" data-tree-v2-action-do="complete_group">Tandai DG Selesai</button>'
        .'<button class="btn secondary" type="button" data-tree-v2-action-do="reactivate_group">Aktifkan Kembali DG</button>'
        .'<button class="btn" type="button" data-tree-v2-action-do="upgrade_group">Upgrade DG</button>'
        .'</div>',
])

<button class="is-hidden" type="button" data-tree-v2-proxy="add-member" data-modal-open="add"></button>
<button class="is-hidden" type="button" data-tree-v2-proxy="edit-person" data-modal-open="edit"></button>
<button class="is-hidden" type="button" data-tree-v2-proxy="add-group" data-group-open="add"></button>
<button class="is-hidden" type="button" data-tree-v2-proxy="edit-group" data-group-open="edit"></button>
<button class="is-hidden" type="button" data-tree-v2-proxy="view-history" data-tree-v2-history-open=""></button>

<form method="post" action="{{ (string) ($urls['leave_person_group'] ?? '') }}" class="is-hidden" data-tree-v2-leave-form>
  @csrf
  <input type="hidden" name="action" value="leave_person_group">
  <input type="hidden" name="return_page" value="people_tree">
  <input type="hidden" name="id" value="">
  <input type="hidden" name="group_id" value="">
</form>
<form method="post" action="{{ (string) ($urls['delete_person'] ?? '') }}" class="is-hidden" data-tree-v2-delete-person-form>
  @csrf
  <input type="hidden" name="action" value="delete_person">
  <input type="hidden" name="return_page" value="people_tree">
  <input type="hidden" name="id" value="">
</form>
<form
  method="post"
  action="{{ (string) ($urls['delete_group'] ?? '') }}"
  class="is-hidden"
  data-tree-v2-delete-group-form
  data-delete-url-template="{{ (string) ($urls['delete_group'] ?? '') }}"
>
  @csrf
  @method('DELETE')
  <input type="hidden" name="return_page" value="people_tree">
</form>
<form method="post" action="{{ (string) ($urls['complete_group'] ?? '') }}" class="is-hidden" data-tree-v2-complete-group-form>
  @csrf
  <input type="hidden" name="action" value="complete_group">
  <input type="hidden" name="return_page" value="people_tree">
  <input type="hidden" name="id" value="">
</form>
<form method="post" action="{{ (string) ($urls['reactivate_group'] ?? '') }}" class="is-hidden" data-tree-v2-reactivate-group-form>
  @csrf
  <input type="hidden" name="action" value="reactivate_group">
  <input type="hidden" name="return_page" value="people_tree">
  <input type="hidden" name="id" value="">
</form>
