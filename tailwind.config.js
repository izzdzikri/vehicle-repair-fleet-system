/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
        './app/View/**/*.php',
    ],
    safelist: [
        'bg-amber-400',
        'bg-blue-400',
        'bg-orange-400',
        'bg-rose-400',
        'bg-indigo-500',
        'bg-cyan-400',
        'bg-emerald-500',
        {
            pattern: /^(bg|text|border)-(amber|blue|cyan|emerald|gray|indigo|orange|purple|rose|sky|slate|violet)-(50|100|200|400|500|600|700|800)$/,
        },
    ],
    theme: {
        extend: {},
    },
    plugins: [],
};
