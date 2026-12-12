{{-- Alpine logic of the Keywords pages (Module 6, static frontend). Classic inline script on purpose: it must exist before Alpine starts.
     Everything runs on the sample data in `$kw`; changes (add, import, tags, intent, tracking) live in the browser only and vanish on reload. --}}
<script>
    window.googleChartsReady = new Promise(function (resolve) { window.__resolveGoogleCharts = resolve; });

    window.keywordsModule = function (data) {
        var sum = function (rows, k) { return rows.reduce(function (t, r) { return t + (r[k] || 0); }, 0); };
        var norm = function (s) { return String(s).trim().replace(/\s+/g, ' ').toLowerCase(); };
        var addDays = function (s, n) { var d = new Date(s + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
        var MAX_QUERY = 255, MAX_ROWS = 1000, MAX_BYTES = 1024 * 1024;
        var typeLabels = { quick_win: @js(__('Quick wins')), low_ctr: @js(__('Low CTR')), declining: @js(__('Declining')), rising: @js(__('Rising')), cannibalization: @js(__('Cannibalization')) };
        var typeTone = { quick_win: 'success', low_ctr: 'warning', declining: 'danger', rising: 'info', cannibalization: 'neutral' };
        var intentTone = { informational: 'info', commercial: 'warning', transactional: 'success', navigational: 'neutral' };

        return {
            data: data, typeLabels: typeLabels, typeTone: typeTone, intentTone: intentTone,
            // --- Preview-only switches (sample data): they imitate what the backend would report. ---
            demo: { state: 'data', role: 'owner', provider: false },
            tab: 'overview',
            // --- Working copy: edits stay in the browser ---
            items: JSON.parse(JSON.stringify(data.keywords)), nextId: 1000, toast: '',
            range: 28,
            // keyword table filters
            q: '', fIntent: '', fTracked: '', fBucket: '', fTrend: '', fTag: '', sort: 'clicks', dir: 'desc', page: 1, per: 10,
            // opportunities
            oppTab: 'all', oppQ: '', oppPriority: '', oppSort: 'score', oppOpen: null, oppPage: 1, oppPer: 8,
            // dialogs
            selectedId: null, addOpen: false, importOpen: false, unwired: null, tagDraft: '',
            form: { query: '', url: '', tags: '', tracked: true }, formErrors: {},
            importText: '', importError: '', importPreview: null, importName: '',

            // --- Permissions (cosmetic here: the backend policies will enforce them; viewers and editors are read-only, spec M6.8) ---
            get canManage() { return this.demo.role === 'owner' || this.demo.role === 'manager'; },
            get hasProvider() { return this.demo.provider; },
            get all() { return this.demo.state === 'data' ? this.items : this.items.filter(function (k) { return k.added; }); },
            get hasData() { return this.demo.state === 'data'; },
            notWired(action, detail) { this.unwired = { action: action, detail: detail || '' }; },
            say(msg) { var self = this; this.toast = msg; clearTimeout(this._t); this._t = setTimeout(function () { self.toast = ''; }, 4000); },

            // --- Formatting ---
            nf(n) { return n === null || n === undefined ? '—' : Math.round(n).toLocaleString('en-US'); },
            pct(x) { return (x * 100).toFixed(1) + '%'; },
            pos(x) { return x === null || x === undefined ? '—' : x.toFixed(1); },
            fmtDate(s) { return new Date(s + 'T00:00:00Z').toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' }); },
            label(t) { return typeLabels[t]; },

            // --- Per-keyword derived values (table figures are 28-day values, scaled to the chosen range) ---
            get rangeFrom() { return addDays(data.meta.latest_date, -(this.range - 1)); },
            get scale() { return this.range / 28; },
            c(k) { return k.position === null ? null : Math.round(k.clicks * this.scale); },
            im(k) { return k.position === null ? null : Math.round(k.impressions * this.scale); },
            ctr(k) { return k.position === null || !k.impressions ? null : k.clicks / k.impressions; },
            dPos(k) { return k.position === null || k.prev_position === null ? 0 : Math.round((k.prev_position - k.position) * 10) / 10; },
            trend(k) { var d = this.dPos(k); return d >= 0.5 ? 'improving' : (d <= -0.5 ? 'declining' : 'stable'); },
            bucket(k) { var p = k.position; return p === null ? 'none' : p <= 3 ? 'top3' : p <= 10 ? 'top10' : p <= 20 ? 'top20' : 'beyond'; },
            spark(k) {
                if (k.position === null) { return ''; }
                var pts = k.positions.slice(-Math.min(this.range, 30)), lo = Math.min.apply(null, pts), hi = Math.max.apply(null, pts), span = (hi - lo) || 1;
                return pts.map(function (v, i) { return (i / (pts.length - 1) * 80).toFixed(1) + ',' + (2 + (v - lo) / span * 20).toFixed(1); }).join(' ');
            },
            topOpp(k) { var m = null; this.opps.forEach(function (o) { if (o.keyword_id === k.id && (!m || o.score > m.score)) { m = o; } }); return m; },
            get tags() { var t = {}; this.all.forEach(function (k) { k.tags.forEach(function (x) { t[x] = 1; }); }); return Object.keys(t).sort(); },
            get selected() { var id = this.selectedId; return id === null ? null : (this.items.filter(function (k) { return k.id === id; })[0] || null); },

            // --- Overview ---
            get ranking() { return this.all.filter(function (k) { return k.position !== null; }); },
            get kpis() {
                var r = this.ranking, self = this, n = function (f) { return r.filter(f).length; };
                return [
                    { key: 'ranking', label: @js(__('Ranking keywords')), value: r.length, icon: 'search', tone: 'info', hint: @js(__('With Google impressions')) },
                    { key: 'top3', label: @js(__('Top 3')), value: n(function (k) { return k.position <= 3; }), icon: 'chart', tone: 'success', hint: @js(__('Position 1 to 3')) },
                    { key: 'top10', label: @js(__('Top 10')), value: n(function (k) { return k.position <= 10; }), icon: 'chart', tone: 'success', hint: @js(__('First page')) },
                    { key: 'top20', label: @js(__('Top 20')), value: n(function (k) { return k.position <= 20; }), icon: 'chart', tone: 'warning', hint: @js(__('First two pages')) },
                    { key: 'up', label: @js(__('Improving')), value: n(function (k) { return self.trend(k) === 'improving'; }), icon: 'arrow-right', tone: 'success', hint: @js(__('Better than previous 28 days')) },
                    { key: 'down', label: @js(__('Declining')), value: n(function (k) { return self.trend(k) === 'declining'; }), icon: 'exclamation', tone: 'danger', hint: @js(__('Worse than previous 28 days')) },
                ];
            },
            get movers() {
                var self = this, r = this.ranking.slice();
                var up = r.filter(function (k) { return self.dPos(k) > 0; }).sort(function (a, b) { return self.dPos(b) - self.dPos(a); }).slice(0, 5);
                var down = r.filter(function (k) { return self.dPos(k) < 0; }).sort(function (a, b) { return self.dPos(a) - self.dPos(b); }).slice(0, 5);
                return { up: up, down: down };
            },
            get distChart() {
                var r = this.ranking, n = function (a, b) { return r.filter(function (k) { return k.position > a && k.position <= b; }).length; };
                return { type: 'bar', labels: ['1–3', '4–10', '11–20', '21+'], datasets: [{ label: @js(__('Keywords')), data: [n(0, 3), n(3, 10), n(10, 20), n(20, 9999)], colour: 0 }], axes: { y: @js(__('Keywords')) } };
            },
            get trendChart() {
                var r = this.ranking, len = Math.min(this.range, data.meta.days), self = this, latest = data.meta.latest_date;
                var labels = [], clicks = [], posn = [];
                for (var i = len; i >= 1; i--) {
                    var idx = data.meta.days - i;
                    labels.push(self.fmtDate(addDays(latest, -(i - 1))));
                    clicks.push(r.reduce(function (t, k) { return t + (k.clicks_daily[idx] || 0); }, 0));
                    posn.push(r.length ? Math.round(r.reduce(function (t, k) { return t + k.positions[idx]; }, 0) / r.length * 10) / 10 : 0);
                }
                return { labels: labels, datasets: [{ label: @js(__('Clicks')), data: clicks, axis: 'y', colour: 0 }, { label: @js(__('Average position')), data: posn, axis: 'y1', colour: 1 }], axes: { y: @js(__('Clicks')), y1: @js(__('Average position (lower is better)')) } };
            },
            get detailChart() {
                var k = this.selected, len = Math.min(this.range, data.meta.days), self = this;
                if (!k || k.position === null) { return { labels: [], datasets: [], axes: {} }; }
                var labels = [];
                for (var i = len; i >= 1; i--) { labels.push(self.fmtDate(addDays(data.meta.latest_date, -(i - 1)))); }
                return { labels: labels, datasets: [{ label: @js(__('Clicks')), data: k.clicks_daily.slice(-len), axis: 'y', colour: 0 }, { label: @js(__('Position')), data: k.positions.slice(-len), axis: 'y1', colour: 1 }], axes: { y: @js(__('Clicks')), y1: @js(__('Position (lower is better)')) } };
            },

            // --- Keyword table ---
            get rows() {
                var self = this, q = norm(this.q);
                var rows = this.all.filter(function (k) {
                    if (q && norm(k.query).indexOf(q) === -1 && norm(k.url).indexOf(q) === -1) { return false; }
                    if (self.fIntent && k.intent !== self.fIntent) { return false; }
                    if (self.fTracked && (self.fTracked === 'tracked') !== k.tracked) { return false; }
                    if (self.fBucket && self.bucket(k) !== self.fBucket) { return false; }
                    if (self.fTrend && (k.position === null || self.trend(k) !== self.fTrend)) { return false; }
                    if (self.fTag && k.tags.indexOf(self.fTag) === -1) { return false; }
                    return true;
                });
                var val = function (k) {
                    switch (self.sort) {
                        case 'query': return k.query.toLowerCase();
                        case 'intent': return k.intent;
                        case 'volume': return k.volume;
                        case 'difficulty': return k.difficulty;
                        case 'position': return k.position === null ? 9999 : k.position;
                        case 'impressions': return k.position === null ? -1 : k.impressions;
                        case 'ctr': return self.ctr(k) === null ? -1 : self.ctr(k);
                        case 'score': return self.topOpp(k) ? self.topOpp(k).score : -1;
                        case 'trend': return self.dPos(k);
                        default: return k.position === null ? -1 : k.clicks;
                    }
                }, m = this.dir === 'asc' ? 1 : -1;
                rows.sort(function (a, b) { var x = val(a), y = val(b); return (x > y ? 1 : x < y ? -1 : 0) * m; });
                return rows;
            },
            get pageCount() { return Math.max(1, Math.ceil(this.rows.length / this.per)); },
            get pageRows() { var p = Math.min(this.page, this.pageCount); return this.rows.slice((p - 1) * this.per, p * this.per); },
            get filtersActive() { return !!(this.q || this.fIntent || this.fTracked || this.fBucket || this.fTrend || this.fTag); },
            clearFilters() { this.q = this.fIntent = this.fTracked = this.fBucket = this.fTrend = this.fTag = ''; this.page = 1; },
            sortBy(k) { if (this.sort === k) { this.dir = this.dir === 'asc' ? 'desc' : 'asc'; } else { this.sort = k; this.dir = (k === 'query' || k === 'position' || k === 'intent') ? 'asc' : 'desc'; } this.page = 1; },
            aria(k) { return this.sort === k ? (this.dir === 'asc' ? 'ascending' : 'descending') : 'none'; },
            arrow(k) { return this.sort === k ? (this.dir === 'asc' ? ' ▲' : ' ▼') : ''; },

            // --- Opportunities ---
            get opps() {
                if (!this.hasData) { return []; }
                var ids = {}; this.all.forEach(function (k) { ids[k.id] = k; });
                return data.opportunities.filter(function (o) { return ids[o.keyword_id] && ids[o.keyword_id].tracked !== undefined; });
            },
            oppCount(t) { return t === 'all' ? this.opps.length : this.opps.filter(function (o) { return o.type === t; }).length; },
            get oppRows() {
                var t = this.oppTab, q = norm(this.oppQ), pr = this.oppPriority, key = this.oppSort;
                return this.opps.filter(function (o) { return (t === 'all' || o.type === t) && (!pr || o.priority === pr) && (!q || norm(o.query).indexOf(q) !== -1 || norm(o.url).indexOf(q) !== -1); })
                    .sort(function (a, b) { return b[key] - a[key]; });
            },
            get oppPages() { return Math.max(1, Math.ceil(this.oppRows.length / this.oppPer)); },
            get oppPageRows() { var p = Math.min(this.oppPage, this.oppPages); return this.oppRows.slice((p - 1) * this.oppPer, p * this.oppPer); },
            get oppGain() { return sum(this.oppRows, 'gain'); },
            keywordOf(id) { return this.items.filter(function (k) { return k.id === id; })[0]; },
            open(id) { this.selectedId = id; this.tagDraft = ''; },

            // --- Editing (browser only) ---
            toggleTracked(k) { if (!this.canManage) { return; } k.tracked = !k.tracked; this.say(k.tracked ? @js(__('Now tracked (browser only).')) : @js(__('Tracking stopped (browser only).'))); },
            setIntent(k, v) { if (!this.canManage) { return; } k.intent = v; k.intent_manual = true; this.say(@js(__('Intent changed in this browser only.'))); },
            addTag(k) { var t = this.tagDraft.trim().toLowerCase().slice(0, 30); this.tagDraft = ''; if (t && k.tags.indexOf(t) === -1 && k.tags.length < 10) { k.tags.push(t); } },
            removeTag(k, t) { k.tags = k.tags.filter(function (x) { return x !== t; }); },
            exists(query) { var n = norm(query); return this.items.some(function (k) { return norm(k.query) === n; }); },
            blank(query, url, tags, tracked, source) {
                return { id: this.nextId++, query: query.trim().replace(/\s+/g, ' '), intent: 'informational', intent_manual: false, volume: null, difficulty: null, position: null, prev_position: null,
                    clicks: 0, impressions: 0, prev_clicks: 0, prev_impressions: 0, url: url || '', urls: [], tracked: tracked, tags: tags, source: source, positions: [], clicks_daily: [], related: [], added: true };
            },
            openAdd() { this.form = { query: '', url: '', tags: '', tracked: true }; this.formErrors = {}; this.addOpen = true; },
            submitAdd() {
                var e = {}, f = this.form, query = f.query.trim().replace(/\s+/g, ' ');
                if (!query) { e.query = @js(__('Enter a keyword.')); }
                else if (query.length > MAX_QUERY) { e.query = @js(__('A keyword can have at most 255 characters.')); }
                else if (this.exists(query)) { e.query = @js(__('This keyword already exists for the project.')); }
                if (f.url && !/^https?:\/\/[^\s]+\.[^\s]+$/i.test(f.url.trim())) { e.url = @js(__('Enter a full address starting with http:// or https://.')); }
                this.formErrors = e;
                if (Object.keys(e).length) { return; }
                var tags = f.tags.split(',').map(function (t) { return t.trim().toLowerCase(); }).filter(Boolean).slice(0, 10);
                this.items.unshift(this.blank(query, f.url.trim(), tags, f.tracked, 'manual'));
                this.addOpen = false; this.tab = 'keywords'; this.clearFilters();
                this.say(@js(__('Keyword added in this browser only. Nothing was saved.')));
            },
            readFile(ev) {
                var file = ev.target.files[0], self = this;
                this.importError = ''; this.importPreview = null;
                if (!file) { return; }
                if (!/\.(csv|txt)$/i.test(file.name)) { this.importError = @js(__('Choose a .csv or .txt file.')); return; }
                if (file.size > MAX_BYTES) { this.importError = @js(__('The file is larger than 1 MB.')); return; }
                this.importName = file.name;
                var r = new FileReader();
                r.onload = function () { self.importText = String(r.result); self.parseImport(); };
                r.readAsText(file);
            },
            parseImport() {
                this.importError = ''; this.importPreview = null;
                var lines = this.importText.split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean);
                if (/^keyword\b/i.test(lines[0] || '')) { lines.shift(); }
                if (!lines.length) { this.importError = @js(__('Add at least one keyword (one per line: keyword, optional URL, optional tags).')); return; }
                if (lines.length > MAX_ROWS) { this.importError = @js(__('At most 1,000 rows can be imported at once.')); return; }
                var seen = {}, rows = [], dup = 0, bad = 0, self = this;
                lines.forEach(function (line) {
                    var p = line.split(',').map(function (x) { return x.trim().replace(/^"|"$/g, ''); }), q = p[0] || '', n = norm(q);
                    if (!q || q.length > MAX_QUERY || (p[1] && !/^https?:\/\//i.test(p[1]))) { bad++; return; }
                    if (seen[n] || self.exists(q)) { dup++; return; }
                    seen[n] = 1; rows.push({ query: q, url: p[1] || '', tags: (p[2] || '').split(';').map(function (t) { return t.trim().toLowerCase(); }).filter(Boolean) });
                });
                this.importPreview = { rows: rows, dup: dup, bad: bad, total: lines.length };
            },
            confirmImport() {
                var self = this;
                if (!this.importPreview || !this.importPreview.rows.length) { return; }
                this.importPreview.rows.slice().reverse().forEach(function (r) { self.items.unshift(self.blank(r.query, r.url, r.tags, true, 'import')); });
                var n = this.importPreview.rows.length;
                this.importOpen = false; this.importText = ''; this.importPreview = null; this.importName = ''; this.tab = 'keywords'; this.clearFilters();
                this.say(n + ' ' + @js(__('keywords imported in this browser only. Nothing was saved.')));
            },
            closeAll() { this.selectedId = null; this.addOpen = false; this.importOpen = false; this.unwired = null; },
        };
    };
</script>
