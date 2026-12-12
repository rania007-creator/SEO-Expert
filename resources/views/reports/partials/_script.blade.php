{{-- Alpine logic of the Reports page (Module 12, static frontend). Classic inline script on purpose: it must exist before Alpine starts.
     Generating, sharing, scheduling, deleting and the branding form only change a working copy in the browser tab: no PDF is built, no file or
     link is created, nothing is emailed and everything vanishes on reload. --}}
<script>
    window.reportsPage = function (data) {
        var clone = function (x) { return JSON.parse(JSON.stringify(x)); };
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        var iso = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
        var localNow = function () { var d = new Date(); return iso(d) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); };
        var shift = function (days) { var d = new Date(); d.setDate(d.getDate() + days); return iso(d); };
        var roleUser = { owner: 'Sara Khan', manager: 'Omar Ali', editor: 'Lena Park', viewer: 'Ravi Rao' };
        var defaults = function () { return data.sections.filter(function (s) { return s.default; }).map(function (s) { return s.key; }); };
        var blankForm = function () { return { title: '', preset: 'last_28', start: shift(-28), end: shift(-1), sections: defaults(), notes: '', errors: {} }; };
        var blankSched = function () { return { title: '', frequency: 'weekly', day: 'monday', time: '06:00', sections: defaults(), recipients: [], errors: {} }; };
        var cmp = function (a, b) { return typeof a === 'string' ? a.localeCompare(b) : a - b; };

        return {
            data: data,
            // --- Preview-only switches (sample data) ---
            demo: { state: 'data', role: 'owner', failNext: false },
            tab: 'create', toast: '', unwired: null, _t: null,
            items: clone(data.reports), schedules: clone(data.schedules), brand: clone(data.branding), brandErrors: {}, brandDirty: false,
            form: blankForm(), q: '', fStatus: '', sort: { key: 'created', dir: 'desc' }, page: 1, per: 6,
            modal: { kind: '', id: null, days: data.meta.share_default_days, errors: {} }, schedForm: blankSched(), schedOpen: false, previewId: null, previewLive: false, nextId: 100, logoUrl: null,

            // --- Helpers ---
            say(msg) { var self = this; this.toast = msg; clearTimeout(this._t); this._t = setTimeout(function () { self.toast = ''; }, 5000); },
            notWired(action, detail) { this.unwired = { action: action, detail: detail || '' }; },
            closeAll() { if (this.menu.open) { this.menu.open = false; } else if (this.modal.kind) { this.closeModal(); } else if (this.unwired) { this.unwired = null; } else { this.previewId = null; this.previewLive = false; } },
            num(n) { return Math.round(n).toLocaleString('en'); },
            fmtDay(s) { return new Date(s + 'T00:00:00').toLocaleDateString('en', { month: 'short', day: 'numeric', year: 'numeric' }); },
            fmtAt(s) { return new Date(s).toLocaleString('en', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }); },
            size(kb) { return kb >= 1024 ? (kb / 1024).toFixed(1) + ' MB' : kb + ' KB'; },
            find(id) { return this.items.filter(function (x) { return x.id === id; })[0] || null; },
            sectionLabel(k) { var s = this.data.sections.filter(function (x) { return x.key === k; })[0]; return s ? s.label : k; },
            member(id) { var m = this.data.members.filter(function (x) { return x.id === id; })[0]; return m ? m.name : ''; },
            statusTone(s) { return { queued: 'badge-neutral', generating: 'badge-info', ready: 'badge-success', failed: 'badge-danger' }[s] || 'badge-neutral'; },
            get me() { return roleUser[this.demo.role]; },

            // --- Preview state and roles: everyone can see and download; only owner and SEO manager can manage (the server will enforce the same) ---
            get isEmpty() { return this.demo.state === 'empty'; },
            get canManage() { return this.demo.role === 'owner' || this.demo.role === 'manager'; },
            get visItems() { return this.isEmpty ? [] : this.items; },
            get inFlight() { return this.items.filter(function (r) { return r.status === 'queued' || r.status === 'generating'; }).length; },

            // --- Builder ---
            setPreset(p) {
                this.form.preset = p;
                var map = { last_7: [-7, -1], last_28: [-28, -1], last_90: [-90, -1] };
                if (map[p]) { this.form.start = shift(map[p][0]); this.form.end = shift(map[p][1]); }
                if (p === 'last_month') { var n = new Date(), f = new Date(n.getFullYear(), n.getMonth() - 1, 1), l = new Date(n.getFullYear(), n.getMonth(), 0); this.form.start = iso(f); this.form.end = iso(l); }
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
                else if (f.end >= iso(new Date())) { e.period = @js(__('The period must end before today: today\'s data is not complete.')); }
                else if (this.periodDays > m.max_days) { e.period = @js(__('A report covers at most 366 days.')); }
                if (!f.sections.length) { e.sections = @js(__('Choose at least one section.')); }
                if (f.notes.length > m.max_notes) { e.notes = @js(__('Keep the notes under 1,000 characters.')); }
                return e;
            },
            generate() {
                if (!this.canManage) { return; }
                var e = this.validateForm();
                if (!e.title && !e.period && !e.sections && !e.notes && this.inFlight >= this.data.meta.max_in_flight) { e.limit = @js(__('Two reports are already being generated. Wait for one to finish.')); }
                this.form.errors = e;
                if (Object.keys(e).length) { return; }
                var f = this.form, r = { id: this.nextId++, title: f.title.trim(), period_start: f.start, period_end: f.end, status: 'queued', sections: this.orderedSections, pages: 0, size_kb: 0, by: this.me, created: localNow(), error: null, notes: f.notes.trim(), share: null, scheduled: false, progress: 0 };
                this.items.unshift(r); this.run(r, this.demo.failNext); this.demo.failNext = false;
                this.form = blankForm(); this.page = 1; this.fStatus = ''; this.q = ''; this.tab = 'history';
                this.say(@js(__('Report queued (this browser only). No PDF is built: this imitates the queued, generating and ready steps.')));
            },
            // Imitates GenerateReportJob: queued -> generating -> ready | failed. A timer, not a job.
            run(r, fail) {
                var self = this; r.status = 'queued'; r.error = null; r.progress = 0;
                setTimeout(function () {
                    r.status = 'generating';
                    var t = setInterval(function () {
                        r.progress = Math.min(100, r.progress + 20);
                        if (r.progress >= 100) {
                            clearInterval(t);
                            if (fail) { r.status = 'failed'; r.pages = 0; r.size_kb = 0; r.error = @js(__('The report could not be built (simulated failure). No partial file is kept. Check the sections and try again.')); }
                            else { r.status = 'ready'; r.pages = 4 + r.sections.length * 2; r.size_kb = 180 + r.sections.length * 95; }
                        }
                    }, 450);
                }, 900);
            },
            regenerate(r) { if (!this.canManage || r.status === 'queued' || r.status === 'generating') { return; } if (this.inFlight >= this.data.meta.max_in_flight) { this.say(@js(__('Two reports are already being generated. Wait for one to finish.'))); return; } r.share = null; this.run(r, false); this.say(@js(__('Regenerating (this browser only).'))); },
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
            download(r) { if (r.status !== 'ready') { return; } this.notWired(@js(__('Download PDF')), @js(__('The real download streams the stored PDF through an authorised controller. No PDF exists in this preview.'))); },

            // --- Row dialogs: share, delete ---
            openModal(kind, r) { this.modal = { kind: kind, id: r.id, days: this.data.meta.share_default_days, errors: {} }; },
            closeModal() { this.modal = { kind: '', id: null, days: this.data.meta.share_default_days, errors: {} }; },
            get mItem() { return this.modal.id ? this.find(this.modal.id) : null; },
            shareActive(r) { return r.share && r.share.active && new Date(r.share.expires).getTime() > Date.now(); },
            shareUrl(r) { return location.origin + '/shared-reports/SAMPLE-' + r.id + '-not-a-real-link'; },
            createShare() {
                var r = this.mItem, d = Number(this.modal.days), m = this.data.meta;
                if (!r || !this.canManage) { return; }
                if (!d || d < 1 || d > m.share_max_days || Math.floor(d) !== d) { this.modal.errors = { days: @js(__('Choose between 1 and 90 days.')) }; return; }
                var e = new Date(Date.now() + d * 86400000);
                r.share = { active: true, expires: iso(e) + 'T' + pad(e.getHours()) + ':' + pad(e.getMinutes()), views: 0 };
                this.modal.errors = {}; this.say(@js(__('Sample link created (this browser only). It does not open anything.')));
            },
            revokeShare() { var r = this.mItem; if (r && r.share) { r.share.active = false; this.say(@js(__('Link revoked (this browser only).'))); } },
            copyShare() { var r = this.mItem, self = this; if (!r) { return; } if (navigator.clipboard) { navigator.clipboard.writeText(this.shareUrl(r)).then(function () { self.say(@js(__('Sample link copied. It is not a working link.'))); }, function () { self.say(@js(__('Copy failed. Select the link and copy it by hand.'))); }); } else { this.say(@js(__('Copy is not available in this browser.'))); } },
            confirmDelete() { var r = this.mItem; if (!r || !this.canManage) { return; } this.items = this.items.filter(function (x) { return x.id !== r.id; }); this.closeModal(); this.say(@js(__('Report removed from the list (this browser only).'))); },

            // --- Layout preview (a paper page built from the chosen sections and the branding; fixed-template sentences, no AI) ---
            get previewItem() { return this.previewLive ? { title: this.form.title.trim() || @js(__('Untitled report')), period_start: this.form.start, period_end: this.form.end, sections: this.orderedSections, notes: this.form.notes.trim() } : (this.previewId ? this.find(this.previewId) : null); },
            openPreview(r) { this.previewLive = false; this.previewId = r.id; },
            openLive() { this.previewId = null; this.previewLive = true; },
            get accentCss() { return 'var(--color-' + this.brand.accent + ')'; },
            get facts() { return this.data.facts; },
            sentence(key) {
                var f = this.facts, up = function (x) { return x >= 0 ? 'rose' : 'fell'; };
                switch (key) {
                    case 'clicks': return @js(__('Organic clicks')) + ' ' + up(f.clicks_change) + ' ' + Math.abs(f.clicks_change).toFixed(1) + '% ' + @js(__('to')) + ' ' + this.num(f.clicks) + ' ' + @js(__('compared with the previous period.'));
                    case 'health': return @js(__('The SEO health score is')) + ' ' + f.health + ' ' + @js(__('out of 100, up')) + ' ' + f.health_change + ' ' + @js(__('points.'));
                    case 'issues': return f.critical + ' ' + @js(__('critical issues need attention first.'));
                    case 'keywords': return this.num(f.ranking) + ' ' + @js(__('keywords rank, and')) + ' ' + f.top10 + ' ' + @js(__('of them are in the top 10.'));
                    case 'actions': return f.actions_done + ' ' + @js(__('approved changes were applied and verified.'));
                }
                return '';
            },
            get toc() { var it = this.previewItem, self = this; return it ? it.sections.map(function (k, i) { return { n: i + 1, label: self.sectionLabel(k), page: 3 + i * 2 }; }) : []; },
            blockFacts(k) {
                var f = this.facts;
                return { seo_health: [[@js(__('Health score')), f.health], [@js(__('Pages crawled')), f.pages], [@js(__('Critical issues')), f.critical]],
                    technical: [[@js(__('Broken links')), 6], [@js(__('Blocked pages')), 2], [@js(__('Redirect chains')), 5]],
                    on_page: [[@js(__('Long titles')), 14], [@js(__('No meta description')), 9], [@js(__('Images without alt')), 27]],
                    keywords: [[@js(__('Ranking keywords')), this.num(f.ranking)], [@js(__('In the top 10')), f.top10], [@js(__('Quick wins')), f.quick_wins]],
                    traffic: [[@js(__('Clicks')), this.num(f.clicks)], [@js(__('Impressions')), this.num(f.impressions)], [@js(__('Average CTR')), f.ctr + '%']],
                    content: [[@js(__('Thin pages')), 11], [@js(__('Duplicate titles')), 4], [@js(__('Top page clicks')), '3,120']],
                    opportunities: [[@js(__('Opportunities')), 41], [@js(__('Est. extra clicks')), '1,380'], [@js(__('Quick wins')), f.quick_wins]],
                    completed_actions: [[@js(__('Applied')), f.actions_done], [@js(__('Verified')), f.actions_done - 1], [@js(__('Failed')), 1]],
                    recommendations: [[@js(__('Open')), 17], [@js(__('Accepted')), 8], [@js(__('Dismissed')), 3]],
                    next_steps: [[@js(__('Fix broken links')), '1'], [@js(__('Shorten long titles')), '2'], [@js(__('Add meta descriptions')), '3']] }[k] || [];
            },

            // --- Schedules ---
            get schedRows() { return this.isEmpty ? [] : this.schedules; },
            dayLabel(s) { return s.frequency === 'weekly' ? @js(__('Every')) + ' ' + s.day.charAt(0).toUpperCase() + s.day.slice(1) : @js(__('On day')) + ' ' + s.day + ' ' + @js(__('of each month')); },
            openSched() { this.schedForm = blankSched(); this.schedForm.recipients = this.data.members.filter(function (m) { return m.opted_in; }).map(function (m) { return m.id; }); this.schedOpen = true; this.$nextTick(function () { var f = document.getElementById('sc-title'); if (f) { f.focus(); } }); },
            toggleRecipient(id) { var r = this.schedForm.recipients, i = r.indexOf(id); if (i === -1) { r.push(id); } else { r.splice(i, 1); } },
            toggleSchedSection(k) { var s = this.schedForm.sections, i = s.indexOf(k); if (i === -1) { s.push(k); } else { s.splice(i, 1); } },
            saveSched() {
                var f = this.schedForm, e = {};
                if (!this.canManage) { return; }
                if (!f.title.trim()) { e.title = @js(__('Give the schedule a name.')); } else if (f.title.trim().length > 120) { e.title = @js(__('Keep the name under 120 characters.')); }
                if (f.frequency === 'monthly' && (Number(f.day) < 1 || Number(f.day) > 28 || isNaN(Number(f.day)))) { e.day = @js(__('Choose a day from 1 to 28.')); }
                if (!/^([01]\d|2[0-3]):[0-5]\d$/.test(f.time)) { e.time = @js(__('Pick a time.')); }
                if (!f.sections.length) { e.sections = @js(__('Choose at least one section.')); }
                if (!f.recipients.length) { e.recipients = @js(__('Choose at least one member to receive the link.')); }
                f.errors = e; if (Object.keys(e).length) { return; }
                this.schedules.push({ id: this.nextId++, title: f.title.trim(), frequency: f.frequency, day: f.frequency === 'weekly' ? f.day : String(Number(f.day)), time: f.time, sections: f.sections.slice(), recipients: f.recipients.slice(), active: true, next: shift(f.frequency === 'weekly' ? 7 : 30) + 'T' + f.time });
                this.schedOpen = false; this.say(@js(__('Schedule saved (this browser only). Nothing will run or be emailed.')));
            },
            toggleSched(s) { if (!this.canManage) { return; } s.active = !s.active; s.next = s.active ? shift(7) + 'T' + s.time : null; this.say(s.active ? @js(__('Schedule resumed (this browser only).')) : @js(__('Schedule paused (this browser only).'))); },
            removeSched(s) { if (!this.canManage) { return; } this.schedules = this.schedules.filter(function (x) { return x.id !== s.id; }); this.say(@js(__('Schedule removed (this browser only).'))); },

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

            // --- Branding ---
            pickLogo(ev) {
                var file = ev.target.files[0], e = this.brandErrors; delete e.logo; this.brandDirty = true;
                if (!file) { return; }
                var ok = ['image/png', 'image/jpeg', 'image/webp'].indexOf(file.type) !== -1 && /\.(png|jpe?g|webp)$/i.test(file.name);
                if (!ok) { e.logo = @js(__('Use a PNG, JPG or WebP image.')); ev.target.value = ''; return; }
                if (file.size > this.data.meta.logo_max_kb * 1024) { e.logo = @js(__('The logo must be 2 MB or smaller.')); ev.target.value = ''; return; }
                if (this.logoUrl) { URL.revokeObjectURL(this.logoUrl); }
                this.logoUrl = URL.createObjectURL(file); this.brand.logo_name = file.name;
            },
            removeLogo() { if (this.logoUrl) { URL.revokeObjectURL(this.logoUrl); } this.logoUrl = null; this.brand.logo_name = null; this.brandDirty = true; },
            saveBrand() {
                var b = this.brand, e = {};
                if (!this.canManage) { return; }
                if (!b.title.trim()) { e.title = @js(__('Give the report a default title.')); } else if (b.title.length > 120) { e.title = @js(__('Keep the title under 120 characters.')); }
                if (b.subtitle.length > 160) { e.subtitle = @js(__('Keep the subtitle under 160 characters.')); }
                if (['action', 'success', 'warning', 'danger'].indexOf(b.accent) === -1) { e.accent = @js(__('Pick one of the listed colours.')); }
                if (b.prepared_by.length > 120) { e.prepared_by = @js(__('Keep it under 120 characters.')); }
                if (b.client.length > 120) { e.client = @js(__('Keep it under 120 characters.')); }
                if (this.brandErrors.logo) { e.logo = this.brandErrors.logo; }
                this.brandErrors = e; if (Object.keys(e).length) { return; }
                this.brandDirty = false; this.say(@js(__('Branding saved (this browser only). The logo was not uploaded.')));
            },
            resetBrand() { this.brand = clone(data.branding); this.brandErrors = {}; this.brandDirty = false; this.removeLogo(); this.brandDirty = false; },
        };
    };
</script>
