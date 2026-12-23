<?php

declare(strict_types=1);

namespace Sunrice\Account\Support;

use Sunrice\Admin\Support\PanelLocale;
use Sunrice\Cms\Support\Locales as CmsLocales;

/**
 * The site's languages: the CMS's (Settings → Languages) when the site
 * runs on it, else one, the app's own (config app.locale), at addresses
 * without a prefix.
 *
 * @internal
 */
final class Locales
{
    /** The app's language as configured: app.locale itself follows app()->setLocale(), which the admin calls for each user. */
    public const APP_LOCALE = 'sunrice-account.app_locale';

    /** The main language. */
    public static function default(): string
    {
        return Cms::registered() ? CmsLocales::default() : config()->string(self::APP_LOCALE);
    }

    public static function has(string $locale): bool
    {
        return array_key_exists($locale, self::names());
    }

    /** @return non-empty-array<string, string> code => name, the main one first */
    public static function names(): array
    {
        if (Cms::registered()) {
            return CmsLocales::names();
        }
        $locale = self::default();

        return [$locale => PanelLocale::available()[$locale] ?? $locale];
    }

    /** What the language's addresses start with: '' or '/en'. */
    public static function prefix(string $locale): string
    {
        return Cms::registered() ? CmsLocales::prefix($locale) : '';
    }

    /** @return array<string, string> code => first address segment, '' for the language at the plain addresses */
    public static function segments(): array
    {
        return Cms::registered() ? CmsLocales::segments() : [self::default() => ''];
    }

    /**
     * The language of a path, and the path without its prefix. Without the
     * CMS, the language the request is in already: an app that picks it in
     * its own middleware keeps its pick.
     *
     * @return array{0: string, 1: string}
     */
    public static function split(string $path): array
    {
        if (Cms::registered()) {
            [$locale, $rest] = CmsLocales::split($path);

            return [$locale, $rest];
        }

        return [app()->getLocale(), '/'.trim($path, '/')];
    }

    /** The direction the current language is written in: 'ltr' or 'rtl'. */
    public static function dir(): string
    {
        return Cms::registered() ? CmsLocales::dir() : PanelLocale::direction(app()->getLocale());
    }
}
