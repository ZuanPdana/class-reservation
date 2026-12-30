import Alpine from 'alpinejs';
import provisioning from './provisioning';

const POLL_INTERVAL = 30_000;
const POLL_MAX_INTERVAL = 300_000;

/* Native <dialog> gives focus trapping, Escape to close and focus restoration. */
document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-open-dialog]');
    if (opener) {
        document.getElementById(opener.dataset.openDialog)?.showModal();
        return;
    }

    if (event.target.closest('[data-close-dialog]')) {
        event.target.closest('dialog')?.close();
        return;
    }

    if (event.target instanceof HTMLDialogElement && event.target.open) {
        const box = event.target.getBoundingClientRect();
        const outside = event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
        if (outside) {
            event.target.close();
        }
    }
});

/* Confirmation dialog and duplicate-submission guard. */
let pendingSubmission = null;

document.addEventListener('submit', (event) => {
    const form = event.target;
    const message = event.submitter?.dataset.confirm ?? form.dataset.confirm;

    if (message && form.dataset.confirmed !== 'true') {
        event.preventDefault();
        pendingSubmission = { form, submitter: event.submitter };
        const dialog = document.getElementById('confirm-dialog');
        dialog.querySelector('[data-confirm-message]').textContent = message;
        dialog.showModal();
        return;
    }

    if (event.defaultPrevented || form.method === 'get' || form.method === 'dialog') {
        return;
    }

    if (form.dataset.submitting === 'true') {
        event.preventDefault();
        return;
    }

    form.dataset.submitting = 'true';
    const button = event.submitter;
    // Disable on the next tick so the clicked button is still sent with the form.
    setTimeout(() => button?.setAttribute('disabled', 'disabled'));

    // File downloads never navigate, so refresh the page to show the new state.
    if (form.dataset.reloadAfter) {
        setTimeout(() => window.location.reload(), Number(form.dataset.reloadAfter));
    }
});

document.querySelector('[data-confirm-accept]')?.addEventListener('click', () => {
    const submission = pendingSubmission;
    pendingSubmission = null;
    document.getElementById('confirm-dialog').close();

    if (submission) {
        submission.form.dataset.confirmed = 'true';
        submission.form.requestSubmit(submission.submitter);
        delete submission.form.dataset.confirmed;
    }
});

window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        document.querySelectorAll('form[data-submitting]').forEach((form) => {
            delete form.dataset.submitting;
            form.querySelectorAll('button[disabled]').forEach((button) => button.removeAttribute('disabled'));
        });
    }
});

/* Auto-submit selects and dates that change the available options. */
document.addEventListener('change', (event) => {
    if (event.target.matches('[data-autosubmit]')) {
        event.target.form?.requestSubmit();
    }
});

/* Client-side filter for long checklists. */
document.addEventListener('input', (event) => {
    const input = event.target.closest('[data-filter-input]');
    if (!input) {
        return;
    }

    const term = input.value.trim().toLowerCase();
    const list = document.getElementById(input.dataset.filterInput);
    list?.querySelectorAll('[data-filter-text]').forEach((item) => {
        item.hidden = !item.dataset.filterText.toLowerCase().includes(term);
    });
    const empty = list?.querySelector('[data-filter-empty]');
    if (empty) {
        empty.hidden = [...list.querySelectorAll('[data-filter-text]')].some((item) => !item.hidden);
    }
});

/* Schedule timeline: initial position, hour paging, view toggle and booking panel. */
function positionTimelines(root = document) {
    root.querySelectorAll('[data-timeline]').forEach((scroller) => {
        if (scroller.dataset.positioned || scroller.clientWidth === 0) {
            return;
        }

        const track = scroller.querySelector('[data-track]');
        if (track) {
            const start = Number(scroller.dataset.windowStart);
            const current = Number(track.dataset.currentMinute);
            const visibleWidth = scroller.clientWidth - track.offsetLeft;
            const pixelsPerMinute = track.offsetWidth / 1440;
            scroller.scrollLeft = Math.max(start * pixelsPerMinute, current * pixelsPerMinute - visibleWidth / 3);
            scroller.dataset.positioned = 'true';
        }
    });
}

function storedView() {
    try {
        return localStorage.getItem('schedule-view') ?? 'timeline';
    } catch {
        return 'timeline';
    }
}

