<section class="card difficult-question-admin-card">
  <div class="card-row">
    <h2>Daftar Pertanyaan</h2>
    <span class="badge muted">{{ (string) $totalQuestionCount }} pertanyaan</span>
  </div>
  @if ($totalQuestionCount === 0)
    <div class="panel-note">Belum ada pertanyaan sulit yang masuk.</div>
  @else
    <div class="difficult-question-admin-list">
      @foreach ($questionItems as $questionItem)
        @include('discipleship.difficult-questions.partials.question-item', ['questionItem' => $questionItem])
      @endforeach
    </div>
    @if (isset($questionPaginator) && $questionPaginator->hasPages())
      <nav class="card-row" aria-label="Navigasi halaman pertanyaan">
        <span class="panel-note">Halaman {{ $questionPaginator->currentPage() }} dari {{ $questionPaginator->lastPage() }}</span>
        <div class="form-actions">
          @if ($questionPaginator->onFirstPage())
            <span class="btn secondary" aria-disabled="true">Sebelumnya</span>
          @else
            <a class="btn secondary" href="{{ $questionPaginator->previousPageUrl() }}">Sebelumnya</a>
          @endif
          @if ($questionPaginator->hasMorePages())
            <a class="btn secondary" href="{{ $questionPaginator->nextPageUrl() }}">Berikutnya</a>
          @else
            <span class="btn secondary" aria-disabled="true">Berikutnya</span>
          @endif
        </div>
      </nav>
    @endif
  @endif
</section>
