# Accounts

`sunrice/account` gives the site accounts of its own, kept apart from the admin: people register
and sign in on the site, and a site sign-in never opens the admin.

## Installing and checking

```bash
composer require sunrice/account
php artisan sunrice:install --plugins   # adds AccountPlugin to your panel provider
php artisan account:install
```

| Command | |
| --- | --- |
| `account:install` | Runs the migrations (and with them the permissions), creates the default roles (`member`), then checks what accounts need. Safe to run again |
| `account:check` | Only checks. Exit code 1 when something is broken, so a deploy script can stop on it; warnings don't fail it |

`sunrice:install` ends with the same checks' warnings (the `account.checks` install step).

| Check | Broken (fails) | Worth a look (warns) |
| --- | --- | --- |
| User model | It lacks spatie's `HasRoles` or Laravel's `Notifiable` | |
| Tables | The users table lacks `name`, `email`, `password`, `email_verified_at` or `remember_token`; the account tables aren't migrated | |
| Roles of new accounts | One of them isn't given, because it is the super admin role or has staff permissions (with how many registered accounts already have it) | One of them doesn't exist yet |
| Sign in with Google | | On, without credentials |
| Email | | The mailer is `log` or `array`, or isn't set up: no verification link, password link or code arrives |
| Guard | | The site shares the admin's guard |

The checks only look: nothing is changed or sent. In code, `Sunrice\Account\Health\AccountHealth`
gives them (`checks()`, `problems()`, `healthy()`), each a `Check` with a `key`, `label`, `status`
(`ok`, `warning`, `error`) and `message`: for a status page of your own.

### With and without the CMS

Accounts need `sunrice/admin` only. They use the CMS when `CmsPlugin` is on the panel; the package being
installed isn't enough. The order you add the plugins in doesn't matter: the panel registers the CMS
first, then accounts, then plugins built on them.

| | With the CMS | Without |
| --- | --- | --- |
| Languages | Settings → Languages, each at its own address (`/en/account`) | One, the app's `app.locale`, at `/account`. A locale your own `web` middleware sets is kept for the page |
| Right to left | `sunrice-cms.rtl_locales` | `sunrice-admin.rtl_locales` |
| Layout | `cms.layout`, else `account::layouts.site` | `account::layouts.plain`, or your own: `'layout' => 'layouts.app'` in `config/sunrice-account.php` |
| Page cache | Account pages and signed-in visitors are left out | None |

`php artisan optimize` compiles every view, the layout for the CMS too, with or without the CMS. In your
own copy of `layouts/site.blade.php`, name the CMS's components with `<x-dynamic-component>` as the
package's does if the app has to run without the CMS.

Registration, every way to sign in, verification, passwords, the profile, emails, spam protection and
the admin screens are the same.

### Publishing config, views and translations

Nothing needs publishing: the migrations run from the package, and the defaults work. Publish only
what you change:

