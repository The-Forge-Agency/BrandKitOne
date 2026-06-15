<!DOCTYPE html>
<html lang="fr" class="bg-bg">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ?? 'BrandKitOne — Upload ton logo, repars avec ton kit complet.' }}</title>
    <meta name="description" content="{{ $description ?? 'Upload ton logo. Favicons, OG image, headers réseaux sociaux, palette CSS, manifest.json — tout dans un ZIP en 5 secondes. Gratuit, sans compte.' }}">

    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/icon.png') }}">

    <meta property="og:title" content="{{ $title ?? 'BrandKitOne' }}">
    <meta property="og:description" content="{{ $description ?? 'Upload ton logo, repars avec ton kit complet.' }}">
    <meta property="og:type" content="website">

    {{ \Illuminate\Support\Facades\Vite::fonts() }}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-bg text-ink font-body antialiased">
    <div class="min-h-dvh bg-aurora flex flex-col">
        <x-brand-nav />
        <main class="flex-1 flex flex-col">
            {{ $slot }}
        </main>
        <footer class="text-center px-6 py-8 text-[13px] text-ink-alt">
            Projet <span class="text-accent">#06/52</span> — Sprint Factory · Gratuit, sans compte, sans limite.
        </footer>
    </div>

    @livewireScripts
</body>
</html>
