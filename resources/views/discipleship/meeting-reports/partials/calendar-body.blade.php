<div class="dg-recap-calendar-toolbar">
  <div
    class="dg-recap-calendar-nav"
    data-dg-calendar-nav
    data-report-map="{{ $calendarReportMapJson }}"
    data-default-month="{{ $defaultCalendarMonth }}"
  >
    <button class="btn tiny ghost dg-recap-calendar-nav-btn" type="button" data-dg-calendar-prev aria-label="Bulan sebelumnya">&lsaquo;</button>
    <button class="dg-recap-calendar-nav-title" type="button" data-dg-calendar-title>{{ format_indo_month($defaultCalendarMonth) }}</button>
    <input class="dg-recap-calendar-month-input" type="month" value="{{ $defaultCalendarMonth }}" data-dg-calendar-month-input>
    <button class="btn tiny ghost dg-recap-calendar-nav-btn" type="button" data-dg-calendar-next aria-label="Bulan sesudahnya">&rsaquo;</button>
  </div>
  <div class="dg-recap-calendar-toolbar-side">
    <button class="btn secondary tiny dg-recap-calendar-month-report-btn" type="button" data-dg-calendar-month-report-open>Lihat Laporan Bulan Ini</button>
    <div class="dg-recap-calendar-legend"><span class="dg-recap-calendar-dot"></span> Ada laporan pada tanggal ini</div>
  </div>
</div>
<div class="dg-recap-calendar-panels" data-dg-calendar-panels></div>
