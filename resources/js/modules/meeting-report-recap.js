const MONTH_LABELS = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];

const WEEKDAY_LABELS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

function escapeHtml(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function formatMonthLabel(monthValue) {
    const parts = String(monthValue || '').split('-');
    const monthIndex = Number.parseInt(parts[1], 10) - 1;
    const yearLabel = parts[0] || '';

    return `${MONTH_LABELS[monthIndex] || monthValue}${yearLabel ? ` ${yearLabel}` : ''}`;
}

function formatDateLabel(dateValue) {
    const parts = String(dateValue || '').split('-');
    if (parts.length !== 3) {
        return dateValue || '';
    }

    return `${Number.parseInt(parts[2], 10)} ${formatMonthLabel(`${parts[0]}-${parts[1]}`)}`;
}

function currentMonthValue() {
    const now = new Date();

    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
}

function shiftMonth(monthValue, offset) {
    const parts = String(monthValue || '').split('-');
    let year = Number.parseInt(parts[0], 10);
    let month = Number.parseInt(parts[1], 10);
    if (!year || !month) {
        const now = new Date();
        year = now.getFullYear();
        month = now.getMonth() + 1;
    }
    const date = new Date(year, month - 1 + offset, 1);

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

function createModalControl(modal) {
    if (!modal) {
        return {
            open: () => {},
            close: () => {},
            isOpen: () => false,
        };
    }

    const open = () => {
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('modal-open');
    };
    const close = () => {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        if (!document.querySelector('.modal.is-open')) {
            document.body.classList.remove('modal-open');
        }
    };
    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            close();
        }
    });

    return {
        open,
        close,
        isOpen: () => modal.classList.contains('is-open'),
    };
}

