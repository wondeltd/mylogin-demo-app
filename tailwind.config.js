import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            colors: {
                'mylogin-green-light': '#00D37F',
                'mylogin-green-dark': '#014751',
                'mylogin-navy': '#0f2830',
                'mylogin-border': '#687ca1',
                'identity-blue': '#4368FA',
                'identity-blue-dark': '#4160DB',
            },
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
