<div class="journey-history-view tree-group-history-view">
  <div class="journey-history-summary">
    <div class="journey-history-summary-main">
      <div class="journey-history-summary-name">{{ $groupName }}</div>
      <div class="journey-history-summary-sub">{{ $groupStage }} &bull; {{ $groupStatusText }}</div>
    </div>
    <div class="journey-history-summary-badges">
      <span class="journey-history-chip">Jurnal {{ (string) $reportCount }}</span>
      <span class="journey-history-chip">Laporan {{ $latestReportDateLabel }}</span>
    </div>
  </div>

  @if ($groupNotes !== '')
    <div class="journey-history-section-title">Catatan Kelompok</div>
    <div class="journey-history-item-note tree-group-history-note">{{ $groupNotes }}</div>
  @endif

  <section class="tree-group-history-roster">
    <div class="tree-group-history-roster-head">
      <div class="journey-history-section-title">Pemimpin &amp; Anggota</div>
      <span>{{ (string) count($leadershipItems) }} pemimpin - {{ (string) count($membershipItems) }} anggota</span>
    </div>
    @if (count($leadershipItems) === 0 && count($membershipItems) === 0)
      <div class="journey-history-empty">Belum ada histori pemimpin atau anggota.</div>
    @else
      <div class="tree-group-history-roster-list">
        @foreach ($leadershipItems as $item)
          <article class="tree-group-history-roster-pill is-leader">
            <span class="tree-group-history-roster-kind">Pemimpin</span>
            <strong>{{ $item['name'] }}</strong>
            <span class="tree-group-history-roster-meta">{{ $item['meta'] }}</span>
            @if ($item['note'] !== '')
              <span class="tree-group-history-roster-note">{{ $item['note'] }}</span>
            @endif
          </article>
        @endforeach
        @foreach ($membershipItems as $item)
          <article class="tree-group-history-roster-pill is-member">
            <span class="tree-group-history-roster-kind">Anggota</span>
            <strong>{{ $item['name'] }}</strong>
            <span class="tree-group-history-roster-meta">{{ $item['meta'] }}</span>
            @if ($item['note'] !== '')
              <span class="tree-group-history-roster-note">{{ $item['note'] }}</span>
            @endif
          </article>
        @endforeach
      </div>
    @endif
  </section>

  <div class="journey-history-section-title">Riwayat Jurnal Temu DG</div>
  @if (count($reportItems) === 0)
    <div class="journey-history-empty">Belum ada jurnal DG yang tersimpan untuk kelompok ini.</div>
  @else
    <div class="table-wrap dg-recap-group-report-table-wrap tree-group-journal-table-wrap">
      <table class="table dg-recap-table dg-recap-group-report-table tree-group-journal-table">
        <thead>
          <tr>
            <th>Tanggal</th>
            <th>Materi</th>
            <th>Anggota Tidak Hadir</th>
            <th>Kualitas Pemimpin</th>
            <th>Sharing</th>
            <th>Pembagi Meditasi</th>
            <th>Catatan</th>
            <th>Foto</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($reportItems as $report)
            <tr>
              <td class="dg-recap-text">
                <div class="dg-recap-main-cell">
                  <div class="dg-recap-main-title">{{ $report['meeting_date_label'] }}</div>
                  @if ($report['progress'] !== '')
                    <div><span class="dg-recap-stage-pill {{ $report['stage_pill_class'] }}">{{ $report['progress'] }}</span></div>
                  @endif
                  @if ($report['created_at_label'] !== '')
                    <div class="dg-recap-subtext">Dikirim {{ $report['created_at_label'] }}</div>
                  @endif
                </div>
              </td>
              <td class="dg-recap-text">{{ $report['material_topic'] }}</td>
              <td class="dg-recap-text">
                {{ $report['absent_label'] }}
                @if ($report['absence_reason'] !== '')
                  <div class="dg-recap-subtext">Alasan: {{ $report['absence_reason'] }}</div>
                @endif
              </td>
              <td>
                @if (count($report['quality_tags']) === 0)
                  -
                @else
                  <div class="dg-recap-chip-list">
                    @foreach ($report['quality_tags'] as $tag)
                      <span class="chip">{{ $tag }}</span>
                    @endforeach
                  </div>
                @endif
              </td>
              <td><div class="dg-recap-number-chip">{{ $report['sharing_label'] }}</div></td>
              <td class="dg-recap-text">
                {{ $report['meditation_sharer_names'] }}
                <div class="dg-recap-subtext">Min. renungan {{ (string) $report['meditation_min_times'] }}x</div>
              </td>
              <td class="dg-recap-text">{{ $report['additional_notes'] }}</td>
              <td class="dg-recap-text">
                @if ($report['photo_count'] === 0)
                  -
                @else
                  {{ (string) $report['photo_count'] }} foto
                  <div class="dg-recap-photo-links tree-group-journal-photo-links">
                    @foreach ($report['photo_links'] as $photo)
                      <a class="note-link" href="{{ $photo['url'] }}" target="_blank" rel="noopener" title="{{ $photo['name'] }}">{{ $photo['label'] }}</a>
                    @endforeach
                  </div>
                  @if ($report['photo_count'] > 3)
                    <div class="dg-recap-subtext">+{{ (string) ($report['photo_count'] - 3) }} foto lainnya</div>
                  @endif
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif
</div>
