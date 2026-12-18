{{-- Alpine logic of the main dashboard (sample data, browser only). Classic inline script on purpose: it must exist before Alpine starts.
     It only switches views of numbers already on the page. Nothing is read from the server or saved. --}}
<script>
    window.googleChartsReady = window.googleChartsReady || new Promise(function (resolve) { window.__resolveGoogleCharts = resolve; });

    window.workspaceDashboard = function (data) {
        var labels = function (rows) { return rows.map(function (r) { return r.label; }); };
        return {
            data: data,
            demo: { state: 'data' },
            metric: 'clicks', rankView: 'moves', asTable: false, _t: null,
            get isData() { return this.demo.state === 'data'; },
            get isLoading() { return this.demo.state === 'loading'; },
            get isError() { return this.demo.state === 'error'; },
            num(n) { return Math.round(n).toLocaleString('en'); },
            setState(s) { this.demo.state = s; },
            retry() { var self = this; this.setState('loading'); clearTimeout(this._t); this._t = setTimeout(function () { self.setState('data'); }, 900); },
            get trendChart() {
                var m = this.metric;
                return { labels: labels(this.data.daily), axes: { y: m === 'clicks' ? @js(__('Clicks')) : @js(__('Impressions')) },
                    datasets: [{ label: m === 'clicks' ? @js(__('Clicks')) : @js(__('Impressions')), data: this.data.daily.map(function (d) { return d[m]; }), colour: 0 }] };
            },
            get rankChart() {
                var w = this.data.weeks;
                if (this.rankView === 'position') {
                    return { labels: labels(w), axes: { y: @js(__('Average position')) }, datasets: [{ label: @js(__('Average position (lower is better)')), data: w.map(function (r) { return r.position; }), colour: 0 }] };
                }
                return { type: 'bar', labels: labels(w), axes: { y: @js(__('Keywords')) }, datasets: [
                    { label: @js(__('Improved')), data: w.map(function (r) { return r.improved; }), colour: 2 },
                    { label: @js(__('Declined')), data: w.map(function (r) { return r.declined; }), colour: 1 }] };
            },
        };
    };
</script>
