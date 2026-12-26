{{-- Alpine logic of the Reports page (Module 12). Classic inline script on purpose: it must exist before Alpine starts.
     `$rp` comes from ReportsController::page(). Every action calls the server (CSRF header, JSON); the server repeats every check and enforces
     the roles: every member can view and download, only the owner and SEO managers (`manage`) can generate, share, schedule and brand.
     While a report is queued or generating the history is polled every few seconds. --}}
<script>
    window.reportsPage = function (data) {
        var clone = function (x) { return JSON.parse(JSON.stringify(x)); };
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        var iso = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
        var today = function () { return new Date((data.meta.today || iso(new Date())) + 'T00:00:00'); };
        var shift = function (days) { var d = today(); d.setDate(d.getDate() + days); return iso(d); };
        var defaults = function () { return data.sections.filter(function (s) { return s.default; }).map(function (s) { return s.key; }); };
        var blankForm = function () { return { title: data.branding.title || '', preset: 'last_28', start: shift(-28), end: shift(-1), sections: defaults(), notes: '', errors: {} }; };
        var blankSched = function () { return { title: '', frequency: 'weekly', day: 'monday', time: '06:00', sections: defaults(), recipients: [], errors: {}, busy: false }; };
        var cmp = function (a, b) { return typeof a === 'string' ? a.localeCompare(b) : a - b; };
        var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; };
        var first = function (errs, keys) { for (var i = 0; i < keys.length; i++) { if (errs[keys[i]]) { return errs[keys[i]][0]; } } return null; };

        return {
            data: data,
            tab: data.open ? 'history' : 'create', toast: '', _t: null, _poll: null, busy: false,
            items: clone(data.reports), schedules: clone(data.schedules), brand: clone(data.branding), brandErrors: {}, brandDirty: false, brandBusy: false,
            form: blankForm(), q: '', fStatus: '', sort: { key: 'created', dir: 'desc' }, page: 1, per: 10, highlight: data.open,
            modal: { kind: '', id: null, days: data.meta.share_default_days, errors: {}, url: '', busy: false }, schedForm: blankSched(), schedOpen: false, previewLive: false,
            logoUrl: data.branding.logo_url, optedIn: !!data.me.opted_in,

            init() { if (this.inFlight > 0) { this.startPolling(); } },

            // --- Helpers ---
            say(msg) { var self = this; this.toast = msg; clearTimeout(this._t); this._t = setTimeout(function () { self.toast = ''; }, 5000); },
            async call(url, method, body) {
                var opts = { method: method || 'GET', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' } };
                if (body instanceof FormData) { opts.body = body; } else if (body !== undefined) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
                var r = await fetch(url, opts);
                var json = await r.json().catch(function () { return {}; });
                if (!r.ok) {
                    var e = new Error(json.message || (r.status === 429 ? @js(__('Too many requests. Wait a minute and try again.')) : r.status === 403 ? @js(__('You do not have permission to do this.')) : @js(__('The request failed. Try again.'))));
                    e.status = r.status; e.errors = json.errors || {}; throw e;
                }
                return json;
            },
            url(id, suffix) { return this.data.urls.base + '/' + id + (suffix ? '/' + suffix : ''); },
            closeAll() { if (this.menu.open) { this.menu.open = false; } else if (this.modal.kind) { this.closeModal(); } else { this.previewLive = false; } },
            num(n) { return n === null || n === undefined ? '—' : Math.round(n).toLocaleString('en'); },
            fmtDay(s) { return s ? new Date(s + 'T00:00:00').toLocaleDateString('en', { month: 'short', day: 'numeric', year: 'numeric' }) : '—'; },
            fmtAt(s) { return s ? new Date(s).toLocaleString('en', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—'; },
            size(kb) { return kb >= 1024 ? (kb / 1024).toFixed(1) + ' MB' : kb + ' KB'; },
            find(id) { return this.items.filter(function (x) { return x.id === id; })[0] || null; },
            replace(row) { var i = this.items.findIndex(function (x) { return x.id === row.id; }); if (i === -1) { this.items.unshift(row); } else { this.items.splice(i, 1, row); } },
            sectionLabel(k) { var s = this.data.sections.filter(function (x) { return x.key === k; })[0]; return s ? s.label : k; },
            sectionText(k) { var s = this.data.sections.filter(function (x) { return x.key === k; })[0]; return s ? s.text : ''; },
            member(id) { var m = this.data.members.filter(function (x) { return x.id === id; })[0]; return m ? m.name : @js(__('Former member')); },
            statusTone(s) { return { queued: 'badge-neutral', generating: 'badge-info', ready: 'badge-success', failed: 'badge-danger' }[s] || 'badge-neutral'; },
            get canManage() { return !!this.data.can_manage; },
            get visItems() { return this.items; },
            get inFlight() { return this.items.filter(function (r) { return r.status === 'queued' || r.status === 'generating'; }).length; },

            // --- Polling while a report is being built ---
            startPolling() {
                var self = this; if (this._poll) { return; }
                this._poll = setInterval(function () { self.poll(); }, 4000);
            },
            async poll() {
                try {
                    var d = await this.call(this.data.urls.data);
                    var before = {}; this.items.forEach(function (r) { before[r.id] = r.status; });
                    this.items = d.reports; this.schedules = d.schedules;
                    var self = this;
                    d.reports.forEach(function (r) { if ((before[r.id] === 'queued' || before[r.id] === 'generating') && r.status === 'ready') { self.say(@js(__('Report ready:')) + ' ' + r.title); } if ((before[r.id] === 'queued' || before[r.id] === 'generating') && r.status === 'failed') { self.say(@js(__('Report failed:')) + ' ' + r.title); } });
                    if (d.in_flight === 0) { clearInterval(this._poll); this._poll = null; }
                } catch (e) { /* keep polling quietly; the next tick retries */ }
            },

            // --- Builder ---
            setPreset(p) {
                this.form.preset = p;
                var map = { last_7: [-7, -1], last_28: [-28, -1], last_90: [-90, -1] };
                if (map[p]) { this.form.start = shift(map[p][0]); this.form.end = shift(map[p][1]); }
                if (p === 'last_month') { var n = today(), f = new Date(n.getFullYear(), n.getMonth() - 1, 1), l = new Date(n.getFullYear(), n.getMonth(), 0); this.form.start = iso(f); this.form.end = iso(l); }
            },
            toggleSection(k) { var s = this.form.sections, i = s.indexOf(k); if (i === -1) { s.push(k); } else { s.splice(i, 1); } },
            selectAllSections(on) { this.form.sections = on ? this.data.sections.map(function (s) { return s.key; }) : []; },
            get orderedSections() { var f = this.form.sections; return this.data.sections.filter(function (s) { return f.indexOf(s.key) !== -1; }).map(function (s) { return s.key; }); },
            get periodDays() { var a = new Date(this.form.start), b = new Date(this.form.end); return isNaN(a) || isNaN(b) ? 0 : Math.round((b - a) / 86400000) + 1; },
            validateForm() {
                var f = this.form, e = {}, m = this.data.meta;
                if (!f.title.trim()) { e.title = @js(__('Give the report a title.')); } else if (f.title.trim().length > m.max_title) { e.title = @js(__('Keep the title under 120 characters.')); }
                if (!f.start || !f.end) { e.period = @js(__('Pick a start and an end date.')); }
                else if (f.start > f.end) { e.period = @js(__('The start date must be before the end date.')); }
                else if (f.end >= m.today) { e.period = @js(__('The period must end before today: today\'s data is not complete.')); }
                else if (this.periodDays > m.max_days) { e.period = @js(__('A report covers at most 366 days.')); }
                if (!f.sections.length) { e.sections = @js(__('Choose at least one section.')); }
                if (f.notes.length > m.max_notes) { e.notes = @js(__('Keep the notes under 1,000 characters.')); }
                return e;
            },
            async generate() {
                if (!this.canManage || this.busy) { return; }
                var e = this.validateForm(); this.form.errors = e;
                if (Object.keys(e).length) { return; }
                var f = this.form; this.busy = true;
                try {
                    var res = await this.call(this.data.urls.store, 'POST', { title: f.title.trim(), period_start: f.start, period_end: f.end, sections: this.orderedSections, notes: f.notes.trim() });
                    this.replace(res.report); this.startPolling();
                    this.form = blankForm(); this.page = 1; this.fStatus = ''; this.q = ''; this.tab = 'history'; this.highlight = res.report.id;
                    this.say(res.message);
                } catch (err) {
                    var x = err.errors || {};
                    this.form.errors = { title: first(x, ['title']), period: first(x, ['period_start', 'period_end']), sections: first(x, ['sections', 'sections.0']), notes: first(x, ['notes']), limit: first(x, ['limit']) || (Object.keys(x).length ? null : err.message) };
                } finally { this.busy = false; }
            },
            async regenerate(r) {
                if (!this.canManage || r.status === 'queued' || r.status === 'generating') { return; }
                try { var res = await this.call(this.url(r.id, 'regenerate'), 'POST'); this.replace(res.report); this.startPolling(); this.say(res.message); }
                catch (err) { this.say(first(err.errors || {}, ['limit']) || err.message); }
            },
            resetForm() { this.form = blankForm(); },

            // --- History: search, filter, sort, paginate ---
            get rows() {
                var s = this.q.trim().toLowerCase(), self = this, so = this.sort;
                var val = function (r) { return { title: r.title, created: r.created, status: r.status, period: r.period_end, size: r.size_kb }[so.key]; };
                return this.visItems.filter(function (r) { return (!self.fStatus || r.status === self.fStatus) && (!s || (r.title + ' ' + r.by).toLowerCase().indexOf(s) !== -1); })
                    .sort(function (a, b) { var c = cmp(val(a), val(b)); return so.dir === 'asc' ? c : -c; });
            },
            get pages() { return Math.max(1, Math.ceil(this.rows.length / this.per)); },
            get pageRows() { var p = Math.min(this.page, this.pages); return this.rows.slice((p - 1) * this.per, p * this.per); },
            sortBy(k) { var s = this.sort; if (s.key === k) { s.dir = s.dir === 'asc' ? 'desc' : 'asc'; } else { s.key = k; s.dir = k === 'title' ? 'asc' : 'desc'; } this.page = 1; },
            arrow(k) { return this.sort.key === k ? (this.sort.dir === 'asc' ? ' ▲' : ' ▼') : ''; },
            aria(k) { return this.sort.key === k ? (this.sort.dir === 'asc' ? 'ascending' : 'descending') : 'none'; },
            countOf(s) { return this.visItems.filter(function (r) { return r.status === s; }).length; },
            get filterCount() { return [this.q.trim(), this.fStatus].filter(Boolean).length; },
            resetFilters() { this.q = ''; this.fStatus = ''; this.page = 1; },
            download(r) { if (r.status === 'ready' && r.download_url) { window.location.href = r.download_url; } },

            // --- Row dialogs: share, delete ---
            openModal(kind, r) { this.modal = { kind: kind, id: r.id, days: this.data.meta.share_default_days, errors: {}, url: '', busy: false }; },
            closeModal() { this.modal = { kind: '', id: null, days: this.data.meta.share_default_days, errors: {}, url: '', busy: false }; },
            get mItem() { return this.modal.id ? this.find(this.modal.id) : null; },
            shareActive(r) { return !!(r.share && r.share.active && new Date(r.share.expires).getTime() > Date.now()); },
            async createShare() {
                var r = this.mItem, d = Number(this.modal.days), m = this.data.meta;
                if (!r || !this.canManage || this.modal.busy) { return; }
                if (!d || d < 1 || d > m.share_max_days || Math.floor(d) !== d) { this.modal.errors = { days: @js(__('Choose between 1 and 90 days.')) }; return; }
                this.modal.busy = true;
                try { var res = await this.call(this.url(r.id, 'share'), 'POST', { days: d }); this.replace(res.report); this.modal.url = res.url; this.modal.errors = {}; this.say(res.message); }
                catch (err) { this.modal.errors = { days: first(err.errors || {}, ['days']) || err.message }; }
                finally { this.modal.busy = false; }
            },
            async revokeShare() {
                var r = this.mItem; if (!r || !r.share) { return; }
                try { var res = await this.call(this.url(r.id, 'share'), 'DELETE'); this.replace(res.report); this.modal.url = ''; this.say(res.message); } catch (err) { this.say(err.message); }
            },
            copyShare() { var self = this, u = this.modal.url; if (!u) { return; } if (navigator.clipboard) { navigator.clipboard.writeText(u).then(function () { self.say(@js(__('Link copied.'))); }, function () { self.say(@js(__('Copy failed. Select the link and copy it by hand.'))); }); } else { this.say(@js(__('Copy is not available in this browser.'))); } },
            async confirmDelete() {
                var r = this.mItem; if (!r || !this.canManage || this.modal.busy) { return; }
                this.modal.busy = true;
                try { var res = await this.call(this.url(r.id), 'DELETE'); this.items = this.items.filter(function (x) { return x.id !== r.id; }); this.closeModal(); this.say(res.message); }
                catch (err) { this.modal.busy = false; this.say(err.message); }
            },

            // --- Layout preview of the report being set up: cover, contents and what each section contains. The numbers are filled in on the server. ---
            get previewItem() { return this.previewLive ? { title: this.form.title.trim() || @js(__('Untitled report')), period_start: this.form.start, period_end: this.form.end, sections: this.orderedSections, notes: this.form.notes.trim() } : null; },
            openLive() { this.previewLive = true; },
            get accentCss() { return 'var(--color-' + this.brand.accent + ')'; },
            get toc() { var it = this.previewItem, self = this; return it ? it.sections.map(function (k, i) { return { n: i + 1, label: self.sectionLabel(k) }; }) : []; },

            // --- Schedules ---
            get schedRows() { return this.schedules; },
            dayLabel(s) { return s.frequency === 'weekly' ? @js(__('Every')) + ' ' + s.day.charAt(0).toUpperCase() + s.day.slice(1) : @js(__('On day')) + ' ' + s.day + ' ' + @js(__('of each month')); },
            openSched() { this.schedForm = blankSched(); this.schedForm.recipients = this.data.members.filter(function (m) { return m.opted_in; }).map(function (m) { return m.id; }); this.schedOpen = true; this.$nextTick(function () { var f = document.getElementById('sc-title'); if (f) { f.focus(); } }); },
            toggleRecipient(id) { var r = this.schedForm.recipients, i = r.indexOf(id); if (i === -1) { r.push(id); } else { r.splice(i, 1); } },
            toggleSchedSection(k) { var s = this.schedForm.sections, i = s.indexOf(k); if (i === -1) { s.push(k); } else { s.splice(i, 1); } },
            async saveSched() {
                var f = this.schedForm, e = {};
                if (!this.canManage || f.busy) { return; }
                if (!f.title.trim()) { e.title = @js(__('Give the schedule a name.')); } else if (f.title.trim().length > 120) { e.title = @js(__('Keep the name under 120 characters.')); }
                if (f.frequency === 'monthly' && (Number(f.day) < 1 || Number(f.day) > 28 || isNaN(Number(f.day)))) { e.day = @js(__('Choose a day from 1 to 28.')); }
                if (!/^([01]\d|2[0-3]):[0-5]\d$/.test(f.time)) { e.time = @js(__('Pick a time.')); }
                if (!f.sections.length) { e.sections = @js(__('Choose at least one section.')); }
                if (!f.recipients.length) { e.recipients = @js(__('Choose at least one member to receive the link.')); }
                f.errors = e; if (Object.keys(e).length) { return; }
                f.busy = true;
                try {
                    var res = await this.call(this.data.urls.schedules, 'POST', { title: f.title.trim(), frequency: f.frequency, day: String(f.day), time: f.time, sections: f.sections.slice(), recipients: f.recipients.slice() });
                    this.schedules.push(res.schedule); this.schedOpen = false; this.say(res.message);
                } catch (err) {
                    var x = err.errors || {};
                    f.errors = { title: first(x, ['title']), day: first(x, ['day', 'frequency']), time: first(x, ['time']), sections: first(x, ['sections']), recipients: first(x, ['recipients', 'recipients.0']) };
                    if (!Object.keys(x).length) { this.say(err.message); }
                } finally { f.busy = false; }
            },
            async toggleSched(s) {
                if (!this.canManage) { return; }
                try { var res = await this.call(this.data.urls.schedules + '/' + s.id, 'PATCH', { active: !s.active }); var i = this.schedules.findIndex(function (x) { return x.id === s.id; }); this.schedules.splice(i, 1, res.schedule); this.say(res.message); }
                catch (err) { this.say(err.message); }
            },
            async removeSched(s) {
                if (!this.canManage) { return; }
                try { var res = await this.call(this.data.urls.schedules + '/' + s.id, 'DELETE'); this.schedules = this.schedules.filter(function (x) { return x.id !== s.id; }); this.say(res.message); }
                catch (err) { this.say(err.message); }
            },
            async setOptIn(on) {
                var before = this.optedIn; this.optedIn = on;
                try { var res = await this.call(this.data.urls.subscription, 'POST', { email: on }); var me = this.data.me.id; this.data.members.forEach(function (m) { if (m.id === me) { m.opted_in = on; } }); this.say(res.message); }
                catch (err) { this.optedIn = before; this.say(err.message); }
            },

            // --- Row action menu (three dots): one menu for the page, fixed position so table scroll areas never clip it. ---
            menu: { open: false, kind: '', id: null, x: 0, y: 0, up: false },
            openMenu(ev, kind, id) {
                var m = this.menu;
                if (m.open && m.id === id && m.kind === kind) { m.open = false; return; }
                var r = ev.currentTarget.getBoundingClientRect(), w = 208, h = 220;
                m.kind = kind; m.id = id; m.up = (window.innerHeight - r.bottom) < h && r.top > h;
                m.x = Math.max(8, Math.min(window.innerWidth - w - 8, r.right - w));
                m.y = m.up ? r.top - 6 : r.bottom + 6; m.open = true;
                var self = this; this.$nextTick(function () { var f = self.$refs.menuPanel && self.$refs.menuPanel.querySelector('button:not([disabled])'); if (f) { f.focus({ preventScroll: true }); } });
            },
            get menuReport() { return this.menu.open && this.menu.kind === 'report' ? this.find(this.menu.id) : null; },
            get menuSched() { var id = this.menu.id; return this.menu.open && this.menu.kind === 'schedule' ? (this.schedules.filter(function (x) { return x.id === id; })[0] || null) : null; },
            act(fn) { var r = this.menuReport, sc = this.menuSched; this.menu.open = false; fn.call(this, r || sc); },

            // --- Branding: the logo is uploaded at once (the server checks the content, re-encodes it and stores it privately) ---
            async pickLogo(ev) {
                var file = ev.target.files[0], e = this.brandErrors; delete e.logo; this.brandErrors = Object.assign({}, e);
                if (!file || !this.canManage) { return; }
                var ok = ['image/png', 'image/jpeg', 'image/webp'].indexOf(file.type) !== -1 && /\.(png|jpe?g|webp)$/i.test(file.name);
                if (!ok) { this.brandErrors = Object.assign({}, this.brandErrors, { logo: @js(__('Use a PNG, JPG or WebP image.')) }); ev.target.value = ''; return; }
                if (file.size > this.data.meta.logo_max_kb * 1024) { this.brandErrors = Object.assign({}, this.brandErrors, { logo: @js(__('The logo must be 2 MB or smaller.')) }); ev.target.value = ''; return; }
                var fd = new FormData(); fd.append('logo', file); this.brandBusy = true;
                try { var res = await this.call(this.data.urls.logo, 'POST', fd); this.logoUrl = res.logo_url; this.brand.logo_name = file.name; this.say(res.message); }
                catch (err) { this.brandErrors = Object.assign({}, this.brandErrors, { logo: first(err.errors || {}, ['logo']) || err.message }); }
                finally { this.brandBusy = false; ev.target.value = ''; }
            },
            async removeLogo() {
                if (!this.canManage) { return; }
                try { var res = await this.call(this.data.urls.logo, 'DELETE'); this.logoUrl = null; this.brand.logo_name = null; this.say(res.message); } catch (err) { this.say(err.message); }
            },
            async saveBrand() {
                var b = this.brand, e = {};
                if (!this.canManage || this.brandBusy) { return; }
                if (!b.title.trim()) { e.title = @js(__('Give the report a default title.')); } else if (b.title.length > 120) { e.title = @js(__('Keep the title under 120 characters.')); }
                if ((b.subtitle || '').length > 160) { e.subtitle = @js(__('Keep the subtitle under 160 characters.')); }
                if (['action', 'success', 'warning', 'danger'].indexOf(b.accent) === -1) { e.accent = @js(__('Pick one of the listed colours.')); }
                if ((b.prepared_by || '').length > 120) { e.prepared_by = @js(__('Keep it under 120 characters.')); }
                if ((b.client || '').length > 120) { e.client = @js(__('Keep it under 120 characters.')); }
                this.brandErrors = e; if (Object.keys(e).length) { return; }
                this.brandBusy = true;
                try { var res = await this.call(this.data.urls.branding, 'POST', { title: b.title.trim(), subtitle: b.subtitle || '', accent: b.accent, prepared_by: b.prepared_by || '', client: b.client || '' }); this.brandDirty = false; this.data.branding = Object.assign({}, this.data.branding, { title: b.title.trim(), subtitle: b.subtitle, accent: b.accent, prepared_by: b.prepared_by, client: b.client }); this.say(res.message); }
                catch (err) { var x = err.errors || {}; this.brandErrors = { title: first(x, ['title']), subtitle: first(x, ['subtitle']), accent: first(x, ['accent']), prepared_by: first(x, ['prepared_by']), client: first(x, ['client']) }; if (!Object.keys(x).length) { this.say(err.message); } }
                finally { this.brandBusy = false; }
            },
            resetBrand() { var keep = { logo_name: this.brand.logo_name }; this.brand = Object.assign(clone(this.data.branding), keep); this.brandErrors = {}; this.brandDirty = false; },
        };
    };
</script>
