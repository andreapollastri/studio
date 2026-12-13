<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

{{-- Where the sockets answer: the dashboard's host of now, not the one the assets were built with
     (the dashboard moves with studio-domain; resources/js/echo.js reads this). --}}
@if (filled(config('broadcasting.connections.reverb.options.host')))
    <meta name="reverb-host" content="{{ config('broadcasting.connections.reverb.options.host') }}" />
@endif

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