function applyView(view) {
    document.querySelectorAll('[data-schedule]').forEach((schedule) => {
        schedule.dataset.view = view;
        schedule.querySelectorAll('[data-view-toggle]').forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.viewToggle === view));
        });
    });
    positionTimelines();
}

let panelFocusKey = null;

async function openPanel(url) {
    const dialog = document.getElementById('booking-panel');
    const body = dialog.querySelector('[data-panel-body]');
    body.innerHTML = '<p class="p-6 text-sm text-ink-muted" role="status">Memuat detail reservasi…</p>';
    if (!dialog.open) {
        dialog.showModal();
    }

    try {
        const response = await fetch(url, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' } });
        if (!response.ok) {
            throw new Error(String(response.status));
        }
        body.innerHTML = await response.text();
        body.querySelector('[data-panel-heading]')?.focus();
    } catch {
        body.innerHTML = '<div class="p-6 text-sm" role="alert"><p>Detail reservasi gagal dimuat.</p>'
            + '<button type="button" class="btn btn-secondary mt-3" data-panel-retry>Coba Lagi</button></div>';
        body.querySelector('[data-panel-retry]').addEventListener('click', () => openPanel(url));
    }
}

document.addEventListener('close', (event) => {
    // The trigger may have been re-rendered by a refresh while the panel was open.
    if (event.target.id === 'booking-panel' && panelFocusKey && document.activeElement === document.body) {
        document.querySelector(`[data-focus-key="${panelFocusKey}"]`)?.focus();
    }
}, true);

document.addEventListener('click', (event) => {
    const booking = event.target.closest('[data-panel-url]');
    if (booking && !(event.ctrlKey || event.metaKey || event.shiftKey)) {
        event.preventDefault();
        panelFocusKey = booking.dataset.focusKey ?? null;
        openPanel(booking.dataset.panelUrl);
        return;
    }

    const toggle = event.target.closest('[data-view-toggle]');
    if (toggle) {
        try {
            localStorage.setItem('schedule-view', toggle.dataset.viewToggle);
        } catch {
            // Storage can be unavailable; the view still switches for this page.
        }
        applyView(toggle.dataset.viewToggle);
        return;
    }

    const shift = event.target.closest('[data-timeline-shift]');
    if (shift) {
        const schedule = shift.closest('[data-schedule]');
        const scroller = schedule?.querySelector('[data-timeline]');
        const track = scroller?.querySelector('[data-track]');
        if (track) {
            scroller.scrollBy({ left: (Number(shift.dataset.timelineShift) * 120 / 1440) * track.offsetWidth, behavior: 'smooth' });
        }
        return;
    }

    const blocked = event.target.closest('[data-unavailable-reason]');
    if (blocked) {
        const notice = blocked.closest('[data-schedule]')?.querySelector('[data-schedule-notice]');
        if (notice) {
            notice.textContent = `Tidak dapat dipesan: ${blocked.dataset.unavailableReason}`;
            notice.hidden = false;
        }
    }
});

/* Swaps refreshed HTML into a region without losing focus, scroll or open sections. */
function replaceRegion(element, html) {
    const focusKey = element.contains(document.activeElement) ? document.activeElement.dataset.focusKey : null;
    const scrolls = [...element.querySelectorAll('[data-keep-scroll]')].map((node) => ({
        key: node.dataset.keepScroll,
        left: node.scrollLeft,
        top: node.scrollTop,
        positioned: node.dataset.positioned,
    }));
    const sections = [...element.querySelectorAll('details[data-key]')].map((node) => [node.dataset.key, node.open]);

    element.innerHTML = html;

    sections.forEach(([key, open]) => {
        const node = element.querySelector(`details[data-key="${key}"]`);
        if (node) {
            node.open = open;
        }
    });
    scrolls.forEach(({ key, left, top, positioned }) => {
        const node = element.querySelector(`[data-keep-scroll="${key}"]`);
        if (node) {
            node.scrollLeft = left;
            node.scrollTop = top;
            if (positioned) {
                node.dataset.positioned = positioned;
            }
        }
    });
    if (focusKey) {
        element.querySelector(`[data-focus-key="${focusKey}"]`)?.focus({ preventScroll: true });
    }
}

async function fetchHtml(url) {
    const response = await fetch(url, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' } });
    if (response.status === 401 || response.status === 419) {
        window.location.reload();
    }
    if (!response.ok) {
        throw new Error(String(response.status));
    }

    return response.text();
}

async function fetchJson(url, signal) {
    const response = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal });
    if (response.status === 401 || response.status === 419) {
        window.location.reload();
    }
    if (!response.ok) {
        throw new Error(String(response.status));
    }

    return response.json();
}

