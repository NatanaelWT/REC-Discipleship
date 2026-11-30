@php
    $panel = is_array($panel ?? null)
        ? $panel
        : app(\App\Services\DiscipleshipPeopleTree\PeopleTreePanelViewModel::class)->build(get_defined_vars(), request());
    $centralReadOnly = (bool) ($panel['centralReadOnly'] ?? false);
    $urls = is_array($panel['urls'] ?? null) ? $panel['urls'] : [];
    $errorAlert = $panel['errorAlert'] ?? null;
    $successAlerts = is_array($panel['successAlerts'] ?? null) ? $panel['successAlerts'] : [];
    $peopleSorted = is_array($panel['peopleSorted'] ?? null) ? $panel['peopleSorted'] : [];
    $peopleById = is_array($panel['peopleById'] ?? null) ? $panel['peopleById'] : [];
    $treeRootConfigs = is_array($panel['treeRootConfigs'] ?? null) ? $panel['treeRootConfigs'] : [];
    $childrenMap = is_array($panel['childrenMap'] ?? null) ? $panel['childrenMap'] : [];
    $groupsByLeader = is_array($panel['groupsByLeader'] ?? null) ? $panel['groupsByLeader'] : [];
    $membersById = is_array($panel['membersById'] ?? null) ? $panel['membersById'] : [];
    $dotExportBranch = (string) ($panel['dotExportBranch'] ?? '');
    $dotExportDisabled = (bool) ($panel['dotExportDisabled'] ?? false);
@endphp

<section
  class="discipleship-tab-panel discipleship-workspace__panel discipleship-tree-panel"
  id="discipleship-tabpanel-tree"
  role="tabpanel"
  aria-labelledby="discipleship-tab-tree"
  tabindex="0"
  data-discipleship-tab-panel
  data-tab-key="tree"
  data-page-title="Pohon Pemuridan"
  data-tree-person-detail-url-template="{{ (string) ($urls['person_detail'] ?? '') }}"
  data-tree-group-detail-url-template="{{ (string) ($urls['group_detail'] ?? '') }}"
>
  @if (is_string($errorAlert) && $errorAlert !== '')
    <div class="alert danger">{{ $errorAlert }}</div>
  @endif

  @foreach ($successAlerts as $successMessage)
    <div class="alert success">{{ $successMessage }}</div>
  @endforeach

  <section class="tree-v2-surface">
    <div class="tree-v2-toolbar">
      <div class="tree-v2-search">
        <form method="post" action="{{ (string) ($urls['export_dot'] ?? '') }}" class="tree-v2-export-form">
          @csrf
          <input type="hidden" name="action" value="export_pohon_pemuridan_dot">
          <input type="hidden" name="export_cabang" value="{{ $dotExportBranch }}">
          <button
            class="btn tiny ghost tree-v2-export-dot"
            type="submit"
            @if ($dotExportDisabled)
              disabled
              aria-disabled="true"
              title="Pilih satu cabang dulu"
            @else
              title="Export .dot"
            @endif
          >{!! icon_svg('download') !!}<span>Export .dot</span></button>
        </form>
        <input
          type="search"
          list="tree-person-search-list"
          placeholder="Cari nama di pohon..."
          aria-label="Cari nama di pohon"
          autocomplete="off"
          data-tree-search-input
        >
        <button class="btn tiny ghost" type="button" data-tree-search-submit>Cari</button>
        <datalist id="tree-person-search-list">
          @foreach ($peopleSorted as $searchPerson)
            @php $searchName = trim((string) ($searchPerson['name'] ?? '')); @endphp
            @if ($searchName !== '')
              <option value="{{ $searchName }}"></option>
            @endif
          @endforeach
        </datalist>
      </div>
      <div class="zoom-controls tree-hero-zoom-controls" data-zoom-controls>
        <button class="btn tiny ghost" type="button" data-zoom-out aria-label="Perkecil zoom">-</button>
        <span class="zoom-value" data-zoom-value>50%</span>
        <button class="btn tiny ghost" type="button" data-zoom-in aria-label="Perbesar zoom">+</button>
      </div>
    </div>
    <div class="tree-v2-scroll drag-scroll" data-drag-scroll>
      <div class="tree-v2-zoom" data-tree-zoom>
        <div class="tree-v2-graph" role="tree" aria-label="Grafik pohon DG vertikal">
          <ul class="tree-v2-root">
            @foreach ($treeRootConfigs as $treeRootConfig)
              @php
                  $treeRootId = is_array($treeRootConfig) ? trim((string) ($treeRootConfig['id'] ?? '')) : '';
              @endphp
              @if ($treeRootId !== '')
                @php
                    render_people_tree_v3($treeRootId, $peopleById, $childrenMap, $groupsByLeader, $membersById, $treeRootId, [], 0, ! $centralReadOnly);
                @endphp
              @endif
            @endforeach
          </ul>
        </div>
      </div>
    </div>
  </section>

  @include('discipleship.people-tree.partials.group-history-modal', [
      'centralReadOnly' => $centralReadOnly,
      'allowGroupDelete' => true,
      'groupHistoryModalId' => 'tree-v2-history-modal',
  ])

  @include('discipleship.people-tree.partials.person-profile-modal', [
      'centralReadOnly' => $centralReadOnly,
      'showActions' => true,
      'personProfileModalId' => 'tree-v2-person-profile-modal',
  ])

  @if (! $centralReadOnly)
    @include('discipleship.people-tree.partials.manage-modals', ['panel' => $panel])
  @endif
</section>
