@if (($page ?? '') === 'msk_classes')
  @php
      $branchRouteParams = current_user_branch_id() !== null
          ? ['branch_id' => current_user_branch_id()]
          : [];
      $renderAsTabPanel = (bool) ($renderAsTabPanel ?? false);
      $centralReadOnly = is_effective_central_discipleship_readonly();
      $mskIndexAction = route('discipleship.msk-classes', $branchRouteParams);
      $mskStoreAction = route('discipleship.msk-classes.store', $branchRouteParams);
      $mskImportAction = route('discipleship.msk-classes.import', $branchRouteParams);
      $mskExportAction = route('discipleship.msk-classes.export', $branchRouteParams);

      $queryBag = request()->query;
      $successAlerts = [
          'saved' => 'Data peserta kelas MSK berhasil disimpan.',
          'reactivated' => 'Data peserta kelas MSK berhasil diaktifkan kembali.',
          'deleted' => 'Data peserta kelas MSK berhasil dinonaktifkan.',
          'permanently_deleted' => 'Data peserta kelas MSK berhasil dihapus permanen.',
          'converted' => 'Peserta luar yang menyelesaikan 12 sesi otomatis ditambahkan ke data pemuridan.',
      ];
      $errorCode = trim((string) request()->query('error', ''));
      $errorMessages = [
          'invalid_msk_source' => 'Jenis peserta tidak valid. Pilih dari peserta terdaftar atau peserta luar.',
          'missing_msk_member' => 'Pilih peserta jika jenis peserta adalah dari daftar peserta terdaftar.',
          'duplicate_msk_member' => 'Peserta tersebut sudah terdaftar di kelas MSK dan tidak bisa dipilih lagi.',
          'missing_msk_name' => 'Nama peserta luar wajib diisi.',
          'invalid_msk_batch_month' => 'Bulan batch MSK tidak valid. Pilih bulan dan tahun yang benar.',
          'invalid_msk_birth_date' => 'Tanggal lahir tidak valid. Gunakan tanggal lengkap atau format dd-mm untuk tanggal-bulan saja.',
          'invalid_msk_email' => 'Email peserta tidak valid.',
          'invalid_msk_photo_type' => 'Format foto peserta tidak didukung. Gunakan JPG/PNG/WEBP.',
          'msk_photo_too_large' => 'Ukuran foto peserta terlalu besar. Maksimal 5 MB per file.',
          'msk_photo_upload_failed' => 'Upload foto peserta gagal. Coba ulangi lagi.',
          'invalid_msk_participant' => 'Data peserta kelas MSK tidak ditemukan.',
          'msk_participant_has_active_dg_connection' => 'Peserta tidak dapat dinonaktifkan karena masih menjadi pemimpin, pendamping, atau anggota DG aktif.',
          'msk_participant_must_be_inactive' => 'Peserta harus dinonaktifkan sebelum dapat dihapus permanen.',
          'export_zip_unavailable' => 'Fitur export Excel belum tersedia di server (ekstensi ZipArchive belum aktif).',
          'export_template_missing' => 'Template export MSK tidak ditemukan atau rusak.',
          'export_failed' => 'Export data kelas MSK gagal. Coba ulangi lagi.',
      ];

      $participantsById = is_array($participantsById ?? null) ? $participantsById : index_by_id($mskClasses);
      $editId = trim((string) ($editId ?? request()->query('edit', '')));
      $editParticipant = is_array($editParticipant ?? null)
          ? $editParticipant
          : ($editId !== '' ? ($participantsById[$editId] ?? null) : null);
      $autoOpenEditParticipantId = trim((string) ($autoOpenEditParticipantId ?? ''));
      if ($editParticipant !== null) {
          $autoOpenEditParticipantId = $editId;
      }
      $missingEditParticipant = $editId !== '' && $editParticipant === null && $errorCode === '';

      $requestedViewId = trim((string) ($requestedViewId ?? request()->query('view', '')));
      $autoOpenViewParticipantId = trim((string) ($autoOpenViewParticipantId ?? ''));
      $missingViewParticipant = false;
      if ($requestedViewId !== '') {
          if (isset($participantsById[$requestedViewId])) {
              $autoOpenViewParticipantId = $requestedViewId;
          } elseif ($errorCode === '') {
              $missingViewParticipant = true;
          }
      }

      $createMskFormContent = '';
      if (! $centralReadOnly) {
          $createMskFormContent = view('discipleship.msk-participants.partials.form', [
              'participant' => [
                  'id' => '',
                  'full_name' => '',
                  'gender' => '',
                  'birth_date' => '',
                  'birth_place' => '',
                  'address' => '',
                  'email' => '',
                  'whatsapp' => '',
                  'photos' => [],
                  'msk_month' => $latestBatchMonth,
                  'session_numbers' => [],
                  'notes' => '',
              ],
              'batchMonth' => $batchMonthFilterParam,
              'closeActionAttr' => 'data-msk-create-close',
              'mskStoreAction' => $mskStoreAction,
          ])->render();
      }
      $mskViewFooterHtml = '<div class="msk-view-modal-actions" data-msk-view-actions></div>'
          .'<button class="btn tiny ghost" type="button" data-msk-view-close>Tutup</button>';
  @endphp

  @if (! $renderAsTabPanel)
    @php page_header('Kelas MSK', $settings, $page, false, 'page-discipleship-table-scroll'); @endphp
  @else
    <section
      class="discipleship-tab-panel discipleship-workspace__panel discipleship-list-panel journey-workspace-panel msk-classes-panel"
      id="discipleship-tabpanel-msk"
      role="tabpanel"
      aria-labelledby="discipleship-tab-msk"
      tabindex="0"
      data-discipleship-tab-panel
      data-tab-key="msk"
      data-page-title="Kelas MSK"
      data-body-class="page-msk_classes"
      data-msk-detail-url-template="{{ route('discipleship.msk-classes.detail', ['participant' => '__id__'] + $branchRouteParams) }}"
    >
  @endif

  @foreach ($successAlerts as $queryKey => $alertMessage)
    @if ($queryBag->has($queryKey))
      <div class="alert success">{{ $alertMessage }}</div>
    @endif
  @endforeach

  @if ($errorCode !== '' && isset($errorMessages[$errorCode]))
    <div class="alert danger">{{ $errorMessages[$errorCode] }}</div>
  @endif

  @if (! $centralReadOnly)
    @php render_pemuridan_import_feedback(); @endphp
  @endif

  @if ($missingEditParticipant)
    <div class="alert danger">Data peserta kelas MSK yang ingin diedit tidak ditemukan.</div>
  @endif

  @if ($missingViewParticipant)
    <div class="alert danger">Data peserta kelas MSK yang ingin dilihat tidak ditemukan.</div>
  @endif

  @include('discipleship.partials.page-header', [
      'header' => [
          'tools' => [
              'element' => 'div',
              'attributes' => ['class' => 'table-tools msk-table-tools'],
              'partial' => 'discipleship.partials.page-header-controls.msk',
              'data' => compact(
                  'centralReadOnly',
                  'mskIndexAction',
                  'mskImportAction',
                  'mskExportAction',
                  'batchMonthOptions',
                  'editId',
                  'editParticipant',
                  'autoOpenViewParticipantId',
                  'participantsSearch',
                  'batchMonthFilterIsAll',
                  'totalParticipantsAll',
                  'batchMonthFilter',
                  'batchMonthMap',
                  'batchMonthFilterParam',
              ),
          ],
      ],
  ])

  <section
    class="card table-card-plain"
    data-msk-list
    data-rows-url="{{ route('discipleship.msk-classes.rows', $branchRouteParams) }}"
    data-limit="{{ (string) ($mskLimit ?? 50) }}"
    data-has-more="{{ ! empty($hasMoreMskRows) ? '1' : '0' }}"
    data-next-cursor="{{ (string) ($nextMskCursor ?? '') }}"
  >
    <div class="table-wrap" data-msk-scroll>
      <table class="table" id="msk-table">
        <thead>
          <tr>
            <th>Nama Peserta</th>
            <th>Bulan MSK</th>
            <th>Progress Sesi</th>
            <th>Status</th>
            <th>WhatsApp</th>
          </tr>
        </thead>
        <tbody data-msk-list-body>
          @include('discipleship.msk-participants.partials.rows', compact('participantsFilteredByBatch', 'centralReadOnly', 'batchMonthFilterParam'))
          <tr data-msk-search-empty @if ((int) $totalParticipantsFiltered !== 0) hidden @endif>
            <td colspan="5" aria-live="polite">{{ (string) ($mskEmptyMessage ?? 'Peserta tidak ditemukan.') }}</td>
          </tr>
          <tr data-msk-loading hidden>
            <td colspan="5" aria-live="polite">Memuat peserta...</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>

  @include('partials.modal', [
      'id' => 'msk-view-modal',
      'size' => 'standard',
      'modalAttrs' => [
          'data-msk-view-modal' => true,
          'data-msk-view-auto-open' => $autoOpenViewParticipantId,
      ],
      'cardClass' => 'member-view-modal-card msk-view-modal-card',
      'title' => 'Detail Peserta MSK',
      'titleAttrs' => ['data-msk-view-title' => true],
      'closeAttrs' => ['data-msk-view-close' => true],
      'bodyAttrs' => ['data-msk-view-body' => true],
      'bodyHtml' => '<div class="panel-note msk-modal-empty-state">Klik nama peserta untuk membuka detail peserta MSK.</div>',
      'footerHtml' => $mskViewFooterHtml,
  ])

  @if (! $centralReadOnly)
    @include('partials.modal', [
        'id' => 'msk-create-modal',
        'size' => 'standard',
        'modalAttrs' => ['data-msk-create-modal' => true],
        'cardClass' => 'member-view-modal-card msk-form-modal-card',
        'title' => 'Tambah Peserta MSK',
        'closeAttrs' => ['data-msk-create-close' => true],
        'bodyClass' => 'msk-form-modal-body',
        'bodyHtml' => $createMskFormContent,
    ])

    @include('partials.modal', [
        'id' => 'msk-edit-modal',
        'size' => 'standard',
        'modalAttrs' => [
            'data-msk-edit-modal' => true,
            'data-msk-edit-auto-open' => $autoOpenEditParticipantId,
        ],
        'cardClass' => 'member-view-modal-card msk-form-modal-card',
        'title' => 'Edit Peserta MSK',
        'titleAttrs' => ['data-msk-edit-title' => true],
        'closeAttrs' => ['data-msk-edit-close' => true],
        'bodyClass' => 'msk-form-modal-body',
        'bodyAttrs' => ['data-msk-edit-body' => true],
        'bodyHtml' => '<div class="panel-note msk-modal-empty-state">Pilih tombol Edit pada baris peserta untuk membuka form edit peserta MSK.</div>',
    ])
  @endif

  @if ($renderAsTabPanel)
    </section>
  @else
    @php page_footer(); @endphp
  @endif
@endif