function updateBadges(badges = {}) {
    Object.entries(badges).forEach(([name, count]) => {
        document.querySelectorAll(`[data-badge="${name}"]`).forEach((badge) => {
            badge.textContent = count;
            badge.classList.toggle('hidden', !count);
        });
    });
}

/* Schedule date and filter navigation without a full reload. */
let scheduleRequest = null;

async function navigateSchedule(pageUrl) {
    const region = document.querySelector('[data-region="schedule-frame"]');
    if (!region) {
        window.location.assign(pageUrl);
        return;
    }

    scheduleRequest?.abort();
    scheduleRequest = new AbortController();
    const target = new URL(pageUrl, window.location.origin);
    const fragmentUrl = new URL(region.dataset.fragmentUrl, window.location.origin);
    fragmentUrl.search = target.search;
    region.setAttribute('aria-busy', 'true');

    try {
        const data = await fetchJson(fragmentUrl, scheduleRequest.signal);
        replaceRegion(region, data.html);
        window.history.replaceState({}, '', target);
        applyView(storedView());
    } catch (error) {
        if (error.name !== 'AbortError') {
            window.location.assign(pageUrl);
        }
    } finally {
        region.removeAttribute('aria-busy');
    }
}

document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-schedule-nav]');
    if (link && !(event.ctrlKey || event.metaKey || event.shiftKey)) {
        event.preventDefault();
        navigateSchedule(link.href);
    }
});

document.addEventListener('change', (event) => {
    const form = event.target.closest('form[data-schedule-filter]');
    if (form) {
        const url = new URL(form.action);
        const current = new URLSearchParams(window.location.search);
        new FormData(form).forEach((value, key) => current.set(key, value));
        url.search = current.toString();
        navigateSchedule(url.toString());
    }
});

Alpine.data('globalSearch', (url) => ({
    query: '',
    groups: [],
    open: false,
    loading: false,
    failed: false,
    activeIndex: -1,
    controller: null,
    wide: window.matchMedia('(min-width: 640px)').matches,

    get flat() {
        return this.groups.flatMap((group) => group.items);
    },

    get activeId() {
        return this.flat[this.activeIndex]?.key ?? '';
    },

    reopen() {
        if (this.query.trim().length >= 2) {
            this.open = true;
        }
    },

    close() {
        this.open = false;
        this.activeIndex = -1;
    },

    async search() {
        const term = this.query.trim();
        this.controller?.abort();

        if (term.length < 2) {
            this.groups = [];
            this.open = false;
            return;
        }

        this.controller = new AbortController();
        this.open = true;
        this.loading = true;
        this.failed = false;

        try {
            const data = await fetchJson(`${url}?q=${encodeURIComponent(term)}`, this.controller.signal);
            this.groups = data.groups;
            this.activeIndex = -1;
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }
            this.failed = true;
            this.groups = [];
        }

        this.loading = false;
    },

    move(step) {
        if (!this.flat.length) {
            return;
        }

        this.open = true;
        this.activeIndex = (this.activeIndex + step + this.flat.length) % this.flat.length;
        this.$nextTick(() => document.getElementById(this.activeId)?.scrollIntoView({ block: 'nearest' }));
    },

    go() {
        const item = this.flat[this.activeIndex] ?? this.flat[0];
        if (this.open && item) {
            window.location.assign(item.url);
        }
    },
}));

/* Polls every 30 seconds while visible, never overlapping, backing off on errors. */
Alpine.data('liveDashboard', (url, refreshedAt) => ({
    refreshedAt,
    failed: false,
    busy: false,
    delay: POLL_INTERVAL,
    timer: null,

    init() {
        this.schedule();
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                this.refresh();
            } else {
                clearTimeout(this.timer);
            }
        });
        window.addEventListener('online', () => this.refresh());
    },

    schedule() {
        clearTimeout(this.timer);
        if (document.visibilityState === 'visible') {
            this.timer = setTimeout(() => this.refresh(), this.delay);
        }
    },

    async refresh() {
        if (this.busy) {
            return;
        }

        this.busy = true;
        clearTimeout(this.timer);
        const target = new URL(url, window.location.origin);
        target.search = window.location.search;
        const requestedSearch = window.location.search;

        try {
            const data = await fetchJson(target);
            // Skip the schedule if the administrator changed date or filters meanwhile.
            if (requestedSearch !== window.location.search) {
                delete data.regions.schedule;
            }
            Object.entries(data.regions).forEach(([name, html]) => {
                const element = document.querySelector(`[data-region="${name}"]`);
                if (element) {
                    replaceRegion(element, html);
                }
            });
            updateBadges(data.badges);
            applyView(storedView());
            this.refreshedAt = data.refreshedAt;
            this.failed = false;
            this.delay = POLL_INTERVAL;
        } catch {
            this.failed = true;
            this.delay = Math.min(this.delay * 2, POLL_MAX_INTERVAL);
        } finally {
            this.busy = false;
            this.schedule();
        }
    },
}));

