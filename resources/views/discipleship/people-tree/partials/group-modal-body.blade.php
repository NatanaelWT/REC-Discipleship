<form method="post" action="{{ $saveGroupUrl }}" class="modal-form" data-group-form="add">
  @csrf
  <input type="hidden" name="action" value="save_group">
  <input type="hidden" name="return_page" value="people_tree">
  <input type="hidden" name="id" value="">
  <label class="modal-field">Leader
    <select name="leader_id" required>
      @foreach ($leaderCandidatesSorted as $candidate)
        @php $pid = trim((string) ($candidate['id'] ?? '')); @endphp
        @if ($pid !== '' && $pid !== $rootLeaderId)
          <option value="{{ $pid }}">{{ (string) ($candidate['name'] ?? '') }}</option>
        @endif
      @endforeach
    </select>
  </label>
  <label class="modal-field">Pendamping (Opsional)
    <select name="assistant_id">
      <option value="">- Tidak ada -</option>
      @foreach ($leaderCandidatesSorted as $candidate)
        <option value="{{ (string) ($candidate['id'] ?? '') }}">{{ (string) ($candidate['name'] ?? '') }}</option>
      @endforeach
    </select>
  </label>
  <div class="panel-note">Leader dan pendamping dapat berasal dari cabang lain. Nama lintas cabang ditandai dengan nama cabangnya.</div>
  <input type="hidden" name="progress" value="DG 1">
  <input type="hidden" name="parent_group_id" value="">
  <div class="modal-field is-hidden" data-group-transition-wrap>
    <fieldset class="dg-checklist msk-session-checklist" data-group-transition-list>
      <legend>Peserta yang Lanjut</legend>
    </fieldset>
  </div>
  <label class="modal-field">Catatan<textarea name="notes" rows="3"></textarea></label>
  <div class="modal-actions">
    <button class="btn" type="submit">Simpan</button>
    <button class="btn ghost" type="button" data-group-close>Batal</button>
  </div>
</form>

<form method="post" action="{{ $saveGroupUrl }}" class="modal-form is-hidden" data-group-form="edit">
  @csrf
  <input type="hidden" name="action" value="save_group">
  <input type="hidden" name="return_page" value="people_tree">
  <input type="hidden" name="id" value="">
  <label class="modal-field">Leader
    <select name="leader_id" required>
      @foreach ($leaderCandidatesSorted as $candidate)
        @php $pid = trim((string) ($candidate['id'] ?? '')); @endphp
        @if ($pid !== '' && $pid !== $rootLeaderId)
          <option value="{{ $pid }}">{{ (string) ($candidate['name'] ?? '') }}</option>
        @endif
      @endforeach
    </select>
  </label>
  <label class="modal-field">Pendamping (Opsional)
    <select name="assistant_id">
      <option value="">- Tidak ada -</option>
      @foreach ($leaderCandidatesSorted as $candidate)
        <option value="{{ (string) ($candidate['id'] ?? '') }}">{{ (string) ($candidate['name'] ?? '') }}</option>
      @endforeach
    </select>
  </label>
  <div class="panel-note">Leader dan pendamping dapat berasal dari cabang lain. Nama lintas cabang ditandai dengan nama cabangnya.</div>
  <label class="modal-field">Progress
    <select name="progress">
      @foreach ($progressOptions as $opt)
        <option value="{{ $opt }}">{{ $opt }}</option>
      @endforeach
    </select>
  </label>
  <label class="modal-field">Kelompok Asal (opsional)
    <select name="parent_group_id">
      <option value="">- Tidak ada -</option>
      @foreach ($groupUpgradeSources as $existingGroup)
        @php $existingGroupId = trim((string) ($existingGroup['id'] ?? '')); @endphp
        @if ($existingGroupId !== '')
          <option value="{{ $existingGroupId }}">{{ (string) ($existingGroup['name'] ?? 'Kelompok').' | '.(string) ($existingGroup['leader_name'] ?? '').' | '.(string) ($existingGroup['progress'] ?? '').' | '.(string) ($existingGroup['status_label'] ?? 'Aktif') }}</option>
        @endif
      @endforeach
    </select>
  </label>
  <label class="modal-field">Catatan<textarea name="notes" rows="3"></textarea></label>
  <div class="modal-actions">
    <button class="btn" type="submit">Simpan</button>
    <button class="btn ghost" type="button" data-group-close>Batal</button>
  </div>
</form>
