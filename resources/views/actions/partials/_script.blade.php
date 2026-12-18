{{-- Alpine logic of the SEO Action Center (Module 9). Classic inline script on purpose: it must exist before Alpine starts.
     The data comes from the server (`$ac`). Every decision is sent to the server, which checks the role, the status and the high-risk
     confirmation again and answers with the fresh data; nothing changes in the browser before the server accepted it. --}}
<script>
    window.googleChartsReady = window.googleChartsReady || new Promise(function (resolve) { window.__resolveGoogleCharts = resolve; });

    window.actionCenter = function (data, urls) {
        var clone = function (x) { return JSON.parse(JSON.stringify(x)); };
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        var localNow = function () { var d = new Date(); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); };
        var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; };
        var blankModal = function () { return { kind: '', id: null, ids: [], text: '', phrase: '', when: '', who: '', errors: {} }; };

        // Word-level difference (longest common subsequence): returns the pieces to show on the current and on the proposed side.
        var wordDiff = function (a, b) {
            var x = String(a || '').split(/(\s+)/).filter(Boolean), y = String(b || '').split(/(\s+)/).filter(Boolean);
            if (x.length * y.length > 90000) { return { cur: [{ t: String(a || ''), c: true }], pro: [{ t: String(b || ''), c: true }] }; }
            var m = x.length, n = y.length, L = [], i, j;
            for (i = 0; i <= m; i++) { L.push(new Array(n + 1).fill(0)); }
            for (i = m - 1; i >= 0; i--) { for (j = n - 1; j >= 0; j--) { L[i][j] = x[i] === y[j] ? L[i + 1][j + 1] + 1 : Math.max(L[i + 1][j], L[i][j + 1]); } }
            var cur = [], pro = []; i = 0; j = 0;
            while (i < m && j < n) {
                if (x[i] === y[j]) { cur.push({ t: x[i], c: false }); pro.push({ t: y[j], c: false }); i++; j++; }
                else if (L[i + 1][j] >= L[i][j + 1]) { cur.push({ t: x[i], c: true }); i++; }
                else { pro.push({ t: y[j], c: true }); j++; }
            }
            while (i < m) { cur.push({ t: x[i++], c: true }); }
            while (j < n) { pro.push({ t: y[j++], c: true }); }
            return { cur: cur, pro: pro };
        };

        return {
            data: data,
            tab: 'overview', toast: '', _t: null, busy: false, urls: urls, token: null,
            items: data.actions, pool: {}, extra: {}, loading: false, loadError: '', _seq: 0, _timer: null, _applied: '', _lastFilters: '',
            q: data.meta.query.q, fStatus: data.meta.query.status, fRisk: data.meta.query.risk, fType: data.meta.query.type, fAssignee: data.meta.query.assignee, fPrio: data.meta.query.priority, fDate: data.meta.query.days ? String(data.meta.query.days) : '',
            sort: { key: data.meta.query.sort, dir: data.meta.query.dir }, page: data.meta.pagination.page, per: data.meta.pagination.per_page,
            sel: [], detailId: null, modal: blankModal(), commentText: '', commentError: '', impact: { id: null, loading: false, result: null },

            // Filtering, sorting and paging are done by the server (ActionQuery). The page only keeps the state, asks for the matching page and shows it.
            init() {
                var self = this;
                // A link from the AI Assistant (?open=ID) opens that action's drawer. Read it first: apply() rewrites the address bar.
                var open = new URLSearchParams(window.location.search).get('open');
                this.apply(this.data);
                if (open && /^[0-9]{1,12}$/.test(open)) { this.openDetail(parseInt(open, 10)); }
                this.$watch('viewKey', function () { self.viewChanged(); });
                this.$watch('detailId', function (id) { var r = id ? self.pool[id] : null; if (r) { self.extra[id] = r; } });
            },
            get filterKey() { return [this.q.trim(), this.fStatus, this.fRisk, this.fType, this.fAssignee, this.fPrio, this.fDate, this.sort.key, this.sort.dir, this.per].join('|'); },
            get viewKey() { return this.filterKey + '|' + this.page; },
            // The query string for the server: only what differs from the defaults (also used for the address bar and for every save, so the answer is the same page).
            queryString() {
                var p = new URLSearchParams(), m = { q: this.q.trim(), status: this.fStatus, risk: this.fRisk, type: this.fType, priority: this.fPrio, assignee: this.fAssignee, days: this.fDate };
                Object.keys(m).forEach(function (k) { if (m[k]) { p.set(k, m[k]); } });
                if (this.sort.key !== 'priority' || this.sort.dir !== 'desc') { p.set('sort', this.sort.key); p.set('dir', this.sort.dir); }
                if (this.per !== 10) { p.set('per', this.per); }
                if (this.page > 1) { p.set('page', this.page); }
                return p.toString();
            },
            viewChanged() {
                var self = this, f = this.filterKey, filtersChanged = f !== this._lastFilters;
                if (this.viewKey === this._applied) { return; }
                if (filtersChanged) { this._lastFilters = f; if (this.page !== 1) { this.page = 1; return; } }   // a new search or filter starts on page one (the page change re-enters here)
                this.sel = []; this.loading = true; clearTimeout(this._timer);
                this._timer = setTimeout(function () { self.reload(); }, filtersChanged ? 250 : 0);
            },
            reload() {
                var self = this, seq = ++this._seq, qs = this.queryString();
                this.loading = true; this.loadError = '';
                return fetch(this.urls.data + (qs ? '?' + qs : ''), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then(function (r) {
                    if (!r.ok) { return Promise.reject(r.status); }
                    return r.json();
                }).then(function (j) { if (seq === self._seq) { self.apply(j); self.loading = false; } }, function (st) {
                    if (seq !== self._seq) { return; }
                    self.loading = false;
                    self.loadError = st === 403 || st === 404 ? @js(__('You no longer have access to these actions.')) : st === 419 ? @js(__('Your session expired. Reload the page.')) : @js(__('The list could not be loaded. Check your connection and try again.'));
                });
            },
            gotoPage(n) { var last = this.pages; this.page = Math.max(1, Math.min(last, n)); },
            openDetail(id) {
                this.detailId = id;
                if (!this.find(id)) { this.fetchOne(id); }
            },
            fetchOne(id) {
                var self = this;
                return fetch(this.urls.base + '/' + id, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
                    .then(function (j) { self.extra[id] = j.action; }, function () { if (self.detailId === id) { self.detailId = null; self.say(@js(__('This action could not be opened. It may have been removed.'))); } });
            },

            // --- Helpers ---
            say(msg) { var self = this; this.toast = msg; clearTimeout(this._t); this._t = setTimeout(function () { self.toast = ''; }, 5000); },
            // --- Server calls: the server decides; the page shows what it answers ---
            apply(ac) {
                if (!ac || !ac.actions) { return; }
                var pool = {}, self = this;
                this.data = ac; this.items = ac.actions;
                ac.actions.concat(ac.awaiting || [], [].concat.apply([], Object.keys(ac.board || {}).map(function (k) { return ac.board[k]; }))).forEach(function (a) { pool[a.id] = a; });
                this.pool = pool;
                Object.keys(this.extra).forEach(function (k) { if (pool[k]) { self.extra[k] = pool[k]; } });
                var m = ac.meta.query; this.page = ac.meta.pagination.page; this._lastFilters = this.filterKey; this._applied = this.viewKey;   // the server may have moved us to the last page
                this.sel = this.sel.filter(function (id) { return pool[id] && self.can(pool[id], 'bulk'); });
                if (this.detailId && !this.find(this.detailId)) { this.fetchOne(this.detailId); }
                if (window.history && history.replaceState) { var qs = this.queryString(); history.replaceState(null, '', location.pathname + (qs ? '?' + qs : '')); }
            },
            call(method, path, body) {
                var self = this, opts = { method: method, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf(), 'Content-Type': 'application/json' } };
                if (body !== undefined) { opts.body = JSON.stringify(body); }
                this.busy = true;
                return fetch(this.urls.base + path + (path.indexOf('?') === -1 && this.queryString() ? '?' + this.queryString() : ''), opts).then(function (r) {
                    return r.json().catch(function () { return {}; }).then(function (j) {
                        self.busy = false;
                        if (j && j.ac) { self.apply(j.ac); }
                        if (!r.ok) {
                            var fields = j && j.errors ? Object.keys(j.errors).map(function (k) { return j.errors[k][0]; }) : [];
                            var msg = (j && (fields[0] || j.message)) || (r.status === 403 ? @js(__('Your role does not allow this.')) : r.status === 419 ? @js(__('Your session expired. Reload the page.')) : r.status === 429 ? @js(__('Too many requests. Wait a moment and try again.')) : @js(__('Something went wrong. Nothing was changed. Try again.')));
                            return Promise.reject({ message: msg, status: r.status });
                        }
                        return j;
                    });
                }, function () { self.busy = false; return Promise.reject({ message: @js(__('The server could not be reached. Nothing was changed.')), status: 0 }); });
            },
            // Runs a call, shows the server's message, reports failures in the open dialog (field) or as a message.
            send(method, path, body, field) {
                var self = this;
                return this.call(method, path, body).then(function (j) { self.modal = blankModal(); self.say(j.message || ''); return j; }, function (e) {
                    if (self.modal.kind && field) { var errs = {}; errs[field] = e.message; self.modal.errors = errs; } else { self.say(e.message); }
                    return null;
                });
            },
            sync() { if (this.busy) { return; } this.send('POST', '/sync', {}); },
            get exportUrl() {
                var p = new URLSearchParams(), m = { q: this.q.trim(), status: this.fStatus, risk: this.fRisk, type: this.fType, priority: this.fPrio, assignee: this.fAssignee, days: this.fDate };
                Object.keys(m).forEach(function (k) { if (m[k]) { p.set(k, m[k]); } });
                var q = p.toString(); return this.urls.export + (q ? '?' + q : '');
            },
            closeAll() { if (this.modal.kind) { this.modal = blankModal(); } else if (this.menu.open) { this.menu.open = false; } else { this.detailId = null; } },
            fmt(s) { if (!s) { return '—'; } return new Date(s).toLocaleString('en', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }); },
            label(map, key) { return (this.data[map] || {})[key] || key; },
            typeLabel(t) { return (this.data.types[t] || {}).label || t; },
            find(id) { return this.pool[id] || this.extra[id] || null; },
            person(id) { var m = this.data.members.filter(function (p) { return p.id === id; })[0]; return m ? m.name : @js(__('Unassigned')); },
            prioTone(p) { return p === 'high' ? 'badge-danger' : p === 'medium' ? 'badge-warning' : 'badge-neutral'; },
            riskTone(r) { return r === 'high' ? 'badge-danger' : r === 'medium' ? 'badge-warning' : 'badge-success'; },
            statusTone(s) { return { recommended: 'badge-neutral', pending_approval: 'badge-warning', approved: 'badge-info', scheduled: 'badge-info', executing: 'badge-info', completed: 'badge-success', failed: 'badge-danger', rejected: 'badge-neutral' }[s] || 'badge-neutral'; },
            get me() { return this.data.meta.user_name; },

            // --- Roles come from the server (it enforces the same rules again; the UI never offers a button the role cannot use) ---
            get empty() { return this.data.meta.total === 0; },
            get canEdit() { return !!this.data.meta.can_edit; },
            get canDecide() { return !!this.data.meta.can_decide; },
            can(a, what) {
                var s = a.status, open = ['recommended', 'pending_approval', 'approved', 'scheduled'].indexOf(s) !== -1;
                switch (what) {
                    case 'submit': return this.canEdit && s === 'recommended' && !a.manual && String(a.proposed).trim() !== '';
                    case 'approve': return this.canDecide && s === 'pending_approval' && !a.manual;
                    case 'reject': return this.canDecide && (s === 'pending_approval' || s === 'approved' || s === 'scheduled');
                    case 'edit': return this.canEdit && open;
                    case 'schedule': return this.canDecide && s === 'approved' && !a.manual;
                    case 'unschedule': return this.canDecide && s === 'scheduled';
                    case 'assign': return this.canEdit && s !== 'completed' && s !== 'rejected';
                    case 'complete': return this.canEdit && a.manual && (s === 'recommended' || s === 'approved' || s === 'pending_approval');
                    case 'reopen': return this.canDecide && s === 'rejected';
                    case 'retry': return this.canDecide && s === 'failed' && a.attempts < a.max_attempts;
                    case 'comment': return this.canEdit;
                    case 'bulk': return this.canDecide && s === 'pending_approval' && a.risk === 'low' && !a.manual;
                    case 'recheck': return this.canDecide && !!a.can_recheck;
                }
                return false;
            },
            anyAction(a) { var self = this; return ['submit', 'approve', 'reject', 'edit', 'schedule', 'unschedule', 'assign', 'complete', 'reopen', 'retry', 'recheck'].some(function (w) { return self.can(a, w); }); },

            // --- Filters, sort, pagination (state only; the server does the work) ---
            get filterCount() { return [this.q.trim(), this.fStatus, this.fRisk, this.fType, this.fAssignee, this.fPrio, this.fDate].filter(Boolean).length; },
            resetFilters() { this.q = ''; this.fStatus = ''; this.fRisk = ''; this.fType = ''; this.fAssignee = ''; this.fPrio = ''; this.fDate = ''; this.say(@js(__('Filters reset.'))); },
            get pg() { return this.data.meta.pagination; },
            get rows() { return this.items; },
            get pages() { return this.pg.last_page; },
            get pageRows() { return this.items; },
            sortBy(key) { var s = this.sort; if (s.key === key) { s.dir = s.dir === 'asc' ? 'desc' : 'asc'; } else { s.key = key; s.dir = (key === 'title' || key === 'page') ? 'asc' : 'desc'; } },
            arrow(key) { return this.sort.key === key ? (this.sort.dir === 'asc' ? ' ▲' : ' ▼') : ''; },
            aria(key) { return this.sort.key === key ? (this.sort.dir === 'asc' ? 'ascending' : 'descending') : 'none'; },
            countOf(status) { return Number((this.data.meta.counts || {})[status] || 0); },   // real totals per status for the whole project
            boardCount(status) { return Number((this.data.meta.board_counts || {})[status] || 0); },   // totals per status under the current search and filters
            colItems(status) { return (this.data.board || {})[status] || []; },

            // --- Bulk selection: low-risk actions that wait for approval only; high-risk can never be bulk-approved ---
            get selectable() { var self = this; return this.pageRows.filter(function (a) { return self.can(a, 'bulk'); }); },
            get allSelected() { return this.selectable.length > 0 && this.selectable.every(function (a) { return this.sel.indexOf(a.id) !== -1; }, this); },
            toggleAll() { var ids = this.selectable.map(function (a) { return a.id; }); this.sel = this.allSelected ? this.sel.filter(function (i) { return ids.indexOf(i) === -1; }) : this.sel.concat(ids.filter(function (i) { return this.sel.indexOf(i) === -1; }, this)); },
            toggle(id) { var i = this.sel.indexOf(id); if (i === -1) { this.sel.push(id); } else { this.sel.splice(i, 1); } },

            // --- Overview ---
            get awaiting() { return this.data.awaiting || []; },
            get kpis() {
                var c = this.countOf.bind(this);
                return [
                    { label: @js(__('Pending approval')), value: c('pending_approval'), tone: 'warning', hint: @js(__('Waiting for a decision')) },
                    { label: @js(__('High risk waiting')), value: this.data.meta.high_risk_waiting, tone: 'danger', hint: @js(__('Need a second confirmation')) },
                    { label: @js(__('Approved')), value: c('approved'), tone: 'info', hint: @js(__('Waiting for an integration')) },
                    { label: @js(__('Scheduled')), value: c('scheduled'), tone: 'info', hint: @js(__('Set to run later')) },
                    { label: @js(__('Completed')), value: c('completed'), tone: 'success', hint: @js(__('Applied and recorded')) },
                    { label: @js(__('Failed')), value: c('failed'), tone: 'danger', hint: @js(__('Can be retried')) },
                ];
            },
            get statusChart() {
                var self = this, keys = Object.keys(this.data.statuses);
                return { type: 'bar', labels: keys.map(function (k) { return self.data.statuses[k]; }), datasets: [{ label: @js(__('Actions')), data: keys.map(function (k) { return self.countOf(k); }), colour: 0 }], axes: { y: @js(__('Actions')) } };
            },
            get activity() { return this.data.activity || []; },

            // --- Detail drawer ---
            get sel1() { return this.detailId ? this.find(this.detailId) : null; },
            diff(a) { return wordDiff(a.current, a.proposed); },
            lenNote(a) {
                var p = a.proposed || '';
                if (a.type === 'title_change') { return p.length + ' ' + @js(__('characters (about 60 fit in search results)')); }
                if (a.type === 'meta_description') { return p.length + ' ' + @js(__('characters (about 160 fit in search results)')); }
                return '';
            },

            // --- Decisions: each one is a server call; the server enforces role, status and rules (ActionWorkflow) ---
            openModal(kind, a, extra) {
                var m = blankModal(); m.kind = kind; m.id = a ? a.id : null;
                if (kind === 'edit') { m.text = a.proposed; }
                if (kind === 'assign') { m.who = a.assignee ? String(a.assignee) : ''; }
                if (kind === 'schedule') { m.when = a.scheduled_at ? this.toLocal(a.scheduled_at) : ''; }
                if (kind === 'bulk') { m.ids = this.sel.slice(); }
                this.token = null;
                this.modal = m; var self = this;
                if (kind === 'approve' && a.risk === 'high') {
                    // Step one of a high-risk approval: the server issues a one-time token (valid 10 minutes) for this action and user.
                    this.call('POST', '/' + a.id + '/confirmation', {}).then(function (j) { self.token = j.token; }, function (e) { self.modal.errors = { phrase: e.message }; });
                }
                this.$nextTick(function () { var f = document.querySelector('[data-modal-focus]'); if (f) { f.focus(); } });
            },
            toLocal(iso) { var d = new Date(iso); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); },
            get mAction() { return this.modal.id ? this.find(this.modal.id) : null; },
            get bulkItems() { var ids = this.modal.ids, self = this; return ids.map(function (i) { return self.find(i); }).filter(function (a) { return a && self.can(a, 'bulk'); }); },
            get minWhen() { return localNow(); },
            get maxWhen() { var d = new Date(Date.now() + this.data.meta.max_schedule_days * 86400000); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); },

            submitApproval(a) { if (!this.can(a, 'submit') || this.busy) { return; } this.send('POST', '/' + a.id + '/submit', {}); },
            confirmModal() {
                var m = this.modal, a = this.mAction, e = {};
                if (this.busy) { return; }
                switch (m.kind) {
                    case 'approve':
                        if (!a || !this.can(a, 'approve')) { return this.closeAll(); }
                        if (a.risk === 'high' && m.phrase.trim() !== this.data.meta.confirm_phrase) { e.phrase = @js(__('Type CONFIRM exactly to approve a high-risk change.')); }
                        if (!String(a.proposed).trim() && a.type !== 'page_delete') { e.phrase = @js(__('The proposed value is empty. Edit it before approving.')); }
                        if (a.risk === 'high' && !this.token && !e.phrase) { e.phrase = @js(__('The confirmation is not ready yet. Wait a moment and try again.')); }
                        if (Object.keys(e).length) { m.errors = e; return; }
                        this.send('POST', '/' + a.id + '/approve', { confirmation_token: this.token, phrase: m.phrase.trim(), comment: m.text.trim() }, 'phrase');
                        break;
                    case 'bulk':
                        var ids = this.bulkItems.map(function (x) { return x.id; }), self = this;
                        if (!ids.length) { m.errors = { phrase: @js(__('Nothing eligible is selected.')) }; return; }
                        this.send('POST', '/bulk-approve', { ids: ids }, 'phrase').then(function (j) { if (j) { self.sel = []; } });
                        break;
                    case 'reject':
                        if (m.text.trim().length < 5) { m.errors = { text: @js(__('Give a reason of at least 5 characters.')) }; return; }
                        this.send('POST', '/' + a.id + '/reject', { reason: m.text.trim() }, 'text');
                        break;
                    case 'edit':
                        if (!m.text.trim() && a.type !== 'page_delete') { m.errors = { text: @js(__('The proposed value cannot be empty.')) }; return; }
                        if (m.text.length > 2000) { m.errors = { text: @js(__('Keep it under 2,000 characters.')) }; return; }
                        if (m.text === a.proposed) { m.errors = { text: @js(__('Nothing changed.')) }; return; }
                        this.send('PATCH', '/' + a.id, { value: m.text }, 'text');
                        break;
                    case 'schedule':
                        var t = new Date(m.when).getTime();
                        if (!m.when || isNaN(t)) { e.when = @js(__('Pick a date and time.')); }
                        else if (t <= Date.now()) { e.when = @js(__('Pick a time in the future.')); }
                        else if (t > Date.now() + this.data.meta.max_schedule_days * 86400000) { e.when = @js(__('The latest allowed date is 90 days from now.')); }
                        if (Object.keys(e).length) { m.errors = e; return; }
                        this.send('POST', '/' + a.id + '/schedule', { when: new Date(m.when).toISOString() }, 'when');
                        break;
                    case 'assign':
                        this.send('POST', '/' + a.id + '/assign', { user_id: m.who ? Number(m.who) : null }, 'who');
                        break;
                    case 'complete':
                        if (m.text.trim().length < 3) { m.errors = { text: @js(__('Add a short note about what was done.')) }; return; }
                        this.send('POST', '/' + a.id + '/complete', { note: m.text.trim() }, 'text');
                        break;
                    case 'retry':
                        this.send('POST', '/' + a.id + '/retry', {}, 'text');
                        break;
                }
            },
            // Module 11: read the live page again now (manager+), and the before/after figures of a completed change (every member).
            recheck(a) { if (!this.can(a, 'recheck') || this.busy) { return; } this.send('POST', '/' + a.id + '/recheck', {}); },
            loadImpact(a) {
                var self = this;
                if (this.impact.loading) { return; }
                this.impact = { id: a.id, loading: true, result: null };
                fetch(this.urls.base + '/' + a.id + '/impact', { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw j; } return j; }); })
                    .then(function (j) { self.impact = { id: a.id, loading: false, result: j }; }, function () { self.impact = { id: a.id, loading: false, result: { ok: false, message: @js(__('The figures could not be loaded. Try again.')) } }; });
            },
            unschedule(a) { if (!this.can(a, 'unschedule') || this.busy) { return; } this.send('POST', '/' + a.id + '/unschedule', {}); },
            reopen(a) { if (!this.can(a, 'reopen') || this.busy) { return; } this.send('POST', '/' + a.id + '/reopen', {}); },
            addComment(a) {
                var t = this.commentText.trim(), self = this;
                if (!this.can(a, 'comment') || this.busy) { return; }
                if (t.length < 2) { this.commentError = @js(__('Write a comment first.')); return; }
                if (t.length > 1000) { this.commentError = @js(__('Keep comments under 1,000 characters.')); return; }
                this.call('POST', '/' + a.id + '/comments', { body: t }).then(function (j) { self.commentText = ''; self.commentError = ''; self.say(j.message); }, function (e) { self.commentError = e.message; });
            },
            copyAction(a) {
                var text = '# ' + a.title + '\n' + a.page + ' · ' + a.element + '\n\n' + @js(__('Current')) + ': ' + a.current + '\n' + @js(__('Proposed')) + ': ' + a.proposed + '\n\n' + @js(__('Why')) + ': ' + a.reason, self = this;
                if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(text).then(function () { self.say(@js(__('Action copied.'))); }, function () { self.say(@js(__('Copy is not available in this browser.'))); }); }
                else { this.say(@js(__('Copy is not available in this browser.'))); }
            },

            // --- Row action menu (three dots): one menu for the page, fixed position so table scroll areas never clip it. ---
            menu: { open: false, id: null, x: 0, y: 0, up: false },
            openMenu(ev, id) {
                var m = this.menu;
                if (m.open && m.id === id) { m.open = false; return; }
                var r = ev.currentTarget.getBoundingClientRect(), w = 224, h = 300;
                m.id = id; m.up = (window.innerHeight - r.bottom) < h && r.top > h;
                m.x = Math.max(8, Math.min(window.innerWidth - w - 8, r.right - w));
                m.y = m.up ? r.top - 6 : r.bottom + 6; m.open = true;
                var self = this; this.$nextTick(function () { var f = self.$refs.menuPanel && self.$refs.menuPanel.querySelector('button:not([disabled])'); if (f) { f.focus({ preventScroll: true }); } });
            },
            get menuItem() { return this.menu.open ? this.find(this.menu.id) : null; },
            act(fn) { this.menu.open = false; fn.call(this); },
        };
    };
</script>
