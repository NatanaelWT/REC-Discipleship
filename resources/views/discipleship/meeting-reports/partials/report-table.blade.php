@php
    $rows = is_array($rows ?? null) ? $rows : [];
    $emptyMessage = trim((string) ($emptyMessage ?? 'Belum ada laporan.'));
@endphp

@if (count($rows) === 0)
  <div class="panel-note">{{ $emptyMessage }}</div>
@else
  <div class="table-wrap dg-recap-group-report-table-wrap">
    <table class="table dg-recap-table dg-recap-group-report-table">
      <thead>
        <tr>
          <th>Tanggal</th>
          <th>Pemimpin</th>
          <th>Anggota</th>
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
        @foreach ($rows as $modalRow)
          @php
              $qualityTags = is_array($modalRow['quality_tags'] ?? null) ? $modalRow['quality_tags'] : [];
              $meetingPhotos = is_array($modalRow['meeting_photos'] ?? null) ? $modalRow['meeting_photos'] : [];
              $groupProgressLabel = trim((string) ($modalRow['group_progress'] ?? ''));
              $absentReasonLabel = trim((string) ($modalRow['absent_reason_label'] ?? ''));
              $meditationMetaLabel = trim((string) ($modalRow['meditation_meta_label'] ?? ''));
              $photoCount = count($meetingPhotos);
              $photoPreview = array_slice($meetingPhotos, 0, 3);
          @endphp
          <tr>
            <td class="dg-recap-text">
              <div class="dg-recap-main-cell">
                <div class="dg-recap-main-title">{{ (string) ($modalRow['meeting_date'] ?? '-') }}</div>
              </div>
            </td>
            <td>{{ (string) ($modalRow['leader_name'] ?? '-') }}</td>
            <td class="dg-recap-text">
              {{ (string) ($modalRow['group_label'] ?? 'Belum ada anggota') }}
              @if ($groupProgressLabel !== '')
                <div class="dg-recap-subtext">Progress: {{ $groupProgressLabel }}</div>
              @endif
            </td>
            <td class="dg-recap-text">{{ (string) ($modalRow['material_topic'] ?? '-') }}</td>
            <td class="dg-recap-text">
              {{ (string) ($modalRow['absent_label'] ?? '-') }}
              @if ($absentReasonLabel !== '')
                <div class="dg-recap-subtext">Alasan: {{ $absentReasonLabel }}</div>
              @endif
            </td>
            <td>
              @if (count($qualityTags) === 0)
                -
              @else
                <div class="dg-recap-chip-list">
                  @foreach ($qualityTags as $tag)
                    <span class="chip">{{ (string) $tag }}</span>
                  @endforeach
                </div>
              @endif
            </td>
            <td>
              <div class="dg-recap-number-chip">{{ (string) ($modalRow['sharing_label'] ?? '-') }}</div>
            </td>
            <td class="dg-recap-text">
              {{ (string) ($modalRow['meditation_label'] ?? '-') }}
              @if ($meditationMetaLabel !== '')
                <div class="dg-recap-subtext">{{ $meditationMetaLabel }}</div>
              @endif
            </td>
            <td class="dg-recap-text">{{ (string) ($modalRow['notes_label'] ?? '-') }}</td>
            <td class="dg-recap-text">
              @if ($photoCount <= 0)
                -
              @else
                {{ (string) $photoCount }} foto
                @if (count($photoPreview) > 0)
                  <div class="dg-recap-photo-links">
                    @foreach ($photoPreview as $photoRow)
                      @php
                          $photoPath = trim((string) ($photoRow['path'] ?? ''));
                          $photoUrl = $photoPath !== '' ? secure_upload_url($photoPath) : '';
                      @endphp
                      @if ($photoUrl !== '')
                        <button
                          class="note-link dg-recap-photo-trigger"
                          type="button"
                          data-dg-recap-photo-open
                          data-photo-src="{{ $photoUrl }}"
                          data-photo-title="Preview Foto"
                        >Lihat Foto</button>
                      @endif
                    @endforeach
                  </div>
                @endif
                @if ($photoCount > 3)
                  <div class="dg-recap-subtext">+{{ (string) ($photoCount - 3) }} foto lainnya</div>
                @endif
              @endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
@endif
