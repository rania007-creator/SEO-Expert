{{-- Keeps the scroll position when a filter, sort or pagination link inside a [data-keep-scroll] area reloads the same page,
     and when a link that carries `back` opens a detail page, so that Back lands where the user left. --}}
<script>
    (() => {
        const KEY = 'crawls-scroll';
        try {
            const saved = JSON.parse(sessionStorage.getItem(KEY) || 'null');
            if (saved && saved.path === location.pathname) {
                sessionStorage.removeItem(KEY);
                const go = () => window.scrollTo(0, saved.y);
                go();
                window.addEventListener('load', go, { once: true });
            }
        } catch (e) { /* storage unavailable: the page simply opens at the top */ }
        const remember = () => { try { sessionStorage.setItem(KEY, JSON.stringify({ path: location.pathname, y: window.scrollY })); } catch (e) {} };
        document.addEventListener('submit', (e) => {
            if (e.target.closest && e.target.closest('[data-keep-scroll]') && ! e.defaultPrevented) remember();
        });
        document.addEventListener('click', (e) => {
            const a = e.target.closest && e.target.closest('a[href]');
            if (! a || ! a.closest('[data-keep-scroll]') || a.target || e.metaKey || e.ctrlKey || e.shiftKey || e.defaultPrevented) return;
            const target = new URL(a.href, location.href);
            if (target.pathname === location.pathname || target.searchParams.has('back')) remember();
        });
    })();
</script>
