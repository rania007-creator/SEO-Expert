{{-- Alpine logic of the Keywords pages (Module 6). Classic inline script on purpose: it must exist before Alpine starts.
     The page shell comes from KeywordExplorer::page() (`$kw`); keywords, overview, opportunities and one keyword's detail are fetched from the JSON endpoints in `kw.urls`,
     filtered, sorted and paginated on the server. All changes are saved through the controller (policies are enforced there; the buttons here only hide what a role cannot do). --}}
<script>
    window.googleChartsReady = new Promise(function (resolve) { window.__resolveGoogleCharts = resolve; });

    window.keywordsModule = function (data) {
        var sum = function (rows, k) { return rows.reduce(function (t, r) { return t + (r[k] || 0); }, 0); };
        var addDays = function (s, n) { var d = new Date(s + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
        var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; };
        var MAX_BYTES = data.config.max_bytes;
        var typeLabels = { quick_win: @js(__('Quick wins')), low_ctr: @js(__('Low CTR')), declining: @js(__('Declining')), rising: @js(__('Rising')), cannibalization: @js(__('Cannibalization')) };
        var typeTone = { quick_win: 'success', low_ctr: 'warning', declining: 'danger', rising: 'info', cannibalization: 'neutral' };
        var intentTone = { informational: 'info', commercial: 'warning', transactional: 'success', navigational: 'neutral', local: 'info' };
        var emptyOverview = { kpis: { ranking: 0, top3: 0, top10: 0, top20: 0, improving: 0, declining: 0 }, dist: [0, 0, 0, 0], trend: { labels: [], clicks: [], position: [] }, movers: { up: [], down: [] }, top_opportunities: [] };

        return {
            data: data, typeLabels: typeLabels, typeTone: typeTone, intentTone: intentTone, tab: 'overview', toast: '', loading: false, loadError: '',
            kwTotal: data.total, oppTotal: data.opportunity_total, tagList: data.tags, provider: data.provider,
            range: 28, ov: emptyOverview,
            // keyword table (server side)
            rows: [], total: 0, pages: 1, q: '', fIntent: '', fTracked: '', fBucket: '', fTrend: '', fTag: '', sort: 'clicks', dir: 'desc', page: 1, per: 10,
            // opportunities (server side)
            oppRows: [], oppCounts: {}, oppFound: 0, oppGain: 0, oppPages: 1, oppTab: 'all', oppQ: '', oppPriority: '', oppSort: 'score', oppOpen: null, oppPage: 1, oppPer: 8,
            // dialogs
            selectedId: null, sel: null, tagDraft: '', addOpen: false, importOpen: false, unwired: null, providerOpen: false, busy: false,
            form: { query: '', url: '', tags: '', tracked: true }, formErrors: {},
            importText: '', importFile: null, importName: '', importError: '', importPreview: null,
            providerForm: { provider: 'semrush', key: '' }, providerError: '', relatedProvider: { items: [], error: '', loaded: false },
            _seq: 0, _oseq: 0,

            init() {
                var self = this, later = function (fn) { return function () { clearTimeout(self['_t' + fn]); self['_t' + fn] = setTimeout(function () { self[fn](); }, 250); }; };
                ['q', 'fIntent', 'fTracked', 'fBucket', 'fTrend', 'fTag', 'sort', 'dir', 'page', 'per'].forEach(function (k) { self.$watch(k, later('loadRows')); });
                ['oppTab', 'oppQ', 'oppPriority', 'oppSort', 'oppPage'].forEach(function (k) { self.$watch(k, later('loadOpps')); });
                this.$watch('range', function () { self.loadOverview(); });
                this.$watch('tab', function (t) { window.dispatchEvent(new CustomEvent('kw-tab', { detail: t })); });
                window.dispatchEvent(new CustomEvent('kw-tab', { detail: this.tab }));
                this.reloadAll();
            },
            reloadAll() { this.loadOverview(); this.loadRows(); this.loadOpps(); },

            // --- Permissions: the controller enforces them; these only hide controls a role cannot use ---
            get canManage() { return data.can.manage; },
            get canProvider() { return data.can.provider; },
            get hasProvider() { return this.provider.connected; },
            get all() { return { length: this.kwTotal }; },
            get hasData() { return this.kwTotal > 0; },
            get emptyState() { return data.connected ? 'no_data' : 'not_connected'; },
            say(msg) { var self = this; this.toast = msg; clearTimeout(this._t); this._t = setTimeout(function () { self.toast = ''; }, 4500); },
            notWired(action, detail) { this.unwired = { action: action, detail: detail || '' }; },

            // --- Module 8: "Create recommendation" for a search opportunity (the one recommendation pipeline; a second click finds the existing one) ---
            recDone: {}, recBusy: false,
            recOf(o) { return o ? (this.recDone['opportunity:' + o.id] || null) : null; },
            createRec(o) {
                var self = this, key = 'opportunity:' + o.id; if (this.recBusy || !o) { return; }
                this.recBusy = true;
                this.api('POST', data.urls.recommend, { kind: 'opportunity', id: o.id }).then(function (j) {
                    self.recDone[key] = { state: j.state, url: data.urls.recommendations };
                    self.say(j.message + (j.notice ? ' ' + j.notice : ''));
                }).catch(function (e) { self.say(e.message); }).finally(function () { self.recBusy = false; });
            },

            // --- Server calls ---
            api(method, url, body, isForm) {
                var opts = { method: method, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() } };
                if (body && isForm) { opts.body = body; } else if (body) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
                return fetch(url, opts).then(function (r) {
                    return r.json().catch(function () { return {}; }).then(function (j) {
                        if (!r.ok) { var e = new Error(j.message || @js(__('Something went wrong. Nothing was saved.'))); e.status = r.status; e.errors = j.errors || {}; throw e; }
                        return j;
                    });
                });
            },
            qs(extra) { var p = Object.assign({ q: this.q, intent: this.fIntent, tracked: this.fTracked, bucket: this.fBucket, trend: this.fTrend, tag: this.fTag, sort: this.sort, dir: this.dir }, extra || {}); Object.keys(p).forEach(function (k) { if (p[k] === '' || p[k] === null) { delete p[k]; } }); return new URLSearchParams(p).toString(); },
            loadOverview() { var self = this; this.api('GET', data.urls.overview + '?range=' + this.range).then(function (j) { self.ov = j; self.loadError = ''; }).catch(function (e) { self.loadError = e.message; }); },
            loadRows() {
                var self = this, seq = ++this._seq; this.loading = true;
                this.api('GET', data.urls.list + '?' + this.qs({ page: this.page, per: this.per })).then(function (j) {
                    if (seq !== self._seq) { return; }
                    self.rows = j.rows; self.total = j.total; self.pages = j.pages; if (j.page !== self.page) { self.page = j.page; } self.loadError = '';
                }).catch(function (e) { if (seq === self._seq) { self.loadError = e.message; } }).finally(function () { if (seq === self._seq) { self.loading = false; } });
            },
            loadOpps() {
                var self = this, seq = ++this._oseq;
                var p = { sort: this.oppSort, page: this.oppPage, per: this.oppPer, q: this.oppQ, priority: this.oppPriority, type: this.oppTab === 'all' ? '' : this.oppTab };
                Object.keys(p).forEach(function (k) { if (p[k] === '') { delete p[k]; } });
                this.api('GET', data.urls.opportunities + '?' + new URLSearchParams(p).toString()).then(function (j) {
                    if (seq !== self._oseq) { return; }
                    self.oppRows = j.rows; self.oppFound = j.total; self.oppGain = j.gain; self.oppPages = j.pages; self.oppCounts = j.counts; self.oppTotal = Object.keys(j.counts).reduce(function (t, k) { return t + j.counts[k]; }, 0);
                    if (j.page !== self.oppPage) { self.oppPage = j.page; }
                }).catch(function (e) { if (seq === self._oseq) { self.loadError = e.message; } });
            },
            exportUrl(suffix) { return data.urls.export + (suffix || '') + '?' + this.qs(); },

            // --- Formatting ---
            nf(n) { return n === null || n === undefined ? '—' : Math.round(n).toLocaleString('en-US'); },
            pct(x) { return (x * 100).toFixed(1) + '%'; },
            pos(x) { return x === null || x === undefined ? '—' : x.toFixed(1); },
            fmtDate(s) { return new Date(s + 'T00:00:00Z').toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' }); },
            label(t) { return typeLabels[t]; },
            intentLabel(k) { return k.intent ? data.intents[k.intent] : @js(__('Not clear')); },
            tone(k) { return k.intent ? intentTone[k.intent] : 'neutral'; },

            // --- Per-keyword derived values (table figures are the last 28 days) ---
            get rangeFrom() { return addDays(data.meta.latest_date, -(this.range - 1)); },
            c(k) { return k.position === null ? null : k.clicks; },
            im(k) { return k.position === null ? null : k.impressions; },
            ctr(k) { return k.position === null || !k.impressions ? null : k.clicks / k.impressions; },
            dPos(k) { return k.position === null || k.prev_position === null ? 0 : Math.round((k.prev_position - k.position) * 10) / 10; },
            trend(k) { var d = this.dPos(k); return d >= 0.5 ? 'improving' : (d <= -0.5 ? 'declining' : 'stable'); },
            spark(k) {
                var pts = k.spark || []; if (pts.length < 2) { return ''; }
                var lo = Math.min.apply(null, pts), hi = Math.max.apply(null, pts), span = (hi - lo) || 1;
                return pts.map(function (v, i) { return (i / (pts.length - 1) * 80).toFixed(1) + ',' + (2 + (v - lo) / span * 20).toFixed(1); }).join(' ');
            },
            topOpp(k) { return k && k.top ? k.top : null; },
            get tags() { return this.tagList; },
            get selected() { return this.selectedId !== null && this.sel && this.sel.id === this.selectedId ? this.sel : null; },

            // --- Overview ---
            get kpis() {
                var k = this.ov.kpis;
                return [
                    { key: 'ranking', label: @js(__('Ranking keywords')), value: k.ranking, tone: 'info', hint: @js(__('With Google impressions')) },
                    { key: 'top3', label: @js(__('Top 3')), value: k.top3, tone: 'success', hint: @js(__('Position 1 to 3')) },
                    { key: 'top10', label: @js(__('Top 10')), value: k.top10, tone: 'success', hint: @js(__('First page')) },
                    { key: 'top20', label: @js(__('Top 20')), value: k.top20, tone: 'warning', hint: @js(__('First two pages')) },
                    { key: 'up', label: @js(__('Improving')), value: k.improving, tone: 'success', hint: @js(__('Better than previous 28 days')) },
                    { key: 'down', label: @js(__('Declining')), value: k.declining, tone: 'danger', hint: @js(__('Worse than previous 28 days')) },
                ];
            },
            get movers() { return this.ov.movers; },
            get topOpps() { return this.ov.top_opportunities; },
            get distChart() { return { type: 'bar', labels: ['1–3', '4–10', '11–20', '21+'], datasets: [{ label: @js(__('Keywords')), data: this.ov.dist, colour: 0 }], axes: { y: @js(__('Keywords')) } }; },
            get trendChart() {
                var t = this.ov.trend, self = this;
                return { labels: t.labels.map(function (d) { return self.fmtDate(d); }), datasets: [{ label: @js(__('Clicks')), data: t.clicks, axis: 'y', colour: 0 }, { label: @js(__('Average position')), data: t.position, axis: 'y1', colour: 1 }], axes: { y: @js(__('Clicks')), y1: @js(__('Average position (lower is better)')) } };
            },
            get detailChart() {
                var k = this.selected, self = this;
                if (!k || !k.series || !k.series.dates.length) { return { labels: [], datasets: [], axes: {} }; }
                var n = Math.min(this.range, k.series.dates.length);
                return { labels: k.series.dates.slice(-n).map(function (d) { return self.fmtDate(d); }), datasets: [{ label: @js(__('Clicks')), data: k.series.clicks.slice(-n), axis: 'y', colour: 0 }, { label: @js(__('Position')), data: k.series.positions.slice(-n), axis: 'y1', colour: 1 }], axes: { y: @js(__('Clicks')), y1: @js(__('Position (lower is better)')) } };
            },
            get hasHistory() { var k = this.selected; return !!(k && k.series && k.series.positions.some(function (p) { return p !== null; })); },

            // --- Keyword table ---
            get filtersActive() { return !!(this.q || this.fIntent || this.fTracked || this.fBucket || this.fTrend || this.fTag); },
            clearFilters() { this.q = this.fIntent = this.fTracked = this.fBucket = this.fTrend = this.fTag = ''; this.per = 10; this.page = 1; },
            exportFile(kind) { window.location.href = this.exportUrl(kind === 'pdf' ? '/pdf' : ''); },
            sortBy(k) { if (this.sort === k) { this.dir = this.dir === 'asc' ? 'desc' : 'asc'; } else { this.sort = k; this.dir = (k === 'query' || k === 'position' || k === 'intent') ? 'asc' : 'desc'; } this.page = 1; },
            aria(k) { return this.sort === k ? (this.dir === 'asc' ? 'ascending' : 'descending') : 'none'; },
            arrow(k) { return this.sort === k ? (this.dir === 'asc' ? ' ▲' : ' ▼') : ''; },

            // --- Opportunities ---
            oppCount(t) { return t === 'all' ? this.oppTotal : (this.oppCounts[t] || 0); },
            open(id) {
                var self = this; this.selectedId = id; this.tagDraft = ''; this.relatedProvider = { items: [], error: '', loaded: false };
                if (this.sel && this.sel.id !== id) { this.sel = null; }
                this.api('GET', data.urls.keyword.replace('__ID__', id)).then(function (j) { if (self.selectedId === id) { self.setSel(j); self.loadProviderRelated(id); } }).catch(function (e) { self.say(e.message); self.selectedId = null; });
            },
            setSel(j) { j.top = (j.opportunities || [])[0] || null; this.sel = j; },
            loadProviderRelated(id) {
                var self = this; if (!this.hasProvider) { return; }
                this.api('GET', data.urls.keyword.replace('__ID__', id) + '/related').then(function (j) { if (self.selectedId === id) { self.relatedProvider = { items: j.items, error: j.error || '', loaded: true }; } }).catch(function () {});
            },

            // --- Editing (saved on the server) ---
            patch(k, body, ok) {
                var self = this; if (!this.canManage || this.busy) { return; } this.busy = true;
                this.api('PATCH', data.urls.keyword.replace('__ID__', k.id), body).then(function (j) { self.setSel(j); self.loadRows(); self.loadOverview(); self.loadOpps(); self.refreshTags(); if (ok) { self.say(ok); } })
                    .catch(function (e) { self.say(e.message); }).finally(function () { self.busy = false; });
            },
            refreshTags() { var s = {}; this.rows.forEach(function (r) { r.tags.forEach(function (t) { s[t] = 1; }); }); if (this.sel) { this.sel.tags.forEach(function (t) { s[t] = 1; }); } var self = this; this.tagList.forEach(function (t) { s[t] = 1; }); this.tagList = Object.keys(s).sort(); },
            toggleTracked(k) { this.patch(k, { tracked: !k.tracked }, !k.tracked ? @js(__('Keyword is now tracked.')) : @js(__('Tracking stopped.'))); },
            setIntent(k, v) { this.patch(k, { intent: v }, @js(__('Intent saved.'))); },
            resetIntent(k) { this.patch(k, { intent: '' }, @js(__('Intent is suggested automatically again.'))); },
            addTag(k) { var t = this.tagDraft.trim().toLowerCase().slice(0, 30); this.tagDraft = ''; if (t && k.tags.indexOf(t) === -1 && k.tags.length < 10) { this.patch(k, { tags: k.tags.concat([t]) }); } },
            removeTag(k, t) { this.patch(k, { tags: k.tags.filter(function (x) { return x !== t; }) }); },
            removeKeyword(k) {
                var self = this; if (!this.canManage || !window.confirm(@js(__('Delete this keyword and its ranking history? This cannot be undone.')))) { return; }
                this.api('DELETE', data.urls.keyword.replace('__ID__', k.id)).then(function () { self.selectedId = null; self.sel = null; self.kwTotal = Math.max(0, self.kwTotal - 1); self.reloadAll(); self.say(@js(__('Keyword deleted.'))); }).catch(function (e) { self.say(e.message); });
            },
            openAdd() { this.form = { query: '', url: '', tags: '', tracked: true }; this.formErrors = {}; this.addOpen = true; },
            submitAdd() {
                var self = this, f = this.form, e = {};
                if (!f.query.trim()) { e.query = @js(__('Enter a keyword.')); }
                this.formErrors = e; if (Object.keys(e).length || this.busy) { return; } this.busy = true;
                var tags = f.tags.split(',').map(function (t) { return t.trim().toLowerCase(); }).filter(Boolean).slice(0, 10);
                this.api('POST', data.urls.store, { keyword: f.query, url: f.url.trim() || null, tags: tags, tracked: f.tracked }).then(function () {
                    self.addOpen = false; self.kwTotal++; self.tab = 'keywords'; self.clearFilters(); self.reloadAll(); self.refreshTags(); self.say(@js(__('Keyword added.')));
                }).catch(function (err) {
                    var er = err.errors || {}; self.formErrors = { query: (er.keyword || [])[0] || (er.tags || [])[0] || '', url: (er.url || [])[0] || '' };
                    if (!self.formErrors.query && !self.formErrors.url) { self.formErrors.query = err.message; }
                }).finally(function () { self.busy = false; });
            },
            readFile(ev) {
                var file = ev.target.files[0];
                this.importError = ''; this.importPreview = null; this.importFile = null; this.importName = '';
                if (!file) { return; }
                if (!/\.(csv|txt)$/i.test(file.name)) { this.importError = @js(__('Choose a .csv or .txt file.')); return; }
                if (file.size > MAX_BYTES) { this.importError = @js(__('The file is larger than 1 MB.')); return; }
                this.importFile = file; this.importName = file.name; this.importText = ''; this.parseImport();
            },
            importBody(confirm) { var f = new FormData(); if (this.importFile) { f.append('file', this.importFile); } else { f.append('text', this.importText); } if (confirm) { f.append('confirm', '1'); } return f; },
            parseImport() {
                var self = this; this.importError = ''; this.importPreview = null;
                if (!this.importFile && !this.importText.trim()) { return; }
                this.api('POST', data.urls.import, this.importBody(false), true).then(function (j) { self.importPreview = j; }).catch(function (e) { self.importError = ((e.errors || {}).file || [])[0] || ((e.errors || {}).text || [])[0] || e.message; });
            },
            confirmImport() {
                var self = this; if (!this.importPreview || this.busy) { return; } this.busy = true;
                this.api('POST', data.urls.import, this.importBody(true), true).then(function (j) {
                    self.importOpen = false; self.importText = ''; self.importFile = null; self.importPreview = null; self.importName = ''; self.tab = 'keywords'; self.clearFilters();
                    self.kwTotal += j.created; self.reloadAll(); self.refreshTags(); self.say(j.created + ' ' + @js(__('keywords imported')) + (j.merged ? ', ' + j.merged + ' ' + @js(__('existing keywords updated')) : '') + '.');
                }).catch(function (e) { self.importError = e.message; }).finally(function () { self.busy = false; });
            },
            recalc() {
                var self = this; if (this.busy) { return; } this.busy = true;
                this.api('POST', data.urls.refresh).then(function () { self.say(@js(__('Recalculation started. Reload the lists in a moment.'))); }).catch(function (e) { self.say(e.message); }).finally(function () { self.busy = false; });
            },
            connectProvider() {
                var self = this; this.providerError = ''; if (!this.providerForm.key.trim() || this.busy) { this.providerError = this.providerError || @js(__('Enter the API key.')); return; } this.busy = true;
                this.api('POST', data.urls.provider, { provider: this.providerForm.provider, api_key: this.providerForm.key }).then(function (j) {
                    self.provider = j.page; self.providerOpen = false; self.providerForm.key = ''; self.say(@js(__('Provider connected. Volume and difficulty are being loaded.'))); self.loadRows();
                }).catch(function (e) { self.providerError = ((e.errors || {}).api_key || [])[0] || e.message; }).finally(function () { self.busy = false; });
            },
            disconnectProvider() {
                var self = this; if (!window.confirm(@js(__('Disconnect the provider? The volume and difficulty figures are removed.')))) { return; }
                this.api('DELETE', data.urls.provider).then(function (j) { self.provider = j.page; self.say(@js(__('Provider disconnected.'))); self.loadRows(); if (self.selectedId) { self.open(self.selectedId); } }).catch(function (e) { self.say(e.message); });
            },
            refreshProvider() {
                var self = this; this.api('POST', data.urls.provider_refresh).then(function () { self.say(@js(__('Refresh started. Reload the table in a moment.'))); }).catch(function (e) { self.say(e.message); });
            },
            closeAll() { this.selectedId = null; this.addOpen = false; this.importOpen = false; this.unwired = null; this.providerOpen = false; },
        };
    };
</script>
