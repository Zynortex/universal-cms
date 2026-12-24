{{--
    The frame of every page. Only this file is really necessary: everything the theme does not have
    (404, menus, the language switcher) is taken from the "default" theme.
--}}
@php($siteName = cms_setting('site_name', config('app.name')))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    {{-- Encoding, title, description and the tags of modules, for example SEO. --}}
    @include('theme::partials.head')
    {{-- theme_asset() adds the version of the file, so a changed style is never taken from the browser cache. --}}
    <link rel="stylesheet" href="{{ theme_asset('style.css') }}">
    @stack('head')
</head>
<body>
    {{-- Texts of the theme itself: lang/{language}/site.php, the namespace is "theme-" and the name of the theme. --}}
    <a class="skip" href="#content">{{ __('theme-workshop::site.skip') }}</a>

    <header class="top">
        <a class="logo" href="{{ url('/') }}">{{ $siteName }}</a>
        {{-- The owner edits the menus in Site → Menus. Their places are listed in theme.json. --}}
        @include('theme::partials.menu', ['items' => cms_menu('main'), 'class' => 'main-menu'])
        {{-- These two print nothing until the Search module or a second language is switched on. --}}
        @includeIf('search::form')
        @include('theme::partials.languages')
    </header>

    <main id="content">
        @yield('content')
    </main>

    <footer class="bottom">
        @include('theme::partials.menu', ['items' => cms_menu('footer'), 'class' => 'footer-menu'])
        <p>© {{ date('Y') }} {{ $siteName }}</p>
    </footer>
</body>
</html>
