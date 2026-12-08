<?php

declare(strict_types=1);

namespace Sunrice\Account\Mail;

/**
 * What frames every email (the account emails, and the store emails of
 * plugins that use the same layout): the brand at the top (a logo, else
 * the name), the accent color of the top bar, buttons and links, and the
 * footer (lines such as the address and contacts, then links).
 *
 * `Account::mail()->frame($lang)` gives the one in use: the panel's
 * mail brand (Panel::mailBrand()) and the site's links, then what
 * plugins changed with `Account::mail()->extend()`.
 *
 * @api
 */
final readonly class MailFrame
{
    /** The accent when none is set: the ink of the text. */
    public const INK = '#1b1b1b';

    /**
     * @param  string|null  $logo  an absolute URL of a PNG, JPEG or GIF (never an SVG); null: the name in text
     * @param  int|null  $logoWidth  the size it's shown at, in CSS pixels
     * @param  string  $color  the accent (#rrggbb)
     * @param  list<string>  $lines  footer lines under the name (an address, "WhatsApp +62… · hello@…")
     * @param  list<array{label: string, url: string}>  $links  footer links (Shop, My account)
     * @param  string|null  $timezone  the zone dates in emails are written in (null: app.timezone)
     */
    public function __construct(
        public string $name,
        public string $url,
        public ?string $logo = null,
        public ?int $logoWidth = null,
        public ?int $logoHeight = null,
        public string $color = self::INK,
        public array $lines = [],
        public array $links = [],
        public ?string $timezone = null,
    ) {}

    /**
     * A copy with some values changed: `$frame->with(color: '#6d6059', lines: [...])`.
     *
     * @param  array<array-key, mixed>|null  $lines  footer lines (empty ones are dropped)
     * @param  array<array-key, mixed>|null  $links  footer links, each `['label' => …, 'url' => …]`
     */
    public function with(
        ?string $name = null,
        ?string $url = null,
        ?string $logo = null,
        ?int $logoWidth = null,
        ?int $logoHeight = null,
        ?string $color = null,
        ?array $lines = null,
        ?array $links = null,
        ?string $timezone = null,
    ): self {
        $logoChanged = $logo !== null;

        return new self(
            $name ?? $this->name,
            $url ?? $this->url,
            $logoChanged ? $logo : $this->logo,
            $logoChanged ? $logoWidth : ($logoWidth ?? $this->logoWidth),
            $logoChanged ? $logoHeight : ($logoHeight ?? $this->logoHeight),
            $color !== null && self::isColor($color) ? strtolower($color) : $this->color,
            $lines !== null ? array_values(array_filter(array_map(fn (mixed $line): string => is_scalar($line) ? trim((string) $line) : '', $lines), fn (string $line): bool => $line !== '')) : $this->lines,
            $links !== null ? self::cleanLinks($links) : $this->links,
            $timezone !== null && in_array($timezone, timezone_identifiers_list(), true) ? $timezone : $this->timezone,
        );
    }

    /** The same frame without a logo: the name in text. */
    public function withoutLogo(): self
    {
        return new self($this->name, $this->url, null, null, null, $this->color, $this->lines, $this->links, $this->timezone);
    }

    /** The zone dates are written in: the frame's, else app.timezone, else UTC. */
    public function zone(): string
    {
        $zone = $this->timezone ?? config('app.timezone');

        return is_string($zone) && $zone !== '' ? $zone : 'UTC';
    }

    /** Text on the accent (a button's label): white, or ink on a light accent. */
    public function onColor(): string
    {
        return self::luminance($this->color) > 0.45 ? self::INK : '#ffffff';
    }

    /** The color of links in the text: the accent, or ink when the accent is too light to read. */
    public function linkColor(): string
    {
        return self::luminance($this->color) > 0.45 ? self::INK : $this->color;
    }

    /** Whether the accent is so dark that, on a dark background (dark mode), buttons turn light. */
    public function isDark(): bool
    {
        return self::luminance($this->color) < 0.03;
    }

    public static function isColor(string $color): bool
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1;
    }

    /** Relative luminance (WCAG) of #rrggbb, 0 (black) to 1 (white). */
    public static function luminance(string $color): float
    {
        if (! self::isColor($color)) {
            return 0.0;
        }
        $channel = function (string $hex): float {
            $c = hexdec($hex) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel(substr($color, 1, 2)) + 0.7152 * $channel(substr($color, 3, 2)) + 0.0722 * $channel(substr($color, 5, 2));
    }

    /**
     * @param  array<array-key, mixed>  $links
     * @return list<array{label: string, url: string}>
     */
    private static function cleanLinks(array $links): array
    {
        $clean = [];
        foreach ($links as $link) {
            if (is_array($link) && is_string($link['label'] ?? null) && is_string($link['url'] ?? null) && trim($link['label']) !== '' && $link['url'] !== '') {
                $clean[] = ['label' => trim($link['label']), 'url' => $link['url']];
            }
        }

        return $clean;
    }
}
