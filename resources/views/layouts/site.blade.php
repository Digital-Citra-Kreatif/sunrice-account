{{--
    The minimal site layout account pages use on a site with the CMS that has no layout
    (sunrice-account.layout, by default the CMS's cms.layout). Without the CMS: layouts/plain.
    `optimize` compiles this view there too, so what is the CMS's is named at run time only:
    dynamic components and the helper, never <x-sunrice-cms::…> or @bodyClass.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \Sunrice\Account\Support\Locales::dir() }}" class="account-site">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-dynamic-component component="sunrice-cms::seo" :default-title="$seoTitle ?? null" :noindex="(bool) request()->attributes->get(\Sunrice\Account\Http\Middleware\NoIndex::ATTRIBUTE)" />
    @stack('head')
    <x-dynamic-component component="sunrice-cms::code" place="head" />
</head>
<body class="{{ cms_body_class('account-body') }}">
    <x-dynamic-component component="sunrice-cms::code" place="body-start" />
    <main class="account-main">
        @yield('content')
    </main>
    @stack('scripts')
    <x-dynamic-component component="sunrice-cms::code" place="body-end" />
</body>
</html>
