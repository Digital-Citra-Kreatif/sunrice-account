# Changelog

## 0.3.19 (2026-12-31)

- Administration → Accounts, an account's page and Settings → Accounts are fully in Indonesian for staff who
  use the panel in it: labels, help, options, confirmations, messages, errors and activity log lines.
- Accounts has an icon in the menu.
- Roles show by name ("Gold member" for `gold-member`), as in Users and Roles, also in the exported list; an
  account's language shows as "Bahasa Indonesia" instead of `id`. What is stored stays the same.
- Settings → Accounts no longer asks staff for developer work: the Google credentials and the callback path
  are in a line marked "For developers", and refused roles are explained without permission names.
  `php artisan account:check` still names the permissions.
- The "Password reset" email is called "Password reset link" in the settings.

## 0.3.18 (2026-12-29)

- Add opt-in `email_first_login` for customers. With the registration form open and
  `revealExistingEmail` also enabled, visitors can discover registered addresses from the
  redirects and notices despite rate limits. Leave disclosure off for a private email step.
  Existing sites keep the two tabs by default.

## 0.3.17 (2026-12-25)

- **Security: every link in the account emails is built from `APP_URL`**, whatever address the request came
  in on, also when emails are sent during the request (`QUEUE_CONNECTION=sync`). This includes the footer
  links plugins add with `Account::mail()->extend()` and the page of `accountUrlUsing()`.
- **Security: the password reset, sign-in code and verification emails are encrypted in the queue.**
- The verification link is signed by its path, so it also works where the app sees another host or scheme
  than the visitor (behind a proxy).
- Docs: a plugin that sends a guest to sign in can say why above the forms:
  `Account::redirectToSignIn()->with('account.status', '…')`.

**Upgrading**: check that `APP_URL` is the address people use, with its subfolder if it has one. Links
already sent keep working, and emails already in the queue are still sent.

## 0.3.16 (2026-12-24)

