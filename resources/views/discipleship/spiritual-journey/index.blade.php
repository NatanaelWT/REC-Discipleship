@if (($page ?? '') === 'spiritual_journey')
  @php
      $branchRouteParams = current_user_branch_id() !== null
          ? ['branch_id' => current_user_branch_id()]
          : [];
      $renderAsTabPanel = (bool) ($renderAsTabPanel ?? false);
      $journeyFilter = trim((string) ($spiritualJourneyFilter ?? 'all'));
      $journeyFilterOptions = [
          'all' => 'Semua Peserta',
          'dg_without_kgap' => 'Minimal DG 1, Belum Kamp GAP',
      ];
      $spiritualJourneyFilterCounts = is_array($spiritualJourneyFilterCounts ?? null) ? $spiritualJourneyFilterCounts : [];
      $rows = is_array($spiritualJourneyRows ?? null)
          ? $spiritualJourneyRows
          : (is_array($rows ?? null) ? $rows : []);
      $errorCode = (string) request()->query('error', '');
  @endphp

  @if (! $renderAsTabPanel)
    @php page_header('Spiritual Journey', $settings, $page, false, 'page-discipleship-table-scroll'); @endphp
  @else
    <section
      class="discipleship-tab-panel discipleship-workspace__panel discipleship-list-panel journey-workspace-panel spiritual-journey-panel"
      id="discipleship-tabpanel-spiritual"
      role="tabpanel"
      aria-labelledby="discipleship-tab-spiritual"
      tabindex="0"
      data-discipleship-tab-panel
      data-tab-key="spiritual"
      data-page-title="Spiritual Journey"
      data-body-class="page-spiritual_journey"
      data-spiritual-detail-url-template="{{ route('discipleship.spiritual-journey.detail', ['participant' => '__id__'] + $branchRouteParams) }}"
    >
  @endif

  @if ($errorCode === 'export_zip_unavailable')
    <div class="alert danger">Fitur export Excel belum tersedia karena ekstensi ZipArchive belum aktif.</div>
  @elseif ($errorCode === 'export_failed')
    <div class="alert danger">Export Spiritual Journey gagal. Silakan coba kembali.</div>
  @endif

  @include('discipleship.partials.page-header', [
      'header' => [
          'tools' => [
              'element' => 'form',
              'method' => 'get',
              'action' => route('discipleship.spiritual-journey', $branchRouteParams),
              'attributes' => ['data-spiritual-journey-search-form' => true],
              'partial' => 'discipleship.partials.page-header-controls.spiritual-journey',
              'data' => compact(
                  'journeyFilter',
                  'journeyFilterOptions',
                  'spiritualJourneyFilterCounts',
                  'spiritualJourneySearch',
              ),
          ],
      ],
  ])

  <section
    class="card table-card-plain"
    data-spiritual-journey-list
    data-rows-url="{{ route('discipleship.spiritual-journey.rows', $branchRouteParams) }}"
    data-limit="{{ (string) ($spiritualJourneyLimit ?? 50) }}"
    data-has-more="{{ ! empty($hasMoreSpiritualJourneyRows) ? '1' : '0' }}"
    data-next-cursor="{{ (string) ($nextSpiritualJourneyCursor ?? '') }}"
  >
    <div class="table-wrap" data-spiritual-journey-scroll data-table-horizontal-scroll>
      <table class="table journey-dashboard-table" id="spiritual-journey-table">
        <colgroup>
          <col class="journey-col-name">
          <col class="journey-col-track">
        </colgroup>
        <thead>
          <tr>
            <th>Nama Peserta</th>
            <th>Spiritual Journey</th>
          </tr>
        </thead>
        <tbody data-spiritual-journey-list-body>
          @include('discipleship.spiritual-journey.partials.rows', ['rows' => $rows])
          <tr data-spiritual-journey-search-empty @if (count($rows) !== 0) hidden @endif>
            <td colspan="2" aria-live="polite">{{ (string) ($spiritualJourneyEmptyMessage ?? 'Peserta tidak ditemukan.') }}</td>
          </tr>
          <tr data-spiritual-journey-loading hidden>
            <td colspan="2" aria-live="polite">Memuat peserta...</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>

  @include('partials.modal', [
      'id' => 'spiritual-journey-view-modal',
      'size' => 'standard',
      'modalAttrs' => ['data-spiritual-journey-view-modal' => true],
      'cardClass' => 'member-view-modal-card msk-view-modal-card',
      'title' => 'Profil Peserta',
      'titleAttrs' => ['data-spiritual-journey-view-title' => true],
      'closeAttrs' => ['data-spiritual-journey-view-close' => true],
      'bodyAttrs' => ['data-spiritual-journey-view-body' => true],
      'bodyHtml' => '<div class="panel-note">Profil peserta belum dipilih.</div>',
      'footerHtml' => '<button class="btn ghost" type="button" data-spiritual-journey-view-close>Tutup</button>',
  ])

  @if ($renderAsTabPanel)
    </section>
  @else
    @php page_footer(); @endphp
  @endif
@endif
