<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\LocaleHelper::direction() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('erp.nav_items.retail_pos') }} — {{ __('erp.app_name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
    @if (file_exists(public_path('build/manifest.json')))
        @vite(['resources/css/app.css'])
    @else
        <script src="https://cdn.tailwindcss.com"></script>
    @endif
    <style>
        body {
            font-family: 'IBM Plex Sans Arabic', system-ui, sans-serif;
            font-variant-numeric: tabular-nums;
        }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #d4d4d8; border-radius: 9999px; }
    </style>
    @livewireStyles
</head>
<body class="bg-[#F6F6F8] text-zinc-900 antialiased min-h-screen">
    {{ $slot }}
    @livewireScripts
</body>
</html>
