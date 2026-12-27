{{-- Alpine logic of the SEO Dashboard (Module 12). Classic inline script on purpose: it must exist before Alpine starts.
     `$sd` is the stored summary from DashboardService (dashboard_summaries) plus urls and can_manage. The preset ranges use the totals the server
     computed (performance['7'|'28'|'90']); a custom range asks the trend endpoint, which aggregates on the server and caches per project. --}}
<script>
    window.googleChartsReady = window.googleChartsReady || new Promise(function (resolve) { window.__resolveGoogleCharts = resolve; });

    window.seoDashboard = function (data) {
        var fmtDate = function (s) { return s ? new Date(s + 'T00:00:00').toLocaleDateString('en', { month: 'short', day: 'numeric' }) : '—'; };
        var metricMeta = {
            clicks: { label: @js(__('Clicks')), better: 1 }, impressions: { label: @js(__('Impressions')), better: 1 },
            ctr: { label: @js(__('Click-through rate (%)')), better: 1 }, position: { label: @js(__('Average position')), better: -1 },
        };
        var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; };

        return {
            data: data, status: data.state === 'empty' ? 'empty' : 'data', errorText: '',
            range: '28', custom: { from: '', to: '' }, customResult: null, compare: true, metric: 'clicks', asTable: false, toast: '', _t: null, refreshing: false,

            say(msg) { var self = this; this.toast = msg; clearTimeout(this._t); this._t = setTimeout(function () { self.toast = ''; }, 4500); },
            num(n) { return n === null || n === undefined ? '—' : Math.round(n).toLocaleString('en'); },
            fmtDate: fmtDate,
            when(s) { return s ? new Date(s).toLocaleString('en', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—'; },
            async call(url, opts) {
                var r = await fetch(url, Object.assign({ headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }, opts || {}));
                var body = await r.json().catch(function () { return {}; });
                if (!r.ok) { var e = new Error(body.message || (r.status === 429 ? @js(__('Too many requests. Wait a minute and try again.')) : @js(__('The request failed.')))); e.body = body; throw e; }
                return body;
            },
            async refresh() {
                if (this.refreshing) { return; }
                this.refreshing = true;
                try { var d = await this.call(this.data.urls.refresh, { method: 'POST' }); this.data = d; this.status = d.state === 'empty' ? 'empty' : 'data'; this.customResult = null; if (this.range === 'custom') { await this.loadCustom(); } this.say(@js(__('The dashboard was recalculated from your latest data.'))); }
                catch (e) { this.say(e.message); }
                finally { this.refreshing = false; }
            },
            async reload() {
                this.status = 'loading';
                try { var d = await this.call(this.data.urls.data); this.data = d; this.status = d.state === 'empty' ? 'empty' : 'data'; }
                catch (e) { this.errorText = e.message; this.status = 'error'; }
            },
            async loadCustom() {
                if (!this.custom.from || !this.custom.to) { return; }
                var q = new URLSearchParams({ from: this.custom.from, to: this.custom.to });
                try { this.customResult = await this.call(this.data.urls.trend + '?' + q.toString()); }
                catch (e) { this.customResult = null; var errs = e.body && e.body.errors ? Object.values(e.body.errors)[0] : null; this.say(errs ? errs[0] : e.message); }
            },
            get exportUrl() {
                var q = this.range === 'custom' ? new URLSearchParams({ from: this.custom.from, to: this.custom.to }) : new URLSearchParams({ range: this.range });
                return this.data.urls.export + '?' + q.toString();
            },

            // --- States ---
            get isData() { return this.status === 'data'; },
            get isEmpty() { return this.status === 'empty'; },
            get isLoading() { return this.status === 'loading'; },
            get isError() { return this.status === 'error'; },
            get canGenerate() { return !!this.data.can_manage; },
            get hasSearch() { return !!(this.data.meta.sources.search_console || this.data.meta.sources.analytics) && !!this.data.meta.data_through; },

            // --- Organic performance: the server's totals for a preset, or the trend endpoint's answer for a custom range ---
            get perf() {
                if (this.range === 'custom') { return this.customResult && this.customResult.current ? this.customResult : null; }
                return this.data.performance[this.range] || null;
            },
            get cur() {
                if (this.range === 'custom') { return this.customResult ? (this.customResult.daily || []) : []; }
                var n = parseInt(this.range, 10); return this.data.daily.slice(-n);
            },
            get prev() {
                if (this.range === 'custom') { return []; }
                var n = parseInt(this.range, 10); var d = this.data.daily; return d.length >= 2 * n ? d.slice(-2 * n, -n) : [];
            },
            get kpis() {
                var p = this.perf, self = this; if (!p) { return []; }
                var mk = function (key, label, better, dec) {
                    var v = p.current[key], d = p.deltas[key];
                    var good = d === null ? null : (Math.abs(d) < 0.05 ? null : better * d > 0);
                    return { key: key, label: label, value: dec ? Number(v).toFixed(dec) : self.num(v), delta: d, good: good, text: d === null ? @js(__('no earlier data')) : (d >= 0 ? '+' : '') + Number(d).toFixed(1) + '%' };
                };
                return [mk('clicks', @js(__('Clicks')), 1), mk('impressions', @js(__('Impressions')), 1), mk('ctr', @js(__('Average CTR (%)')), 1, 2),
                    mk('position', @js(__('Average position')), -1, 1), mk('users', @js(__('Organic users')), 1), mk('sessions', @js(__('Sessions')), 1)];
            },
            deltaTone(k) { return k.good === null ? 'text-muted' : k.good ? 'text-success' : 'text-danger'; },
            deltaArrow(k) { return k.delta === null ? '' : k.delta > 0.05 ? '▲' : k.delta < -0.05 ? '▼' : '■'; },
            get metricLabel() { return metricMeta[this.metric].label; },
            get trendChart() {
                var m = this.metric, cur = this.cur, prev = this.prev;
                var ds = [{ label: metricMeta[m].label, data: cur.map(function (r) { return r[m]; }), colour: 0 }];
                if (this.compare && prev.length) { ds.push({ label: metricMeta[m].label + ' (' + @js(__('previous period')) + ')', data: prev.map(function (r) { return r[m]; }), compare: true }); }
                return { labels: cur.map(function (r) { return fmtDate(r.date); }), datasets: ds, axes: { y: metricMeta[m].label } };
            },
            get tableRows() { return this.cur.slice().reverse().slice(0, 14); },
            get rangeText() { var p = this.perf; return p ? fmtDate(p.from) + ' – ' + fmtDate(p.to) : ''; },
            cell(v, dec) { return v === null || v === undefined ? '—' : (dec ? Number(v).toFixed(dec) : this.num(v)); },

            // --- Health ---
            get healthDelta() { var h = this.data.health; return h.score === null || h.previous === null ? null : h.score - h.previous; },
            tone(score) { return score === null ? 'neutral' : score >= 80 ? 'success' : score >= 60 ? 'warning' : 'danger'; },
            get gaugeOffset() { var c = 2 * Math.PI * 52; return c * (1 - (this.data.health.score || 0) / 100); },
            get gaugeLen() { return 2 * Math.PI * 52; },
            groupDelta(g) { return g.score === null || g.previous === null ? null : g.score - g.previous; },

            // --- Issues, keywords, activity ---
            get issueTotal() { var i = this.data.issues; return i.critical + i.important + i.opportunity; },
            sevTone(s) { return s === 'critical' ? 'badge-danger' : s === 'important' ? 'badge-warning' : 'badge-info'; },
            sevLabel(s) { return { critical: @js(__('Critical')), important: @js(__('Important')), opportunity: @js(__('Opportunity')) }[s] || s; },
            get keywordChart() {
                var k = this.data.keywords;
                return { type: 'bar', labels: [@js(__('Top 3')), @js(__('4 – 10')), @js(__('11 – 20')), @js(__('21 and below'))],
                    datasets: [{ label: @js(__('Keywords')), data: [k.top3, k.top10 - k.top3, k.top20 - k.top10, Math.max(0, k.ranking - k.top20)], colour: 0 }], axes: { y: @js(__('Keywords')) } };
            },
            actTone(t) { return { action: 'success', crawl: 'info', alert: 'warning', report: 'info', sync: 'neutral' }[t] || 'neutral'; },
            actLabel(t) { return { action: @js(__('Change')), crawl: @js(__('Crawl')), alert: @js(__('Alert')), report: @js(__('Report')), sync: @js(__('Google sync')) }[t] || t; },
        };
    };
</script>
