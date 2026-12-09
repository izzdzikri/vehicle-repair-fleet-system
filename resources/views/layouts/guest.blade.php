<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Vehicle Repair System')</title>
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    <link rel="shortcut icon" href="/favicon.ico">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.9/dist/cdn.min.js" defer fetchpriority="high"></script>
    @stack('head')
    <style>
        html { scrollbar-gutter: stable; }
        h1, h2, h3 { text-wrap: balance; }
        input:user-invalid, select:user-invalid, textarea:user-invalid {
            border-color: #ef4444 !important;
            background-color: #fef2f2 !important;
        }
        input:user-valid:not(:placeholder-shown) {
            border-color: #10b981 !important;
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
                scroll-behavior: auto !important;
            }
        }
    </style>
</head>
<body class="@yield('body-class', 'min-h-screen flex flex-col items-center justify-center')"
    style="@yield('body-style', 'background: linear-gradient(135deg, #0f1c3f 0%, #1a2f6e 50%, #0d1b4b 100%);')"
    @yield('body-attrs')>

    @yield('content')

    @stack('scripts')
</body>
</html>