| Tag | Copies | Then |
| --- | --- | --- |
| `sunrice-account-config` | `config/sunrice-account.php` | Keys added in later versions still reach your copy, so it never needs publishing again |
| `sunrice-account-views` | every view, to `resources/views/vendor/account/` | Delete the copies you don't change, so they keep getting the package's fixes. See [Views and layout](#views-and-layout) |
| `sunrice-account-translations` | `lang/en` and `lang/id`, to `lang/vendor/account/` | Your copy's lines replace the package's one by one: keep only the lines you change. See [Form errors](#form-errors) |

```bash
php artisan vendor:publish --tag=sunrice-account-config
```

After an update, read the **Upgrading** note in the package's `CHANGELOG.md`: it says which
published views and translations to start again from.

## The guard

Accounts sign in on the `account` session guard (`sunrice-account.auth.guard`). Unless
`config/auth.php` defines that guard, it is added on the user provider of the panel's guard
(`$panel->guard()`, `web` by default): accounts and staff are rows of the same users table, with
separate sessions. Members have no admin permissions, and the admin requires `sunrice.access`, so
they never get in.

Staff and an account can be signed in in one browser session. Each guard has its own sign-in time
there, so ending one's sign-ins ("Sign out everywhere", a new password) ends only theirs, whatever the
other does next. The account's is under the session key `sunrice.logins_at.{guard}`, the admin's under
`AccountGuard::LOGIN_AT`. `AccountGuard::sessionAllowed()` is about the admin's: put your own pages for
accounts behind `sunrice.account.auth`, which checks the account's.

Setting `sunrice-account.auth.guard` to the panel's guard shares one session between the site and
the admin. `SiteGuard::sharesPanelGuard()` tells you when that's the case.

```php
use Sunrice\Account\Facades\Account;

Account::guard();          // "account"
Account::user();           // the account signed in on the site, or null
Account::profile($user);   // its Profile (created on first need)
```

## Settings

**Settings → Accounts** (`/admin/settings/accounts`, permission `account.settings.accounts`) is a
panel settings section, `Sunrice\Account\Settings\AccountSettings`, in four parts: General,
Sign-in, Announcement and Emails. AI agents read and change it with the panel's settings tools.
Read it anywhere with `Account::settings()`; your code (a seeder) saves it like any settings:

```php
Account::settings()->registration;           // true
Account::settings()->roles();                // ['member']
Account::settings()->fill(['verifyEmail' => false])->save();
```

| Setting | Default | |
| --- | --- | --- |
| `registration` | `true` | Visitors can create an account |
| `revealExistingEmail` | `false` | Registering with an email that has an account says so, with Sign in and reset links, instead of emailing its owner: see [An email that already has an account](#an-email-that-already-has-an-account) |
| `verifyEmail` | `true` | New accounts confirm their email before signing in |
| `defaultRoles` | `['member']` | Roles new accounts get: only roles without staff permissions, see [Roles of new accounts](#roles-of-new-accounts) |
| `path` | `''` | The account address prefix, over `paths.prefix`. Saving a new one clears the route cache |
| `phone` | `'optional'` | The phone number at registration: `off`, `optional` or `required` |
| `marketingConsent` | `true` | Offer the "news and offers" checkbox |
| `termsUrl` | `''` | A terms page to agree to at registration (a site path or a full URL) |
| `redirectAfterLogin` | `''` | A site path to go to after signing in (else My Account) |
| `deletionRequests` | `true` | Accounts can ask to be deleted from their profile page |
| `loginCode` | `true` | Offer sign-in with an emailed code, which also creates the account of a new address while visitors can register |
| `codeMinutes` | `10` | How long a sign-in code works (1–60 minutes) |
| `googleLogin` | `false` | Offer sign-in with Google (refused until the credentials are set) |
| `announcement`, `announcementPosition` | off, `above` | An announcement in My Account: `tab`, `above` or `below` |
| `announcementTitle`, `announcementMessage` | `''` | Its title and message in the main language |
| `announcementTitles`, `announcementMessages` | `''` | In the other languages, as "code: text" lines |
| `welcomeEmail`, `welcomeSubject`… | on, `''` | The emails: see [Emails](#emails) |

Texts in several languages are kept as "code: text" lines (the panel's `Pairs` field):
`AccountSettings::line($settings->welcomeSubject, 'en')` gives one language's.

### Showing the settings on your plugin's page

A plugin with a settings page of its own (commerce's Settings → Store) can show the account
settings there, so there are never two places for them. In its `register()`:

```php
Account::settingsShownBy('shop');   // Settings → Accounts leaves the menu (its page is not found)
```

Then draw the form on your page with the panel's `SettingsFields`, and save it with `SaveSettings`,
checked exactly as Settings → Accounts checks it:

```php
use Sunrice\Account\Settings\AccountSettings;
use Sunrice\Admin\Settings\SettingsFields;

$fields = SettingsFields::make(AccountSettings::class, AccountSettings::form(new Form));
// edit(): ['accounts' => $fields->props()], drawn with FormSections from @imajiner/admin-sdk/ui
// update():
app(SaveSettings::class)->handle(app(AccountSettings::class), $fields->validate($request->input('accounts', [])));
```

`AccountSettings::sections()` gives the form's parts by key (`general`, `sign-in`,
`announcement`, `emails`) to show them in different places. Give the fields to AI agents with
`Panel::settingsPage(..., fields: fn () => $fields)`, and guard your page with your own permission.

## Profiles

`account_profiles` holds what an account has beside the users table: `phone`, `locale`,
`accepts_marketing` and `marketing_consent_at`, `password_set` (false for accounts made without a
password until they set one), `deletion_requested_at`, and `meta`, where plugins keep what they
add, under their own key:

```php
$profile = Account::profile($user);
$profile->metaValue('shop.tax_id');
```

## Roles and permissions

| | |
| --- | --- |
| `member` role | Given to new accounts. No admin permissions. Created by `php artisan sunrice:roles` |
| `account.settings.accounts` | Edit Settings → Accounts (a privileged permission) |
| `account.accounts.view`, `.update` | Open Administration → Accounts; change an account, email a password link, mark an address verified, end sessions, dismiss a deletion request |
| `account.accounts.delete`, `.export` | Remove an account's personal data; export the list as CSV (privileged permissions) |

`Account::roles($user)` gives the names of an account's roles (on the panel's guard), sorted: what a
plugin checks to let only some accounts in.

## Accounts in the admin

**Administration → Accounts** lists the site's accounts: every user who doesn't open the admin. The
users table is shared with staff, and `Sunrice\Account\Admin\Accounts` tells them apart. Staff
have a role that opens the admin (the super admin's, or one with `sunrice.access`) or that
permission itself; everyone else is an account.

```php
use Sunrice\Account\Admin\Accounts;

Accounts::isStaff($user);              // opens the admin
Accounts::accounts(User::query());     // site accounts, without those whose personal data was removed
Accounts::staff(User::query());
```

| On the screen | |
| --- | --- |
| The list | Name, email, roles, whether the address is verified, whether the account asked to be deleted; search, filters for each, CSV export |
| Editing | Name, email (in lower case; it isn't sent for verification again), phone and roles. Only roles that don't open the admin are offered, and only those the staff member may give out |
| Email a password link | The reset email, in the account's language |
| Mark email as verified | For an address staff know is theirs. The welcome email goes out as it does after the link |
| Sign out everywhere | Ends the account's sessions |
| Dismiss the deletion request | The data stays; the account can ask again |
| Remove personal data… | See below. One account or the selected ones |

There is no "New account": accounts are made on the site. Staff are never reachable here.

**Users with staff only.** A plugin can't change the panel's Users screen, so your panel provider
chooses the one this package ships. Without it, Users lists site accounts too:

```php
use Sunrice\Account\Admin\AccountUserResource;

$panel->userResource(AccountUserResource::class)->plugin(AccountPlugin::make());
```

It lists staff, and users without a role who never registered on the site (someone just created
there, until their roles are chosen). Extend it to change its form or list.

### Removing an account's personal data

Nothing in the admin deletes a user row: orders, comments and logs point at it. **Remove personal
data…** (`Profiles\Actions\AnonymizeAccount`, needs `account.accounts.delete`) leaves the row and
takes the person out of it, for good:

- the name becomes "Deleted account" and the email `deleted-{id}-{random}@invalid.local`;
- the password becomes a random one, and the address is unverified;
- phone, language, marketing consent and plugins' profile fields (`meta`) are cleared;
- roles, Google links, sign-in codes and password reset links are deleted, and sessions end;
- the account leaves Administration → Accounts (`account_profiles.anonymized_at`).

Staff are refused (they are managed in Users). Your plugin clears what it keeps about the person
in a listener of `Sunrice\Account\Events\Anonymized` (`$user`, `$profile`, and `$email`: the
address the account had, to find records kept by email). It is dispatched inside the transaction,
so a listener that throws undoes the removal.

```php
Event::listen(Anonymized::class, function (Anonymized $event) {
    Order::query()->where('user_id', $event->user->getAuthIdentifier())->orWhere('email', $event->email)
        ->update(['customer_name' => 'Deleted account', 'email' => null, 'shipping_address' => null]);
});
```

### Your plugin's cards beside an account

`Account::adminCard()` adds the panel's cards beside an account's form: what your plugin knows
about it. The closure gets the account and the staff member looking (check their permissions), and
gives a card, several or null. It runs once per page, so load what it shows there.

```php
use Sunrice\Admin\Support\Card;

Account::adminCard(fn (Model $account, Authorizable $viewer) => $viewer->can('shop.orders.view')
    ? Card::make('Orders')->rows(['Orders' => Order::query()->where('user_id', $account->getKey())->count()])
        ->link('All orders', route('shop.orders.index', ['customer' => $account->getKey()]))
    : null);
```

## Pages and routes

Account pages live under the account prefix: `/account` (`sunrice-account.paths.prefix`, or Settings
→ Accounts' `path`), in every language of a site with the CMS, like its pages: `/account`
in the language at the plain addresses, `/en/account` in English. Route names are `sunrice.account.*`
(prefixed, so they never take over an app's own `account.*` routes),
with `.locale` for the other languages, so build addresses with `Account::url()`:

```php
Account::url('sunrice.account.dashboard');                 // in the current language
Account::url('sunrice.account.dashboard', locale: 'en');   // http://example.test/en/account
```

Add your plugin's pages under the prefix with `Account::routes()`, from your service provider or
plugin. They're for signed-in accounts unless you pass `signedIn: false`, they're `noindex`, and
the page cache never keeps them:

```php
use Illuminate\Support\Facades\Route;
use Sunrice\Account\Facades\Account;

Account::routes(function (string $suffix) {
    Route::get('orders', OrdersController::class)->name('shop.account.orders'.$suffix);
});
```

Routes of your own elsewhere can use `AccountRoutes::localized(fn (string $suffix) => ...)` for the
same languages, and the middleware:

| Middleware | |
| --- | --- |
| `sunrice.account.auth` | Signed-in accounts only. Guests go to the sign-in page (`sunrice.account.login`) and come back |
| `sunrice.account.guest` | Guests only (sign in, register); signed-in accounts go to My Account |
| `sunrice.account.noindex` | `X-Robots-Tag: noindex`, `Cache-Control: private, no-store`, and the layout's robots tag |
| `sunrice.account.verified` | After `sunrice.account.auth`: a verified email while verification is required; others are sent a link and the verify page, which says where it went and can send it again |

**Coming back after signing in.** Whichever way someone signs in or registers (password, code,
Google, the verification link, even opened in another browser), they land where they were going:

- a page behind `sunrice.account.auth`, or one that called `Account::redirectToSignIn()`, is noted;
- a link made with `Account::signInUrl($returnTo)` or `Account::registerUrl($returnTo)` carries
  `?return=`; without an argument it comes back to the page it is on. Someone already signed in
  who follows it goes straight on;
- only addresses of this site are followed.

```blade
<a href="{{ Account::signInUrl() }}">Sign in</a>
<a href="{{ Account::signInUrl('/checkout') }}">Sign in to check out</a>
```

To send a guest to sign in from a page of your own (a members-only page), return
`Account::redirectToSignIn()`: once signed in they come back to the page they asked for (or to the
`$returnTo` you pass: a path like `/checkout` or a URL of this site; anything else is ignored, so a
visitor's `?return=` can't send them to another site). To say above the forms why they are there, flash
`account.status`: the sign-in page shows it, in whichever language you pass.

```php
return Account::redirectToSignIn()->with('account.status', __('Sign in or register to accept the invitation.'));
```

A visitor signed in to an account always gets fresh pages from the CMS's page cache.

## Views and layout

Account pages extend the site's layout: `sunrice-account.layout` (by default the CMS's
`cms.layout`, `resources/views/cms/layout.blade.php`), or the package's minimal one when the site
has none (`account::layouts.site` with the CMS, `account::layouts.plain` without), which styles them (`account::partials.styles`: plain CSS for the `account-*` classes,
light and dark; a site's own layout styles them itself). Like it, they fill `@section('content')` and pass `$seoTitle`.

The signed-in area's own layout is `account::layout`; your pages extend it and fill
`@section('account')`:

```blade
@extends(\Sunrice\Account\View\Layout::view('layout'))

@section('account')
    <h1>Orders</h1>
@endsection
```

The pages push the package's CSS (plain, light and dark, for the `account-*` classes) to the
layout's `head` stack, once: give your layout `@stack('head')`. A theme that styles the account
pages itself turns it off with `sunrice-account.styles` (`SUNRICE_ACCOUNT_STYLES=false`); your own
pages under the account prefix can `@include(Layout::view('partials.push-styles'))` to get it.

To change an account view, publish the views (`php artisan vendor:publish
--tag=sunrice-account-views`) and edit your copy in `resources/views/vendor/account/`: an app's
`resources/views/vendor/account/dashboard.blade.php` is used before the package's `account::dashboard`
(Laravel's usual place for a package's views, so an app's own `resources/views/account/` is left alone).

### Restyling the account pages

The package's CSS reads `--account-*` custom properties. A theme sets its own on `:root` (or any
element above the pages) and the rest follows; or it styles the `account-*` classes itself with
`sunrice-account.styles` off.

| Token | Default | |
| --- | --- | --- |
| `--account-fg`, `--account-muted`, `--account-bg`, `--account-card`, `--account-line`, `--account-field-line` | zinc greys | Text, surfaces, borders |
| `--account-accent`, `--account-on-accent` | `#18181b`, `#fff` | Primary button, active menu item |
| `--account-danger` | `#b42318` | Error text, invalid borders. Keep it at AA (4.5:1) on `--account-card`, `--account-bg` and `--account-danger-bg` |
| `--account-danger-bg` | `#fef3f2` | The error banner's tint |
| `--account-danger-ring` | 16% of `--account-danger` | The soft ring around an invalid field |
| `--account-success`, `--account-success-bg` | `#15803d`, `#f0fdf4` | The status banner |
| `--account-focus-ring`, `--account-focus-offset` | `2px solid var(--account-accent)`, `2px` | The one focus ring (`:focus-visible`) for fields, buttons, links and checkboxes. Focus doesn't change a field's border |
| `--account-error-icon` | a circled "!" (SVG) | Masked in `currentColor` before `.account-field__error` and `.account-message--error`; `none` hides it |
| `--account-card-padding` | `32px` (`24px` up to 720px wide) | The sign-in cards' padding |
| `--account-title-size` | `1.5rem` | The cards' one heading size |
| `--account-title-gap` | `8px` | Heading to intro |
| `--account-intro-gap` | `24px` | Intro (or heading) to the form or messages; around "or" |
| `--account-label-gap` | `8px` | Label to input |
| `--account-error-gap` | `4px` | Input to its help, and help to its error |
| `--account-field-gap` | `20px` | Between fields; a banner to the form |
| `--account-button-gap` | `24px` | Before the primary button |
| `--account-links-gap` | `16px` | Before the links under a card's form |
| `--account-card-width` | `26rem` | The sign-in card's maximum width |
| `--account-page-space` | `clamp(2rem, 5vw, 3rem)` | Room above and below the card and the My Account grid. A layout adds none of its own, so nothing doubles |
| `--account-edge` | `1rem` | The card's minimum distance from the screen edges on narrow screens |
| `--account-touch` | `44px` | Minimum height of buttons, fields, checkbox rows, the sign-in tabs and the menu links |

The classes: `.account-auth` (a sign-in card), `.account-auth__title`, `.account-form`,
`.account-field` (a label with its input, help and error), `.account-field__help`,
`.account-field__error`, `.account-check`, `.account-message` with `--success`, `--error` and
`--summary`, `.account-button` (`--primary`, `--danger`, `--google`), `.account-auth__link`,
`.account-auth__alt`. Invalid inputs carry `aria-invalid="true"`: style that, not a class.

All directional spacing is logical (block/inline), so the pages mirror in right-to-left
languages; keep a theme's overrides logical too. The card and the My Account grid carry their own
margins — `--account-page-space` above and below, never closer than `--account-edge` inline — so a
site layout adds no spacing of its own, nothing doubles, and the card keeps clear of a layout's
header, footer and phone edges. Buttons, fields, checkbox rows, the sign-in tabs and the menu
links are at least `--account-touch` tall. Recovery links (`.account-auth__link`, the links in
`.account-auth__alt`) read in `--account-fg` at weight 500 rather than muted, two in a row sit
close as one group, and headings balance their lines (`text-wrap: balance`).

For example, a theme's CSS, loaded after the package's styles:

```css
:root {
    --account-accent: #1d4ed8;     /* brand colour: primary button, active menu item, focus ring */
    --account-card-width: 24rem;
    --account-page-space: 2.5rem;  /* room around the card, phone and desktop */
    --account-touch: 48px;         /* larger touch targets */
    --account-field-gap: 24px;
}
```

### Form errors

Every account form shows its errors the same way:

- **A field's message** shows right under the field (`partials/field-error`), small and regular
  weight, with an icon. Its input gets `aria-invalid="true"` and `aria-describedby` pointing at
  it (`partials/aria`), and a danger border with a soft ring.
- **A problem that isn't one field's** is reported under the `auth` key (`FormErrors::FORM`):
  a wrong password ("These details don't match an account"), too many attempts, an unverified
  email, Google refusing. The captcha is under `captcha`. They show once, as one compact tinted
  banner above the form (`partials/messages`, `role="alert"`), and mark no field. Your own code
  can do the same: `throw ValidationException::withMessages([FormErrors::FORM => '…'])`.
- **A summary** ("Some details need another look") joins them above the form only from
  `sunrice-account.errors.summary_from` failing fields (3); with fewer, the fields' own messages are
  enough. `null` turns it off.
- **Focus**: after a submit with errors, a few lines of script (`partials/focus-invalid`, pushed
  to the `head` stack) move focus to the first invalid field, which reads out its message, and
  clear a field's error colour once it's edited. Without JavaScript everything else works the same.
  `sunrice-account.errors.focus_first_invalid => false` leaves focus alone.

The common messages are the package's own translations, `account::validation` (`<field>.<rule>`;
`new_password` for the forms that choose one), e.g. "Enter your email address." and "Enter an
email address like name@example.com.", in English and Indonesian. Change any line in
`lang/vendor/account/<locale>/validation.php`:

```php
// lang/vendor/account/en/validation.php
return ['email' => ['required' => 'We need your email to sign you in.']];
```

To rearrange, hide or replace any of it, publish the partials (`partials/messages`,
`partials/field-error`, `partials/aria`, `partials/focus-invalid`) and edit your copies; an
empty `partials/focus-invalid` removes the script. `Sunrice\Account\View\FormErrors` gives your
copies (and your own pages) the same answers: `field($errors, $name, $bag)`, `banner($errors)`,
`id($name)`.

#### Email-first sign-in

Set `'email_first_login' => true` in `config/sunrice-account.php` to start with just an email
address. The default is `false`, which keeps the two tabs described below.

**Privacy trade-off.** By default every address continues to the same authentication step.
To route new addresses to registration, also enable **Settings → Accounts → Tell people when
an email already has an account** (`revealExistingEmail`). This only works where the current
portal allows the registration form. Disabling either flag disables the live lookup. The
existing registration setting alone still controls duplicate notices on the standard form.

- With both options on and registration open, anyone can discover which addresses have
  accounts through redirects, notices and the JSON response. The checks share limits of six
  per email and IP pair and twenty per IP each minute. These limits slow enumeration but
  cannot prevent it. Do not enable disclosure where membership must remain private.
- In this public flow, Continue opens the usual sign-in methods for an existing address or
  takes a new address to registration with the email still editable.
- Registration checks the email after typing pauses or the field loses focus. Submitting checks
  again, including without JavaScript. An existing address goes to the authentication step.
  The lookup never signs anyone in, sends a code or changes verification requirements.
- Forms use POST and pass the address through the session for the next page. Links keep the
  current portal and language. The intended destination stays in the session.

The opt-in page uses `account::auth.email-first`, the existing sign-in and registration forms
and `account::auth.check-email`. Themes overriding the registration form should include its
`data-check-email` URL and use `$registerEmail` as the initial email value.

#### The sign-in page's two tabs

`/account/login` and `/account/register` are one page with two forms, Sign in and Register, that
share field names (`email`, `password`). So each keeps to its own:

- **Errors.** The registration form's errors go to their own bag, `register`
  (`FormErrors::REGISTER`), and it comes back to `/account/register` (with the sign-in page's
  query, e.g. `?return=/checkout`); the sign-in form's stay in the default bag. A field's message
  shows only in its own form: `field($errors, 'email', FormErrors::REGISTER)`.
- **The open tab** is the one whose form came back with errors, whichever address it landed on,
  else the address's (`FormErrors::tab($errors, $tab)`; the page gets it as `$tab`). Server-side, so
  it works without JavaScript and never flashes the wrong tab.
- **Input kept** after an error fills only the form that was sent:
  `FormErrors::old($errors, 'register', 'email')`. Passwords are never kept.
- **"The two passwords don't match"** shows under Confirm password (`password_confirmation`), on
  registering, a reset link and the profile's password form: `PasswordRules::mismatchUnderConfirmation($validator)`
  moves the `confirmed` rule's message there.

A theme copying `auth/login`, `auth/login-form` or `auth/register-form` must keep these (the
`register` bag in the register form, `FormErrors::old()`); to only add a line above the forms (why
checkout asks to sign in), override the empty `auth/intro` instead of copying the page.

## Signing in and registering

| Page | Route | |
| --- | --- | --- |
| `/account/login` | `sunrice.account.login` | Email and password; "keep me signed in" |
| `/account/register` | `sunrice.account.register` | While `registration` is on |
| `/account/forgot-password` | `sunrice.account.password.request` | Emails a reset link |
| `/account/reset-password/{token}` | `sunrice.account.password.reset` | Choose a new password |
| `POST /account/logout` | `sunrice.account.logout` | Signs out of the site (with a shared guard, of the admin too) |

The paths under the prefix come from `sunrice-account.paths`. These pages are for guests: a
signed-in account goes to My Account. After signing in, people go back to the page they were
going to, else `redirectAfterLogin`, else My Account.

What protects them:

- Rate limits per email + IP and per IP: 5 and 30 sign-in attempts a minute, 5 registrations an
  hour from one address, 3 and 10 reset links per 10 minutes.
- The panel's captcha (`sunrice-admin.captcha`) when it's set up, and a honeypot on the forms that send email (not on password sign-in, which password managers send at once; it is throttled).
- New passwords follow [Passwords](#passwords): a short, friendly policy for site accounts, the
  panel's password policy (Settings → Security) for staff.
- Locked accounts (`AccountGuard::lock()`) can't sign in. While the site shares the admin's guard,
  accounts that open the admin are sent to the admin's sign-in, which has its own protections.
- Nothing tells a visitor whether an email has an account: every sign-in refusal reads the same,
  reset requests always get the same answer, and a registration with an email that has an account
  creates nothing and emails its owner instead — unless the site chooses to say so
  (`revealExistingEmail`, below).

### An email that already has an account

By default, registering with an email that already has an account creates nothing, emails the
address's owner ("Someone tried to create an account with this email…", with sign-in and reset
links) and tells the visitor "Check your email to continue.", the same answer a new account gets
while emails are verified. No one can use the form to find out who has an account. But a shopper
who forgot they had one is left waiting for an email instead of signing in.

**Settings → Accounts → Tell people when an email already has an account** (`revealExistingEmail`)
says it directly instead: the form comes back to the Register tab with, under the email,

> This email already has an account. **Sign in** or **reset your password**.

(Indonesian: "Email ini sudah punya akun. **Masuk** atau **atur ulang kata sandi**."). Nothing is
created and no email is sent. The email is matched trimmed and in any case. The name and email stay
filled in, the passwords don't. "Sign in" opens the Sign in tab with the email filled in (in place
with JavaScript, else `/account/login?email=…`, keeping `?return=/checkout`); "reset your password"
opens `/account/forgot-password?email=…`. Both pages fill in a valid `?email=` (`PrefilledEmail::from($request)`).

```php
Account::settings()->fill(['revealExistingEmail' => true])->save();
```

**The trade-off:** with it on, anyone can check whether an address has an account on the site (a
shop's customer list, someone's membership of a sensitive site). Registration stays limited to 5
tries an hour from one IP address, and tries with a taken email count, so checking many addresses
is slow, but not impossible from many addresses. Leave it off where who has an account is private;
turn it on where it isn't and a smoother sign-in matters more (most shops).

The message's links are drawn by `partials/email-taken` (in place of `partials/field-error`;
`FormErrors::emailTaken($errors)` says when); its words are `auth.register.taken_line`,
`taken_sign_in` and `taken_reset`, and the plain message (`auth.register.taken`) is what the
`register` bag holds. A theme with its own `auth/register-form` should take the package's new one.

Other ways in reveal nothing either way: sign-in with an emailed code creates the account of a new
address on first use (`registrationByCode`) and answers every address the same, and Google signs in
the account it finds.

New accounts get the default roles (`defaultRoles`) and a profile with their phone,
language and marketing consent.

### Roles of new accounts

Someone who registers never gets staff access from the default roles, however they register (the form,
an emailed code, Google). A role is left out when it

- is the super admin role (`sunrice-admin.super_admin_role`), or
- has a permission of the panel (`sunrice.…`, such as `sunrice.access`) or of a plugin on it (`cms.…`,
  `commerce.…`), also through a wildcard permission when spatie's are on, or
- has a permission marked with `$panel->privilegedPermissions()`, or
- doesn't exist yet, and `$panel->defaultRole()` declares it with any of these.

Your app's own permissions (`club.lounge.enter`) are fine: give members what the site checks. Mark
those that are for staff with `$panel->privilegedPermissions('payouts.*')`.

The account is still created, without that role. The log has a warning with the role and the reason,
`account:check` fails, and Settings → Accounts says so beside the role. That page never lets you add
such a role; one saved before stays, not given, until you untick it.

Accounts that already have a role keep it. **Giving a role staff permissions makes staff of everyone
who has it**, so give staff a role of their own. When a default role gains such a permission,
`account:check` fails and says how many registered accounts have the role. It checks the roles that
are default now, so look before you choose another.

### Passwords

`Sunrice\Account\Auth\PasswordRules` (`@api`) has the rules for every password chosen on the site
(registering, a reset link, the profile page). It looks at whose password it is:

| Who | Rules |
|---|---|
| Site accounts (shoppers: users who don't open the admin) | At least `sunrice-account.passwords.min` characters (default 8, never fewer than 8); not the account's email address or name; and, with `sunrice-account.passwords.uncompromised` (default `true`), not in a known data leak. No upper/lower case, number or symbol rules. |
| Staff (`Accounts::isStaff()`: they open the admin) | The panel's `PasswordPolicy`, unchanged: with Settings → Security → Require strong passwords on, 12+ characters, upper and lower case, a number and a symbol, not their email or name, not leaked. |

A registration is always a site account's. A reset follows the policy of the account the link is
for, and the link is checked first (an invalid link gets the invalid-link message whatever the
password), so the rules never tell someone without a working link whether an address is staff's.

The leak check asks Have I Been Pwned's Pwned Passwords range API by k-anonymity: only the first 5
characters of the password's SHA-1 hash leave the server, with padding. It fails open like the
panel's: when the service can't be reached (3 seconds) or answers with an error, the password is
accepted and a warning is logged once an hour. Turn it off with
`'passwords' => ['uncompromised' => false]` (and in tests, so they don't call it).

Under each new password field the forms show one short line, `account::auth.password.hint` ("At
least 8 characters." / "Minimal 8 karakter."), tied to the input by `aria-describedby`; staff on
the profile page see the panel's rules there instead (`hint_staff`). The messages are
`account::auth.password.min`, `.personal` and `.leaked` ("This password has appeared in a data
leak. Please choose another.").

```php
'password' => ['required', 'string', 'max:255', 'confirmed', ...PasswordRules::rules($user)],
PasswordRules::problems('kursijati', $user);   // [] when it passes, else ['min' => '…', …]
PasswordRules::hint($user);                     // "At least 8 characters."
```

The panel's "Ask people with a weak password to change it when they sign in" is about the admin:
it runs on the admin's sign-in and only panel pages lead to "Choose a stronger password". Signing in
on the site never asks a site account to choose a stronger password.

*Proposed for Sunrice admin*: making `Sunrice\Admin\Auth\LeakedPasswords` `@api` (or a
`PasswordPolicy::leaked(string)`), so this package could reuse the panel's leak check instead of
keeping its own copy of it (`Sunrice\Account\Auth\LeakedPasswords`, `@internal`).

### Portal signup policy

An integration can opt into a named sign-in and signup portal. Configure its creation rules
in the application's `config/sunrice-account.php`:

```php
'portals' => [
    'store' => [
        'registrationForm' => true,
        'registrationByCode' => false,
        'registrationByGoogle' => false,
    ],
],
```

This example gives the store one explicit signup form. Emailed codes and Google can still sign
in existing customers whenever those sign-in methods are enabled. Google also needs its usual
credentials and fixed callback URL.

| Portal key | What it permits when the site's `registration` setting is on |
| --- | --- |
| `registrationForm` | Create an account from the registration form. |
| `registrationByCode` | Send an unknown address a sign-in code and create its account when it proves the code. |
| `registrationByGoogle` | Create an account for a verified Google identity without a matching account. |

Each omitted rule inherits the site's `registration` setting. Turning that setting off closes all
three creation methods in every portal. The saved `loginCode`, `googleLogin`, and `verifyEmail`
settings still apply. Portals use the same accounts, roles, profiles, and session guard. The default
entry points, such as `/account/login`, retain their existing behavior.

Choose a configured portal ID in server-side integration code. IDs start with a lowercase letter
and may contain lowercase letters, digits and hyphens. Use the optional `portal:` argument on
`Account::signInUrl(?string $returnTo = null, ?string $portal = null)`,
`Account::registerUrl(?string $returnTo = null, ?string $portal = null)` or
`Account::redirectToSignIn(?string $returnTo = null, ?string $portal = null)`:

```php
use Sunrice\Account\Facades\Account;

Account::signInUrl('/checkout', portal: 'store');
Account::registerUrl('/checkout', portal: 'store');
return Account::redirectToSignIn('/checkout', portal: 'store');
```

These generate localized URLs such as `/en/account/portal/store/login`, using the configured
account prefix and auth paths. `AccountRoutes::url()` also takes a final optional `?string $portal`
argument for the login, registration, code, Google redirect, password recovery and verification
notice routes. Within a portal request, these auth URL helpers inherit that portal. An explicit
unknown portal, or an explicit portal for a route without a portal variant, raises
`InvalidArgumentException`. Rebuild config and route caches when adding or removing a portal ID.

For protected storefront routes, use `sunrice.account.auth:store` in the route's middleware
list to send guests to the store portal and remember the requested URL. Keep
`sunrice.account.verified` after it wherever a verified email is required.

The portal is selected by the Accounts route. Codes stay with the issuing portal, and the Google
callback gets the initiating portal from the OAuth session state. Accounts checks the creation
rules again when the visitor completes either flow. Each portal remembers its own intended return,
using the existing same-site return rules.
The verification email also signs its optional portal ID with the link so a valid link can lead
back to that portal. For custom verification email templates, the optional fourth argument to
`Verification::url()` is `?string $portal = null`.

For a new storefront, opt in through both the application config and the storefront's auth links
and checkout redirects. This requires no settings writes. Existing sites keep their behavior until
their integration explicitly uses portal URLs. Apps with a published login view should use the
new `$codeRegistration` view variable for the emailed-code signup hint and keep `$registration`
for the signup form link.

This contract first ships in the release that includes the portal policy. It is absent in
Accounts 0.2.1. Integrations should require the first tagged release that contains it before using
the `portal:` argument. No new migration or Admin/CMS dependency is required.

### Sign in with a code or with Google

**Emailed code** (`loginCode`, on by default): the sign-in tab has **Email me a sign-in code**
under **Sign in**: it sends a code to the email typed, no password needed, and so does Enter with
no password. While the portal has the registration form, the page has a second tab to create an
account with it (`/register` opens that tab). One email field is all a visitor fills in:

- an address with an account gets a code, and typing it back signs the account in;
- a new address gets a code too, while the portal allows emailed-code registration, and typing it back **creates the
  account** and signs it in: verified, with the default roles, named after the part of the address
  before the @, and without a password until its owner sets one on the profile page
  (`Auth\Actions\CreateProvenAccount`, which fires `Registering` and `Registered` like the form);
- with emailed-code registration off, only accounts get a code. Every address gets the same answer either way.

The registration form's own fields (phone, terms, your plugin's fields) aren't asked on this
path, nor by Google: ask for what you need where you need it.

The code has 6 digits, works for `codeMinutes` minutes, once, and only in the browser session that
asked for it (the panel's `EmailCodes`, purpose `account-login`); 5 wrong tries end a code, 10 for
one address lock it for 15 minutes, and there are 10 tries per 10 minutes per email and IP on top.
Asking again replaces it (at most once a minute, 5 an hour per address). A code proves the email,
so it verifies an unverified one. Codes go out as the `account_login_code` account email and sign
in on the account guard only. Each code also has a row in `account_login_codes` (a migration
since 0.3.2) holding its tries and whether it was used; rows of long-expired codes are deleted as new
codes are sent.

**Google** (`googleLogin`): set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` (or
`services.google`) and give Google the callback URL `https://your-site/account/login/google/callback`
(Settings → Accounts shows yours, after "For developers").

- An account linked to the Google user signs in (even if its email changed since). Google verifies only
  the address it vouches for: an account whose address was changed on the profile page stays to be
  verified, and is told so after signing in. Opening the link sent to the new address in that browser
  verifies it and keeps the Google sign-in; proving it with a sign-in code or a new password ends the
  Google sign-in of the other address, which the page then says.
- Else, a Google-verified email links the account that has it.
- Else, while the portal allows Google registration, a new account is created: verified, with the default roles,
  welcomed, and staff are told.

Links are kept in `account_social_accounts`. Staff while the site shares the admin's guard, and
locked accounts, can't sign in either way.

### Email verification

While `verifyEmail` is on (the default), a new account isn't signed in: it gets an email
with a signed link (`sunrice.account.verify`, valid for `auth.verification.expire` minutes, a day by
default), and the visitor sees "check your email", as for an email that already has an account.
The link verifies the address together with the account's password. Opened in the browser that
registered (or that just gave the right password), or signed in as the account, it takes one click:
the address is verified, the account signed in, and the visitor goes on to where they were going, else
My Account, in the language the link was sent in. Opened anywhere else, such as on another phone or in
a mail app's own browser, it verifies nothing yet: the page asks for the password (`auth.verify-password`,
at `/account/verify?opened=1`), and giving it finishes the job. Who doesn't know the password, or didn't
make the account, is offered a sign-in code or a new password there. Signing in with an unverified email is refused and sends a new link (at most once a
minute); `/account/verify` (`sunrice.account.verification.notice`) asks for one: a guest enters their email, a
signed-in account still to verify sees where the link went and can send it again. An expired or
used link leads there too, saying so.

An email is verified when the user's `email_verified_at` is set: by its link with the password, by a
sign-in code, by Google (for the address Google vouches for), by a password reset (the reset link proves
the address too), or by staff. Changing the email invalidates the old links.

```php
use Sunrice\Account\Auth\Verification;

Verification::verified($user);
Verification::url($user, 'en');   // a fresh signed link
```

Staff while the site shares the admin's guard are verified by their link and password but not signed in
by them. A locked account is neither verified nor signed in.

A theme can replace the password page like any other: copy `auth/verify-password`. Keep its form's
`email` and `password` fields and the route it posts to (the sign-in's, with its limits and captcha).
Copies of `auth/login`, `auth/verify` and the other pages need no change.

### Keeping accounts safe

- **Taking back an unverified account.** Anyone can register with an address that isn't theirs; the
  account stays unverified. When the address's owner later signs in with an emailed code or with
  Google, which prove the address, that account's password is cleared, and its other sessions and the
  Google sign-ins of another address end before it's verified, so whoever made it keeps no way in. A
  password reset does the same, with the new password in place of the old. The owner can then choose a password
  on the profile page.
- **The verification link** proves the inbox, not who chose the password, so it verifies only together
  with the password. A browser where the right password was just given (registering, or a sign-in
  refused only because the address isn't verified) keeps a note of it in its session
  (`Auth\VerificationProof`): the account and a keyed hash of its address and current password, never the
  password. It lasts no longer than a link, ends once used, at signing out, when the password or address
  changes and when the account is locked or signed out everywhere, and is never a sign-in. The link signs in only the first time, and
  never over someone signed in: they are asked to sign out and open it again.
- **Ending sessions.** A locked account (the panel's security page) is signed out of the site on
  its next account page, and so is every session that signed in before "Sign out everywhere".
  Changing or resetting the password does that to the account's other sessions (`sunrice.account.auth`
  checks; site sign-ins note when they started, like the admin's).
- **Whether an email has an account** stays private by default. The [email-first
  handoff](#email-first-sign-in) can disclose it only with explicit consent and open registration.
  The usual password check keeps it private (a wrong password and an unknown email
  take as long), as do the code check and recovery forms. Changing
  the profile's address to one that's taken says so only after the current password is right, at
  most 5 wrong tries in 10 minutes. With verification off, registration still signs a new address
  in at once and answers "check your email" for a taken one, unless `revealExistingEmail` is on.
- **Limits:** 20 wrong passwords an hour for one email from any IP, 5 sign-in codes an hour to one
  email, 5 wrong current passwords in 10 minutes on the profile page, besides the per-IP ones.
- **Double taps and parallel requests** (see [Double taps and parallel requests](#double-taps-and-parallel-requests)).

### Double taps and parallel requests

A browser can send the same form twice at once (a double tap, a slow connection), and a script can
fire many guesses in one session at the same instant. Each such request reads the session as it
was when it started, so counts kept only in the session can't be trusted. Since 0.3.2:

- **Sign-in code tries are counted in the database.** Each check first takes one of the code's 5
  tries with a conditional `UPDATE … SET attempts = attempts + 1 WHERE attempts < 5`, and the
  right code is used with `UPDATE … SET used_at = now WHERE used_at IS NULL`: however many requests
  arrive at once, a code is compared at most 5 times and signs in once. The 5th wrong try ends it.
- **The code check and the verification link block on the session** (Laravel's `->block(10, 10)`
  on `sunrice.account.code.consume` and `sunrice.account.verify`): parallel requests of one
  session run one after the other. This takes a cache lock on `session.block_store` (else the
  default cache store); every Laravel store but `null` has locks, and several web servers need a
  shared one (redis, database, memcached).
- **The second tap goes on signed in.** Signing in moves the session to a new id; the second
  request still carries the old cookie and, answered "incorrect", would leave the browser signed out
  (it keeps the last answer). The request that signs in leaves a note for one minute, keyed by the
  old session and the code (or link) that proved it (`Auth\SignInHandoff`, in the cache); a later
  request from that session with the same proof continues in the signed-in session and goes to the
  same page. Another browser, or another code, can't follow it.
- **A verification link verifies once** (`UPDATE … WHERE email_verified_at IS NULL`): the
  `Verified` event and the welcome email happen once, and only that request signs in; a second
  opening in the same browser follows it as above.
- **A reset link resets once.** The reset runs with the account's row locked, so a second submit
  finds the link used. That submit, if it carries the same link and password within two minutes,
  answers "done" too instead of "this link is invalid".

**Testing it.** `tests/Concurrency` sends real parallel requests: it starts several PHP processes
that boot the app on one MySQL/MariaDB database with file sessions and a file cache in a shared
folder, and post with the same session cookie at the same instant. It is skipped unless enabled:

```bash
ACCOUNT_CONCURRENCY_TESTS=1 DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_DATABASE=account_race \
DB_USERNAME=… DB_PASSWORD=… vendor/bin/pest tests/Concurrency
```

Use an empty database: the tests migrate it and commit their rows. `tests/Feature/DoubleSubmitTest`
replays the same cases one request after another on SQLite (a request given the session as a
parallel one would have read it).
- Names and addresses visitors type are text in staff emails, never Markdown links.

### Events

| Event | When |
| --- | --- |
| `Registering` | Before an account is created: change `$event->data`, or refuse by throwing a `ValidationException` (its messages show on the form) |
| `Registered` | An account was created (`$user`, `$profile`, `$data`, `$locale`), after Laravel's `Registered` |
| `SignedIn` | An account signed in on the site (`$user`, `$method`: `password`, `registration`, `verification`; `$remember`) |
| `Verified` | An account verified its email with its link (`$user`, `$locale`) |
| `SignedOut` | An account signed out |
| `PasswordReset` | An account chose a new password with a reset link |

```php
Event::listen(Registering::class, function (Registering $event) {
    if (str_ends_with($event->data['email'], '@example.invalid')) {
        throw ValidationException::withMessages(['email' => 'Use a real address.']);
    }
});
```

## Emails

| Key (`Emails::…`) | To | | Can be off |
| --- | --- | --- | --- |
| `account_welcome` (`WELCOME`) | the account | once it's ready: at registration, or when its email is verified | yes |
| `account_verify` (`VERIFY`) | the account | its verification link | no |
| `account_password_reset` (`RESET`) | the account | a password reset link | no |
| `account_existing` (`EXISTING`) | the account | someone tried to register with its email | no |
| `account_staff_registration` (`STAFF_REGISTRATION`) | staff | someone created an account | yes |
| `account_staff_deletion` (`STAFF_DELETION`) | staff | an account asked to be deleted | yes |

Links in emails are built from `APP_URL`, never from the address the request came in on, so set it to
the address people use. The emails that can hold a token or a code (password reset, sign-in code,
verification) are encrypted in the queue.

Every email is queued and sent in one language: the account's emails in the language of the page
it came from, staff emails in the site's main language. They are drawn in the shared email frame
(see [The email frame](#the-email-frame)): the site's logo or name, a heading, the text, a sign-in
code in a large panel, the button, and a footer. Staff emails list the details as rows (the new
account's name, email, when it signed up and how: the registration form, a sign-in code or Google)
with a button to the account in the admin. There is no signature line under the text: the frame
shows the site.

The account's own emails open with "Hi Budi," (`account::emails.hello`; the first word of the
account's name), or "Hi there," (`hello_anonymous`) when there is no name or the name is only the
email's first part, as accounts made by a sign-in code are named ("rina.wijaya"). Staff emails have
no greeting. The texts say what happened, why it matters and what to do; the sign-in code and
reset emails end with "Didn't ask for this? You can ignore this email…". Every text can use
`:site`. They live in `lang/{en,id}/auth.php` (`*.mail`, `register.existing`) and
`lang/{en,id}/emails.php`; an app overrides them in `lang/vendor/account/{locale}/`.

Settings → Accounts → Emails sets them up (`AccountSettings::EMAILS` names each email's settings):

- `{email}Email` (`welcomeEmail`, `staffRegistrationEmail`, `staffDeletionEmail`): the switch;
  the security emails have none.
- `{email}Subject`: per language, as "code: subject" lines; `:site` (or `{site}`) and the email's
  own placeholders (`{name}`…) are replaced. Without one, the default text.
- Staff emails go to the users with `{email}Roles` (null: super admins and administrators) and
  to `{email}Addresses` (one per line), each once.

`Account::emailSettings()` reads them for any email (`enabled($key)`, `subject($key, $locale)`,
`addresses($key)`, `roles($key)`).

To change an email's body, add `resources/views/vendor/account/emails/{key}.blade.php`, a markdown mail
view (`<x-mail::message>`). It gets `$lang`, `$site` and the email's data (`$name`, `$url`…).

### The email frame

Every account email, and the emails of plugins that use it (commerce's store, staff and marketing
emails), is drawn by the same Blade components, so they look alike:

| Component | |
| --- | --- |
| `<x-sunrice-mail::layout>` | The page: a light background, a centred 600px white card (fluid on phones; a fixed 600px table for Outlook) with the accent as a thin bar on top, the logo (else the name), the Markdown slot, then the footer: "© year Name · first line", the other lines, the links, and, with `unsubscribe=`, the unsubscribe link. Props `frame`, `lang`, `preheader` (the inbox preview line), `unsubscribe`, `unsubscribe-label`; slots `subcopy` (small print in the card) and `note` (a footer line) |
| `<x-sunrice-mail::button url="…">` | The main action: a table cell in the accent with a padded link (44px tall, full width on phones). Label in white, or ink on a light accent |
| `<x-sunrice-mail::code label="…" note="…">` | A code to type or copy, large, spaced and monospace, in a panel |
| `<x-sunrice-mail::details :rows="[label => value]">` | Label / value rows (empty values are left out) |
| `<x-sunrice-mail::panel>` | A callout on a tinted background; its slot is Markdown |
| `<x-sunrice-mail::divider />`, `<x-sunrice-mail::muted>` | A thin line; small grey text |

Put each component on a line of its own with a blank line after it (inside Markdown, an HTML
block ends at a blank line). In the plain-text part each writes plain lines ("Label: url",
"Name: Rina", the code), so the text version stays readable. Headings, paragraphs, lists, links,
quotes and tables written in Markdown are styled by the theme `account::mail.theme`; pass it with
`->theme('account::mail.theme')` (AccountEmail does). Dark mode (`prefers-color-scheme`, where the
client supports it) darkens the page and card, keeps text readable, turns a near-black accent's
buttons light and puts a white pad behind the logo so a transparent logo stays visible.

`Account::mail()->frame($lang)` gives what the frame shows (`MailFrame`: `name`, `url`, `logo` with
its size, `color`, footer `lines` and `links`, `timezone`): by default the panel's mail brand
(`Panel::mailBrand()`), the ink color, and Website / My account links. A plugin changes it in its
service provider:

```php
use Sunrice\Account\Facades\Account;
use Sunrice\Account\Mail\MailFrame;

Account::mail()->extend(fn (MailFrame $frame, string $lang): MailFrame => $frame->with(
    color: '#6d6059',
    lines: ['Jl. Juanda 108, Bandung 40135', 'WhatsApp +62 812 0000 0000 · hello@shop.test'],
));
// Where staff emails about an account lead (default: Administration → Accounts → the account).
Account::mail()->accountUrlUsing(fn (int $userId): ?string => route('shop.admin.customers.for-user', $userId));
```

An email body of your own (a replacement view, or `AccountEmail::view()`'s `heading`, `code`,
`codeNote`, `details`, `notes`, `preheader` for the default one) can use the same components. A
replacement view written for Laravel's `<x-mail::message>` keeps working as before, with Laravel's
look. To restyle one component for a site, copy it to
`resources/views/vendor/account/mail/components/`.

### Your plugin's emails

Register a definition, then build the notification on `AccountEmail`. It gets the switch, the
subject and the brand. Its settings are your plugin's to keep: give them with `settings:`
(without it, the email is on, with its default subject):

```php
use Sunrice\Account\Emails\AccountEmail;
use Sunrice\Account\Emails\EmailDefinition;

Account::emails()->register(new EmailDefinition('shop_order_note', 'Order note', 'shop::emails.note',
    settings: fn (): array => ['enabled' => app(ShopSettings::class)->orderNotes, 'subject' => app(ShopSettings::class)->orderNoteSubject],
));

final class OrderNote extends AccountEmail
{
    public static function key(): string { return 'shop_order_note'; }

    protected function build(MailMessage $mail, mixed $notifiable): MailMessage
    {
        return $mail->line($this->text('intro'));   // shop::emails.note.intro, in $this->lang
    }
}
```

Build its links with `Sunrice\Admin\Support\AppUrl` (`AppUrl::url(route('shop.orders.index'))`), so they are
on `APP_URL` too; links of the frame are moved there for you. For an email with a token or a code, add
Laravel's `ShouldBeEncrypted`: `final class OrderNote extends AccountEmail implements ShouldBeEncrypted`.

`Account::emails()->all()` lists every email, for a plugin that shows them in a settings page of
its own.

## My Account

### The menu

My Account's menu has the package's **Overview** (`sunrice.account.overview`, position 0) and **Profile**
(`sunrice.account.profile`, 90), and your plugin's pages:

```php
Account::routes(fn (string $suffix) => Route::get('orders', OrdersController::class)->name('shop.orders'.$suffix));
Account::page('orders', fn () => __('shop::account.orders'), 'shop.orders', position: 10);
Account::page('points', 'Points', 'shop.points', visible: fn () => Shop::loyaltyOn());
Account::removePage('overview');
```

A page shows while its route exists and its `visible` check (if any) says yes; the current page is
marked (`aria-current`). Your pages extend `account::layout` (see Views and layout), which draws
the menu, the messages and the announcement.

### Where /account opens, and the dashboard

`/account` opens where `Account::landingUsing()` says (return null for the default), else the
announcement while it's the first tab, else the dashboard (always at `/account/overview`):

```php
Account::landingUsing(fn ($user) => Account::url('shop.orders'));
```

The dashboard shows cards: views, given `$user` and what your closure returns.

```php
Account::dashboardCard('points', 'shop::account.points-card', fn ($user) => ['points' => Points::of($user)], position: 20);
```

### Profile

`/account/profile` saves the name, email, phone (`phone`), marketing consent
(`marketingConsent`) and your profile fields. A new email needs the current password (for
accounts that have one) and, while emails are verified, is verified again: the account stays signed
in, its email unverified until it clicks the link. The page also changes the password (or lets an
account made by Google choose one) and, while `deletionRequests` is on, asks for the
account to be deleted: `deletion_requested_at` is set on its profile, staff get the
`account_staff_deletion` email, and you handle it in the admin.

| Event | When |
| --- | --- |
| `ProfileUpdating` | Before the profile is saved: change `$event->data` (name, email, phone, accepts_marketing, fields), or refuse with a `ValidationException` |
| `ProfileUpdated` | Saved; `$changed` lists what changed (`name`, `email`, `phone`, `accepts_marketing`, `fields.{key}`) |
| `PasswordChanged` | The password was changed or first chosen |
| `DeletionRequested` | The account asked to be deleted |

### Your fields on the registration form and the profile page

```php
Account::registrationFields(fn () => [
    ['key' => 'shop_company', 'label' => fn () => __('shop::fields.company'), 'rules' => ['nullable', 'string', 'max:120']],
]);
Account::profileFields(fn () => [
    ['key' => 'shop_company', 'label' => 'Company', 'rules' => ['nullable', 'string', 'max:120']],
    ['key' => 'shop_size', 'label' => 'Size', 'type' => 'select', 'options' => ['s' => 'Small', 'l' => 'Large']],
    ['key' => 'shop_newsletter', 'label' => 'Weekly letter', 'type' => 'checkbox'],
]);
```

Types are `text` (default), `textarea`, `select` (its options are checked) and `checkbox` (stored as
true or false). Keys are lowercase with underscores; prefix them with your plugin's name. Values are
kept in the profile's `meta` under their key: `Account::profile($user)->metaValue('shop_company')`.
They're posted as `fields[{key}]` and their errors are under `fields.{key}`.

### Announcement

The `announcement` settings show a message in My Account: as its first page (`position` `tab`,
which `/account` then opens), or `above` or `below` every account page. `title` and `message` are
per language, falling back to the main language's; the message is plain text (escaped, line breaks
kept).
