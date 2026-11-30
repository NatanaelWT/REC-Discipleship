@if (($page ?? '') === 'dg_reports_recap')
  @php
      $renderAsTabPanel = (bool) ($renderAsTabPanel ?? false);
      $recap = is_array($recap ?? null)
          ? $recap
          : app(\App\Services\DgMeetingReports\DgMeetingReportRecapViewModel::class)->build(
              is_array($people ?? null) ? $people : [],
              is_array($groups ?? null) ? $groups : [],
              is_array($dgMeetingReports ?? null) ? $dgMeetingReports : [],
          );
      $groupRows = is_array($recap['group_rows'] ?? null) ? $recap['group_rows'] : [];
      $recapProgressFilterCounts = is_array($recap['progress_filter_counts'] ?? null)
          ? $recap['progress_filter_counts']
          : ['all' => count($groupRows), 'dg1' => 0, 'dg2' => 0, 'dg3' => 0];
      $reportCalendarByMonth = is_array($recap['calendar_by_month'] ?? null) ? $recap['calendar_by_month'] : [];
      $defaultCalendarMonth = trim((string) ($recap['default_calendar_month'] ?? '')) ?: date('Y-m');
      $recapDetailUrl = (string) ($recapDetailUrl ?? route('discipleship.reports-recap.detail'));
      $calendarReportMapJson = json_encode($reportCalendarByMonth, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
      $calendarBodyHtml = view('discipleship.meeting-reports.partials.calendar-body', [
          'calendarReportMapJson' => $calendarReportMapJson,
          'defaultCalendarMonth' => $defaultCalendarMonth,
      ])->render();
  @endphp

  @if (! $renderAsTabPanel)
    @php page_header('Rekap Jurnal Temu DG', $settings, $page, false, 'page-discipleship-table-scroll'); @endphp
    <div class="dg-meeting-recap-panel" data-dg-recap-panel data-dg-recap-detail-url="{{ $recapDetailUrl }}">
  @else
    <section
      class="discipleship-tab-panel discipleship-workspace__panel discipleship-list-panel dg-meeting-recap-panel"
      id="discipleship-tabpanel-meeting"
      role="tabpanel"
      aria-labelledby="discipleship-tab-meeting"
      tabindex="0"
      data-discipleship-tab-panel
      data-dg-recap-panel
      data-dg-recap-detail-url="{{ $recapDetailUrl }}"
      data-tab-key="meeting"
      data-page-title="Jurnal Temu DG"
      data-body-class="page-dg_reports_recap"
    >
  @endif

  @if (request()->query('error') === 'export_zip_unavailable')
    <div class="alert danger">Fitur export Excel belum tersedia karena ekstensi ZipArchive belum aktif.</div>
  @elseif (request()->query('error') === 'export_failed')
    <div class="alert danger">Export jurnal temu DG gagal. Silakan coba kembali.</div>
  @endif

  @include('discipleship.partials.page-header', [
      'header' => [
          'tools' => [
              'element' => 'div',
              'partial' => 'discipleship.partials.page-header-controls.meeting-recap',
              'data' => compact('recapProgressFilterCounts'),
          ],
      ],
  ])

  @include('partials.modal', [
      'id' => 'dg-recap-calendar-modal',
      'size' => 'wide',
      'modalAttrs' => ['data-dg-recap-calendar-modal' => true],
      'cardClass' => 'dg-recap-calendar-modal-card',
      'title' => 'Kalender Laporan DG',
      'subtitleHtml' => '<div class="dg-recap-subtext">Tanggal yang ditandai menunjukkan adanya laporan pertemuan DG.</div>',
      'closeAttrs' => ['data-dg-calendar-close' => true],
      'bodyClass' => 'dg-recap-calendar-modal-body',
      'bodyHtml' => $calendarBodyHtml,
  ])

  @include('partials.modal', [
      'id' => 'dg-recap-month-report-modal',
      'size' => 'wide',
      'modalAttrs' => ['data-dg-recap-month-report-modal' => true],
      'cardClass' => 'dg-recap-group-report-modal-card',
      'title' => 'Laporan Bulanan',
      'titleAttrs' => ['data-dg-recap-month-report-title' => true],
      'subtitleHtml' => '<div class="dg-recap-subtext" data-dg-recap-month-report-meta></div>',
      'closeAttrs' => ['data-dg-recap-month-report-close' => true],
      'bodyAttrs' => ['data-dg-recap-month-report-body' => true],
      'bodyHtml' => '<div class="panel-note">Gunakan tombol laporan bulanan pada modal kalender untuk melihat daftar laporan pada bulan aktif.</div>',
  ])

  @include('partials.modal', [
      'id' => 'dg-recap-date-report-modal',
      'size' => 'wide',
      'modalAttrs' => ['data-dg-recap-date-report-modal' => true],
      'cardClass' => 'dg-recap-group-report-modal-card',
      'title' => 'Laporan Tanggal',
      'titleAttrs' => ['data-dg-recap-date-report-title' => true],
      'subtitleHtml' => '<div class="dg-recap-subtext" data-dg-recap-date-report-meta></div>',
      'closeAttrs' => ['data-dg-recap-date-report-close' => true],
      'bodyAttrs' => ['data-dg-recap-date-report-body' => true],
      'bodyHtml' => '<div class="panel-note">Klik tanggal yang memiliki laporan pada kalender untuk melihat detailnya.</div>',
  ])

  @include('partials.modal', [
      'id' => 'dg-recap-photo-modal',
      'size' => 'media',
      'modalAttrs' => ['data-dg-recap-photo-modal' => true],
      'cardClass' => 'file-view-modal-card',
      'title' => 'Preview Foto',
      'titleAttrs' => ['data-dg-recap-photo-title' => true],
      'closeAttrs' => ['data-dg-recap-photo-close' => true],
      'bodyClass' => 'file-view-body',
      'bodyHtml' => '<div class="file-view-image-wrap" data-dg-recap-photo-wrap><img class="file-view-image" src="" alt="Preview Foto" data-dg-recap-photo-image></div>',
  ])

  <section class="card table-card-plain dg-recap-section-card">
    <div class="table-wrap" data-dg-recap-summary-scroll data-table-horizontal-scroll>
      <table class="table dg-recap-table" id="dg-recap-summary-table">
        <thead>
          <tr>
            <th>Pemimpin</th>
            <th>Progress</th>
            <th>Sesi Terakhir</th>
            <th>Laporan</th>
            <th>Laporan Terakhir</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($groupRows as $groupRow)
            @php
                $reportCount = (int) ($groupRow['report_count'] ?? 0);
                $reportGroupKey = (string) ($groupRow['report_group_key'] ?? '');
            @endphp
            <tr data-recap-progress="{{ (string) ($groupRow['progress_filter'] ?? '') }}">
              <td>
                <div class="dg-recap-main-cell">
                  <div class="dg-recap-main-title dg-recap-leader-name">{{ (string) ($groupRow['leader_name'] ?? '-') }}</div>
                  <div class="dg-recap-subtext">{{ (string) ($groupRow['members_label'] ?? 'Belum ada anggota') }}</div>
                </div>
              </td>
              <td>
                <span class="dg-recap-stage-pill {{ (string) ($groupRow['progress_class'] ?? 'is-neutral') }}">{{ (string) ($groupRow['progress'] ?? '-') }}</span>
              </td>
              <td>{{ (string) ($groupRow['last_material_label'] ?? '-') }}</td>
              <td>
                @if ($reportCount > 0 && $reportGroupKey !== '')
                  <button
                    class="dg-recap-number-chip is-accent dg-recap-report-trigger"
                    type="button"
                    data-dg-recap-modal-open
                    data-group-key="{{ $reportGroupKey }}"
                    data-group-title="{{ (string) ($groupRow['leader_name'] ?? '-') }}"
                    data-group-progress="{{ (string) ($groupRow['progress'] ?? '-') }}"
                    data-group-members="{{ (string) ($groupRow['members_label'] ?? 'Belum ada anggota') }}"
                  >{{ (string) $reportCount }}</button>
                @else
                  <div class="dg-recap-number-chip is-accent">{{ (string) $reportCount }}</div>
                @endif
              </td>
              <td>{{ (string) ($groupRow['last_meeting_label'] ?? '-') }}</td>
            </tr>
          @empty
            <tr>
              <td colspan="5">Belum ada kelompok yang terdaftar.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  @include('partials.modal', [
      'id' => 'dg-recap-group-report-modal',
      'size' => 'wide',
      'modalAttrs' => ['data-dg-recap-group-report-modal' => true],
      'cardClass' => 'dg-recap-group-report-modal-card',
      'title' => 'Daftar Laporan Kelompok',
      'titleAttrs' => ['data-dg-recap-group-report-title' => true],
      'subtitleHtml' => '<div class="dg-recap-subtext" data-dg-recap-group-report-meta></div>',
      'closeAttrs' => ['data-dg-recap-group-report-close' => true],
      'bodyAttrs' => ['data-dg-recap-group-report-body' => true],
      'bodyHtml' => '<div class="panel-note">Klik jumlah laporan pada tabel ringkasan kelompok untuk membuka detail laporan kelompok tersebut.</div>',
  ])

  @if ($renderAsTabPanel)
    </section>
  @else
    </div>
    @php page_footer(); @endphp
  @endif
@endif
