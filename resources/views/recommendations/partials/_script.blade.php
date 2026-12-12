{{-- Alpine logic of the AI Recommendations and Content Assistant pages (Module 8, static frontend). Classic inline script on purpose: it must exist before Alpine starts.
     Everything runs on the sample data in `$ai`; the "generated" brief is built from a fixed template in the browser (no AI call). Changes live in the browser only and vanish on reload. --}}
<script>
    window.googleChartsReady = window.googleChartsReady || new Promise(function (resolve) { window.__resolveGoogleCharts = resolve; });

    window.aiModule = function (data) {
        var clone = function (x) { return JSON.parse(JSON.stringify(x)); };
        var cmp = function (a, b) { return typeof a === 'string' ? a.localeCompare(b) : a - b; };
        var rank = { high: 3, medium: 2, low: 1 };
        var cap = function (s) { return s.replace(/\b[a-z]/g, function (m) { return m.toUpperCase(); }); };
        var hash = function (s) { var h = 0; for (var i = 0; i < s.length; i++) { h = (h * 31 + s.charCodeAt(i)) % 100003; } return h; };
        var blankForm = function () { return { keyword: '', url: '', type: 'blog_post', tone: 'clear', length: 'medium' }; };

        return {
            data: data,
            // --- Preview-only switches (sample data): they imitate what the backend would report. ---
            demo: { state: 'data', role: 'owner', limit: false },
            tab: 'overview', toast: '', unwired: null, _t: null,
            // --- Working copy: edits stay in the browser ---
            recs: clone(data.recommendations), links: clone(data.links), intents: clone(data.intents), used: data.meta.used,
            q: '', fCat: '', fPrio: '', fStatus: 'active', fSource: '', sort: { key: 'priority', dir: 'desc' }, rPage: 1, per: 10,
            recId: null, linkQ: '', linkStatus: 'active', intentFilter: 'all',
            // Content assistant
            form: blankForm(), formErrors: {}, busy: false, result: null, history: [],

            // --- Helpers ---
            nf(n) { return new Intl.NumberFormat('en').format(n); },
            fmtDate(s) { return new Date(s + 'T00:00:00Z').toLocaleDateString('en', { month: 'short', day: 'numeric', timeZone: 'UTC' }); },
            say(msg) { var self = this; this.toast = msg; clearTimeout(this._t); this._t = setTimeout(function () { self.toast = ''; }, 4000); },
            notWired(action, detail) { this.unwired = { action: action, detail: detail || '' }; },
            closeAll() { this.recId = null; this.unwired = null; this.menu.open = false; },
            prioTone(p) { return p === 'high' ? 'badge-danger' : p === 'medium' ? 'badge-warning' : 'badge-neutral'; },
            levelTone(l, good) { return (good ? l === 'high' : l === 'low') ? 'badge-success' : l === 'medium' ? 'badge-warning' : 'badge-neutral'; },
            statusTone(s) { return { new: 'badge-info', accepted: 'badge-warning', done: 'badge-success', dismissed: 'badge-neutral', suggested: 'badge-info', pending: 'badge-info', confirmed: 'badge-success', overridden: 'badge-warning' }[s] || 'badge-neutral'; },
            confTone(c) { return c >= 80 ? 'badge-success' : c >= 65 ? 'badge-warning' : 'badge-danger'; },
            label(map, key) { return (this.data[map] || {})[key] || key; },
            find(list, id) { return list.filter(function (x) { return x.id === id; })[0] || null; },

            // --- Preview state and roles ---
            get empty() { return this.demo.state === 'empty'; },
            get aiOff() { return this.demo.state === 'disabled'; },
            get limitReached() { return this.demo.limit || this.used >= this.data.meta.monthly_limit; },
            get canManage() { return this.demo.role === 'owner' || this.demo.role === 'manager'; },
            get canGenerate() { return this.demo.role !== 'viewer' && !this.aiOff && !this.limitReached; },
            get genBlockedReason() {
                if (this.demo.role === 'viewer') { return @js(__('Viewers cannot generate content. Ask an owner, SEO manager or editor.')); }
                if (this.aiOff) { return @js(__('AI is switched off for this project.')); }
                if (this.limitReached) { return @js(__('The monthly AI limit has been reached.')); }
                return '';
            },
            get remaining() { return this.limitReached ? 0 : Math.max(0, this.data.meta.monthly_limit - this.used); },
            get usedPct() { return this.limitReached ? 100 : Math.min(100, Math.round(this.used / this.data.meta.monthly_limit * 100)); },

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
            get visRecs() { return this.empty ? [] : this.recs; },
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
                r.status = status;
                this.say(status === 'accepted' ? @js(__('Accepted (this browser only). Sending it to the Action Center needs Module 9.')) : status === 'done' ? @js(__('Marked as done (this browser only).')) : status === 'dismissed' ? @js(__('Dismissed (this browser only).')) : @js(__('Reopened (this browser only).')));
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
                    { label: @js(__('Link ideas')), value: this.empty ? 0 : this.linkCount, tone: 'warning', hint: @js(__('Waiting for a decision')) },
                    { label: @js(__('AI requests left')), value: this.remaining, tone: this.limitReached ? 'danger' : 'info', hint: @js(__('This month')) },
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
            get featureRows() { var u = this.data.usage.by_feature, max = Math.max.apply(null, Object.values(u)); return Object.keys(u).map(function (k) { return { label: k, count: u[k], pct: Math.round(u[k] / max * 100) }; }); },
            get sourceRows() {
                var self = this, v = this.visRecs, max = Math.max(1, v.length);
                return Object.keys(this.data.sources).map(function (k) { var n = v.filter(function (r) { return r.source === k; }).length; return { key: k, label: self.data.sources[k], count: n, pct: Math.round(n / max * 100) }; });
            },
            get aiShare() { var v = this.visRecs; return v.length ? Math.round(v.filter(function (r) { return r.ai; }).length / v.length * 100) : 0; },

            // --- Content assistant (sample output built from a template in the browser) ---
            useExample(k) { this.form.keyword = k; this.formErrors = {}; },
            validateForm() {
                var e = {}, k = this.form.keyword.trim(), u = this.form.url.trim();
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
                setTimeout(function () {
                    var r = self.buildBrief(self.form);
                    self.result = r; self.busy = false; self.used++;
                    self.history.unshift({ keyword: r.keyword, type: r.type_label, at: new Date().toLocaleTimeString('en', { hour: '2-digit', minute: '2-digit' }), snapshot: r });
                    self.history = self.history.slice(0, 5);
                    self.say(@js(__('Sample brief built in your browser. No AI was called.')));
                }, 900);
            },
            buildBrief(f) {
                var kw = f.keyword.trim().toLowerCase().replace(/\s+/g, ' '), K = cap(kw), a = this.data.assistant, h = hash(kw);
                var suffix = { blog_post: 'What You Need to Know', guide: 'The Complete Guide', landing_page: 'Shop and Compare', comparison: 'Compared and Ranked', faq: 'Your Questions Answered' }[f.type];
                var title = K + ': ' + suffix;
                if (title.length > 60) { title = K + ': ' + { blog_post: 'Explained', guide: 'Guide', landing_page: 'Shop', comparison: 'Compared', faq: 'FAQ' }[f.type]; }
                if (title.length > 60) { title = K.slice(0, 59).trim() + '…'; }
                var meta = 'A ' + { clear: 'clear, practical', friendly: 'friendly', expert: 'expert', concise: 'short and direct' }[f.tone] + ' look at ' + kw + ': what matters, common mistakes and what to do next.';
                if (meta.length < 120) { meta += ' Updated for this year.'; }
                if (meta.length > 155) { meta = meta.slice(0, 152).trim() + '…'; }
                var words = { short: 800, medium: 1500, long: 2500 }[f.length];
                var outline = [
                    { h2: @js(__('What :k means and who it is for', ['k' => '%%KW%%'])).replace('%%KW%%', kw), points: [@js(__('Define the topic in two sentences')), @js(__('Say who benefits and who does not'))] },
                    { h2: @js(__('How to choose: the criteria that matter')), points: [@js(__('List 4–6 criteria in plain language')), @js(__('Add a short table comparing options')), @js(__('Point to the matching category page'))] },
                    { h2: @js(__('Step-by-step: how to do it well')), points: [@js(__('Numbered steps with one tip each')), @js(__('A common mistake for each step'))] },
                    { h2: @js(__('Mistakes to avoid')), points: [@js(__('Three mistakes seen most often')), @js(__('How to fix each one'))] },
                    { h2: @js(__('Frequently asked questions')), points: [@js(__('Four questions with short answers; mark up with FAQ schema'))] },
                ];
                if (f.type === 'comparison') { outline.splice(2, 0, { h2: @js(__('Side-by-side comparison')), points: [@js(__('One row per option, same columns')), @js(__('A clear winner for each use case'))] }); }
                var faqs = [@js(__('What is :k?', ['k' => '%%KW%%'])), @js(__('How much does it cost to get started with :k?', ['k' => '%%KW%%'])), @js(__('How long does :k take to show results?', ['k' => '%%KW%%'])), @js(__('What is the biggest mistake with :k?', ['k' => '%%KW%%']))].map(function (q) { return q.replace('%%KW%%', kw); });
                var pool = a.link_pool.slice(), picks = [];
                for (var i = 0; i < 3 && pool.length; i++) { picks.push(pool.splice((h + i) % pool.length, 1)[0]); }
                var checks = [
                    { ok: title.length <= 60, text: @js(__('Title is 60 characters or fewer')) + ' (' + title.length + ')' },
                    { ok: meta.length >= 70 && meta.length <= 155, text: @js(__('Meta description is 70–155 characters')) + ' (' + meta.length + ')' },
                    { ok: title.toLowerCase().indexOf(kw.slice(0, 20)) !== -1, text: @js(__('Keyword appears in the title')) },
                    { ok: picks.length >= 2, text: @js(__('At least two internal links suggested')) },
                ];
                return { keyword: kw, type_label: a.content_types[f.type], tone_label: a.tones[f.tone], url: f.url.trim(), title: title, meta: meta, h1: K, words: words, outline: outline, faqs: faqs, links: picks, checks: checks };
            },
            resultText(r) { return @js(__('Title')) + ': ' + r.title + '\n' + @js(__('Meta description')) + ': ' + r.meta + '\nH1: ' + r.h1 + '\n\n' + r.outline.map(function (o) { return '## ' + o.h2 + '\n' + o.points.map(function (p) { return '- ' + p; }).join('\n'); }).join('\n\n') + '\n\n' + @js(__('FAQ')) + '\n' + r.faqs.map(function (q) { return '- ' + q; }).join('\n'); },
            copyResult() { this.copy(this.resultText(this.result), @js(__('Brief copied.'))); },
            clearResult() { this.result = null; this.form = blankForm(); this.formErrors = {}; },
            copy(text, msg) {
                var self = this, done = function () { self.say(msg); }, fail = function () { self.say(@js(__('Copy is not available in this browser. Select the text and copy it by hand.'))); };
                if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(text).then(done, fail); } else { fail(); }
            },

            // --- Internal linking ---
            get linkCount() { return this.links.filter(function (l) { return l.status === 'suggested'; }).length; },
            get lRows() {
                if (this.empty) { return []; }
                var s = this.linkQ.trim().toLowerCase(), f = this.linkStatus;
                return this.links.filter(function (l) { return (f === 'all' || (f === 'active' ? l.status !== 'dismissed' : l.status === f)) && (!s || (l.source_url + l.target_url + l.anchor + l.source_title + l.target_title).toLowerCase().indexOf(s) !== -1); }).sort(function (a, b) { return b.relevance - a.relevance; });
            },
            setLink(l, status) { l.status = status; this.say(status === 'accepted' ? @js(__('Accepted (this browser only). Adding the link to the page needs the execution module.')) : status === 'dismissed' ? @js(__('Dismissed (this browser only).')) : @js(__('Reopened (this browser only).'))); },
            linkSnippet(l) { return '<a href="' + l.target_url + '">' + l.anchor + '</a>'; },

            // --- Search intent ---
            get iRows() { if (this.empty) { return []; } var f = this.intentFilter; return this.intents.filter(function (i) { return f === 'all' || (f === 'differs' ? i.rule !== i.ai : i.status === f); }); },
            get differCount() { return this.empty ? 0 : this.intents.filter(function (i) { return i.rule !== i.ai; }).length; },
            chooseIntent(i, value) {
                if (!value) { i.final = null; i.status = 'pending'; this.say(@js(__('Label cleared (this browser only).'))); return; }
                i.final = value; i.status = value === i.ai ? 'confirmed' : 'overridden';
                this.say(@js(__('Intent set to')) + ' ' + this.label('intent_labels', value) + ' ' + @js(__('(this browser only).')));
            },
        };
    };
</script>
