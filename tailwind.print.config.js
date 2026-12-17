/**
 * Tailwind config for the print / PDF report pages -> public/css/print.css
 * These pages had no inline config, so they use Tailwind's defaults.
 * @type {import('tailwindcss').Config}
 */
module.exports = {
    // app/ too: helpers such as app/Core/Helper.php output HTML with Tailwind classes
    content: ['./resources/views/reports/print.blade.php', './resources/views/reports/pdf.blade.php', './app/**/*.php'],
};
