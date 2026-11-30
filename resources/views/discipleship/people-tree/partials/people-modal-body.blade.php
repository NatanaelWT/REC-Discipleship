<form method="post" action="{{ $savePersonUrl }}" class="modal-form" data-modal-form="add">
  @csrf
  <input type="hidden" name="action" value="save_person">
  <input type="hidden" name="return_page" value="people_tree">
  <input type="hidden" name="group_id" value="">
  <input type="hidden" name="leader_id" value="">
  <div class="modal-field" data-add-member-source-wrap>
    <span>Peserta MSK Selesai</span>
    <div class="stack-sm dg-member-picker" data-add-member-picker>
      <div class="stack-sm dg-member-picker-list" data-add-member-list>
        <div class="dg-member-picker-row" data-add-member-row>
          <select name="member_ids[]" required>
            <option value="">{{ $completedMskPlaceholder }}</option>
            @foreach ($completedMskSorted as $memberRow)
              @php
                  $memberRowId = trim((string) ($memberRow['id'] ?? ''));
                  $memberRowName = trim((string) ($memberRow['full_name'] ?? ''));
                  $assignedPersonId = trim((string) ($memberToPersonId[$memberRowId] ?? ''));
              @endphp
              @if ($memberRowId !== '' && $memberRowName !== '')
                <option value="{{ $memberRowId }}" data-person-id="{{ $assignedPersonId }}">{{ $memberRowName }}</option>
              @endif
            @endforeach
          </select>
          <button
            class="btn ghost tiny icon-btn dg-member-picker-remove"
            type="button"
            data-add-member-remove
            aria-label="Hapus peserta"
            title="Hapus peserta"
            disabled
          ><span aria-hidden="true">&times;</span></button>
        </div>
      </div>
      <button class="btn tiny dg-member-picker-append" type="button" data-add-member-append>
        <span class="dg-member-picker-append-icon" aria-hidden="true">{!! icon_svg('plus') !!}</span>
        <span class="dg-member-picker-append-label">Tambah Peserta</span>
      </button>
    </div>
  </div>
  <label class="modal-field is-hidden" data-add-external-name-wrap>Nama External<input type="text" name="full_name" value="" placeholder="Isi nama external"></label>
  <label class="modal-field">Catatan<textarea name="notes" rows="3"></textarea></label>
  <div class="modal-actions">
    <button class="btn" type="submit">Simpan</button>
    <button class="btn ghost" type="button" data-modal-close>Batal</button>
  </div>
</form>

<form method="post" action="{{ $savePersonUrl }}" class="modal-form is-hidden" data-modal-form="edit">
  @csrf
  <input type="hidden" name="action" value="save_person">
  <input type="hidden" name="return_page" value="people_tree">
  <input type="hidden" name="id" value="">
  <input type="hidden" name="member_id" value="">
  <input type="hidden" name="leader_id" value="">
  <label class="modal-field">Kelompok DG
    <select name="group_id" required>
      @foreach ($editGroupOptions as $groupOption)
        <option value="{{ $groupOption['id'] }}" data-leader-id="{{ $groupOption['leader_id'] }}">{{ $groupOption['label'] }}</option>
      @endforeach
    </select>
  </label>
  <label class="modal-field">Catatan<textarea name="notes" rows="3"></textarea></label>
  <div class="modal-actions">
    <button class="btn" type="submit">Simpan</button>
    <button class="btn ghost" type="button" data-modal-close>Batal</button>
  </div>
</form>