- **Security: the verification link verifies an address together with the account's password.** For most
  customers nothing changes: opened in the browser they registered in, or signed in, the link takes one
  click. Opened elsewhere (another phone, a mail app's own browser), it asks for the password first, then
  verifies, signs in and goes on to where they were going. Who doesn't know the password, or didn't make
  the account, can use a sign-in code or choose a new password there. Opening the link by itself, as mail
  scanners do, verifies nothing. A locked account isn't verified by its link.
- **Security: Google verifies only the address it vouches for.** A customer who changed their address on
  the profile page still signs in with Google to the same account, and is told the new address waits to
  be verified.
- **Security: proving an address with a sign-in code, a new password or Google also ends Google sign-ins
  of another address**, together with the old password and the other sessions. The customer is told after
  a code or a new password. Accounts already verified, and Google sign-ins of the same address, keep working.
- A link opened while signed in as someone else says so, instead of verifying the other account.
- The verify page of a signed-in account links to the profile, to correct a mistyped address.
- `php artisan optimize` and `view:cache` work in an app without the CMS: every view compiles there. Sites
  with the CMS get the same pages as before.
- New view `auth.verify-password`. Routes, config and the other views' data are unchanged, so a theme's
  copies keep working; a theme that restyles every account page may want to look at the new one.

**Upgrading**: nothing to run or change. Links already sent keep working, by the new rule.
One exception: without the CMS, delete a copy of `layouts/site.blade.php` published from an earlier version
to `resources/views/vendor/account/`. It is never shown there, and stops `optimize`.

## 0.3.15 (2026-12-24)

- **Security: staff's and a customer's sign-ins in one browser session are kept apart.** They
  shared the time that "Sign out everywhere" (and a new password) is checked against, so ending one's
  sign-ins didn't always last. The site now has a sign-in time of its own. Locked accounts stayed locked before too. While the site shares the
  admin's guard nothing changes: that is one sign-in.
- "Keep me signed in" brings a customer back after an earlier "Sign out everywhere" or password change:
  they were asked to sign in again each time their session ended.
- `sunrice/admin` 0.8.22 or later is required.

**Upgrading**: update the Sunrice packages together:

```bash
composer update "sunrice/*" -W
composer show sunrice/account   # must be this version
php artisan migrate
php artisan sunrice:assets
```

Check the version: with an older `sunrice/admin` or `sunrice/cms` installed, `composer update
sunrice/account` (with `-W` too, when the app has the CMS) keeps the old version and reports no error.
The last two commands are Sunrice Admin 0.8.22's.

Customers stay signed in, except those who were signed out everywhere or changed or reset their password
at any time before: they sign in once more. If you used "Sign out everywhere" on a staff account before
updating, use it once more after.

## 0.3.14 (2026-12-23)

- **Security: default roles never give a new account staff access.** A default role (Settings →
  Accounts) that is the super admin role, or has a permission of the panel (`sunrice.access`), of a
  plugin or one marked privileged, is no longer given to people who register, by the form, an emailed
  code or Google. The account is created without it, the log says why, and `account:check` fails,
  naming the role and how many registered accounts have it. Sites whose default roles have no staff
  permissions, the normal case, see no change.
  **After updating**, run `php artisan account:check`. Accounts that already have such a role keep it:
  take the staff permissions off the role, or the role off the accounts.
- Settings → Accounts uses the same rule. It now accepts roles with your app's own permissions
  (`club.lounge.enter`), which it refused before, and a role called "administrator" only counts as
  staff's by what it may do. A saved role that isn't safe is explained there and no longer keeps the
  other settings from being saved, nor does a default role that doesn't exist yet. See
  "Roles of new accounts" in the docs.

## 0.3.13 (2026-12-23)

**Upgrading**: an app that got the CMS only through this package must now require it itself:
`composer require sunrice/cms`. Run it before `composer update`, which would otherwise remove the CMS.
Apps that require `sunrice/cms` or Sunrice Commerce have nothing to do.

- **The CMS is optional.** `sunrice/account` installs and works with `sunrice/admin` alone: account
  pages are then in the app's own language, without a language prefix, in a plain layout
  (`account::layouts.plain`) or the app's own (`sunrice-account.layout`). With `CmsPlugin` on the panel
  nothing changes. See [With and without the CMS](https://github.com/Digital-Citra-Kreatif/sunrice-account/blob/v0.3.13/docs/index.md#with-and-without-the-cms).
- `spatie/laravel-honeypot` is required directly; it came with the CMS before.
- The package's inline styles and scripts carry Laravel's own CSP nonce (`Vite::cspNonce()`), so they
  also run under a policy the app sends itself. The CMS's policy uses the same nonce.

## 0.3.12 (2026-12-18)

- Improved the layout of sign-in, registration, password recovery and My Account on phones and desktops. Form controls and navigation now have at least 44px touch targets. Fields keep 20px separation, with 4px between help and error text.
- Added theme controls for card width, page margins, edge spacing and touch targets. Existing CSS variables still work. See [Restyling the account pages](https://github.com/Digital-Citra-Kreatif/sunrice-account/blob/v0.3.12/docs/index.md#restyling-the-account-pages).
- Fixed sign-in and registration links dropping return destinations such as `/account/login-history` that share a prefix with a guest route.

- Profile and plugin fields link their guidance to the control, including while validation errors are shown. Only the saved address shows its verification status.

## 0.3.11 (2026-12-09)

- **A password reset link verifies the address the proper way.** An account not yet verified that
  sets a password from a reset link is verified through `VerifyEmail`, so `Verified` fires once
  (before, `email_verified_at` was set silently): the welcome email goes out, and a store can give
  what it gives on verification (Sunrice Commerce's sign-up bonus). Already verified accounts are
  unchanged.

## 0.3.10 (2026-12-09)

- **Friendlier account emails.** Customer emails open with "Hi Budi," (the account's first name, or
  "Hi there," when the name is only the email's first part), and every text says what happened and
  what to do: "Here's your code to sign in to Furnishop", "It works for 10 minutes, and only once",
  "Didn't ask for this? You can ignore this email: nobody can sign in without the code", "We got a
  request to choose a new password for your Furnishop account…". The sign-in code's inbox preview is
  how long it works. Staff emails name the person: "New customer on Furnishop: Budi Santoso", "Budi
  Santoso just created an account on Furnishop". Every text can use `:site`. Indonesian rewritten
  as natural Indonesian. The sign-in code subject is unchanged.

## 0.3.9 (2026-12-08)

- **The plain-text part of emails with a button shows the fallback address as an address.** Under
  "If the button doesn't work, copy this address", the text part read `[https://…](https://…)`
  (Markdown); it now reads the address once.

## 0.3.8 (2026-12-08)

**Upgrading**: `composer update sunrice/account`. Nothing to publish or migrate. Replacement views in
`resources/views/vendor/account/emails/` keep working with their own layout.

- **A proper email design, shared with plugins.** The account emails were Laravel's stock layout: a
  narrow card that sat off-centre in Gmail's wide view, the site name as plain text, plain lines,
  and the site name again as a signature. They now use one frame, `<x-sunrice-mail::layout>`: a
  centred 600px card (fluid on phones, a fixed table for Outlook) with the accent as a thin top
  bar, the logo or name, a heading, the content and a footer ("© 2026 Site · address", contacts,
  Website and My account links), a hidden preview line, light/dark mode and a clean text part.
  Components for any email: `button` (bulletproof, 44px), `code` (large monospace panel),
  `details` (label / value rows), `panel`, `divider`, `muted`. See
  [The email frame](docs/index.md#the-email-frame).
- **`Account::mail()`** (`MailFrames`): `frame($lang)` is what the frame shows (`MailFrame`: name,
  logo, accent, footer lines and links, time zone); plugins change it with `extend()` and send staff
  emails' account buttons to their own page with `accountUrlUsing()`. Commerce gives the store's
  logo, brand color, address and contacts this way.
- **Each email reads better.** Headings ("Your sign-in code", "Choose a new password", "Verify your
  email address", "You already have an account"); the sign-in code in a large panel with how long
  it works under it; "if you didn't ask" lines in small grey text; no signature line.
- **Staff emails list the details.** New account: heading "New customer account", then Name,
  Email, Signed up (in the site's or store's time zone) and How (registration form, sign-in code
  or Google), and a **View customer** button. Deletion request: Name, Email, Asked, and **Open the
  account**. `Registered` has `via` (`form`, `code`, `google`); `CreateProvenAccount::handle()`
  takes it.
- Indonesian and English lines for all of the above.

## 0.3.7 (2026-12-08)

**Upgrading**: `composer update sunrice/account`. Nothing to publish or migrate; the new setting is
off, so nothing changes until it's switched on. A theme with its own copy of `auth/register-form`
should take the package's new version to show the links.

- **Optionally say that an email already has an account.** New setting **Tell people when an email
  already has an account** (`revealExistingEmail`, Settings → Accounts, off by default). On,
  registering with a taken email (any case, spaces trimmed) comes back to the Register tab with
  "This email already has an account. Sign in or reset your password." under the email, both real
  links: Sign in opens the Sign in tab with the email filled in (keeping `?return=`), reset your
  password the forgot-password page with it. Nothing is created and no email is sent. Off, the
  owner is emailed and the visitor told to check their email, as before, so no one can find out who
  has an account. Taken-email tries count toward the registration limit (5 an hour per IP). See
  [An email that already has an account](docs/index.md#an-email-that-already-has-an-account).
- **`?email=` fills in the sign-in and forgot-password forms** when it's a valid address
  (`PrefilledEmail::from($request)`).
- The admin's words of the new setting are in Indonesian (`lang/id.json`, loaded as JSON translations).

## 0.3.6 (2026-12-07)

- **The first invalid field really ends up in view.** 0.3.5's scroll was smooth on sites with
  `scroll-behavior: smooth` and the page still loading cut it short. It now scrolls at once, and
  again once the page has loaded unless the visitor has already scrolled or typed.

## 0.3.5 (2026-12-07)

- **The first invalid field shows with its message.** After a form came back with errors, focus
  moved to the first invalid field but scrolled only until its top edge showed: on a phone the
  message under it ("The two passwords don't match.") stayed under the store's bottom bar. It now
  scrolls the field and its message to the middle of the screen (`partials/focus-invalid`).

## 0.3.4 (2026-12-07)

**Upgrading**: `composer update sunrice/account`. Nothing to publish or migrate. A theme with its
own copy of `auth/login`, `auth/login-form` or `auth/register-form` should take the package's new
version (or delete the copy; a line above the forms goes in the new `auth/intro`). Your own tests
of registration errors read the `register` bag: `assertSessionHasErrors('email', null, 'register')`.

- **A failed registration comes back to the Register tab.** It went "back" to the sign-in address
  (the tabs switch in place), so the Sign in tab opened, with the registration's errors ("The two
  passwords don't match.") under its password field and the email typed to register in its email
  field. Registration errors now have their own bag (`register`, `FormErrors::REGISTER`) and return
  to `/account/register` with the page's query (`?return=/checkout`); the page opens the tab of the
  form that came back with errors (`FormErrors::tab()`), server-side; each form shows only its own
  errors and kept input (`FormErrors::old()`; never passwords), and focus goes to the first invalid
  field. The reverse too: a wrong sign-in sent from the Register address opens Sign in.
- **"The two passwords don't match" sits under Confirm password** on registering, the reset link
  and the profile's password form, where the typing went wrong
  (`PasswordRules::mismatchUnderConfirmation()`); the password's own problems stay under it.
- **`auth/intro`**: an empty view above the sign-in page's forms, for a theme's line (why checkout
  asks to sign in) without copying the whole page.

## 0.3.3 (2026-12-06)

- **Deleting a user deletes the account's own records.** A user removed outright (Administration →
  Users, `$user->delete()`, a script) left their account profile (phone, marketing consent,
  deletion request), Google sign-in links and password-reset token behind. They now go with the
  user (`Profiles\Listeners\ForgetDeletedUser`, on the auth model's `deleting` event; a soft
  delete keeps them). Store data is the store's: Sunrice Commerce anonymises its customer and keeps
  the orders.
- **Octane / Swoole: listeners read the current request's settings.** The event dispatcher builds
  listeners in the worker's long-lived container, so `SendWelcomeEmail` held a second copy of the
  account settings beside the request's own. It now looks them up when it runs, and the provider's
  closures use the request's container (`app()`) instead of the one they were booted with.

## 0.3.2 (2026-12-05)

**Upgrading from 0.3.1**: `composer update sunrice/account`, then `php artisan migrate` (a new
`account_login_codes` table). Nothing to publish. The code check and the verification link now
take a session lock: keep a cache store with locks (any Laravel store but `null`; a shared one
when several web servers serve the site, `session.block_store`).

- **Sign-in codes: 5 tries, even all at once.** Parallel wrong guesses in one session could each
  read the session before the others were counted and get about 10 tries for a code. Tries are
  now counted with a conditional `UPDATE` in `account_login_codes` (`attempts < 5`), and the 5th
  wrong one ends the code.
- **Double-tapping "Sign in" signs in once and stays signed in.** Several requests with the
  right code could all sign in, and the browser could end on the old session's answer: signed
  out, with the code still working in that browser. The code is now used by one conditional
  `UPDATE` (`used_at IS NULL`), the check blocks on the session (`->block()`), and the second tap
  continues in the signed-in session and goes to the same page (`Auth\SignInHandoff`).
- **Verification link opened twice at once:** verified once (one `Verified` event, one welcome
  email, `UPDATE … WHERE email_verified_at IS NULL`), signed in once, and the second opening in
  that browser follows the first instead of landing on the sign-in page.
- **Reset form sent twice:** the link resets the password once (the account's row is locked
  while it does), and the second submit answers "done" when it carries the same link and
  password, instead of "this link is invalid".
- `LoginCodes::consume()` can also answer `'used'` (by a parallel request); new constant
  `LoginCodes::MAX_ATTEMPTS`.
- New concurrency tests (`tests/Concurrency`, MySQL/MariaDB, skipped unless
  `ACCOUNT_CONCURRENCY_TESTS=1`); see [Double taps and parallel requests](docs/index.md#double-taps-and-parallel-requests).

## 0.3.1 (2026-12-05)

**Upgrading from 0.3.0**: `composer update sunrice/account`, then `php artisan view:clear`. No
migrations. A published `config/sunrice-account.php` gets the new `passwords` keys' defaults on its
own; if you published `partials/aria`, `auth/register-form`, `auth/reset-password` or `profile`,
copy the password hint from the package's views (and the `help` parameter of `partials/aria`).

- **Friendlier passwords for site accounts.** Registering, resetting and changing a shopper's
  password now asks for at least 8 characters (`sunrice-account.passwords.min`, never fewer than
  8), not the email address or name, and not a password from a known data leak (Have I Been Pwned
  by k-anonymity, `sunrice-account.passwords.uncompromised`, on by default; accepted when the
  service can't be reached). No more upper/lower case, number and symbol rules for shoppers.
- **Staff keep the panel's policy.** Users who open the admin (`Accounts::isStaff()`) still get
  `Sunrice\Admin\Auth\PasswordPolicy` (Settings → Security) on the site's reset and profile
  forms; a reset follows the policy of the account its link is for.
- **Reset links are checked before the password**, so an invalid link gets the invalid-link
  message whatever the password, and the rules never tell staff addresses from shoppers'.
- **A short hint under every new password field**: "At least 8 characters." / "Minimal 8
  karakter." (`account::auth.password.hint`), read out with the field. A leaked password reads
  "This password has appeared in a data leak. Please choose another."
- New `@api` `Sunrice\Account\Auth\PasswordRules` (`rules()`, `problems()`, `hint()`,
  `minLength()`, `checksLeaks()`, `staff()`); see [Passwords](docs/index.md#passwords).
- Signing in on the site never asks a shopper to choose a stronger password (the panel's prompt
  stays on panel pages only); covered by a test.


## 0.3.0 (2026-12-04)

**Upgrading from 0.2.3** (breaking, before 1.0): `composer update sunrice/account`, then
`php artisan view:clear`. No migrations, and no new config to publish (the new `errors` keys reach a
published `config/sunrice-account.php` on their own).

- **Form-level errors moved from `email` to `auth`.** A wrong password, an unverified email, too
  many attempts (sign-in, sign-in codes, the profile's email and password forms) and Google refusing
  are now under `auth` (`Sunrice\Account\View\FormErrors::FORM`). Code or published views that
  read `$errors->first('email')` (or `code`, or `current_password` for a throttled password change)
  after one of these read `$errors->first('auth')`; tests asserting
  `assertSessionHasErrors('email')` for them assert `'auth'`.
- **Published partials**: if you published `partials/messages`, `partials/field-error`,
  `partials/aria` or `partials/styles`, delete your copies and start again from the package's (the
  error banner, the field messages and the new tokens live there); `auth/code` no longer shows the
  "too soon" message under its resend button, so start a published copy of it again too.
- **Published translations**: add `validation.php`
  (`php artisan vendor:publish --tag=sunrice-account-translations`, then keep only what you change).
- **Styles**: `--account-danger` is now `#b42318`. A theme that set its own should keep it at AA
  (4.5:1) on `--account-card`, `--account-bg` and the new `--account-danger-bg`.

**What's new**:

- **Clear, accessible form errors by default.** A field's message is small, regular weight and in
  the danger colour with an icon, right under the field; the input gets a danger border with a soft
  ring, `aria-invalid` and `aria-describedby` pointing at the message.
- **Form-level problems under an `auth` key.** A wrong password, too many attempts, an unverified
  email and Google refusing are reported under `auth` (`View\FormErrors::FORM`), not `email`, and
  show as one compact tinted banner with an icon above the form, without marking the email field.
  The captcha shows there too.
- **The "check the fields" summary only from 3 failing fields**
  (`sunrice-account.errors.summary_from`, `null` for never). With fewer, the fields' messages are
  enough.
- **Friendlier messages** for the common rules ("Enter your email address.", "Enter an email
  address like name@example.com.", "The two passwords don't match."), in English and Indonesian:
  `account::validation`, overridable in `lang/vendor/account/<locale>/validation.php`.
- **Focus moves to the first invalid field** after a submit with errors (`partials/focus-invalid`,
  a few lines of script; `sunrice-account.errors.focus_first_invalid` turns it off). Without
  JavaScript nothing changes.
- **Styles**: new tokens `--account-danger-bg`, `--account-danger-ring`, `--account-success-bg`,
  `--account-focus-ring`, `--account-focus-offset` and `--account-error-icon`; `--account-danger`
  is now `#b42318` (AA on white, the page background and the tint). One focus ring
  (`:focus-visible`, 2px with an offset) for fields, buttons, links and checkboxes, with no
  border change. Sign-in cards on a 4/8px scale with tokens: `--account-card-padding`,
  `--account-title-size`, `--account-title-gap`, `--account-intro-gap`, `--account-label-gap`,
  `--account-error-gap`, `--account-field-gap`, `--account-button-gap`, `--account-links-gap`.
  Banners are tinted, without a border. The active My Account menu item's text shows again in the
  package's layout.
- `View\FormErrors` (`@api`): `field()`, `banner()`, `id()`, for published partials and your own
  pages. See [Form errors](docs/index.md#form-errors) and
  [Restyling the account pages](docs/index.md#restyling-the-account-pages).

## 0.2.3 (2026-12-02)

**Upgrading from 0.2.2**: `composer update sunrice/account`, then `php artisan view:clear`. No
migrations. If you published `auth/login` or `auth/register`, delete your copies and start again
from `auth/login`, `auth/login-form` and `auth/register-form`; if you published the translations,
add the new keys below.

- **Sign in and create an account in two tabs.** While the portal has the registration form, the
  sign-in page has a **Sign in** and a **Register** tab. `/login` opens the first and `/register`
  the second. The tabs are links to those addresses, so they work without JavaScript. With it they
  switch in place and update the address. Each form's errors show in its own tab only. Without the
  registration form there are no tabs.
- **Sign-in tab**: Google first (when it's on), then "or", the email, the password, "Keep me signed
  in", **Sign in**, then **Email me a sign-in code** as the second button (the same email, no
  password), and the forgot-password and verification links. Enter still signs in with the password
  typed, and sends a code with none. The "New here?" hint and the "No account yet? Create one" link
  are gone.
- **Register tab**: "Sign up with Google" while Google creates accounts in the portal, then the
  form as before.
- Views: `auth/login` is the page; the forms are `auth/login-form` and `auth/register-form`.
  `auth/register` is removed. `LoginController` and `RegisterController` both render
  `Http\Controllers\Auth\AuthPage`. If you published `auth/login` or `auth/register`, start again
  from the new views.
- Translations: `login.tab`, `login.title_open`, `register.tab` and `register.with_google` are
  new. `login.with_code` now reads "Email me a sign-in code". `login.code_hint`,
  `login.no_account`, `login.register`, `register.have_account` and `register.login` are removed.

## 0.2.2 (2026-12-01)

- Integrations can opt into named Accounts portals with independent account creation rules for
  the registration form, emailed codes and Google. Existing sign-in methods and saved settings
  still apply. The auth URL helpers accept `portal:`, and codes and Google callbacks retain the
  initiating portal. See the [portal signup policy](docs/index.md#portal-signup-policy).

## 0.2.1 (2026-11-27)

- **Enter signs in with the password again.** With "Continue with an emailed code" drawn first, Enter
  in the password field pressed that button and sent a code instead of signing in. The form's
  first submit button is now a hidden one that posts to the password sign-in; with no password
  typed (and codes on) it goes on to the code, so Enter does the right thing either way.
- **The account pages are styled in a site's own layout too.** Their colours (`--account-*`) were
  only set in the package's minimal layout, so in a theme's layout buttons and fields had no
  background or border. They are now set for any layout, at the lowest specificity: a theme
  overrides them on `:root`. Dark colours still apply only in the package's own layout.
- Docs: the settings table said the emailed code is off by default; it is on.

## 0.2.0 (2026-11-26)

- **One field to sign in or sign up.** "Continue with an emailed code" is now the sign-in page's
  first button and on by default (`loginCode`). A new address gets a code too, while visitors can
  register, and typing it back creates the account and signs it in: verified, with the default
  roles, no password until its owner sets one (`Auth\Actions\CreateProvenAccount`, also used for
  Google). With registration off, only accounts get a code.
- **Codes use the panel's `EmailCodes`** (purpose `account-login`), kept in the session that asked:
  `spatie/laravel-one-time-passwords`, its trait on the user model and its table are no longer
  needed (remove them). `LoginCodes::send()` and `consume()` take an address, not a user. Needs
  Sunrice 0.8.1.
- **Back to where they were.** `?return=` on the sign-in and registration pages (a path or a URL
  of this site) is where signing in leads, whichever way; `Account::signInUrl()` and
  `Account::registerUrl()` make such links, by default back to the page they are on. Someone
  already signed in who follows one goes straight on. The verification link carries the address
  too, so it works when opened in another browser, and no longer always ends on My Account.

- **Administration → Accounts** (`Admin\AccountResource`): the site's accounts in the admin, behind
  `account.accounts.view`, `.update`, `.delete` and `.export`. Staff change a name, address, phone
  and site roles, email a password link, mark an address verified, end sessions, see and dismiss
  deletion requests, and export the list. There is no "New account", and staff are never listed.
- **Remove personal data** (`Profiles\Actions\AnonymizeAccount`, the screen's Delete): the user row
  stays for what points at it, without the person. Name and email become placeholders, the
  password a random one; phone, language, consent, plugins' profile fields, roles, Google links,
  sign-in codes, reset links and sessions go. Plugins clear their own records on the new
  `Anonymized` event. Migration `add_anonymized_at_to_account_profiles_table`: run
  `php artisan migrate`.
- `Admin\Accounts` tells staff from accounts (`isStaff()`, and `staff()`, `accounts()`, `users()`
  for queries), and `Admin\AccountUserResource` is Administration → Users with staff only: set it
  with `$panel->userResource(AccountUserResource::class)`.
- `Account::adminCard()`: a plugin's cards beside an account's form in the admin.
- **`php artisan account:install`** runs the migrations, creates the default roles and checks what
  accounts need; **`php artisan account:check`** only checks, and fails when something is broken
  (the user model's traits, the tables, the roles new accounts get, what sign-in codes and Google
  rely on, mail, the guard). `sunrice:install` ends with the same warnings. In code:
  `Health\AccountHealth` and `Health\Check`.

## 0.1.0 (2026-11-21)

- **Accessibility**: a field's error is tied to its input (`aria-invalid`, `aria-describedby`;
  `partials.aria`), and a form's errors are announced once, by a summary above it, instead of one
  alert each. `/account` marks its menu item current. Input borders have enough contrast (3:1) in
  light and dark, a field with an error has a red border, and links and buttons show a focus ring.
  The announcement's title is no longer a heading before the page's own. Plugins' checkbox fields
  show their help and errors; their selects' empty option says "Choose…".
- **Settings → Accounts**: staff emails go only to roles that open the admin (the super admin's,
  and roles with `sunrice.access`); a customer role ticked there would have emailed every account
  on every sign-up. At most 100 people get one, by the panel guard's roles. The account address
  can't be one where the app already has pages; help texts show the addresses as they are now
  (and Google's callback address); changing the address warns that Google's callback changes; the
  verification help says codes and Google prove an address too; an announcement needs a message.
- **No more clashes with the app** (breaking, before 1.0):
  - Route names are `sunrice.account.*` (were `account.*`, which took over an app's own
    `account.login`, `account.profile`… while its `/account/*` URLs still won): use
    `Account::url('sunrice.account.dashboard')`. Middleware aliases are `sunrice.account.auth`,
    `sunrice.account.guest`, `sunrice.account.verified`, `sunrice.account.noindex`.
  - An app's copies of account views go in `resources/views/vendor/account/` (Laravel's place;
    `vendor:publish --tag=sunrice-account-views` copies them there), emails' bodies in
    `resources/views/vendor/account/emails/{key}.blade.php`. An app's own `resources/views/account/`
    is no longer taken for the package's views. Move copies you made.
  - The account pages' CSS is pushed to the layout's `head` stack, a theme's too, once
    (`partials.push-styles`); `sunrice-account.styles` (`SUNRICE_ACCOUNT_STYLES`) turns it off for
    a theme that styles the `account-*` classes itself.
  - Docs: while the site shares the admin's guard, signing out of the site signs out of the admin.
- **Sign-in flows that no longer leave people stuck**:
  - `account.verified` sent a signed-in, unverified account to a page for guests, which bounced it
    to My Account with no word. The verify page now works signed in: it sends the link, says where
    it went and offers "Send the link again" (and sign-out); a verified account goes to My Account.
  - "Send a new code" waited 10 minutes instead of 1, without saying so: it's one a minute per
    email, and the code page shows why when it's too soon. It says where the code went, and keeps
    "Keep me signed in".
  - An expired, used or changed verification link goes to the verify page with what happened and a
    way to a new one, instead of a bare 403.
  - A reset link that no longer works says so above the form, with "Ask for a new link"; the page
    links to a new link and back to sign in, and its title matches it.
  - The sign-in page asks for the email once: "Email me a sign-in code" is a second button of the
    same form. "Didn't get the email to verify…" shows only while emails are verified; staff told
    to use the admin's sign-in get a link to it.
  - The profile's two forms keep their errors apart (the password form uses the `password` error
    bag); unticked checkboxes stay unticked after an error; messages name fields in the page's
    language ("Nama wajib diisi").
  - A new account goes where it was going (a checkout), or to the "after signing in" page.
  - /register while registration is off goes to sign-in with a message instead of a 404.
- **Security fixes** (see [Keeping accounts safe](docs/index.md#keeping-accounts-safe)):
  - An unverified account made with someone else's address is taken back when its owner proves the
    address with an emailed code or Google: its password is cleared and its other sessions end
    (`VerifyEmail::claim()`). Before, whoever made it kept their password. A changed profile address
    is unverified, whether or not emails must be verified.
  - The verification link signs in only the first time, and never over someone signed in (it could
    be reused for 24 hours, or swap a visitor into another account).
  - Locked accounts and "Sign out everywhere" end site sessions too (`account.auth` checks
    `AccountGuard::sessionAllowed()`; site sign-ins set `AccountGuard::LOGIN_AT`). Changing or
    resetting the password signs out the account's other sessions.
  - Sign-in takes as long for an unknown email; every code-check failure reads the same; the
    profile says an address is taken only after the current password is right.
  - New limits: 20 wrong passwords an hour per email from any IP, 5 codes an hour per email, 5 wrong
    current passwords in 10 minutes on the profile page.
  - Visitors' names in staff emails can't become Markdown links (`AccountEmail::plain()`).
  - `Account::redirectToSignIn()` takes only an address on this site (a path or a URL of it), and
    the return address after sign-in is checked more strictly (no backslashes or user info).
- `Account::roles($user)`: the names of an account's roles, sorted. `Account::redirectToSignIn(?string
  $returnTo = null)`: sends a guest to sign in and back to the page they asked for (or `$returnTo`)
  afterwards; for plugins with members-only pages.
- The package's layout styles a link made a button (`<a class="account-button account-button--primary">`) as
  one: its text no longer takes the link colour. `account-actions` lays out a row of buttons and
  links.
- The package's own site layout (for a site without one) styles the account pages: plain, light
  and dark, phone-friendly CSS for the `account-*` classes, inline with the site's CSP nonce. A
  site's own layout styles them itself.
- Password sign-in has no honeypot any more: password managers fill and send it at once, which
  the honeypot's timing took for a bot (a blank page). It's throttled per email and IP; the forms
  that send email (register, forgot password, sign-in code, verification) keep the honeypot.
- The package: `sunrice/account`, a Sunrice plugin (`AccountPlugin`, id `account`, after the CMS).
  - The site's own session guard, `account` (`sunrice-account.auth.guard`), defined on the user
    provider of the panel's guard unless `config/auth.php` defines it.
  - Settings → Accounts (`AccountSettings`, `Account::settings()`): a panel settings section
    (`accounts`) with typed settings in four parts (General, Sign-in, Announcement, Emails),
    checked on save: new accounts' roles can't open the admin, the account address, the links
    after sign-in and to the terms stay on the site, Google needs its credentials. Saving a new
    account address clears the route cache. AI agents get it with the panel's settings tools.
  - `Account::settingsShownBy($plugin)`: a plugin shows the account settings on a page of its own
    (with `SettingsFields::make(AccountSettings::class, AccountSettings::form(new Form))`) and
    Settings → Accounts leaves the menu. `AccountSettings::sections()` gives the form's parts.
  - Profiles (`account_profiles`, `Account::profile($user)`): phone, language, marketing consent,
    deletion request and `meta` for plugins.
  - The `account.settings.accounts` permission (with the settings section) and the `member` role (no admin permissions), created
    by `sunrice:roles`.
- Account pages and their routes:
  - Under the account prefix (`sunrice-account.paths.prefix`, `account`; Settings → Accounts'
    `path` wins), in every language of the site: `/account`, `/en/account`. Route names
    `account.*`, with `.locale` for the other languages; `Account::url()` builds the address in the
    current language. `AccountRoutes::localized()` registers any routes that way.
  - `Account::routes()` adds other plugins' pages under the prefix, signed-in only unless said.
  - Middleware `account.auth` (guests go to `account.login` and come back), `account.guest` and
    `account.noindex` (`X-Robots-Tag`, `Cache-Control: private, no-store`).
  - Views `account::` with a layout lookup (`Layout::site()`, `Layout::view()`): the site layout
    (`sunrice-account.layout`, `cms.layout`) or the package's minimal one, and the app's copies in
    `resources/views/account/` before the package's (tag `sunrice-account-views`). Translations in
    Indonesian and English.
  - My Account's first page (`account.dashboard`).
  - The CMS's page cache never keeps account pages, and gives signed-in accounts fresh pages.
- Signing in, registering and resetting a password on the site:
  - Pages under the account prefix (`/account/login`, `register`, `forgot-password`,
    `reset-password/{token}`; paths in `sunrice-account.paths`), guests only, in every language;
    `POST /account/logout` signs out of the site only, keeping an admin session.
  - Throttled per email + IP and per IP (sign-in 5/30 a minute, registration 5 an hour per IP,
    reset links 3/10 per 10 minutes), the panel's captcha when it's set up, a honeypot on every
    form, and the panel's password policy for new passwords. Locked accounts can't sign in, and
    while the site shares the admin's guard, staff are sent to the admin's sign-in.
  - Nothing reveals whether an email has an account: a registration with a taken email creates
    nothing and emails its owner instead (`ExistingAccountNotification`); reset requests always
    get the same answer.
  - New accounts get the default roles (`defaultRoles`) and a profile (phone, language,
    marketing consent). Settings `phone` (off/optional/required), `marketingConsent`,
    `termsUrl` and `redirectAfterLogin`.
  - Events: `Registering` (change the data, or refuse with a `ValidationException`), `Registered`,
    `SignedIn`, `SignedOut`, `PasswordReset`. Actions in `Sunrice\Account\Auth\Actions`.
- Email verification (`verifyEmail`, on by default):
  - A new account gets a signed link (`/account/verify/{id}/{hash}`, `account.verify`, valid for
    `auth.verification.expire` minutes, a day by default) instead of being signed in; the answer is
    the same as for a taken email. The link verifies the address, signs the account in and opens
    My Account in the language it was sent in. A changed email invalidates its old links.
  - Signing in with an unverified email is refused, with a new link at most once a minute;
    `/account/verify` (`account.verification.notice`) asks for one, with the same answer for any
    email.
  - Staff while the site shares the admin's guard, and locked accounts, are verified by their
    link but not signed in.
  - Middleware `account.verified` for pages that need a verified email; `Verification::verified()`,
    `Verification::url()`; `Verified` event; actions `SendVerificationLink` and `VerifyEmail`.
- Account emails (`Account::emails()`, `Account::emailSettings()`):
  - A registry of `EmailDefinition`s (key, label, audience, locked, default texts): the package's
    welcome, verify email, password reset, account already exists, and to staff, new account.
    Plugins register theirs.
  - Settings per email (`welcomeEmail`, `welcomeSubject`…): a switch (the verify, reset,
    existing-account and sign-in code emails have none), the subject per language (`:site`,
    `{name}` placeholders), and for staff emails addresses and roles (default: super admins and
    administrators). A plugin's email gives its own settings (`EmailDefinition` `settings:`).
  - `AccountEmail`, the base of every account email: queued, in one language, with the site's mail
    brand (`Panel::mailBrand()`) in `account::mail.notification`; an app replaces an email's body
    with `resources/views/account/emails/{key}.blade.php`.
  - New: the welcome email (at registration while emails aren't verified, else once verified) and
    the staff email of a new account (to the chosen roles' users and addresses, each once, in the
    site's main language).
- Sign in with an emailed code (`loginCode`, off by default), with
  `spatie/laravel-one-time-passwords`: the user model needs its `HasOneTimePasswords` trait, and its
  `one_time_passwords` migration (`php artisan vendor:publish --tag=one-time-passwords-migrations`).
  6 digits, valid for `codeMinutes` (10), once, from the browser that asked, 5 tries a
  minute per account plus 10 per 10 minutes per email and IP; one code a minute per email; the same
  answer for any email. A code verifies the email. `LoginCodes`, email `account_login_code` (locked).
- Sign in with Google (`googleLogin`, off by default; `laravel/socialite`, credentials
  from `services.google` or `sunrice-account.google`): a linked account signs in; a verified
  Google email links the account that has it; otherwise an account is created (verified, default
  roles, `password_set` false) while registration is open. Links in `account_social_accounts`.
  Callback `/account/login/google/callback` (`account.google.callback`).
- Staff while the site shares the admin's guard, and locked accounts, can't sign in by code or
  Google. `SignedIn::$method` is `code` or `google` for them.
- My Account:
  - A menu (`Account::page()`, `Account::removePage()`; `MyAccount\Navigation`) with the package's
    Overview (`/account/overview`) and Profile, and plugins' pages in `position` order, while their
    route exists and their `visible` check says yes. Sign out from the menu.
  - `/account` opens where a plugin says (`Account::landingUsing()`), else the announcement while
    it's the first tab, else the dashboard, which shows plugins' cards (`Account::dashboardCard()`).
  - Profile (`/account/profile`): name, email (a new one needs the current password and is verified
    again while emails are verified), phone, marketing consent and plugins' fields; changing or
    first choosing a password (a new remember token signs out other devices); asking for the
    account to be deleted (`deletionRequests`), which emails staff
    (`account_staff_deletion`). Actions `UpdateProfile`, `ChangePassword`, `RequestDeletion`; events
    `ProfileUpdating` (change or refuse), `ProfileUpdated` (`$changed`), `PasswordChanged`,
    `DeletionRequested`.
  - Plugins' fields on the registration form and the profile page (`Account::registrationFields()`,
    `Account::profileFields()`: text, textarea, select, checkbox, with their rules), kept in the
    profile's `meta`.
  - An announcement (settings `announcement`, `announcementPosition` tab/above/below, a title and
    message per language), escaped, line breaks kept.
