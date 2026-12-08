<?php

declare(strict_types=1);

namespace Sunrice\Account\Mail;

use Illuminate\Mail\Markdown;
use Illuminate\View\FileViewFinder;

/**
 * Which part of a Markdown email a view is rendering. Laravel renders the
 * same view twice: once for HTML (the `mail` components from html/) and
 * once for the plain-text part (from text/). The `x-sunrice-mail::`
 * components write plain lines in the text part.
 *
 * @api
 */
final class MailPart
{
    public static function isText(): bool
    {
        $finder = app('view')->getFinder();
        $paths = $finder instanceof FileViewFinder ? ($finder->getHints()['mail'] ?? []) : [];
        $first = $paths !== [] ? reset($paths) : '';
        $first = is_string($first) ? $first : '';

        return str_ends_with(rtrim(str_replace('\\', '/', $first), '/'), '/text');
    }

    /** Markdown as plain text: emphasis dropped, a link as "text (url)" (its address alone when they're the same). */
    public static function plain(string $markdown): string
    {
        $html = (string) Markdown::parse(trim($markdown));
        $html = (string) preg_replace_callback('#<a [^>]*href="([^"]*)"[^>]*>(.*?)</a>#s', function (array $m): string {
            $url = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
            $label = trim(strip_tags($m[2]));

            return $label === '' || html_entity_decode($label, ENT_QUOTES, 'UTF-8') === $url ? $url : $label.' ('.$url.')';
        }, $html);
        $html = (string) preg_replace(['#<br\s*/?>#i', '#</(p|div|li|h[1-6])>#i'], ["\n", "\n"], $html);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
    }

    /** HTML on one line: inside Markdown, a blank line or an indented line would end (or break) an HTML block. */
    public static function oneLine(string $html): string
    {
        return trim((string) preg_replace('/\s*\R\s*/', ' ', $html));
    }
}