/* Refreshes Hall sensor status independently from the slower dashboard data poll. */
Alpine.data('liveDoorStatus', (url) => ({
    failed: false,
    busy: false,
    timer: null,

    init() {
        this.refresh();
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                this.refresh();
            } else {
                clearTimeout(this.timer);
            }
        });
        window.addEventListener('online', () => this.refresh());
    },

    schedule() {
        clearTimeout(this.timer);
        if (document.visibilityState === 'visible') {
            this.timer = setTimeout(() => this.refresh(), 5000);
        }
    },

    async refresh() {
        if (this.busy) {
            return;
        }

        this.busy = true;
        clearTimeout(this.timer);

        try {
            const html = await fetchHtml(url);
            const parsed = new DOMParser().parseFromString(html, 'text/html');
            const incomingList = parsed.querySelector('[data-door-status-list]');
            const currentList = this.$el.querySelector('[data-door-status-list]');
            if (incomingList && currentList) {
                replaceRegion(currentList, incomingList.innerHTML);
            }

            parsed.querySelectorAll('[data-door-status-id]').forEach((incoming) => {
                const id = Number(incoming.dataset.doorStatusId);
                if (!Number.isInteger(id)) {
                    return;
                }

                document.querySelectorAll('[data-door-status-id="' + id + '"]').forEach((current) => {
                    replaceRegion(current, incoming.innerHTML);
                });
            });
            this.failed = false;
        } catch {
            this.failed = true;
        } finally {
            this.busy = false;
            this.schedule();
        }
    },
}));

Alpine.data('liveHtmlRegion', (url) => ({
    failed: false,
    busy: false,
    timer: null,

    init() {
        this.refresh();
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                this.refresh();
            } else {
                clearTimeout(this.timer);
            }
        });
        window.addEventListener('online', () => this.refresh());
    },

    schedule() {
        clearTimeout(this.timer);
        if (document.visibilityState === 'visible') {
            this.timer = setTimeout(() => this.refresh(), 5000);
        }
    },

    async refresh() {
        if (this.busy) {
            return;
        }

        this.busy = true;
        clearTimeout(this.timer);
        try {
            replaceRegion(this.$refs.region, await fetchHtml(url));
            this.failed = false;
        } catch {
            this.failed = true;
        } finally {
            this.busy = false;
            this.schedule();
        }
    },
}));

/* Owner-only live access code fetcher. Never writes codes to URLs or persistent browser storage. */
Alpine.data('accessCodeCard', (url, initialState, initialLabel, initialMessage) => ({
    state: initialState,
    label: initialLabel,
    message: initialMessage,
    code: null,
    secondsRemaining: 0,
    grantSecondsRemaining: 0,
    loading: false,
    failed: false,
    timer: null,
    countdownTimer: null,
    controller: null,

    init() {
        this.refresh();
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                this.refresh();
            } else {
                this.clearSensitive();
            }
        });
        window.addEventListener('focus', () => this.refresh());
        window.addEventListener('pagehide', () => this.clearSensitive());
    },

    clearSensitive() {
        this.code = null;
        clearInterval(this.countdownTimer);
        clearTimeout(this.timer);
    },

    async refresh() {
        this.controller?.abort();
        this.controller = new AbortController();
        this.loading = true;
        this.failed = false;

        try {
            const response = await fetch(url, {
                cache: 'no-store',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: this.controller.signal,
            });
            if (response.status === 401 || response.status === 403 || response.status === 404 || response.status === 419) {
                this.clearSensitive();
                this.state = 'revoked';
                this.label = 'Akses Tidak Berlaku';
                this.message = 'Sesi atau hak akses berubah. Silakan muat ulang halaman.';
                return;
            }
            if (!response.ok) {
                throw new Error(String(response.status));
            }
            const data = await response.json();
            this.state = data.state;
            this.label = data.label;
            this.message = data.message;
            this.code = data.can_show_code ? data.code : null;
            this.secondsRemaining = Number(data.seconds_remaining || 0);
            this.grantSecondsRemaining = Number(data.grant_seconds_remaining || 0);
            this.startCountdown();
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }
            this.code = null;
            this.failed = true;
        } finally {
            this.loading = false;
        }
    },

    startCountdown() {
        clearInterval(this.countdownTimer);
        clearTimeout(this.timer);

        if (this.secondsRemaining > 0 && ['active_code', 'active_enter', 'code_used'].includes(this.state)) {
            this.countdownTimer = setInterval(() => {
                if (this.secondsRemaining <= 1) {
                    this.clearSensitive();
                    this.refresh();
                } else {
                    this.secondsRemaining -= 1;
                    if (this.grantSecondsRemaining > 0) {
                        this.grantSecondsRemaining -= 1;
                    }
                }
            }, 1000);
        } else if (this.state === 'not_yet_active' || this.state === 'disconnected') {
            this.timer = setTimeout(() => this.refresh(), 15_000);
        }
    },
}));

