import './bootstrap';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

/*
 * Theme toggle. The initial class is applied by the inline script in the layout <head>
 * (before first paint, so there is no flash); this store only flips and remembers it.
 */
Alpine.store('theme', {
    dark: document.documentElement.classList.contains('dark'),

    toggle() {
        this.dark = !this.dark;
        document.documentElement.classList.toggle('dark', this.dark);
        try {
            localStorage.setItem('theme', this.dark ? 'dark' : 'light');
        } catch (e) { /* storage unavailable: the choice just is not remembered */ }
    },
});

Alpine.start();
