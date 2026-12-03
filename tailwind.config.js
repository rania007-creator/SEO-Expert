import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/*
 * Semantic colour names only. The values live in resources/css/app.css (:root and .dark),
 * so every colour has exactly one definition per theme.
 */
const token = (name) => `var(--color-${name})`;

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',

    // Badge colour classes are assembled in PHP (badge-$color), so Tailwind cannot see them.
    safelist: ['badge-success', 'badge-warning', 'badge-danger', 'badge-info', 'badge-neutral'],

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        // Replace the default palette so a stray `bg-gray-100` or `text-indigo-600` cannot appear.
        colors: {
            transparent: 'transparent',
            current: 'currentColor',
            white: '#FFFFFF',
            sidebar: token('sidebar'),
            canvas: token('bg'),
            surface: token('surface'),
            field: token('field'),
            line: token('border'),
            ink: token('text'),
            muted: token('muted'),
            action: { DEFAULT: token('action'), hover: 'color-mix(in srgb, var(--color-action) 88%, black)' },
            success: token('success'),
            warning: token('warning'),
            danger: token('danger'),
            info: token('info'),
            neutral: token('neutral'),
            scrim: 'rgb(0 0 0 / 0.55)',
            'on-dark': token('on-dark'),
            'on-dark-muted': token('on-dark-muted'),
        },
        extend: {
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
            },
            boxShadow: {
                card: '0 1px 2px rgb(15 23 42 / 0.04), 0 4px 16px rgb(15 23 42 / 0.04)',
            },
        },
    },

    plugins: [forms],
};