Alpine.data('manualDoorControl', (statusUrl, commandUrl) => ({
    state: { connectivity: 'Memuat...', door: 'Status Tidak Diketahui', sensor_at: 'Memuat...' },
    ready: false,
    sending: false,
    error: false,
    message: '',
    reason: '',
    ownCommand: null,
    timer: null,
    busy: false,
    visibilityHandler: null,
    refreshFailed: false,

    init() {
        this.visibilityHandler = () => {
            if (document.visibilityState === 'visible') this.refresh();
            else clearTimeout(this.timer);
        };
        document.addEventListener('visibilitychange', this.visibilityHandler);
        this.refresh();
    },
    destroy() {
        clearTimeout(this.timer);
        document.removeEventListener('visibilitychange', this.visibilityHandler);
    },
    schedule() {
        clearTimeout(this.timer);
        if (document.visibilityState === 'visible') this.timer = setTimeout(() => this.refresh(), 5000);
    },
    async refresh() {
        if (this.busy) return;
        this.busy = true;
        clearTimeout(this.timer);
        try {
            const response = await fetch(statusUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) throw new Error('status');
            this.state = await response.json();
            this.ready = true;
            if (this.refreshFailed) {
                this.refreshFailed = false;
                this.message = '';
                this.error = false;
            }
            const command = this.state.command;
            if (command && command.id === this.ownCommand) {
                if (command.ack_status === 'executed') {
                    this.message = 'Perangkat mengonfirmasi perintah telah dieksekusi. Posisi kunci fisik belum terverifikasi.';
                    this.error = false;
                    this.ownCommand = null;
                } else if (['rejected', 'failed', 'timeout'].includes(command.ack_status) || command.result.includes('Waktu Habis')) {
                    this.message = 'Perintah gagal atau waktu konfirmasi habis: ' + command.result + '.';
                    this.error = true;
                    this.ownCommand = null;
                }
            }
        } catch {
            this.ready = false;
            this.refreshFailed = true;
            this.error = true;
            this.message = 'Status perangkat gagal diperbarui. Kontrol dinonaktifkan sementara.';
        } finally {
            this.busy = false;
            this.schedule();
        }
    },
    choose() {
        this.reason = '';
        this.$refs.confirm.showModal();
    },
    async send() {
        if (this.sending) return;
        this.sending = true;
        this.error = false;
        this.message = 'Mengirim perintah...';
        try {
            const response = await fetch(commandUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify({ action: 'unlock', alasan: this.reason }),
            });
            const data = await response.json();
            if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat()[0] ?? data.message ?? 'Perintah ditolak.');
            this.ownCommand = data.command_id;
            this.message = data.message;
            this.$refs.confirm.close();
        } catch (error) {
            this.error = true;
            this.message = error instanceof TypeError ? 'Hasil pengiriman tidak pasti. Periksa status sebelum mencoba lagi.' : error.message;
            this.$refs.confirm.close();
        } finally {
            this.sending = false;
            await this.refresh();
        }
    },
}));

Alpine.data('provisioning', provisioning);
window.Alpine = Alpine;
Alpine.start();
applyView(storedView());
window.addEventListener('load', () => positionTimelines());
