<!DOCTYPE html>
<html {!! \App\Sdk\Site::installed() ? \App\Sdk\I18n::htmlAttributes() : 'lang="'.e(str_replace('_', '-', app()->getLocale())).'"' !!}>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ config('cms.name') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />
    @if (\App\Sdk\Site::installed())
        {!! \App\Sdk\I18n::script() !!}
    @endif
    @viteReactRefresh
    @vite(['resources/js/admin.jsx'])
    @inertiaHead
    {{-- Extension admin styles/scripts (admin_enqueue_scripts) & admin_head --}}
    @if (\App\Sdk\Site::installed() && auth()->check())
        {!! \App\Sdk\Asset::head('admin') !!}
    @endif
</head>
<body class="font-sans antialiased bg-slate-100 text-slate-900">
    @cmsInertia
    @if (\App\Sdk\Site::installed() && auth()->check())
        {!! \App\Sdk\Asset::footer('admin') !!}
    @endif
</body>
</html>
