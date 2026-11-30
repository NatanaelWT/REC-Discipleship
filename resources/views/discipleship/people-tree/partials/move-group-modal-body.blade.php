<form method="post" action="{{ $moveGroupUrl }}" class="modal-form" data-tree-v2-move-group-form>
  @csrf
  <input type="hidden" name="return_page" value="people_tree">
  <input type="hidden" name="person_id" value="">
  <input type="hidden" name="from_group_id" value="">
  <div class="panel-note">Pindah kelompok mempertahankan riwayat lama. Pilihan hanya menampilkan kelompok aktif pada tahap DG yang sama.</div>
  <label class="modal-field">Kelompok Tujuan
    <select name="to_group_id" required>
      <option value="">- Pilih Kelompok Tujuan -</option>
      @foreach ($groupUpgradeSources as $existingGroup)
        @if (strtolower(trim((string) ($existingGroup['status'] ?? ''))) === 'active')
          <option value="{{ (string) ($existingGroup['id'] ?? '') }}" data-stage="{{ (string) ($existingGroup['progress'] ?? '') }}">{{ (string) ($existingGroup['leader_name'] ?? '-').' | '.(string) ($existingGroup['progress'] ?? '').' | '.(string) ($existingGroup['member_label'] ?? '-') }}</option>
        @endif
      @endforeach
    </select>
  </label>
  <div class="modal-actions">
    <button class="btn" type="submit">Pindahkan</button>
    <button class="btn ghost" type="button" data-tree-v2-move-group-close>Batal</button>
  </div>
</form>
