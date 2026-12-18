{{-- Alpine logic of the Google pages. Classic inline script on purpose: it must exist before Alpine starts (resources/js/app.js).
     The page shell, the connection state and the property lists come from the server in `data` (GooglePageData). The figures are
     NOT aggregated here: KPIs, chart series and report tables are fetched, already aggregated for the chosen dates, from the
     read-only JSON endpoints in `data.urls` (GoogleController). Actions (connect, sync, save properties, disconnect) are real forms. --}}
<script>
    window.googleChartsReady = new Promise(function (resolve) { window.__resolveGoogleCharts = resolve; });

    window.googleModule = function (data) {
        var DAY = 86400000;
        var iso = function (d) { return d.toISOString().slice(0, 10); };
        var addDays = function (s, n) { return iso(new Date(new Date(s + 'T00:00:00Z').getTime() + n * DAY)); };
        var diffDays = function (a, b) { return Math.round((new Date(b + 'T00:00:00Z') - new Date(a + 'T00:00:00Z')) / DAY); };
        var first = data.meta.first_date;
        var latest = data.meta.latest_date;
        var empty = function () { return { current: { totals: {}, daily: [] }, previous: null, tables: { landing_pages: [], sources: [], channels: [] } }; };
        var seq = { sum: 0, rows: 0, ga: 0 };

        return {
            data: data,
            state: data.state,
            tab: data.hasData || data.state === 'revoked' ? 'search' : 'connection',
            // --- Working state ---
            range: 28, from: addDays(latest, -27), to: latest, compare: true, rangeError: '',
            dim: 'queries', q: '', sort: 'clicks', dir: 'desc', page: 1, per: 8,
            gaDim: 'landing_pages',
            sum: empty(), ga: empty(), rows: [], total: 0, pages: 1, loading: false, loadError: '', timer: null,
            gscChoice: data.connection.gsc_property || '', gaChoice: data.connection.ga_property ? data.connection.ga_property.id : '', gaOff: !!data.connection.analytics_disabled,
            disconnectOpen: false, keepData: 'keep', syncInfo: data.sync, busy: false,
            first: first, latest: latest,

            init() {
                if (data.hasData) { this.reload(); }
                if (data.sync.active) { this.poll(); }
            },

            // --- Permissions (the server enforces them too: policies on every route) ---
            get isOwner() { return !!data.can.connect; },
            get canSync() { return !!data.can.sync; },
            get connected() { return ['connected', 'syncing', 'syncing_data', 'no_data'].indexOf(this.state) !== -1; },
            get hasData() { return !!data.hasData; },
            get hasGa() { return !!data.hasGa; },
            get hasGaData() { return !!data.hasGaData; },
            get syncing() { return this.syncInfo.active; },

            // --- Server requests ---
            get(url, params) {
                return fetch(url + '?' + new URLSearchParams(params).toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                    .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); });
            },
            fail() { this.loadError = '{{ __('The figures could not be loaded. Reload the page and try again.') }}'; this.loading = false; },
            reload() {
                this.loadError = '';
                this.loadSummary();
                this.loadRows();
                if (this.hasGaData) { this.loadGa(); }
            },
            loadSummary() {
                var self = this, n = ++seq.sum;
                this.loading = true;
                this.get(data.urls.data, { source: 'search', from: this.from, to: this.to, compare: this.compare ? 1 : 0 })
                    .then(function (j) { if (n === seq.sum) { self.sum = j; self.loading = false; } }).catch(function () { self.fail(); });
            },
            loadGa() {
                var self = this, n = ++seq.ga;
                this.get(data.urls.data, { source: 'analytics', from: this.from, to: this.to, compare: this.compare ? 1 : 0 })
                    .then(function (j) { if (n === seq.ga) { self.ga = j; } }).catch(function () { self.fail(); });
            },
            loadRows() {
                var self = this, n = ++seq.rows;
                this.get(data.urls.rows, { dim: this.dim, from: this.from, to: this.to, compare: this.compare ? 1 : 0, q: this.q, sort: this.sort, dir: this.dir, page: this.page, per: this.per })
                    .then(function (j) { if (n === seq.rows) { self.rows = j.rows; self.total = j.total; self.pages = j.pages; self.page = j.page; } }).catch(function () { self.fail(); });
            },
            get exportUrl() { return data.urls.export + '?' + new URLSearchParams({ dim: this.dim, from: this.from, to: this.to, q: this.q, sort: this.sort, dir: this.dir }).toString(); },
            poll() {
                var self = this;
                var tick = function () {
                    self.get(data.urls.status, {}).then(function (j) {
                        self.syncInfo = j;
                        if (j.active) { setTimeout(tick, 4000); } else { window.location.reload(); }
                    }).catch(function () { setTimeout(tick, 10000); });
                };
                setTimeout(tick, 3000);
            },

            // --- Dates ---
            setRange(n) { this.range = n; this.rangeError = ''; this.to = latest; this.from = addDays(latest, -(n - 1)); this.page = 1; this.reload(); },
            applyCustom() {
                this.rangeError = '';
                if (!this.from || !this.to) { this.rangeError = '{{ __('Choose a start and an end date.') }}'; return; }
                if (this.from > this.to) { this.rangeError = '{{ __('The start date must not be after the end date.') }}'; return; }
                if (this.from < first || this.to > latest) { this.rangeError = '{{ __('Only dates between :a and :b have imported data.', ['a' => ':a', 'b' => ':b']) }}'.replace(':a', first).replace(':b', latest); return; }
                this.range = 'custom'; this.page = 1; this.reload();
            },
            get days() { return diffDays(this.from, this.to) + 1; },
            get prevTo() { return addDays(this.from, -1); },
            get prevFrom() { return addDays(this.from, -this.days); },
            get hasPrev() { return this.sum.previous !== null; },
            get cur() { return this.sum.current.daily || []; },
            get prev() { return this.sum.previous ? this.sum.previous.daily : []; },

            // --- Formatting ---
            nf(n) { return Math.round(n || 0).toLocaleString('en-US'); },
            pct(x) { return ((x || 0) * 100).toFixed(2) + '%'; },
            pos(x) { return (x || 0).toFixed(1); },
            fmtDate(s) { return new Date(s + 'T00:00:00Z').toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' }); },
            fmtDateTime(s) { return s ? new Date(s.replace(' ', 'T') + 'Z').toLocaleString('en-US', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' }) : ''; },

            // --- Search Console KPIs ---
            delta(x, y, lowerIsBetter) {
                if (!this.compare || !this.hasPrev || !y) { return null; }
                var ch = (x - y) / y * 100, good = lowerIsBetter ? ch < 0 : ch > 0;
                return { text: (ch > 0 ? '+' : '') + ch.toFixed(1) + '%', tone: Math.abs(ch) < 0.05 ? 'neutral' : (good ? 'success' : 'danger') };
            },
            get kpi() {
                var a = this.sum.current.totals || {}, b = this.sum.previous ? this.sum.previous.totals : {};
                return [
                    { key: 'clicks', label: '{{ __('Clicks') }}', value: this.nf(a.clicks), icon: 'search', tone: 'info', delta: this.delta(a.clicks, b.clicks), hint: '{{ __('Visits from Google search') }}' },
                    { key: 'impressions', label: '{{ __('Impressions') }}', value: this.nf(a.impressions), icon: 'eye', tone: 'success', delta: this.delta(a.impressions, b.impressions), hint: '{{ __('Times your pages were shown') }}' },
                    { key: 'ctr', label: '{{ __('Average CTR') }}', value: this.pct(a.ctr), icon: 'chart', tone: 'warning', delta: this.delta(a.ctr, b.ctr), hint: '{{ __('Clicks divided by impressions') }}' },
                    { key: 'position', label: '{{ __('Average Position') }}', value: this.pos(a.position), icon: 'globe', tone: 'neutral', delta: this.delta(a.position, b.position, true), hint: '{{ __('Lower is better') }}' },
                ];
            },
            get chartConfig() {
                var self = this, cur = this.cur, prev = this.compare && this.hasPrev ? this.prev : [];
                var ds = [
                    { label: '{{ __('Clicks') }}', data: cur.map(function (r) { return r.clicks; }), axis: 'y', colour: 0 },
                    { label: '{{ __('Impressions') }}', data: cur.map(function (r) { return r.impressions; }), axis: 'y1', colour: 1 },
                ];
                if (prev.length) { ds.push({ label: '{{ __('Clicks (previous period)') }}', data: prev.map(function (r) { return r.clicks; }), axis: 'y', compare: true }); }
                return { labels: cur.map(function (r) { return self.fmtDate(r.date); }), datasets: ds, axes: { y: '{{ __('Clicks') }}', y1: '{{ __('Impressions') }}' } };
            },

            // --- Report tables (sorted, filtered and paged by the server) ---
            get pageRows() { return this.rows; },
            get pageCount() { return this.pages; },
            sortBy(k) { if (this.sort === k) { this.dir = this.dir === 'asc' ? 'desc' : 'asc'; } else { this.sort = k; this.dir = k === 'label' || k === 'position' ? 'asc' : 'desc'; } this.page = 1; this.loadRows(); },
            aria(k) { return this.sort === k ? (this.dir === 'asc' ? 'ascending' : 'descending') : 'none'; },
            setDim(d) { this.dim = d; this.page = 1; this.q = ''; this.sort = 'clicks'; this.dir = 'desc'; this.rows = []; this.loadRows(); },
            filterChanged() { var self = this; this.page = 1; clearTimeout(this.timer); this.timer = setTimeout(function () { self.loadRows(); }, 300); },
            goPage(n) { this.page = Math.max(1, Math.min(n, this.pages)); this.loadRows(); },

            // --- Analytics ---
            get gaCur() { return this.ga.current.daily || []; },
            get gaKpi() {
                var a = this.ga.current.totals || {}, b = this.ga.previous ? this.ga.previous.totals : {};
                var d = function (self, x, y) { if (!self.compare || !self.ga.previous || !y) { return null; } var ch = (x - y) / y * 100; return { text: (ch > 0 ? '+' : '') + ch.toFixed(1) + '%', tone: Math.abs(ch) < 0.05 ? 'neutral' : (ch > 0 ? 'success' : 'danger') }; };
                return [
                    { label: '{{ __('Organic Users') }}', value: this.nf(a.users), icon: 'users', tone: 'info', delta: d(this, a.users, b.users), hint: '{{ __('People who arrived from organic search') }}' },
                    { label: '{{ __('Organic Sessions') }}', value: this.nf(a.sessions), icon: 'globe', tone: 'success', delta: d(this, a.sessions, b.sessions), hint: '{{ __('Visits from organic search') }}' },
                    { label: '{{ __('Engagement Rate') }}', value: this.pct(a.engagement_rate), icon: 'chart', tone: 'warning', delta: d(this, a.engagement_rate, b.engagement_rate), hint: '{{ __('Sessions that stayed or converted') }}' },
                    { label: '{{ __('Conversions') }}', value: this.nf(a.conversions), icon: 'check-circle', tone: 'success', delta: d(this, a.conversions, b.conversions), hint: '{{ __('Key events from organic visits') }}' },
                ];
            },
            get gaChart() {
                var self = this, cur = this.gaCur, prev = this.compare && this.ga.previous ? this.ga.previous.daily : [];
                var ds = [{ label: '{{ __('Sessions') }}', data: cur.map(function (r) { return r.sessions; }), axis: 'y', colour: 0 }, { label: '{{ __('Engaged sessions') }}', data: cur.map(function (r) { return r.engaged; }), axis: 'y', colour: 2 }];
                if (prev.length) { ds.push({ label: '{{ __('Sessions (previous period)') }}', data: prev.map(function (r) { return r.sessions; }), axis: 'y', compare: true }); }
                return { labels: cur.map(function (r) { return self.fmtDate(r.date); }), datasets: ds, axes: { y: '{{ __('Sessions') }}' } };
            },
            get gaRows() { return this.ga.tables[this.gaDim] || []; },
            get channels() { return this.ga.tables.channels || []; },
            get channelMax() { return Math.max.apply(null, [1].concat(this.channels.map(function (c) { return c.sessions; }))); },
            get gaConversions() { return (this.ga.current.totals || {}).conversions || 0; },

            // --- Property selection: the lists carry level_ok / mismatch computed by the server, which also re-checks on save ---
            selectedGsc() { var self = this; return data.properties.gsc.find(function (x) { return x.id === self.gscChoice; }); },
            get gscWarning() {
                var p = this.selectedGsc();
                if (!p) { return ''; }
                if (!p.level_ok) { return '{{ __('Your Google account does not have enough access to this property.') }}'; }
                if (p.mismatch) { return '{{ __('This property does not match the project domain. Its data would not describe this website.') }}'; }
                return '';
            },
            levelLabel(l) { return { siteOwner: '{{ __('Owner') }}', siteFullUser: '{{ __('Full user') }}', siteRestrictedUser: '{{ __('Restricted user') }}', siteUnverifiedUser: '{{ __('Unverified') }}' }[l] || l; },
        };
    };
</script>
