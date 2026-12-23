{{--
    The minimal site layout account pages use on a site without the CMS, unless the app names its own
    (sunrice-account.layout). With the CMS: layouts/site.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \Sunrice\Account\Support\Locales::dir() }}" class="account-site">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ implode(' | ', array_filter([$seoTitle ?? null, config('app.name')])) }}</title>
    @if (request()->attributes->get(\Sunrice\Account\Http\Middleware\NoIndex::ATTRIBUTE))
        <meta name="robots" content="noindex, nofollow">
    @endif
    @stack('head')
</head>
<body class="account-body">
    <main class="account-main">
        @yield('content')
    </main>
    @stack('scripts')
</body>
</html>
