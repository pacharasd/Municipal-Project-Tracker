/**
 * Tailwind config for auth/login.blade.php -> public/css/login.css
 * Moved from the inline `tailwind.config = {...}` in auth/login.blade.php (values unchanged;
 * the login page keeps Tailwind's default teal, unlike the main layout).
 * @type {import('tailwindcss').Config}
 */
module.exports = {
    // app/ too: helpers such as app/Core/Helper.php output HTML with Tailwind classes
    content: ['./resources/views/auth/login.blade.php', './app/**/*.php'],
    darkMode: 'class',
    theme: {
        extend: {
            fontFamily: {
                sans: ['Sarabun', 'sans-serif'],
                heading: ['Prompt', 'sans-serif'],
            },
            colors: {
                canvas: '#0b0f19',
                surface: '#161922',
                surfaceLight: '#202430',
                emerald: {
                    50: '#ecfdf5',
                    100: '#d1fae5',
                    200: '#a7f3d0',
                    300: '#6ee7b7',
                    400: '#34d399',
                    500: '#10b981',
                    600: '#047857',  // WCAG 1.4.3: white text on it = 5.5:1 (was #059669 = 3.76:1)
                    700: '#065f46',
                    800: '#065f46',
                    900: '#064e3b',
                },
            },
        },
    },
};
