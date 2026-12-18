{{-- Alpine logic of the Competitors & Gaps pages (Module 7). Classic inline script on purpose: it must exist before Alpine starts.
     `data` is the `$cp` array from CompetitorsController. Filters, sorting and paging run in the browser on that data (the lists are capped on the server);
     every change (add, switch, remove, refresh, plan, dismiss) is saved through the JSON routes below, and the answer replaces the data. --}}
<script>
    window.googleChartsReady = new Promise(function (resolve) { window.__resolveGoogleCharts = resolve; });

    window.competitorsModule = function (data) {
        var clone = function (x) { return JSON.parse(JSON.stringify(x)); };
        var DOMAIN_RE = /^(?=.{4,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/;
        var intentTone = { informational: 'info', commercial: 'warning', transactional: 'success', navigational: 'neutral', local: 'info', unclear: 'neutral' };
        var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; };
        var URLS = { data: @js(route('competitors.data', $project)), store: @js(route('competitors.store', $project)), refresh: @js(route('competitors.refresh', $project)), root: @js(route('competitors.index', $project)), recommend: @js(route('recommendations.from-source', $project)), recommendations: @js(route('recommendations.index', $project)) };
        var actionTone = { create_new: 'badge-success', improve_existing: 'badge-warning', expand_subtopics: 'badge-info', refresh: 'badge-danger', supporting: 'badge-neutral' };
        var cmp = function (a, b) { return typeof a === 'string' ? a.localeCompare(b) : a - b; };

        return {
            data: data, intentTone: intentTone, actionTone: actionTone,
            tab: 'overview', toast: '', unwired: null, saving: false, _poll: null,
            // --- Working copy of the server data (replaced after every save) ---
            comps: clone(data.competitors), suggestions: clone(data.suggestions), kg: clone(data.keyword_gaps), cg: clone(data.content_gaps),
            // keyword gap and content gap filters (shared where it makes sense)
            q: '', cgq: '', cq: '', fIntent: '', fPrio: '', fComp: 0, fCluster: '', fStatus: 'active', fType: '', fAction: '',
            sorts: { k: { key: 'score', dir: 'desc' }, c: { key: 'score', dir: 'desc' } }, kPage: 1, cPage: 1, per: 10,
            // dialogs
            compId: null, gapId: null, removeId: null, addOpen: false, addDomain: '', addName: '', addError: '',

            // --- Formatting helpers ---
            nf(n) { return n === null || n === undefined ? '—' : new Intl.NumberFormat('en').format(n); },
            fmtDate(s) { return new Date(s + 'T00:00:00Z').toLocaleDateString('en', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' }); },
            prio(score) { return score >= 70 ? @js(__('High')) : score >= 45 ? @js(__('Medium')) : @js(__('Low')); },
            prioKey(score) { return score >= 70 ? 'high' : score >= 45 ? 'medium' : 'low'; },
            prioTone(score) { return score >= 70 ? 'badge-danger' : score >= 45 ? 'badge-warning' : 'badge-neutral'; },
            say(msg) { var self = this; this.toast = msg; clearTimeout(this._t); this._t = setTimeout(function () { self.toast = ''; }, 4000); },
            notWired(action, detail) { this.unwired = { action: action, detail: detail || '' }; },

            // --- Module 8: "Create recommendation" for a keyword gap or a content gap (the one recommendation pipeline; a second click finds the existing one) ---
            recDone: {}, recBusy: false,
            recOf(g, kind) { return g ? (this.recDone[kind + ':' + g.id] || null) : null; },
            createRec(g, kind) {
                var self = this; if (this.recBusy || !g) { return; }
                this.recBusy = true;
                this.send('POST', URLS.recommend, { kind: kind, id: g.id }).then(function (j) {
                    self.recDone[kind + ':' + g.id] = { state: j.state, url: URLS.recommendations };
                    self.say(j.message + (j.notice ? ' ' + j.notice : ''));
                }).catch(function (e) { self.say(e.message); }).then(function () { self.recBusy = false; });
            },
            closeAll() { this.compId = null; this.gapId = null; this.removeId = null; this.addOpen = false; this.unwired = null; this.menu.open = false; },

            // --- Row action menu (three dots). One menu for the whole page, positioned with fixed coordinates so table scroll areas never clip it. ---
            menu: { open: false, kind: '', id: null, x: 0, y: 0, up: false },
            openMenu(ev, kind, id) {
                var m = this.menu, same = m.open && m.kind === kind && m.id === id;
                if (same) { m.open = false; return; }
                var r = ev.currentTarget.getBoundingClientRect(), w = 224, h = 230;
                m.kind = kind; m.id = id; m.up = (window.innerHeight - r.bottom) < h && r.top > h;
                m.x = Math.max(8, Math.min(window.innerWidth - w - 8, r.right - w));
                m.y = m.up ? r.top - 6 : r.bottom + 6;
                m.open = true;
                var self = this; this.$nextTick(function () { var f = self.$refs.menuPanel && self.$refs.menuPanel.querySelector('button:not([disabled])'); if (f) { f.focus({ preventScroll: true }); } });
            },
            closeMenu() { this.menu.open = false; },
            get menuComp() { var id = this.menu.id; return this.menu.kind === 'comp' ? (this.comps.filter(function (c) { return c.id === id; })[0] || null) : null; },
            get menuGap() { var id = this.menu.id, k = this.menu.kind; return k === 'kg' ? (this.kg.filter(function (g) { return g.id === id; })[0] || null) : k === 'cg' ? (this.cg.filter(function (g) { return g.id === id; })[0] || null) : null; },
            // Runs a menu action after closing the menu.
            act(fn) { this.menu.open = false; fn.call(this); },

            // --- Filters: "active" means different from the defaults. Reset puts every filter back and refreshes the table. ---
            get kFiltersActive() { return !!(this.q.trim() || this.fIntent || this.fPrio || this.fComp || this.fCluster || this.fStatus !== 'active'); },
            get cFiltersActive() { return !!(this.cgq.trim() || this.fIntent || this.fPrio || this.fComp || this.fCluster || this.fType || this.fAction || this.fStatus !== 'active'); },
            get kFilterCount() { return [this.q.trim(), this.fIntent, this.fPrio, this.fComp, this.fCluster, this.fStatus !== 'active'].filter(Boolean).length; },
            get cFilterCount() { return [this.cgq.trim(), this.fIntent, this.fPrio, this.fComp, this.fCluster, this.fType, this.fAction, this.fStatus !== 'active'].filter(Boolean).length; },
            resetFilters() { this.clearFilters(); this.say(@js(__('Filters reset.'))); },

            // --- State from the server ---
            get canManage() { return !!this.data.meta.can_manage; },
            get hasProvider() { return !!this.data.meta.provider; },
            get busy() { return !!this.data.meta.busy; },
            get visComps() { return this.comps; },
            get activeComps() { return this.visComps.filter(function (c) { return c.status === 'active'; }); },
            get activeIds() { return this.activeComps.map(function (c) { return c.id; }); },
            get compRows() { var s = this.cq.trim().toLowerCase(); return this.visComps.filter(function (c) { return !s || (c.name + ' ' + c.domain).toLowerCase().indexOf(s) !== -1; }); },
            get selectedComp() { var id = this.compId; return id === null ? null : (this.comps.filter(function (c) { return c.id === id; })[0] || null); },
            get selectedGap() { var id = this.gapId; return id === null ? null : (this.cg.filter(function (g) { return g.id === id; })[0] || null); },
            compName(id) { var c = this.comps.filter(function (x) { return x.id === id; })[0]; return c ? c.name : '?'; },
            clusterName(key) { var c = this.data.clusters.filter(function (x) { return x.key === key; })[0]; return c ? c.name : key; },
            // Competitors of a keyword gap that are switched on; a gap with none left is hidden.
            hits(g) { var ids = this.activeIds; return g.competitors.filter(function (h) { return ids.indexOf(h.id) !== -1; }); },
            gapComps(g) { var ids = this.activeIds; return g.competitors.filter(function (id) { return ids.indexOf(id) !== -1; }); },
            gapCount(id) { return this.kg.filter(function (g) { return g.status !== 'dismissed' && g.competitors.some(function (h) { return h.id === id; }); }).length; },
            compGaps(id) { return this.kg.filter(function (g) { return g.status !== 'dismissed'; }).map(function (g) { var h = g.competitors.filter(function (x) { return x.id === id; })[0]; return h ? { id: g.id, keyword: g.keyword, pos: h.position } : null; }).filter(Boolean); },
            statusOk(g) { var s = this.fStatus; return s === 'all' || (s === 'active' ? g.status !== 'dismissed' : g.status === s); },
            openCount(list) { return list.filter(function (g) { return g.status === 'open'; }).length; },

            // --- Gaps of the competitors that are switched on (before the user's filters) ---
            get kgAll() { var self = this; return this.kg.filter(function (g) { return self.hits(g).length > 0; }); },
            get cgAll() { var self = this; return this.cg.filter(function (g) { return self.gapComps(g).length > 0; }); },
            get topKg() { return this.kgAll.filter(function (g) { return g.status === 'open'; }).slice().sort(function (a, b) { return b.score - a.score; }).slice(0, 5); },

            // --- Keyword gaps table ---
            kVal(g, key) {
                return { keyword: g.keyword, intent: g.intent, volume: g.volume, difficulty: g.difficulty, ours: g.our_position === null ? 999 : g.our_position, cov: this.hits(g).length, score: g.score }[key];
            },
            get kRows() {
                var self = this, s = this.q.trim().toLowerCase(), so = this.sorts.k;
                var rows = this.kgAll.filter(function (g) {
                    return self.statusOk(g) && (!s || g.keyword.toLowerCase().indexOf(s) !== -1) && (!self.fIntent || g.intent === self.fIntent) && (!self.fPrio || self.prioKey(g.score) === self.fPrio)
                        && (!self.fComp || self.hits(g).some(function (h) { return h.id === self.fComp; })) && (!self.fCluster || g.cluster === self.fCluster);
                });
                return rows.sort(function (a, b) { var r = cmp(self.kVal(a, so.key), self.kVal(b, so.key)); return so.dir === 'asc' ? r : -r; });
            },
            get kPages() { return Math.max(1, Math.ceil(this.kRows.length / this.per)); },
            get kPageRows() { var p = Math.min(this.kPage, this.kPages); return this.kRows.slice((p - 1) * this.per, p * this.per); },

            // --- Content gaps table ---
            cVal(g, key) {
                return { topic: g.topic, intent: g.intent, cov: this.gapComps(g).length, sim: g.similarity, type: g.content_type, action: g.action, score: g.score }[key];
            },
            get cRows() {
                var self = this, s = this.cgq.trim().toLowerCase(), so = this.sorts.c;
                var rows = this.cgAll.filter(function (g) {
                    return self.statusOk(g) && (!s || (g.topic + ' ' + g.title).toLowerCase().indexOf(s) !== -1) && (!self.fIntent || g.intent === self.fIntent) && (!self.fPrio || self.prioKey(g.score) === self.fPrio)
                        && (!self.fComp || self.gapComps(g).indexOf(self.fComp) !== -1) && (!self.fType || g.content_type === self.fType) && (!self.fAction || g.action === self.fAction) && (!self.fCluster || g.cluster === self.fCluster);
                });
                return rows.sort(function (a, b) { var r = cmp(self.cVal(a, so.key), self.cVal(b, so.key)); return so.dir === 'asc' ? r : -r; });
            },
            get cPages() { return Math.max(1, Math.ceil(this.cRows.length / this.per)); },
            get cPageRows() { var p = Math.min(this.cPage, this.cPages); return this.cRows.slice((p - 1) * this.per, p * this.per); },

            sortBy(t, key) { var s = this.sorts[t]; if (s.key === key) { s.dir = s.dir === 'asc' ? 'desc' : 'asc'; } else { s.key = key; s.dir = (key === 'keyword' || key === 'topic' || key === 'intent' || key === 'type' || key === 'action' || key === 'ours') ? 'asc' : 'desc'; } if (t === 'k') { this.kPage = 1; } else { this.cPage = 1; } },
            arrow(t, key) { var s = this.sorts[t]; return s.key === key ? (s.dir === 'asc' ? ' ▲' : ' ▼') : ''; },
            aria(t, key) { var s = this.sorts[t]; return s.key === key ? (s.dir === 'asc' ? 'ascending' : 'descending') : 'none'; },
            clearFilters() { this.q = ''; this.cgq = ''; this.fIntent = ''; this.fPrio = ''; this.fComp = 0; this.fCluster = ''; this.fStatus = 'active'; this.fType = ''; this.fAction = ''; this.kPage = 1; this.cPage = 1; },
            setStatus(g, status) {
                var self = this, kind = this.kg.indexOf(g) !== -1 ? 'keyword-gaps' : 'content-gaps', previous = g.status;
                g.status = status;
                this.send('PATCH', URLS.root + '/' + kind + '/' + g.id, { status: status }).then(function () {
                    self.say(status === 'planned' ? @js(__('Marked as planned.')) : status === 'dismissed' ? @js(__('Dismissed.')) : @js(__('Reopened.')));
                }).catch(function (e) { g.status = previous; self.say(e.message); });
            },
            openGap(id) { this.gapId = id; },

            // --- Overview ---
            get kpis() {
                var self = this, content = this.cgAll, kw = this.kgAll;
                var high = kw.filter(function (g) { return g.status === 'open' && g.score >= 70; }).length + content.filter(function (g) { return g.status === 'open' && g.score >= 70; }).length;
                return [
                    { key: 'comps', label: @js(__('Competitors tracked')), value: this.activeComps.length + ' / ' + this.data.meta.plan_limit, tone: 'info', hint: @js(__('Switched on, plan limit')) },
                    { key: 'kg', label: @js(__('Keyword gaps')), value: this.openCount(kw), tone: 'warning', hint: @js(__('Open, you do not rank')) },
                    { key: 'cg', label: @js(__('Content gaps')), value: this.openCount(content), tone: 'warning', hint: @js(__('Topics you do not cover')) },
                    { key: 'high', label: @js(__('High priority')), value: high, tone: 'danger', hint: @js(__('Open gaps scoring 70+')) },
                    { key: 'planned', label: @js(__('Planned')), value: kw.concat(content).filter(function (g) { return g.status === 'planned'; }).length, tone: 'success', hint: @js(__('Gaps you decided to act on')) },
                    { key: 'shared', label: @js(__('Shared keywords')), value: this.hasProvider ? this.nf(this.activeComps.reduce(function (t, c) { return t + (c.shared_keywords || 0); }, 0)) : '—', tone: 'info', hint: @js(__('Overlap with active competitors')) },
                ];
            },
            get actionBreakdown() {
                var self = this, open = this.cgAll.filter(function (g) { return g.status !== 'dismissed'; }), max = Math.max(1, open.length);
                return Object.keys(this.data.actions).map(function (k) { var n = open.filter(function (g) { return g.action === k; }).length; return { key: k, label: self.data.actions[k], count: n, pct: Math.round(n / max * 100) }; });
            },
            get compChart() {
                var rows = [{ n: this.data.project.domain, v: this.data.meta.our_ranking_keywords }].concat(this.activeComps.filter(function (c) { return c.keywords_found !== null; }).map(function (c) { return { n: c.name, v: c.keywords_found }; }));
                return { type: 'bar', labels: rows.map(function (r) { return r.n; }), datasets: [{ label: @js(__('Ranking keywords')), data: rows.map(function (r) { return r.v; }), colour: 0 }], axes: { y: @js(__('Keywords')) } };
            },
            get gapChart() {
                var self = this;
                return { type: 'bar', labels: this.activeComps.map(function (c) { return c.name; }), datasets: [{ label: @js(__('Keyword gaps')), data: this.activeComps.map(function (c) { return self.gapCount(c.id); }), colour: 1 }], axes: { y: @js(__('Gaps')) } };
            },

            // --- Topic clusters ---
            get clusterCards() {
                var self = this, content = this.cgAll.filter(function (g) { return g.status !== 'dismissed'; }), kw = this.kgAll.filter(function (g) { return g.status !== 'dismissed'; });
                return this.data.clusters.map(function (cl) {
                    var cg = content.filter(function (g) { return g.cluster === cl.key; }), kg = kw.filter(function (g) { return g.cluster === cl.key; }), all = cg.concat(kg);
                    return { key: cl.key, name: cl.name, pillar: cl.pillar, terms: cl.terms, content: cg.slice().sort(function (a, b) { return b.score - a.score; }), keywords: kg.length,
                        planned: all.filter(function (g) { return g.status === 'planned'; }).length, avg: all.length ? Math.round(all.reduce(function (t, g) { return t + g.score; }, 0) / all.length) : 0, total: all.length };
                }).filter(function (c) { return c.total > 0; }).sort(function (a, b) { return b.avg - a.avg; });
            },

            // --- Server calls ---
            send(method, url, body) {
                var opts = { method: method, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf(), 'Content-Type': 'application/json' } };
                if (body !== undefined) { opts.body = JSON.stringify(body); }
                return fetch(url, opts).then(function (r) {
                    return r.json().catch(function () { return {}; }).then(function (j) {
                        if (!r.ok) {
                            var first = j && j.errors ? Object.keys(j.errors).map(function (k) { return j.errors[k][0]; })[0] : null;
                            throw new Error(first || (j && j.message) || @js(__('Something went wrong. Nothing was changed.')));
                        }
                        return j;
                    });
                });
            },
            apply(p) { this.data = p; this.comps = clone(p.competitors); this.suggestions = clone(p.suggestions); this.kg = clone(p.keyword_gaps); this.cg = clone(p.content_gaps); this.startPolling(); },
            // While a refresh runs the page asks for fresh data every few seconds and stops by itself when nothing is running any more.
            startPolling() {
                var self = this;
                if (this._poll || !this.busy) { return; }
                this._poll = setInterval(function () {
                    if (document.hidden) { return; }
                    self.send('GET', URLS.data).then(function (p) {
                        var was = self.busy; self.data = p; self.comps = clone(p.competitors); self.suggestions = clone(p.suggestions); self.kg = clone(p.keyword_gaps); self.cg = clone(p.content_gaps);
                        if (!self.busy) { clearInterval(self._poll); self._poll = null; if (was) { self.say(@js(__('Competitor refresh finished.'))); } }
                    }).catch(function () { /* try again at the next tick */ });
                }, 6000);
            },
            // Runs one saving action: blocks double clicks and shows server errors in the toast.
            save(fn, done) {
                var self = this;
                if (this.saving) { return Promise.resolve(); }
                this.saving = true;
                return fn().then(function (p) { self.apply(p); if (done) { self.say(done); } }).catch(function (e) { self.say(e.message); }).then(function () { self.saving = false; });
            },
            exportCsv(kind) {
                var q = new URLSearchParams(), k = kind === 'keyword-gaps';
                var f = { q: k ? this.q.trim() : this.cgq.trim(), intent: this.fIntent, prio: this.fPrio, comp: this.fComp || '', cluster: this.fCluster, status: this.fStatus, type: k ? '' : this.fType, action: k ? '' : this.fAction };
                Object.keys(f).forEach(function (key) { if (f[key]) { q.set(key, f[key]); } });
                window.location.href = URLS.root + '/export/' + kind + '?' + q.toString();
            },

            // --- Competitor actions ---
            openComp(id) { this.compId = id; },
            toggleComp(c) {
                var on = c.status !== 'active', self = this;
                this.save(function () { return self.send('PATCH', URLS.root + '/' + c.id, { status: on ? 'active' : 'disabled' }); }, c.name + ': ' + (on ? @js(__('switched on')) : @js(__('switched off'))) + '.');
                this.kPage = 1; this.cPage = 1;
            },
            openAdd() { this.addDomain = ''; this.addName = ''; this.addError = ''; this.addOpen = true; },
            normalizeDomain(raw) { return String(raw).trim().toLowerCase().replace(/^[a-z]+:\/\//, '').replace(/^www\./, '').split(/[\/?#]/)[0].replace(/:\d+$/, '').replace(/\.$/, ''); },
            addComp() {
                var d = this.normalizeDomain(this.addDomain), self = this;
                if (!this.canManage) { this.addError = @js(__('Only owners and SEO managers can add competitors.')); return; }
                if (!d) { this.addError = @js(__('Enter the competitor website, for example competitor.com.')); return; }
                if (/^\d{1,3}(\.\d{1,3}){3}$/.test(d) || d === 'localhost' || /\.(local|internal|localhost)$/.test(d)) { this.addError = @js(__('Enter a public website domain, not an IP address or a local name.')); return; }
                if (!DOMAIN_RE.test(d)) { this.addError = @js(__('That is not a valid domain name.')); return; }
                if (d === this.normalizeDomain(this.data.project.domain)) { this.addError = @js(__('A competitor cannot be your own website.')); return; }
                if (this.comps.some(function (c) { return self.normalizeDomain(c.domain) === d; })) { this.addError = @js(__('This competitor is already in the list.')); return; }
                if (this.comps.length >= this.data.meta.plan_limit) { this.addError = @js(__('Your plan allows :n competitors. Remove one first.', ['n' => $cp['meta']['plan_limit']])); return; }
                if (this.saving) { return; }
                this.saving = true; this.addError = '';
                this.send('POST', URLS.store, { domain: this.addDomain.trim(), name: this.addName.trim() }).then(function (p) {
                    self.apply(p); self.addOpen = false; self.tab = 'competitors'; self.say(d + ' ' + @js(__('added. It is being read now.')));
                }).catch(function (e) { self.addError = e.message; }).then(function () { self.saving = false; });
            },
            removeComp() {
                var id = this.removeId, name = this.compName(id), self = this;
                this.removeId = null; if (this.compId === id) { this.compId = null; }
                this.save(function () { return self.send('DELETE', URLS.root + '/' + id); }, name + ' ' + @js(__('removed.')));
            },
            refreshAll() { var self = this; this.save(function () { return self.send('POST', URLS.refresh); }, @js(__('Refresh started. This page updates by itself.'))); },
            refreshOne(c) { var self = this; this.save(function () { return self.send('POST', URLS.root + '/' + c.id + '/refresh'); }, c.name + ': ' + @js(__('refresh started.'))); },
            acceptSuggestion(s) {
                var self = this;
                if (!this.canManage) { return; }
                this.save(function () { return self.send('POST', URLS.root + '/suggestions/' + s.id + '/accept'); }, s.name + ' ' + @js(__('added. It is being read now.')));
            },
            dismissSuggestion(s) { var self = this; if (!this.canManage) { return; } this.save(function () { return self.send('DELETE', URLS.root + '/suggestions/' + s.id); }, @js(__('Suggestion dismissed.'))); },
        };
    };
</script>
