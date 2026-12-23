<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Sunrice\Account\Http\Middleware\NoIndex;
use Sunrice\Account\View\Layout;
use Sunrice\Cms\Settings\CodeSettings;

it('uses the package\'s own site layout when the site has none', function () {
    expect(Layout::site())->toBe('account::layouts.site')
        ->and(Layout::view('dashboard'))->toBe('account::dashboard');
});

it('has the CMS\'s SEO tags, body classes and site code in its own site layout', function () {
    app(CodeSettings::class)->fill(['head' => '<i>head</i>', 'bodyStart' => '<i>start</i>', 'bodyEnd' => '<i>end</i>'])->save();

    // Written with the CMS's own components and directive: what the layout, which names them at run time, must equal.
    $cms = Blade::render(<<<'BLADE'
        <x-sunrice-cms::seo :default-title="$seoTitle" :noindex="true" />
        @@
        <x-sunrice-cms::code place="head" />
        @@
        <body @bodyClass('account-body')>
        @@
        <x-sunrice-cms::code place="body-start" />
        @@
        <x-sunrice-cms::code place="body-end" />
        BLADE, ['seoTitle' => 'Yours & mine']);
    request()->attributes->set(NoIndex::ATTRIBUTE, true);
    $layout = view('account::layouts.site', ['seoTitle' => 'Yours & mine'])->render();

    expect($cms)->toContain('Yours &amp; mine', 'noindex', 'account-body', '<i>head</i>', '<i>start</i>', '<i>end</i>');
    $layoutFrom = 0;
    foreach (array_map(trim(...), explode('@@', $cms)) as $part) {
        $at = strpos($layout, $part, $layoutFrom);
        expect($at)->not->toBeFalse("The layout lacks, or has out of order: {$part}");
        $layoutFrom = (int) $at + strlen($part);
    }
});

it('uses the app\'s copies of account views and its site layout', function () {
    $dir = sys_get_temp_dir().'/account-views-'.bin2hex(random_bytes(4));
    foreach (['vendor/account', 'account', 'site'] as $folder) {
        (new Filesystem)->ensureDirectoryExists("{$dir}/{$folder}");
    }
    file_put_contents("{$dir}/vendor/account/dashboard.blade.php", "@extends(\\Sunrice\\Account\\View\\Layout::site())\n@section('content')Our own dashboard @endsection");
    // The app's own account/ views are its own business: never taken for the package's.
    file_put_contents("{$dir}/account/dashboard.blade.php", 'Not for the account package');
    file_put_contents("{$dir}/site/layout.blade.php", '<html><body class="our-site">@yield(\'content\')</body></html>');
    View::addLocation($dir);
    // As Laravel does for resources/views/vendor/account/.
    View::prependNamespace('account', "{$dir}/vendor/account");
    config(['sunrice-account.layout' => 'site.layout']);

    try {
        expect(Layout::view('dashboard'))->toBe('account::dashboard')
            ->and(Layout::site())->toBe('site.layout');

        $this->actingAs(siteUser(), 'account');
        $this->get('/account')->assertOk()->assertSee('our-site')->assertSee('Our own dashboard');
    } finally {
        (new Filesystem)->deleteDirectory($dir);
    }
});

it('styles the account pages in its own layout, with the site\'s nonce', function () {
    $this->get('/account/login')->assertOk()->assertSee('<style nonce=', false)->assertSee('.account-auth', false);
});

it('pushes its styles to a theme\'s layout, unless the theme styles the pages itself', function () {
    $dir = sys_get_temp_dir().'/account-views-'.bin2hex(random_bytes(4));
    (new Filesystem)->ensureDirectoryExists("{$dir}/site");
    file_put_contents("{$dir}/site/layout.blade.php", '<html><head>@stack(\'head\')</head><body>@yield(\'content\')</body></html>');
    View::addLocation($dir);
    config(['sunrice-account.layout' => 'site.layout']);

    try {
        $html = (string) $this->get('/account/login')->assertOk()->getContent();
        expect(substr_count($html, '<style nonce='))->toBe(1)->and($html)->toContain('.account-auth {');

        config(['sunrice-account.styles' => false]);
        $this->get('/account/login')->assertOk()->assertDontSee('.account-auth {', false);
    } finally {
        (new Filesystem)->deleteDirectory($dir);
    }
});

it('sets the account colours for any layout, so a theme\'s pages are styled too', function () {
    $css = view('account::partials.styles')->render();

    expect($css)->toContain(':where(:root) {')->toContain('--account-fg:')->toContain('--account-accent:')
        ->and($css)->not->toContain('.account-site { color-scheme: light dark; --account-fg');
});
