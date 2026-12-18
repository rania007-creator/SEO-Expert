{{-- Alpine logic of the SEO Dashboard (Module 12, static frontend). Classic inline script on purpose: it must exist before Alpine starts.
     Everything is computed in the browser from the sample series in `$sd`. Nothing is read from the server or the database and nothing is saved. --}}
<script>
    window.googleChartsReady = window.googleChartsReady || new Promise(function (resolve) { window.__resolveGoogleCharts = resolve; });

    window.seoDashboard = function (data) {
        var sum = function (rows, k) { return rows.reduce(function (t, r) { return t + r[k]; }, 0); };
        var avg = function (rows, k) { return rows.length ? sum(rows, k) / rows.length : 0; };
        var pct = function (a, b) { return b ? (a - b) / b * 100 : 0; };
        var fmtDate = function (s) { return new Date(s + 'T00:00:00').toLocaleDateString('en', { month: 'short', day: 'numeric' }); };
        var metricMeta = {
            clicks: { label: @js(__('Clicks')), better: 1 }, impressions: { label: @js(__('Impressions')), better: 1 },
            ctr: { label: @js(__('Click-through rate (%)')), better: 1 }, position: { label: @js(__('Average position')), better: -1 },
        };

        return {
            data: data,
            // --- Preview-only switches (sample data): they imitate what the backend would report. ---
            demo: { state: 'data', role: 'owner' },
            range: 28, compare: true, metric: 'clicks', asTable: false, toast: '', unwired: null, _t: null, refreshing: false,

            say(msg) { var self = this; this.toast = msg; clearTimeout(this._t); this._t = setTimeout(function () { self.toast = ''; }, 4500); },
            notWired(action, detail) { this.unwired = { action: action, detail: detail || '' }; },
            num(n) { return Math.round(n).toLocaleString('en'); },
            fmtDate: fmtDate,
            when(s) { return new Date(s).toLocaleString('en', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }); },
            setState(s) { this.demo.state = s; },
            refresh() {
                var self = this; if (this.refreshing) { return; }
                this.refreshing = true;
                setTimeout(function () { self.refreshing = false; self.say(@js(__('Refreshed from the sample data. Nothing was recomputed: there is no backend yet.'))); }, 900);
            },

            // --- States ---
            get isData() { return this.demo.state === 'data'; },
            get isEmpty() { return this.demo.state === 'empty'; },
            get isLoading() { return this.demo.state === 'loading'; },
            get isError() { return this.demo.state === 'error'; },
            get canGenerate() { return this.demo.role === 'owner' || this.demo.role === 'manager'; },

            // --- Organic performance for the chosen range, and the same length just before it ---
            get cur() { return this.data.daily.slice(-this.range); },
            get prev() { return this.data.daily.slice(-2 * this.range, -this.range); },
            tot(rows) {
                var c = sum(rows, 'clicks'), i = sum(rows, 'impressions');
                return { clicks: c, impressions: i, ctr: i ? c / i * 100 : 0, position: avg(rows, 'position'), users: sum(rows, 'users'), sessions: sum(rows, 'sessions') };
            },
            get kpis() {
                var a = this.tot(this.cur), b = this.tot(this.prev), self = this;
                var mk = function (key, label, value, better, dec) {
                    var d = pct(a[key], b[key]); var good = better * d >= 0;
                    return { key: key, label: label, value: dec ? value.toFixed(dec) : self.num(value), delta: d, good: Math.abs(d) < 0.05 ? null : good, text: (d >= 0 ? '+' : '') + d.toFixed(1) + '%' };
                };
                return [mk('clicks', @js(__('Clicks')), a.clicks, 1), mk('impressions', @js(__('Impressions')), a.impressions, 1), mk('ctr', @js(__('Average CTR')), a.ctr, 1, 2),
                    mk('position', @js(__('Average position')), a.position, -1, 1), mk('users', @js(__('Organic users')), a.users, 1), mk('sessions', @js(__('Sessions')), a.sessions, 1)];
            },
            deltaTone(k) { return k.good === null ? 'text-muted' : k.good ? 'text-success' : 'text-danger'; },
            deltaArrow(k) { return k.delta > 0.05 ? '▲' : k.delta < -0.05 ? '▼' : '■'; },
            get metricLabel() { return metricMeta[this.metric].label; },
            get trendChart() {
                var m = this.metric, cur = this.cur, prev = this.prev, self = this;
                var ds = [{ label: metricMeta[m].label, data: cur.map(function (r) { return r[m]; }), colour: 0 }];
                if (this.compare && prev.length) { ds.push({ label: metricMeta[m].label + ' (' + @js(__('previous period')) + ')', data: prev.map(function (r) { return r[m]; }), compare: true }); }
                return { labels: cur.map(function (r) { return fmtDate(r.date); }), datasets: ds, axes: { y: metricMeta[m].label } };
            },
            get tableRows() { var self = this; return this.cur.slice().reverse().slice(0, 14); },
            get rangeText() { var c = this.cur; return fmtDate(c[0].date) + ' – ' + fmtDate(c[c.length - 1].date); },

            // --- Health ---
            get healthDelta() { return this.data.health.score - this.data.health.previous; },
            tone(score) { return score === null ? 'neutral' : score >= 80 ? 'success' : score >= 60 ? 'warning' : 'danger'; },
            get gaugeOffset() { var c = 2 * Math.PI * 52; return c * (1 - this.data.health.score / 100); },
            get gaugeLen() { return 2 * Math.PI * 52; },
            get healthChart() { var h = this.data.health.history; return { labels: h.map(function (p) { return p.label; }), datasets: [{ label: @js(__('Health score')), data: h.map(function (p) { return p.score; }), colour: 2 }], axes: { y: @js(__('Score')) } }; },

            // --- Issues, keywords, activity ---
            get issueTotal() { var i = this.data.issues; return i.critical + i.important + i.opportunity; },
            sevTone(s) { return s === 'critical' ? 'badge-danger' : s === 'important' ? 'badge-warning' : 'badge-info'; },
            sevLabel(s) { return { critical: @js(__('Critical')), important: @js(__('Important')), opportunity: @js(__('Opportunity')) }[s] || s; },
            get keywordChart() {
                var k = this.data.keywords;
                return { type: 'bar', labels: [@js(__('Top 3')), @js(__('4 – 10')), @js(__('11 – 20')), @js(__('21 and below'))],
                    datasets: [{ label: @js(__('Keywords')), data: [k.top3, k.top10 - k.top3, k.top20 - k.top10, k.ranking - k.top20], colour: 0 }], axes: { y: @js(__('Keywords')) } };
            },
            actIcon(t) { return { action: 'check-circle', crawl: 'search', alert: 'bell', report: 'document', sync: 'reset' }[t] || 'chart'; },
            actTone(t) { return { action: 'success', crawl: 'info', alert: 'warning', report: 'info', sync: 'neutral' }[t] || 'neutral'; },
        };
    };
</script>
