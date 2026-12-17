/**
 * Tailwind config for every page that uses layouts/app.blade.php -> public/css/app.css
 * Moved from the inline `tailwind.config = {...}` in layouts/app.blade.php (values unchanged).
 * After changing classes in any view or in app/ PHP: run `npm run build:css` and commit public/css.
 * @type {import('tailwindcss').Config}
 */
module.exports = {
    content: ['./resources/views/**/*.php', './app/**/*.php'],
    darkMode: 'class',
    theme: {
        extend: {
            fontFamily: {
                sans: ['Sarabun', 'sans-serif'],
                heading: ['Prompt', 'sans-serif'],
            },
            colors: {
                // Deep obsidian canvas & elevated dark cards
                canvas: '#0f1014',
                surface: '#181a20',
                surfaceLight: '#22252e',
                borderDark: 'rgba(255, 255, 255, 0.08)',

                // Neon Accents from Reference Image
                neon: {
                    green: '#10b981',   // Electric Emerald
                    mint: '#0df5c4',    // Cyber Mint
                    yellow: '#ffd166',  // Sunshine Yellow
                    pink: '#f472b6',    // Neon Pink
                    purple: '#c084fc',  // Pastel Purple
                    cyan: '#38bdf8',    // Cyan Sky
                    orange: '#fb923c',  // Sunset Orange
                },
                // Overriding emerald and teal with vibrant neon green
                emerald: {
                    50: '#ecfdf5',
                    100: '#d1fae5',
                    200: '#a7f3d0',
                    300: '#6ee7b7',
                    400: '#34d399',
                    500: '#10b981',  // Main vibrant neon green
                    600: '#047857',  // WCAG 1.4.3: white text on it = 5.5:1 (was #059669 = 3.76:1)
                    700: '#065f46',  // keeps hover darker than 600
                    800: '#065f46',
                    900: '#064e3b',
                },
                teal: {
                    400: '#0df5c4',
                    500: '#10b981',
                    600: '#059669',
                },
            },
            boxShadow: {
                'neon-green': '0 0 20px rgba(16, 185, 129, 0.35)',
                'neon-yellow': '0 0 20px rgba(255, 209, 102, 0.35)',
                'dark-card': '0 10px 30px -5px rgba(0, 0, 0, 0.5), 0 4px 10px -3px rgba(0, 0, 0, 0.3)',
            },
        },
    },
};
