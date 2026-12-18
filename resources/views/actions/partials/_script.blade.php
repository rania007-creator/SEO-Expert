{{-- Alpine logic of the SEO Action Center (Module 9, static frontend). Classic inline script on purpose: it must exist before Alpine starts.
     Everything runs on the sample data in `$ac`. Approving, rejecting, scheduling and the rest only change the working copy in the browser: nothing is
     sent to the server, no website is changed, and every change vanishes on reload. --}}
<script>
    window.googleChartsReady = window.googleChartsReady || new Promise(function (resolve) { window.__resolveGoogleCharts = resolve; });

    window.actionCenter = function (data) {
        var clone = function (x) { return JSON.parse(JSON.stringify(x)); };
        var cmp = function (a, b) { return typeof a === 'string' ? a.localeCompare(b) : a - b; };
        var rank = { high: 3, medium: 2, low: 1 };
        var stageRank = { recommended: 1, pending_approval: 2, approved: 3, scheduled: 4, executing: 5, completed: 6, failed: 7, rejected: 8 };
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        var localNow = function () { var d = new Date(); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); };
        var roleUser = { owner: 'Sara Khan', manager: 'Omar Ali', editor: 'Lena Park', viewer: 'Ravi Rao' };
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
            // --- Preview-only switches (sample data): they imitate what the backend would report. ---
            demo: { state: 'data', role: 'owner' },
            tab: 'overview', toast: '', unwired: null, _t: null,
            // --- Working copy: edits stay in the browser ---
            items: clone(data.actions),
            q: '', fStatus: '', fRisk: '', fType: '', fAssignee: '', fPrio: '', fDate: '', sort: { key: 'priority', dir: 'desc' }, page: 1, per: 10,
            sel: [], detailId: null, modal: blankModal(), commentText: '', commentError: '',

            // --- Helpers ---
            say(msg) { var self = this; this.toast = msg; clearTimeout(this._t); this._t = setTimeout(function () { self.toast = ''; }, 5000); },
            notWired(action, detail) { this.unwired = { action: action, detail: detail || '' }; },
            closeAll() { if (this.modal.kind) { this.modal = blankModal(); } else if (this.unwired) { this.unwired = null; } else if (this.menu.open) { this.menu.open = false; } else { this.detailId = null; } },
            fmt(s) { if (!s) { return '—'; } return new Date(s).toLocaleString('en', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }); },
            label(map, key) { return (this.data[map] || {})[key] || key; },
            typeLabel(t) { return (this.data.types[t] || {}).label || t; },
            find(id) { return this.items.filter(function (x) { return x.id === id; })[0] || null; },
            person(id) { var m = this.data.members.filter(function (p) { return p.id === id; })[0]; return m ? m.name : @js(__('Unassigned')); },
            prioTone(p) { return p === 'high' ? 'badge-danger' : p === 'medium' ? 'badge-warning' : 'badge-neutral'; },
            riskTone(r) { return r === 'high' ? 'badge-danger' : r === 'medium' ? 'badge-warning' : 'badge-success'; },
            statusTone(s) { return { recommended: 'badge-neutral', pending_approval: 'badge-warning', approved: 'badge-info', scheduled: 'badge-info', executing: 'badge-info', completed: 'badge-success', failed: 'badge-danger', rejected: 'badge-neutral' }[s] || 'badge-neutral'; },
            get me() { return roleUser[this.demo.role]; },

            // --- Preview state and roles (the server will enforce the same rules; the UI never offers a button the role cannot use) ---
            get empty() { return this.demo.state === 'empty'; },
            get canEdit() { return this.demo.role !== 'viewer'; },
            get canDecide() { return this.demo.role === 'owner' || this.demo.role === 'manager'; },
            can(a, what) {
                var s = a.status, open = ['recommended', 'pending_approval', 'approved', 'scheduled'].indexOf(s) !== -1;
                switch (what) {
                    case 'submit': return this.canEdit && s === 'recommended' && !a.manual;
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
                }
                return false;
            },
            anyAction(a) { var self = this; return ['submit', 'approve', 'reject', 'edit', 'schedule', 'unschedule', 'assign', 'complete', 'reopen', 'retry'].some(function (w) { return self.can(a, w); }); },
            get visItems() { return this.empty ? [] : this.items; },

            // --- Filters, sort, pagination ---
            get filterCount() { return [this.q.trim(), this.fStatus, this.fRisk, this.fType, this.fAssignee, this.fPrio, this.fDate].filter(Boolean).length; },
            resetFilters() { this.q = ''; this.fStatus = ''; this.fRisk = ''; this.fType = ''; this.fAssignee = ''; this.fPrio = ''; this.fDate = ''; this.page = 1; this.say(@js(__('Filters reset.'))); },
            matches(a, withStatus) {
                var s = this.q.trim().toLowerCase();
                if (withStatus && this.fStatus && a.status !== this.fStatus) { return false; }
                if (s && (a.title + ' ' + a.page + ' ' + a.element).toLowerCase().indexOf(s) === -1) { return false; }
                if (this.fRisk && a.risk !== this.fRisk) { return false; }
                if (this.fType && a.type !== this.fType) { return false; }
                if (this.fPrio && a.priority !== this.fPrio) { return false; }
                if (this.fAssignee && String(a.assignee || 'none') !== this.fAssignee) { return false; }
                if (this.fDate && (Date.now() - new Date(a.created).getTime()) > Number(this.fDate) * 86400000) { return false; }
                return true;
            },
            val(a, key) { return { title: a.title, priority: rank[a.priority], risk: rank[a.risk], status: stageRank[a.status], created: a.created, page: a.page }[key]; },
            get rows() {
                var self = this, so = this.sort;
                return this.visItems.filter(function (a) { return self.matches(a, true); }).sort(function (a, b) { var r = cmp(self.val(a, so.key), self.val(b, so.key)); return so.dir === 'asc' ? r : -r; });
            },
            get pages() { return Math.max(1, Math.ceil(this.rows.length / this.per)); },
            get pageRows() { var p = Math.min(this.page, this.pages); return this.rows.slice((p - 1) * this.per, p * this.per); },
            sortBy(key) { var s = this.sort; if (s.key === key) { s.dir = s.dir === 'asc' ? 'desc' : 'asc'; } else { s.key = key; s.dir = (key === 'title' || key === 'page') ? 'asc' : 'desc'; } this.page = 1; },
            arrow(key) { return this.sort.key === key ? (this.sort.dir === 'asc' ? ' ▲' : ' ▼') : ''; },
            aria(key) { return this.sort.key === key ? (this.sort.dir === 'asc' ? 'ascending' : 'descending') : 'none'; },
            countOf(status) { return this.visItems.filter(function (a) { return a.status === status; }).length; },
            colItems(status) { var self = this; return this.visItems.filter(function (a) { return a.status === status && self.matches(a, false); }).sort(function (a, b) { return rank[b.priority] - rank[a.priority]; }); },

            // --- Bulk selection: low-risk actions that wait for approval only; high-risk can never be bulk-approved ---
            get selectable() { var self = this; return this.pageRows.filter(function (a) { return self.can(a, 'bulk'); }); },
            get allSelected() { return this.selectable.length > 0 && this.selectable.every(function (a) { return this.sel.indexOf(a.id) !== -1; }, this); },
            toggleAll() { var ids = this.selectable.map(function (a) { return a.id; }); this.sel = this.allSelected ? this.sel.filter(function (i) { return ids.indexOf(i) === -1; }) : this.sel.concat(ids.filter(function (i) { return this.sel.indexOf(i) === -1; }, this)); },
            toggle(id) { var i = this.sel.indexOf(id); if (i === -1) { this.sel.push(id); } else { this.sel.splice(i, 1); } },

            // --- Overview ---
            get awaiting() { return this.visItems.filter(function (a) { return a.status === 'pending_approval'; }).sort(function (a, b) { return (rank[b.risk] + rank[b.priority]) - (rank[a.risk] + rank[a.priority]); }); },
            get kpis() {
                var c = this.countOf.bind(this);
                return [
                    { label: @js(__('Pending approval')), value: c('pending_approval'), tone: 'warning', hint: @js(__('Waiting for a decision')) },
                    { label: @js(__('High risk waiting')), value: this.awaiting.filter(function (a) { return a.risk === 'high'; }).length, tone: 'danger', hint: @js(__('Need a second confirmation')) },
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
            get activity() {
                var out = [];
                this.visItems.forEach(function (a) { a.history.forEach(function (h) { if (h.status !== 'detected') { out.push({ id: a.id, title: a.title, status: h.status, by: h.by, at: h.at, note: h.note }); } }); });
                return out.sort(function (x, y) { return y.at < x.at ? -1 : y.at > x.at ? 1 : 0; }).slice(0, 30);
            },

            // --- Detail drawer ---
            get sel1() { return this.detailId ? this.find(this.detailId) : null; },
            diff(a) { return wordDiff(a.current, a.proposed); },
            lenNote(a) {
                var p = a.proposed || '';
                if (a.type === 'title_change') { return p.length + ' ' + @js(__('characters (about 60 fit in search results)')); }
                if (a.type === 'meta_description') { return p.length + ' ' + @js(__('characters (about 160 fit in search results)')); }
                return '';
            },
            get stale() { return false; },

            // --- State changes (browser only): one place, like the single ActionWorkflow class the backend will have ---
            move(a, to, note) {
                a.status = to;
                a.history.push({ status: to, by: this.me, at: localNow(), note: note || null });
            },
            openModal(kind, a, extra) {
                var m = blankModal(); m.kind = kind; m.id = a ? a.id : null;
                if (kind === 'edit') { m.text = a.proposed; }
                if (kind === 'assign') { m.who = a.assignee ? String(a.assignee) : ''; }
                if (kind === 'schedule') { m.when = a.scheduled_at || ''; }
                if (kind === 'bulk') { m.ids = this.sel.slice(); }
                this.modal = m; var self = this;
                this.$nextTick(function () { var f = document.querySelector('[data-modal-focus]'); if (f) { f.focus(); } });
            },
            get mAction() { return this.modal.id ? this.find(this.modal.id) : null; },
            get bulkItems() { var ids = this.modal.ids, self = this; return this.items.filter(function (a) { return ids.indexOf(a.id) !== -1 && self.can(a, 'bulk'); }); },
            get minWhen() { return localNow(); },
            get maxWhen() { var d = new Date(Date.now() + this.data.meta.max_schedule_days * 86400000); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); },

            submitApproval(a) { if (!this.can(a, 'submit')) { return; } this.move(a, 'pending_approval', @js(__('Sent for approval'))); this.say(@js(__('Sent for approval (this browser only).'))); },
            confirmModal() {
                var m = this.modal, a = this.mAction, e = {}, self = this;
                switch (m.kind) {
                    case 'approve':
                        if (!a || !this.can(a, 'approve')) { return this.closeAll(); }
                        if (a.risk === 'high' && m.phrase.trim() !== 'CONFIRM') { e.phrase = @js(__('Type CONFIRM exactly to approve a high-risk change.')); }
                        if (!String(a.proposed).trim()) { e.phrase = @js(__('The proposed value is empty. Edit it before approving.')); }
                        if (Object.keys(e).length) { m.errors = e; return; }
                        if (a.risk === 'high') { a.high_risk_confirmed_at = localNow(); }
                        this.move(a, 'approved', a.manual ? null : @js(__('Waiting for a website integration (Module 10).')));
                        this.say(a.risk === 'high' ? @js(__('Approved after confirmation (this browser only). Nothing was applied to the website.')) : @js(__('Approved (this browser only). Nothing was applied: connect a website integration to execute this action.')));
                        break;
                    case 'bulk':
                        var list = this.bulkItems;
                        if (!list.length) { m.errors = { phrase: @js(__('Nothing eligible is selected.')) }; return; }
                        list.forEach(function (x) { self.move(x, 'approved', @js(__('Bulk approved (low risk). Waiting for a website integration (Module 10).'))); });
                        this.sel = []; this.say(list.length + ' ' + @js(__('low-risk actions approved (this browser only). Nothing was applied.')));
                        break;
                    case 'reject':
                        if (m.text.trim().length < 5) { m.errors = { text: @js(__('Give a reason of at least 5 characters.')) }; return; }
                        this.move(a, 'rejected', m.text.trim()); a.reject_reason = m.text.trim(); a.scheduled_at = null; this.say(@js(__('Rejected (this browser only).')));
                        break;
                    case 'edit':
                        if (!m.text.trim()) { m.errors = { text: @js(__('The proposed value cannot be empty.')) }; return; }
                        if (m.text.length > 2000) { m.errors = { text: @js(__('Keep it under 2,000 characters.')) }; return; }
                        if (m.text === a.proposed) { m.errors = { text: @js(__('Nothing changed.')) }; return; }
                        var reset = a.status === 'approved' || a.status === 'scheduled';
                        a.proposed = m.text; a.edited = true; a.ai = false;
                        if (reset) { a.scheduled_at = null; a.high_risk_confirmed_at = null; this.move(a, 'pending_approval', @js(__('Edited after approval: the approval no longer applies and a new decision is needed.'))); }
                        else { a.history.push({ status: a.status, by: this.me, at: localNow(), note: @js(__('Proposed value edited')) }); }
                        this.say(reset ? @js(__('Edited. The earlier approval was cancelled (this browser only).')) : @js(__('Proposed value updated (this browser only).')));
                        break;
                    case 'schedule':
                        var t = new Date(m.when).getTime();
                        if (!m.when || isNaN(t)) { e.when = @js(__('Pick a date and time.')); }
                        else if (t <= Date.now()) { e.when = @js(__('Pick a time in the future.')); }
                        else if (t > Date.now() + this.data.meta.max_schedule_days * 86400000) { e.when = @js(__('The latest allowed date is 90 days from now.')); }
                        if (Object.keys(e).length) { m.errors = e; return; }
                        a.scheduled_at = m.when; this.move(a, 'scheduled', @js(__('Scheduled for')) + ' ' + this.fmt(m.when)); this.say(@js(__('Scheduled (this browser only). It will not run: no integration is connected.')));
                        break;
                    case 'assign':
                        a.assignee = m.who ? Number(m.who) : null; a.history.push({ status: a.status, by: this.me, at: localNow(), note: @js(__('Assigned to')) + ' ' + this.person(a.assignee) });
                        this.say(a.assignee ? @js(__('Assigned (this browser only). No notification was sent.')) : @js(__('Assignee removed (this browser only).')));
                        break;
                    case 'complete':
                        if (m.text.trim().length < 3) { m.errors = { text: @js(__('Add a short note about what was done.')) }; return; }
                        if (a.status === 'recommended') { this.move(a, 'pending_approval', null); }
                        if (a.status === 'pending_approval') { this.move(a, 'approved', null); }
                        this.move(a, 'executing', null); this.move(a, 'completed', m.text.trim()); this.say(@js(__('Marked as completed by hand (this browser only).')));
                        break;
                    case 'retry':
                        a.attempts++; a.error = null; this.move(a, 'approved', @js(__('Retry requested. Waiting for a website integration (Module 10).'))); this.say(@js(__('Retry requested (this browser only). Nothing ran.')));
                        break;
                }
                this.modal = blankModal();
            },
            unschedule(a) { if (!this.can(a, 'unschedule')) { return; } a.scheduled_at = null; this.move(a, 'approved', @js(__('Schedule removed'))); this.say(@js(__('Schedule removed. The action is approved again (this browser only).'))); },
            reopen(a) { if (!this.can(a, 'reopen')) { return; } this.move(a, 'pending_approval', @js(__('Reopened'))); this.say(@js(__('Reopened for a new decision (this browser only).'))); },
            addComment(a) {
                var t = this.commentText.trim();
                if (!this.can(a, 'comment')) { return; }
                if (t.length < 2) { this.commentError = @js(__('Write a comment first.')); return; }
                if (t.length > 1000) { this.commentError = @js(__('Keep comments under 1,000 characters.')); return; }
                a.comments.push({ by: this.me, at: localNow(), text: t }); this.commentText = ''; this.commentError = '';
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
