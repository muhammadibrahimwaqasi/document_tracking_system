import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

// Brand green taken from the approved design (dark sidebar, green buttons).
const brand = {
    50: '#ecf8f2',
    100: '#d3efe1',
    200: '#a9dfc4',
    300: '#74c9a1',
    400: '#3dad7d',
    500: '#1a9163',
    600: '#0f7a52',
    700: '#0c6243',
    800: '#0a4d36',
    900: '#083d2b',
    950: '#052a1e',
};

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            colors: {
                brand,
                // Older screens still use "indigo"; it now maps to the brand green so every page matches.
                indigo: brand,
            },
            fontFamily: {
                // System fonts only: no external font download, so the app also works on an offline network.
                sans: ['"Segoe UI"', 'system-ui', 'Roboto', '"Helvetica Neue"', 'Arial', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
