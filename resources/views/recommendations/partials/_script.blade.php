{{-- Alpine logic of the AI Recommendations and Content Assistant pages (Module 8). Classic inline script on purpose: it must exist before Alpine starts.
     `data` is the server's page data (AiExplorer). Every change is saved on the server, which answers with the fresh page data; the browser then replaces its copy. --}}
<script>
    window.googleChartsReady = window.googleChartsReady || new Promise(function (resolve) { window.__resolveGoogleCharts = resolve; });

    window.aiModule = function (data, urls) {
        var cmp = function (a, b) { return typeof a === 'string' ? a.localeCompare(b) : a - b; };
        var rank = { high: 3, medium: 2, low: 1 };
        var blankForm = function () { return { mode: 'brief', topic: '', keyword: '', url: '', type: 'blog_post', tone: 'clear', length: 'medium' }; };
        var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; };

        return {
            data: data, urls: urls,
            tab: 'overview', toast: '', unwired: null, _t: null, _poll: null, pending: false,
            // --- Working copy of the server data ---
            recs: data.recommendations, links: data.links, intents: data.intents, used: data.meta.used, history: data.history,
            q: '', fCat: '', fPrio: '', fStatus: 'active', fSource: '', sort: { key: 'priority', dir: 'desc' }, rPage: 1, per: 10,
            recId: null, linkQ: '', linkStatus: 'active', intentFilter: 'all',
            // Content assistant
            form: blankForm(), formErrors: {}, itemErrors: {}, busy: false, result: null,
            // Advice editing (drawer): `adviceEdit` is null or { id, text, steps, error }
            adviceEdit: null,

            // --- Helpers ---
            nf(n) { return new Intl.NumberFormat('en').format(n); },
            fmtDate(s) { return new Date(s + 'T00:00:00Z').toLocaleDateString('en', { month: 'short', day: 'numeric', timeZone: 'UTC' }); },
            say(msg) { var self = this; this.toast = msg; clearTimeout(this._t); this._t = setTimeout(function () { self.toast = ''; }, 5000); },
            notWired(action, detail) { this.unwired = { action: action, detail: detail || '' }; },
            closeAll() { this.recId = null; this.unwired = null; this.menu.open = false; },
            prioTone(p) { return p === 'high' ? 'badge-danger' : p === 'medium' ? 'badge-warning' : 'badge-neutral'; },
            levelTone(l, good) { return (good ? l === 'high' : l === 'low') ? 'badge-success' : l === 'medium' ? 'badge-warning' : 'badge-neutral'; },
            statusTone(s) { return { new: 'badge-info', accepted: 'badge-warning', done: 'badge-success', dismissed: 'badge-neutral', suggested: 'badge-info', pending: 'badge-info', confirmed: 'badge-success', overridden: 'badge-warning' }[s] || 'badge-neutral'; },
            confTone(c) { return c >= 80 ? 'badge-success' : c >= 65 ? 'badge-warning' : 'badge-danger'; },
            label(map, key) { return (this.data[map] || {})[key] || key; },
            find(list, id) { return list.filter(function (x) { return x.id === id; })[0] || null; },

            // --- Server calls: JSON in, JSON out. A failure shows its message and changes nothing. ---
            call(method, url, body) {
                var opts = { method: method, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf(), 'Content-Type': 'application/json' } };
                if (body !== undefined) { opts.body = JSON.stringify(body); }
                var self = this;
                return fetch(url, opts).then(function (r) {
                    return r.json().catch(function () { return {}; }).then(function (j) {
                        if (r.ok) { return j; }
                        var msg = j.errors ? Object.values(j.errors)[0][0] : (j.message || @js(__('Something went wrong. Nothing was changed. Please try again.')));
                        if (r.status === 403) { msg = @js(__('You do not have permission to do this.')); }
                        if (r.status === 429) { msg = @js(__('Too many requests. Wait a minute and try again.')); }
                        var e = new Error(msg); e.status = r.status; e.body = j; throw e;
                    });
                });
            },
            apply(page) { this.data = page; this.recs = page.recommendations; this.links = page.links; this.intents = page.intents; this.used = page.meta.used; this.history = page.history; },
            send(method, url, body, ok) {
                var self = this; this.pending = true;
                return this.call(method, url, body).then(function (page) { self.apply(page); if (ok) { self.say(ok); } return page; })
                    .catch(function (e) { self.say(e.message); }).then(function (r) { self.pending = false; return r; });
            },

            // --- State and roles (from the server) ---
            get empty() { return this.recs.length === 0; },
            get aiOff() { return !this.data.meta.ai_enabled; },
            get running() { return !!this.data.meta.running; },
            get limitReached() { return this.data.meta.limit > 0 && this.used >= this.data.meta.limit; },
            get canManage() { return !!this.data.meta.can_manage; },
            get canEdit() { return !!this.data.meta.can_edit; },
            get canGenerate() { return this.canEdit; },
            get genBlockedReason() { return this.canEdit ? '' : @js(__('Viewers cannot generate content. Ask an owner, SEO manager or editor.')); },
            get remaining() { return Math.max(0, this.data.meta.limit - this.used); },
            get usedPct() { return this.data.meta.limit > 0 ? Math.min(100, Math.round(this.used / this.data.meta.limit * 100)) : 100; },

            // --- Row action menu (three dots): one menu for the page, fixed position so table scroll areas never clip it. ---
            menu: { open: false, kind: '', id: null, x: 0, y: 0, up: false },
            openMenu(ev, kind, id) {
                var m = this.menu;
                if (m.open && m.kind === kind && m.id === id) { m.open = false; return; }
                var r = ev.currentTarget.getBoundingClientRect(), w = 224, h = 230;
                m.kind = kind; m.id = id; m.up = (window.innerHeight - r.bottom) < h && r.top > h;
                m.x = Math.max(8, Math.min(window.innerWidth - w - 8, r.right - w));
                m.y = m.up ? r.top - 6 : r.bottom + 6; m.open = true;
                var self = this; this.$nextTick(function () { var f = self.$refs.menuPanel && self.$refs.menuPanel.querySelector('button:not([disabled])'); if (f) { f.focus({ preventScroll: true }); } });
            },
            closeMenu() { this.menu.open = false; },
            act(fn) { this.menu.open = false; fn.call(this); },
            get menuRec() { return this.menu.kind === 'rec' ? this.find(this.recs, this.menu.id) : null; },
            get menuLink() { return this.menu.kind === 'link' ? this.find(this.links, this.menu.id) : null; },
            get menuIntent() { return this.menu.kind === 'intent' ? this.find(this.intents, this.menu.id) : null; },

            // --- Recommendations ---
            get visRecs() { return this.recs; },
            get countNew() { return this.visRecs.filter(function (r) { return r.status === 'new'; }).length; },
            get filtersActive() { return !!(this.q.trim() || this.fCat || this.fPrio || this.fSource || this.fStatus !== 'active'); },
            get filterCount() { return [this.q.trim(), this.fCat, this.fPrio, this.fSource, this.fStatus !== 'active'].filter(Boolean).length; },
            resetFilters() { this.q = ''; this.fCat = ''; this.fPrio = ''; this.fSource = ''; this.fStatus = 'active'; this.rPage = 1; this.say(@js(__('Filters reset.'))); },
            statusOk(s) { var f = this.fStatus; return f === 'all' || (f === 'active' ? (s === 'new' || s === 'accepted') : s === f); },
            rVal(r, key) { return { title: r.title, priority: rank[r.priority], impact: rank[r.impact], effort: 4 - rank[r.effort], confidence: r.confidence, status: r.status }[key]; },
            get rRows() {
                var self = this, s = this.q.trim().toLowerCase(), so = this.sort;
                var rows = this.visRecs.filter(function (r) {
                    return self.statusOk(r.status) && (!s || (r.title + ' ' + r.url).toLowerCase().indexOf(s) !== -1) && (!self.fCat || r.category === self.fCat) && (!self.fPrio || r.priority === self.fPrio) && (!self.fSource || r.source === self.fSource);
                });
                return rows.sort(function (a, b) { var r = cmp(self.rVal(a, so.key), self.rVal(b, so.key)); return so.dir === 'asc' ? r : -r; });
            },
            get rPages() { return Math.max(1, Math.ceil(this.rRows.length / this.per)); },
            get rPageRows() { var p = Math.min(this.rPage, this.rPages); return this.rRows.slice((p - 1) * this.per, p * this.per); },
            sortBy(key) { var s = this.sort; if (s.key === key) { s.dir = s.dir === 'asc' ? 'desc' : 'asc'; } else { s.key = key; s.dir = key === 'title' ? 'asc' : 'desc'; } this.rPage = 1; },
            arrow(key) { return this.sort.key === key ? (this.sort.dir === 'asc' ? ' ▲' : ' ▼') : ''; },
            aria(key) { return this.sort.key === key ? (this.sort.dir === 'asc' ? 'ascending' : 'descending') : 'none'; },
            get selectedRec() { return this.recId === null ? null : this.find(this.recs, this.recId); },
            setRec(r, status) {
                var msg = status === 'accepted' ? @js(__('Accepted. Use “Send to Action Center” to start the approval.')) : status === 'done' ? @js(__('Marked as done.')) : status === 'dismissed' ? @js(__('Dismissed.')) : @js(__('Reopened.'));
                this.send('PATCH', this.urls.recs + '/' + r.id, { status: status }, msg);
            },
            // Module 9: turns the recommendation into an Action Center action (idempotent: sending it twice gives the same action).
            sendToActions(r) {
                var self = this; this.pending = true; this.menu.open = false;
                this.call('POST', this.urls.actions + '/from-recommendation/' + r.id).then(function (j) { self.say(j.message + ' ' + @js(__('Open the Action Center to review it.'))); return self.call('GET', self.urls.data).then(function (page) { self.apply(page); }); }, function (e) { self.say(e.message); }).then(function () { self.pending = false; });
            },
            startAdviceEdit(r) { this.adviceEdit = { id: r.id, text: r.advice || '', steps: (r.steps || []).join('\n'), error: '' }; },
            saveAdvice() {
                var self = this, a = this.adviceEdit; if (!a) { return; }
                var steps = a.steps.split('\n').map(function (s) { return s.trim(); }).filter(function (s) { return s; });
                if (a.text.trim().length < 10) { a.error = @js(__('Write at least 10 characters.')); return; }
                if (steps.length > 8) { a.error = @js(__('Use at most 8 steps.')); return; }
                this.pending = true;
                this.call('PATCH', this.urls.recs + '/' + a.id + '/advice', { recommendation: a.text.trim(), steps: steps }).then(function (page) { self.apply(page); self.adviceEdit = null; self.say(@js(__('Advice saved. The original text is kept.'))); }, function (e) { a.error = e.message; }).then(function () { self.pending = false; });
            },
            restoreAdvice(r) { var self = this; this.send('PATCH', this.urls.recs + '/' + r.id + '/advice', { restore: true }, @js(__('The original advice was restored.'))).then(function () { self.adviceEdit = null; }, function () {}); },
            regenerate(r) { this.menu.open = false; this.recId = null; this.startRun(this.urls.recs + '/' + r.id + '/regenerate'); },
            generateRecs() { this.startRun(this.urls.generate); },
            // Starts the background run, then polls the page data until the server reports that it finished.
            startRun(url) {
                var self = this;
                this.send('POST', url, {}, @js(__('Started. The advice appears here as soon as it is ready.'))).then(function (page) { if (!page) { return; } if (self.running) { self.poll(); } else { self.finished(); } });
            },
            poll() {
                var self = this; clearInterval(this._poll); var n = 0;
                if (!this.running) { return; }
                this._poll = setInterval(function () {
                    n++;
                    self.call('GET', self.urls.data).then(function (page) { self.apply(page); if (!self.running || n > 300) { clearInterval(self._poll); self.finished(); } }).catch(function () { if (n > 300) { clearInterval(self._poll); } });
                }, 3000);
            },
            finished() { var r = this.data.meta.run; if (r && r.message) { this.say(r.message); } },
            exportCsv() {
                var p = new URLSearchParams({ q: this.q.trim(), category: this.fCat, priority: this.fPrio, source: this.fSource, status: this.fStatus });
                Array.from(p.keys()).forEach(function (k) { if (!p.get(k)) { p.delete(k); } });
                window.location.href = this.urls.export + (p.toString() ? '?' + p.toString() : '');
            },
            copyRec(r) { this.copy('# ' + r.title + '\n\n' + r.problem + '\n\n' + @js(__('Why it matters')) + ': ' + r.why + '\n\n' + r.steps.map(function (s, i) { return (i + 1) + '. ' + s; }).join('\n'), @js(__('Recommendation copied.'))); },

            // --- Overview ---
            get openRecs() { return this.visRecs.filter(function (r) { return r.status === 'new' || r.status === 'accepted'; }); },
            get kpis() {
                var v = this.visRecs, open = this.openRecs;
                return [
                    { label: @js(__('Open advice')), value: open.length, tone: 'info', hint: @js(__('New and accepted')) },
                    { label: @js(__('High priority')), value: open.filter(function (r) { return r.priority === 'high'; }).length, tone: 'danger', hint: @js(__('Fix these first')) },
                    { label: @js(__('Quick wins')), value: open.filter(function (r) { return r.effort === 'low' && r.impact !== 'low'; }).length, tone: 'success', hint: @js(__('Low effort, real impact')) },
                    { label: @js(__('Done')), value: v.filter(function (r) { return r.status === 'done'; }).length, tone: 'success', hint: @js(__('Completed advice')) },
                    { label: @js(__('Link ideas')), value: this.linkCount, tone: 'warning', hint: @js(__('Waiting for a decision')) },
                    { label: @js(__('AI requests left')), value: this.remaining, tone: this.limitReached ? 'danger' : 'info', hint: @js(__('Today')) },
                ];
            },
            get quickWins() { return this.openRecs.filter(function (r) { return r.effort === 'low' && r.impact !== 'low'; }).sort(function (a, b) { return b.confidence - a.confidence; }).slice(0, 5); },
            get catChart() {
                var self = this, v = this.visRecs.filter(function (r) { return r.status !== 'dismissed'; }), keys = Object.keys(this.data.categories);
                return { type: 'bar', labels: keys.map(function (k) { return self.data.categories[k]; }), datasets: [{ label: @js(__('Recommendations')), data: keys.map(function (k) { return v.filter(function (r) { return r.category === k; }).length; }), colour: 0 }], axes: { y: @js(__('Recommendations')) } };
            },
            get prioChart() {
                var v = this.visRecs.filter(function (r) { return r.status !== 'dismissed'; }), keys = ['high', 'medium', 'low'];
                return { type: 'bar', labels: [@js(__('High')), @js(__('Medium')), @js(__('Low'))], datasets: [{ label: @js(__('Recommendations')), data: keys.map(function (k) { return v.filter(function (r) { return r.priority === k; }).length; }), colour: 1 }], axes: { y: @js(__('Recommendations')) } };
            },
            get usageChart() {
                var self = this;
                return { type: 'bar', labels: this.data.usage.weeks.map(function (w) { return self.fmtDate(w); }), datasets: [{ label: @js(__('AI requests')), data: this.data.usage.requests, colour: 0 }], axes: { y: @js(__('Requests per week')) } };
            },
            get featureRows() { var u = this.data.usage.by_feature, max = Math.max(1, Math.max.apply(null, Object.values(u))); return Object.keys(u).map(function (k) { return { label: k, count: u[k], pct: Math.round(u[k] / max * 100) }; }); },
            get sourceRows() {
                var self = this, v = this.visRecs, max = Math.max(1, v.length);
                return Object.keys(this.data.sources).map(function (k) { var n = v.filter(function (r) { return r.source === k; }).length; return { key: k, label: self.data.sources[k], count: n, pct: Math.round(n / max * 100) }; });
            },
            get aiShare() { var v = this.visRecs; return v.length ? Math.round(v.filter(function (r) { return r.ai; }).length / v.length * 100) : 0; },

            // --- Content assistant (the server writes the brief: AI when available, otherwise a rule-based template built from your own data) ---
            useExample(k) { this.form.keyword = k; this.formErrors = {}; },
            get isBrief() { return this.form.mode === 'brief'; },
            setMode(m) { this.form.mode = m; this.formErrors = {}; this.result = null; },
            validateForm() {
                var e = {}, k = this.form.keyword.trim(), u = this.form.url.trim(), m = this.form.mode;
                if (m !== 'brief') {
                    if (m === 'article_ideas' && this.form.topic.trim().length > 80) { e.topic = @js(__('Use at most 80 characters.')); }
                    if (m !== 'article_ideas' && !u) { e.url = @js(__('Enter the address of the page (for example /guides/trail-shoes).')); }
                    else if (u && !/^(\/[^\s]*|https?:\/\/[^\s]+)$/i.test(u)) { e.url = @js(__('Enter a path such as /guides/trail-shoes or a full web address.')); }
                    this.formErrors = e; return Object.keys(e).length === 0;
                }
                if (!k) { e.keyword = @js(__('Enter the keyword or topic the content is about.')); }
                else if (k.length < 3) { e.keyword = @js(__('Use at least 3 characters.')); }
                else if (k.length > 80) { e.keyword = @js(__('Use at most 80 characters.')); }
                if (u && !/^(\/[^\s]*|https?:\/\/[^\s]+)$/i.test(u)) { e.url = @js(__('Enter a path such as /guides/trail-shoes or a full web address.')); }
                this.formErrors = e; return Object.keys(e).length === 0;
            },
            generate() {
                if (!this.canGenerate) { this.say(this.genBlockedReason); return; }
                if (!this.validateForm() || this.busy) { return; }
                var self = this; this.busy = true; this.result = null;
                var body = this.isBrief ? Object.assign({}, this.form) : { mode: this.form.mode, topic: this.form.topic.trim(), url: this.form.url.trim() };
                this.call('POST', this.urls.content, body).then(function (res) {
                    self.result = res.brief; self.used = res.used; self.history = res.history; self.busy = false;
                    self.say(res.brief.insufficient ? res.brief.message : res.brief.notice ? res.brief.notice : (res.brief.source === 'ai' ? @js(__('Brief written by the AI. Review it before you use it.')) : @js(__('Built from your own data (template, no AI).'))));
                }).catch(function (e) {
                    self.busy = false;
                    if (e.status === 422 && e.body && e.body.errors) { var f = {}; Object.keys(e.body.errors).forEach(function (k) { f[k] = e.body.errors[k][0]; }); self.formErrors = f; } else { self.say(e.message); }
                });
            },
            saveBrief() {
                var self = this, r = this.result; if (!r || !r.id) { return; }
                var body = { status: 'accepted' };
                if (r.items) { body.items = r.items.map(function (i) { return { title: i.title, text: i.text || '' }; }); }
                this.call('PATCH', this.urls.content + '/' + r.id, body).then(function (res) { r.status = 'accepted'; self.history = res.history; self.itemErrors = {}; self.say(@js(__('Saved to this project.'))); }).catch(function (e) {
                    if (e.status === 422 && e.body && e.body.errors) { var f = {}; Object.keys(e.body.errors).forEach(function (k) { f[k] = e.body.errors[k][0]; }); self.itemErrors = f; }
                    self.say(e.message);
                });
            },
            resultText(r) { if (r.items) { return r.mode_label + (r.keyword ? ': ' + r.keyword : '') + '\n\n' + r.items.map(function (i, n) { return (n + 1) + '. ' + i.title + (i.text ? '\n   ' + i.text : ''); }).join('\n'); } return @js(__('Title')) + ': ' + r.title + '\n' + @js(__('Meta description')) + ': ' + r.meta + '\nH1: ' + r.h1 + '\n\n' + r.outline.map(function (o) { return '## ' + o.h2 + '\n' + o.points.map(function (p) { return '- ' + p; }).join('\n'); }).join('\n\n') + '\n\n' + @js(__('FAQ')) + '\n' + r.faqs.map(function (q) { return '- ' + q; }).join('\n'); },
            copyResult() { this.copy(this.resultText(this.result), @js(__('Brief copied.'))); },
            clearResult() { var m = this.form.mode; this.result = null; this.form = blankForm(); this.form.mode = m; this.itemErrors = {}; this.formErrors = {}; },
            copy(text, msg) {
                var self = this, done = function () { self.say(msg); }, fail = function () { self.say(@js(__('Copy is not available in this browser. Select the text and copy it by hand.'))); };
                if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(text).then(done, fail); } else { fail(); }
            },

            // --- Internal linking ---
            get linkCount() { return this.links.filter(function (l) { return l.status === 'suggested'; }).length; },
            get lRows() {
                var s = this.linkQ.trim().toLowerCase(), f = this.linkStatus;
                return this.links.filter(function (l) { return (f === 'all' || (f === 'active' ? l.status !== 'dismissed' : l.status === f)) && (!s || (l.source_url + l.target_url + l.anchor + l.source_title + l.target_title).toLowerCase().indexOf(s) !== -1); }).sort(function (a, b) { return b.relevance - a.relevance; });
            },
            setLink(l, status) { this.send('PATCH', this.urls.links + '/' + l.id, { status: status }, status === 'accepted' ? @js(__('Accepted. Adding the link to the page comes with the execution module.')) : status === 'dismissed' ? @js(__('Dismissed.')) : @js(__('Reopened.'))); },
            linkSnippet(l) { return '<a href="' + l.target_url + '">' + l.anchor + '</a>'; },

            // --- Search intent ---
            get iRows() { var f = this.intentFilter; return this.intents.filter(function (i) { return f === 'all' || (f === 'differs' ? (i.ai && i.rule !== i.ai) : i.status === f); }); },
            get differCount() { return this.intents.filter(function (i) { return i.ai && i.rule !== i.ai; }).length; },
            chooseIntent(i, value) {
                var self = this;
                this.send('PATCH', this.urls.intents + '/' + i.id, { intent: value || null }, value ? @js(__('Intent saved.')) : @js(__('Decision cleared.')));
            },
        };
    };
</script>