function bindPanel(panel) {
    if (!panel || panel.getAttribute('data-dg-meeting-recap-ready') === '1') {
        return;
    }
    panel.setAttribute('data-dg-meeting-recap-ready', '1');

    const detailUrlBase = panel.getAttribute('data-dg-recap-detail-url') || '';
    const detailCache = new Map();
    let activeController = null;

    const groupModal = panel.querySelector('[data-dg-recap-group-report-modal]');
    const calendarModal = panel.querySelector('[data-dg-recap-calendar-modal]');
    const monthModal = panel.querySelector('[data-dg-recap-month-report-modal]');
    const dateModal = panel.querySelector('[data-dg-recap-date-report-modal]');
    const photoModal = panel.querySelector('[data-dg-recap-photo-modal]');

    const groupModalControl = createModalControl(groupModal);
    const calendarModalControl = createModalControl(calendarModal);
    const monthModalControl = createModalControl(monthModal);
    const dateModalControl = createModalControl(dateModal);
    const photoModalControl = createModalControl(photoModal);

    const fetchDetail = async (scope, key) => {
        const cacheKey = `${scope}:${key}`;
        if (detailCache.has(cacheKey)) {
            return detailCache.get(cacheKey);
        }
        if (!detailUrlBase) {
            throw new Error('detail-url-unavailable');
        }

        if (activeController) {
            activeController.abort();
        }
        const controller = new AbortController();
        activeController = controller;

        const url = new URL(detailUrlBase, window.location.origin);
        url.searchParams.set('scope', scope);
        url.searchParams.set('key', key);

        const response = await window.fetch(url.toString(), {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: controller.signal,
        });
        if (!response.ok) {
            throw new Error('detail-request-failed');
        }

        const data = await response.json();
        detailCache.set(cacheKey, data);
        if (activeController === controller) {
            activeController = null;
        }

        return data;
    };

    const loadDetailIntoModal = async ({
        scope,
        key,
        modalControl,
        titleEl,
        metaEl,
        bodyEl,
        fallbackTitle,
        fallbackMeta,
        emptyMessage,
    }) => {
        if (!key) {
            return;
        }
        if (titleEl) {
            titleEl.textContent = fallbackTitle;
        }
        if (metaEl) {
            metaEl.textContent = fallbackMeta;
        }
        if (bodyEl) {
            bodyEl.innerHTML = '<div class="panel-note">Memuat laporan...</div>';
        }
        modalControl.open();

        try {
            const data = await fetchDetail(scope, key);
            if (titleEl && data.title) {
                titleEl.textContent = data.title;
            }
            if (metaEl && typeof data.meta === 'string') {
                metaEl.textContent = data.meta;
            }
            if (bodyEl) {
                bodyEl.innerHTML = data.html || `<div class="panel-note">${escapeHtml(emptyMessage)}</div>`;
            }
        } catch (error) {
            if (error && error.name === 'AbortError') {
                return;
            }
            if (bodyEl) {
                bodyEl.innerHTML = `<div class="panel-note">Laporan gagal dimuat. <button class="btn tiny secondary" type="button" data-dg-recap-detail-retry data-retry-scope="${escapeHtml(scope)}" data-retry-key="${escapeHtml(key)}">Coba lagi</button></div>`;
            }
        }
    };

    const groupTitle = groupModal?.querySelector('[data-dg-recap-group-report-title]');
    const groupMeta = groupModal?.querySelector('[data-dg-recap-group-report-meta]');
    const groupBody = groupModal?.querySelector('[data-dg-recap-group-report-body]');
    const groupCloseBtn = groupModal?.querySelector('[data-dg-recap-group-report-close]');
    groupCloseBtn?.addEventListener('click', groupModalControl.close);

    const monthTitle = monthModal?.querySelector('[data-dg-recap-month-report-title]');
    const monthMeta = monthModal?.querySelector('[data-dg-recap-month-report-meta]');
    const monthBody = monthModal?.querySelector('[data-dg-recap-month-report-body]');
    const monthCloseBtn = monthModal?.querySelector('[data-dg-recap-month-report-close]');
    monthCloseBtn?.addEventListener('click', monthModalControl.close);

    const dateTitle = dateModal?.querySelector('[data-dg-recap-date-report-title]');
    const dateMeta = dateModal?.querySelector('[data-dg-recap-date-report-meta]');
    const dateBody = dateModal?.querySelector('[data-dg-recap-date-report-body]');
    const dateCloseBtn = dateModal?.querySelector('[data-dg-recap-date-report-close]');
    dateCloseBtn?.addEventListener('click', dateModalControl.close);

    const photoTitle = photoModal?.querySelector('[data-dg-recap-photo-title]');
    const photoImage = photoModal?.querySelector('[data-dg-recap-photo-image]');
    const photoCloseBtn = photoModal?.querySelector('[data-dg-recap-photo-close]');
    photoCloseBtn?.addEventListener('click', photoModalControl.close);

    let reportMap = {};
    let activeMonthValue = '';
    const nav = calendarModal?.querySelector('[data-dg-calendar-nav]');
    const titleNode = calendarModal?.querySelector('[data-dg-calendar-title]');
    const monthInput = calendarModal?.querySelector('[data-dg-calendar-month-input]');
    const prevBtn = calendarModal?.querySelector('[data-dg-calendar-prev]');
    const nextBtn = calendarModal?.querySelector('[data-dg-calendar-next]');
    const panels = calendarModal?.querySelector('[data-dg-calendar-panels]');
    const calendarCloseBtn = calendarModal?.querySelector('[data-dg-calendar-close]');

    if (nav) {
        try {
            reportMap = JSON.parse(nav.getAttribute('data-report-map') || '{}') || {};
        } catch (_error) {
            reportMap = {};
        }
        activeMonthValue = nav.getAttribute('data-default-month') || '';
    }

    const renderCalendar = (monthValue) => {
        if (!panels) {
            return;
        }
        activeMonthValue = monthValue || activeMonthValue || currentMonthValue();
        const parts = activeMonthValue.split('-');
        let year = Number.parseInt(parts[0], 10);
        let month = Number.parseInt(parts[1], 10);
        if (!year || !month) {
            activeMonthValue = currentMonthValue();
            const fallbackParts = activeMonthValue.split('-');
            year = Number.parseInt(fallbackParts[0], 10);
            month = Number.parseInt(fallbackParts[1], 10);
        }

        const firstDay = new Date(year, month - 1, 1);
        const daysInMonth = new Date(year, month, 0).getDate();
        let firstDayWeekday = firstDay.getDay();
        firstDayWeekday = firstDayWeekday === 0 ? 7 : firstDayWeekday;
        const monthData = reportMap[activeMonthValue] || {};

        let html = '<div class="dg-recap-calendar-panel">';
        html += '<div class="dg-recap-calendar-grid dg-recap-calendar-grid-head">';
        WEEKDAY_LABELS.forEach((label) => {
            html += `<div class="dg-recap-calendar-weekday">${label}</div>`;
        });
        html += '</div><div class="dg-recap-calendar-grid dg-recap-calendar-grid-body">';

        let renderedCells = 0;
        for (let blank = 1; blank < firstDayWeekday; blank += 1) {
            html += '<div class="dg-recap-calendar-day is-empty"></div>';
            renderedCells += 1;
        }
        for (let day = 1; day <= daysInMonth; day += 1) {
            const dayKey = String(day).padStart(2, '0');
            const dayData = monthData[dayKey] || null;
            const fullDate = `${activeMonthValue}-${dayKey}`;
            html += dayData
                ? `<button type="button" class="dg-recap-calendar-day has-report" data-dg-calendar-date="${escapeHtml(fullDate)}">`
                : '<div class="dg-recap-calendar-day">';
            html += `<div class="dg-recap-calendar-day-number">${day}</div>`;
            if (dayData) {
                html += `<div class="dg-recap-calendar-day-count">${escapeHtml(dayData.count || 0)}</div>`;
                if (Array.isArray(dayData.leaders) && dayData.leaders.length > 0) {
                    html += `<div class="dg-recap-calendar-day-meta">${escapeHtml(dayData.leaders.slice(0, 2).join(', '))}</div>`;
                }
            }
            html += dayData ? '</button>' : '</div>';
            renderedCells += 1;
        }
        while (renderedCells < 42) {
            html += '<div class="dg-recap-calendar-day is-empty"></div>';
            renderedCells += 1;
        }
        html += '</div></div>';

        panels.innerHTML = html;
        if (titleNode) {
            titleNode.textContent = formatMonthLabel(activeMonthValue);
        }
        if (monthInput) {
            monthInput.value = activeMonthValue;
        }
    };

    calendarCloseBtn?.addEventListener('click', calendarModalControl.close);
    if (titleNode && monthInput) {
        titleNode.addEventListener('click', () => {
            if (typeof monthInput.showPicker === 'function') {
                monthInput.showPicker();
            } else {
                monthInput.focus();
                monthInput.click();
            }
        });
        monthInput.addEventListener('change', () => {
            if (monthInput.value) {
                renderCalendar(monthInput.value);
            }
        });
    }
    prevBtn?.addEventListener('click', () => renderCalendar(shiftMonth(activeMonthValue, -1)));
    nextBtn?.addEventListener('click', () => renderCalendar(shiftMonth(activeMonthValue, 1)));

    const openGroupReports = (groupKey, leader = 'Kelompok', progress = '-', members = 'Belum ada anggota') => {
        if (!groupModal) {
            return;
        }
        loadDetailIntoModal({
            scope: 'group',
            key: groupKey,
            modalControl: groupModalControl,
            titleEl: groupTitle,
            metaEl: groupMeta,
            bodyEl: groupBody,
            fallbackTitle: `Laporan Kelompok - ${leader}`,
            fallbackMeta: `${progress} | ${members}`,
            emptyMessage: 'Belum ada laporan untuk kelompok ini.',
        });
    };

    const openMonthReports = (monthKey) => {
        if (!monthModal) {
            return;
        }
        loadDetailIntoModal({
            scope: 'month',
            key: monthKey,
            modalControl: monthModalControl,
            titleEl: monthTitle,
            metaEl: monthMeta,
            bodyEl: monthBody,
            fallbackTitle: `Laporan Bulan ${formatMonthLabel(monthKey)}`,
            fallbackMeta: 'Daftar laporan pertemuan DG pada bulan aktif.',
            emptyMessage: 'Belum ada laporan pada bulan ini.',
        });
    };

    const openDateReports = (dateKey) => {
        if (!dateModal) {
            return;
        }
        loadDetailIntoModal({
            scope: 'date',
            key: dateKey,
            modalControl: dateModalControl,
            titleEl: dateTitle,
            metaEl: dateMeta,
            bodyEl: dateBody,
            fallbackTitle: `Laporan Tanggal ${formatDateLabel(dateKey)}`,
            fallbackMeta: 'Daftar laporan pertemuan DG pada tanggal ini.',
            emptyMessage: 'Belum ada laporan pada tanggal ini.',
        });
    };

    panel.addEventListener('click', (event) => {
        const groupTrigger = event.target.closest('[data-dg-recap-modal-open]');
        if (groupTrigger && panel.contains(groupTrigger)) {
            openGroupReports(
                groupTrigger.getAttribute('data-group-key') || '',
                groupTrigger.getAttribute('data-group-title') || 'Kelompok',
                groupTrigger.getAttribute('data-group-progress') || '-',
                groupTrigger.getAttribute('data-group-members') || 'Belum ada anggota',
            );
            return;
        }

        const calendarTrigger = event.target.closest('[data-dg-calendar-open]');
        if (calendarTrigger && panel.contains(calendarTrigger)) {
            renderCalendar(activeMonthValue || currentMonthValue());
            calendarModalControl.open();
            return;
        }

        const monthTrigger = event.target.closest('[data-dg-calendar-month-report-open]');
        if (monthTrigger && panel.contains(monthTrigger)) {
            openMonthReports(activeMonthValue || currentMonthValue());
            return;
        }

        const dateTrigger = event.target.closest('[data-dg-calendar-date]');
        if (dateTrigger && panel.contains(dateTrigger)) {
            openDateReports(dateTrigger.getAttribute('data-dg-calendar-date') || '');
            return;
        }

        const photoTrigger = event.target.closest('[data-dg-recap-photo-open]');
        if (photoTrigger && panel.contains(photoTrigger) && photoModal && photoImage) {
            const src = photoTrigger.getAttribute('data-photo-src') || '';
            const titleText = photoTrigger.getAttribute('data-photo-title') || 'Preview Foto';
            if (!src) {
                return;
            }
            if (photoTitle) {
                photoTitle.textContent = titleText;
            }
            photoImage.src = src;
            photoImage.alt = titleText;
            photoModalControl.open();
            return;
        }

        const retryTrigger = event.target.closest('[data-dg-recap-detail-retry]');
        if (retryTrigger && panel.contains(retryTrigger)) {
            const scope = retryTrigger.getAttribute('data-retry-scope') || '';
            const key = retryTrigger.getAttribute('data-retry-key') || '';
            detailCache.delete(`${scope}:${key}`);
            if (scope === 'group') {
                openGroupReports(key, groupTitle?.textContent?.replace(/^Laporan Kelompok - /, '') || 'Kelompok');
            } else if (scope === 'month') {
                openMonthReports(key);
            } else if (scope === 'date') {
                openDateReports(key);
            }
        }
    });

    const onKeyDown = (event) => {
        if (event.key !== 'Escape') {
            return;
        }
        if (photoModalControl.isOpen()) {
            photoModalControl.close();
            return;
        }
        if (dateModalControl.isOpen()) {
            dateModalControl.close();
            return;
        }
        if (monthModalControl.isOpen()) {
            monthModalControl.close();
            return;
        }
        if (groupModalControl.isOpen()) {
            groupModalControl.close();
            return;
        }
        if (calendarModalControl.isOpen()) {
            calendarModalControl.close();
        }
    };
    document.addEventListener('keydown', onKeyDown);

    panel.addEventListener('discipleship:panel-destroy', () => {
        document.removeEventListener('keydown', onKeyDown);
        if (activeController) {
            activeController.abort();
            activeController = null;
        }
        detailCache.clear();
    }, { once: true });
}

export function setupMeetingReportRecap(scope = document) {
    if (!scope) {
        return;
    }
    if (scope instanceof Element && scope.matches('[data-dg-recap-panel], .dg-meeting-recap-panel')) {
        bindPanel(scope);
        return;
    }
    if (typeof scope.querySelectorAll === 'function') {
        scope.querySelectorAll('[data-dg-recap-panel], .dg-meeting-recap-panel').forEach(bindPanel);
    }
}

export default setupMeetingReportRecap;
