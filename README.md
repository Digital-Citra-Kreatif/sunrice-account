# Sunrice Account

Site accounts for [Sunrice](https://github.com/Digital-Citra-Kreatif/sunrice): registration,
sign-in (password, emailed code, Google), password reset, email verification, a My Account area
other plugins extend, account emails to members and staff, roles and an account settings page.
Sunrice Commerce builds its customer accounts on it.

Requirements: PHP 8.4+, Laravel 13, `sunrice/admin` 0.8.22+. The CMS (`sunrice/cms`, the same version) is optional:
see [With and without the CMS](docs/index.md#with-and-without-the-cms).

> Phase 1 of [PLAN.md](PLAN.md) (this package) is built. Phase 2 moves Sunrice Commerce onto it.

## Installation

```bash
composer require sunrice/account
php artisan sunrice:install --plugins   # adds AccountPlugin to your panel provider
php artisan account:install             # migrations, the `member` role, then the checks
```

Or add the plugin by hand in your panel provider (on a site with the CMS, beside `CmsPlugin`):

```php
use Sunrice\Account\AccountPlugin;
use Sunrice\Account\Admin\AccountUserResource;

$panel->userResource(AccountUserResource::class) // Users lists staff only; accounts are in Administration → Accounts
    ->plugin(AccountPlugin::make());
```

Your user model needs spatie/laravel-permission's `HasRoles` (as Sunrice's does) and `Notifiable`.
`php artisan account:check` says whether the app has everything accounts need.

## Configuring and overriding

Most settings are in the admin, **Settings → Accounts**. Nothing needs publishing; publish only
what you change:

```bash
php artisan vendor:publish --tag=sunrice-account-config        # config/sunrice-account.php
php artisan vendor:publish --tag=sunrice-account-views         # resources/views/vendor/account/
php artisan vendor:publish --tag=sunrice-account-translations  # lang/vendor/account/<locale>/
```

Delete the published views and translation lines you don't change, so they keep getting the
package's fixes. To restyle the account pages, set the `--account-*` CSS tokens on your theme's
`:root`, or turn the package's CSS off with `SUNRICE_ACCOUNT_STYLES=false`. See
[Views and layout](docs/index.md#views-and-layout),
[Restyling the account pages](docs/index.md#restyling-the-account-pages) and
[Form errors](docs/index.md#form-errors).

## Upgrading

Every release's **Upgrading** note in [CHANGELOG.md](CHANGELOG.md) says what to do. 0.3.0 is
breaking: sign-in, throttle, verification and Google errors are under `auth`, not `email`.

Developer docs: [docs/](docs/index.md), also shown in the admin under Help → Developer docs.
