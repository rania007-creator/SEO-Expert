{{-- Alpine logic of the Google pages. Classic inline script on purpose: it must exist before Alpine starts (resources/js/app.js).
     Everything here runs on the sample data in `$google`; when the backend exists the same functions can read the same shape
     from JSON endpoints instead (see docs/MODULE5_FRONTEND.md). --}}
<script>
    window.googleChartsReady = new Promise(function (resolve) { window.__resolveGoogleCharts = resolve; });

    window.googleModule = function (data) {
        var DAY = 86400000;
        var iso = function (d) { return d.toISOString().slice(0, 10); };
        var addDays = function (s, n) { return iso(new Date(new Date(s + 'T00:00:00Z').getTime() + n * DAY)); };
        var diffDays = function (a, b) { return Math.round((new Date(b + 'T00:00:00Z') - new Date(a + 'T00:00:00Z')) / DAY); };
        var sum = function (rows, k) { return rows.reduce(function (t, r) { return t + r[k]; }, 0); };
        var first = data.search.daily[0].date;
        var latest = data.meta.latest_date;

        return {
            data: data,
            // --- Preview-only switches (sample data): they imitate what the backend would report. ---
            demo: { state: 'connected', role: 'owner', ga: true },
            tab: 'search',
            // --- Working frontend state ---
            range: 28, from: addDays(latest, -27), to: latest, compare: true, rangeError: '',
            dim: 'queries', q: '', sort: 'clicks', dir: 'desc', page: 1, per: 8,
            gaDim: 'landing_pages', gaPage: 1,
            gscChoice: data.connection.gsc_property, gaChoice: data.connection.ga_property.id,
            disconnectOpen: false, keepData: 'keep', unwired: null,
            first: first, latest: latest,

            // --- Permissions (cosmetic here, like the sidebar: the backend policies will enforce them) ---
            get isOwner() { return this.demo.role === 'owner'; },
            get canSync() { return this.demo.role === 'owner' || this.demo.role === 'manager'; },
            get connected() { return ['connected', 'syncing', 'no_data'].indexOf(this.demo.state) !== -1; },
            get hasData() { return this.connected && this.demo.state !== 'no_data'; },

            notWired(action, detail) { this.unwired = { action: action, detail: detail || '' }; },

            // --- Dates ---
            setRange(n) { this.range = n; this.rangeError = ''; this.to = latest; this.from = addDays(latest, -(n - 1)); this.page = 1; },
            applyCustom() {
                this.rangeError = '';
                if (!this.from || !this.to) { this.rangeError = '{{ __('Choose a start and an end date.') }}'; return; }
                if (this.from > this.to) { this.rangeError = '{{ __('The start date must not be after the end date.') }}'; return; }
                if (this.from < first || this.to > latest) { this.rangeError = '{{ __('Only dates between :a and :b have sample data.', ['a' => ':a', 'b' => ':b']) }}'.replace(':a', first).replace(':b', latest); return; }
                this.range = 'custom'; this.page = 1;
            },
            get days() { return diffDays(this.from, this.to) + 1; },
            get prevTo() { return addDays(this.from, -1); },
            get prevFrom() { return addDays(this.from, -this.days); },
            get hasPrev() { return this.prevFrom >= first; },
            slice(list, a, b) { return list.filter(function (r) { return r.date >= a && r.date <= b; }); },
            get cur() { return this.slice(data.search.daily, this.from, this.to); },
            get prev() { return this.hasPrev ? this.slice(data.search.daily, this.prevFrom, this.prevTo) : []; },

            // --- Formatting ---
            nf(n) { return Math.round(n).toLocaleString('en-US'); },
            pct(x) { return (x * 100).toFixed(2) + '%'; },
            pos(x) { return x.toFixed(1); },
            fmtDate(s) { return new Date(s + 'T00:00:00Z').toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' }); },
            fmtDateTime(s) { return new Date(s.replace(' ', 'T')).toLocaleString('en-US', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' }); },

            // --- Search Console KPIs ---
            agg(list) {
                var c = sum(list, 'clicks'), i = sum(list, 'impressions');
                var p = list.length ? list.reduce(function (t, r) { return t + r.position * r.impressions; }, 0) / (i || 1) : 0;
                return { clicks: c, impressions: i, ctr: i ? c / i : 0, position: p };
            },
            get kpi() {
                var a = this.agg(this.cur), b = this.agg(this.prev), has = this.compare && this.hasPrev;
                var d = function (x, y, lowerIsBetter) {
                    if (!has || !y) { return null; }
                    var ch = (x - y) / y * 100, good = lowerIsBetter ? ch < 0 : ch > 0;
                    return { text: (ch > 0 ? '+' : '') + ch.toFixed(1) + '%', tone: Math.abs(ch) < 0.05 ? 'neutral' : (good ? 'success' : 'danger') };
                };
                return [
                    { key: 'clicks', label: '{{ __('Clicks') }}', value: this.nf(a.clicks), icon: 'search', tone: 'info', delta: d(a.clicks, b.clicks), hint: '{{ __('Visits from Google search') }}' },
                    { key: 'impressions', label: '{{ __('Impressions') }}', value: this.nf(a.impressions), icon: 'eye', tone: 'success', delta: d(a.impressions, b.impressions), hint: '{{ __('Times your pages were shown') }}' },
                    { key: 'ctr', label: '{{ __('Average CTR') }}', value: this.pct(a.ctr), icon: 'chart', tone: 'warning', delta: d(a.ctr, b.ctr), hint: '{{ __('Clicks divided by impressions') }}' },
                    { key: 'position', label: '{{ __('Average Position') }}', value: this.pos(a.position), icon: 'globe', tone: 'neutral', delta: d(a.position, b.position, true), hint: '{{ __('Lower is better') }}' },
                ];
            },
            get chartConfig() {
                var self = this, cur = this.cur, prev = this.compare && this.hasPrev ? this.prev : [];
                var labels = cur.map(function (r) { return self.fmtDate(r.date); });
                var ds = [
                    { label: '{{ __('Clicks') }}', data: cur.map(function (r) { return r.clicks; }), axis: 'y', colour: 0 },
                    { label: '{{ __('Impressions') }}', data: cur.map(function (r) { return r.impressions; }), axis: 'y1', colour: 1 },
                ];
                if (prev.length) {
                    ds.push({ label: '{{ __('Clicks (previous period)') }}', data: prev.map(function (r) { return r.clicks; }), axis: 'y', compare: true });
                }
                return { labels: labels, datasets: ds, axes: { y: '{{ __('Clicks') }}', y1: '{{ __('Impressions') }}' } };
            },

            // --- Dimension tables (sample rows hold 28-day values; scaled to the selected range) ---
            get scale() { return this.days / 28; },
            get dimRows() {
                var s = this.scale, self = this;
                var rows = (data.search[this.dim] || []).map(function (r) {
                    var c = Math.round(r.clicks * s), i = Math.round(r.impressions * s), pc = Math.round(r.prev_clicks * s);
                    return Object.assign({}, r, { c: c, i: i, ctr: i ? c / i : 0, p: r.position, pc: pc, dc: pc ? (c - pc) / pc * 100 : null });
                });
                var q = this.q.trim().toLowerCase();
                if (q) { rows = rows.filter(function (r) { return r.label.toLowerCase().indexOf(q) !== -1; }); }
                var key = { clicks: 'c', impressions: 'i', ctr: 'ctr', position: 'p', label: 'label' }[this.sort] || 'c', m = this.dir === 'asc' ? 1 : -1;
                rows.sort(function (a, b) { return (a[key] > b[key] ? 1 : a[key] < b[key] ? -1 : 0) * m; });
                return rows;
            },
            get pageCount() { return Math.max(1, Math.ceil(this.dimRows.length / this.per)); },
            get pageRows() { var p = Math.min(this.page, this.pageCount); return this.dimRows.slice((p - 1) * this.per, p * this.per); },
            sortBy(k) { if (this.sort === k) { this.dir = this.dir === 'asc' ? 'desc' : 'asc'; } else { this.sort = k; this.dir = k === 'label' || k === 'position' ? 'asc' : 'desc'; } this.page = 1; },
            aria(k) { return this.sort === k ? (this.dir === 'asc' ? 'ascending' : 'descending') : 'none'; },
            setDim(d) { this.dim = d; this.page = 1; this.q = ''; this.sort = 'clicks'; this.dir = 'desc'; },

            // --- Analytics ---
            get gaCur() { return this.slice(data.analytics.daily, this.from, this.to); },
            get gaPrev() { return this.hasPrev ? this.slice(data.analytics.daily, this.prevFrom, this.prevTo) : []; },
            get gaKpi() {
                var a = this.gaCur, b = this.gaPrev, has = this.compare && this.hasPrev;
                var tot = function (l, k) { return sum(l, k); };
                var d = function (x, y) { if (!has || !y) { return null; } var ch = (x - y) / y * 100; return { text: (ch > 0 ? '+' : '') + ch.toFixed(1) + '%', tone: Math.abs(ch) < 0.05 ? 'neutral' : (ch > 0 ? 'success' : 'danger') }; };
                var er = function (l) { var s = tot(l, 'sessions'); return s ? tot(l, 'engaged') / s : 0; };
                return [
                    { label: '{{ __('Organic Users') }}', value: this.nf(tot(a, 'users')), icon: 'users', tone: 'info', delta: d(tot(a, 'users'), tot(b, 'users')), hint: '{{ __('People who arrived from organic search') }}' },
                    { label: '{{ __('Organic Sessions') }}', value: this.nf(tot(a, 'sessions')), icon: 'globe', tone: 'success', delta: d(tot(a, 'sessions'), tot(b, 'sessions')), hint: '{{ __('Visits from organic search') }}' },
                    { label: '{{ __('Engagement Rate') }}', value: this.pct(er(a)), icon: 'chart', tone: 'warning', delta: d(er(a), er(b)), hint: '{{ __('Sessions that stayed or converted') }}' },
                    { label: '{{ __('Conversions') }}', value: this.nf(tot(a, 'conversions')), icon: 'check-circle', tone: 'success', delta: d(tot(a, 'conversions'), tot(b, 'conversions')), hint: '{{ __('Key events from organic visits') }}' },
                ];
            },
            get gaChart() {
                var self = this, cur = this.gaCur, prev = this.compare && this.hasPrev ? this.gaPrev : [];
                var ds = [{ label: '{{ __('Sessions') }}', data: cur.map(function (r) { return r.sessions; }), axis: 'y', colour: 0 }, { label: '{{ __('Engaged sessions') }}', data: cur.map(function (r) { return r.engaged; }), axis: 'y', colour: 2 }];
                if (prev.length) { ds.push({ label: '{{ __('Sessions (previous period)') }}', data: prev.map(function (r) { return r.sessions; }), axis: 'y', compare: true }); }
                return { labels: cur.map(function (r) { return self.fmtDate(r.date); }), datasets: ds, axes: { y: '{{ __('Sessions') }}' } };
            },
            get gaRows() {
                var s = this.days / 28;
                return (data.analytics[this.gaDim] || []).map(function (r) { return Object.assign({}, r, { sessions: Math.round(r.sessions * s), users: Math.round((r.users || 0) * s), conversions: Math.round((r.conversions || 0) * s) }); });
            },
            get channelMax() { return Math.max.apply(null, data.analytics.channels.map(function (c) { return c.sessions; })); },

            // --- Property selection (the choice is frontend-only until the backend can store it) ---
            host(s) { return String(s).replace(/^sc-domain:/, '').replace(/^https?:\/\//, '').replace(/^www\./, '').replace(/\/.*$/, '').toLowerCase(); },
            levelOk(l) { return ['siteOwner', 'siteFullUser', 'siteRestrictedUser'].indexOf(l) !== -1; },
            gscMismatch(id) { var h = this.host(id), d = data.project.domain; return h !== d && h.split('.').slice(-2).join('.') !== d; },
            get gscWarning() {
                var p = data.properties.gsc.find(function (x) { return x.id === this.gscChoice; }.bind(this));
                if (!p) { return ''; }
                if (!this.levelOk(p.level)) { return '{{ __('Your Google account does not have enough access to this property.') }}'; }
                if (this.gscMismatch(p.id)) { return '{{ __('This property does not match the project domain. Its data would not describe this website.') }}'; }
                return '';
            },
            levelLabel(l) { return { siteOwner: '{{ __('Owner') }}', siteFullUser: '{{ __('Full user') }}', siteRestrictedUser: '{{ __('Restricted user') }}', siteUnverifiedUser: '{{ __('Unverified') }}' }[l] || l; },
        };
    };
</script>
