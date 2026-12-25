<?php

declare(strict_types=1);

namespace Sunrice\Account\Mail;

use Closure;
use Illuminate\Support\Facades\Route;
use Sunrice\Account\Routing\AccountRoutes;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Support\AppUrl;
use Throwable;

/**
 * The emails' frame (`Account::mail()`): the brand, accent and footer every
 * email shows, and where staff emails send staff to see an account.
 * A plugin changes the frame (a store's logo, brand color, address and
 * contacts, its shop links) in its service provider:
 *
 *     Account::mail()->extend(fn (MailFrame $frame, string $lang): MailFrame => $frame->with(color: '#6d6059'));
 *     Account::mail()->accountUrlUsing(fn (int $userId): ?string => route('…customers.show', …));
 *
 * @api
 */
final class MailFrames
{
    /** @var list<Closure(MailFrame, string): MailFrame> */
    private array $extenders = [];

    /** @var (Closure(int): ?string)|null */
    private ?Closure $accountUrl = null;

    /** @param  Closure(MailFrame, string): MailFrame  $extend  gets the frame so far and the email's language */
    public function extend(Closure $extend): void
    {
        $this->extenders[] = $extend;
    }

    /** @param  Closure(int): ?string  $resolve  the admin page of an account (a user id), or null for the default */
    public function accountUrlUsing(Closure $resolve): void
    {
        $this->accountUrl = $resolve;
    }

    /** The frame for an email in a language (null: the app's). */
    public function frame(?string $lang = null): MailFrame
    {
        $lang ??= app()->getLocale();
        $brand = app(Panel::class)->mailBrand();
        $frame = new MailFrame($brand->name, self::home(), $brand->logo, $brand->width, $brand->height, links: self::defaultLinks($lang));
        foreach ($this->extenders as $extend) {
            try {
                $frame = $extend($frame, $lang);
            } catch (Throwable $e) {
                // An email still goes out with the frame so far.
                report($e);
            }
        }

        // Sent while a visitor registers or signs in: on APP_URL, a plugin's links too, not the request's host.
        return $frame->with(
            url: AppUrl::url($frame->url),
            links: array_map(fn (array $link): array => ['label' => $link['label'], 'url' => AppUrl::url($link['url'])], $frame->links),
        );
    }

    /** Where a staff email sends staff to see an account: a plugin's page, else Administration → Accounts. */
    public function accountUrl(int $userId): ?string
    {
        if ($this->accountUrl !== null) {
            try {
                $url = ($this->accountUrl)($userId);
                if (is_string($url) && $url !== '') {
                    return AppUrl::url($url);
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return Route::has('sunrice.admin.account.accounts.edit') ? AppUrl::route('sunrice.admin.account.accounts.edit', ['record' => $userId]) : null;
    }

    private static function home(): string
    {
        $url = config('app.url');

        return is_string($url) && $url !== '' ? rtrim($url, '/') : url('/');
    }

    /** @return list<array{label: string, url: string}> */
    private static function defaultLinks(string $lang): array
    {
        $links = [['label' => self::word('website', $lang), 'url' => self::home()]];
        try {
            $links[] = ['label' => self::word('account', $lang), 'url' => AccountRoutes::url('sunrice.account.dashboard', [], $lang)];
        } catch (Throwable) {
            // Routes not registered yet (a console command early on): the site link alone.
        }

        return $links;
    }

    private static function word(string $key, string $lang): string
    {
        $text = __('account::emails.frame.'.$key, [], $lang);

        return is_string($text) ? $text : $key;
    }
}
