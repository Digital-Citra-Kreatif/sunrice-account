<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Sign-in
    |--------------------------------------------------------------------------
    |
    | Accounts sign in on the site with their own session guard, on the same
    | user provider (and table) as the admin panel's guard, so a site sign-in
    | never opens the admin. The guard is defined automatically when
    | config/auth.php doesn't define it. Set it to the panel's guard (`web`)
    | to share one session between the site and the admin.
    |
    | `passwords` is the password broker (config/auth.php `passwords`) used
    | for password resets; null for the app's default.
    |
    */

    // Only differentiates addresses with revealExistingEmail on and the registration form open.
    'email_first_login' => false,

    'auth' => [
        'guard' => 'account',
        'passwords' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Addresses
    |--------------------------------------------------------------------------
    |
    | The account pages live under `prefix` (/account, and /en/account in the
    | site's other languages); Settings → Accounts can give the prefix another
    | value (Account address). The other paths are under the prefix. The other
    | account settings are in Settings → Accounts (AccountSettings).
    |
    | `layout` is the site layout account pages extend: by default the CMS's
    | site layout (resources/views/cms/layout.blade.php); when it doesn't
    | exist, the package's minimal one. A site without the CMS names its own
    | here (`layouts.app`). An app overrides any account view by publishing
    | it to resources/views/vendor/account/.
    |
    */

    'paths' => [
        'prefix' => 'account',
        'login' => 'login',
        'register' => 'register',
        'forgot_password' => 'forgot-password',
        'reset_password' => 'reset-password',
        'verify' => 'verify',
    ],

    // Optional portal IDs mapped to creation rules. Omitted rules inherit
    // the site's registration setting. See the Accounts developer docs.
    'portals' => [],

    'layout' => 'cms.layout',

    /*
    | The package's CSS for the account pages (plain, light and dark), pushed to the layout's `head`
    | stack. Turn it off when the site's theme styles the account-* classes itself.
    */
    'styles' => (bool) env('SUNRICE_ACCOUNT_STYLES', true),

    /*
    | Form errors. Each field's message shows under it; a problem that isn't one field's (a wrong
    | password, too many attempts, an unverified email, the captcha) shows once above the form.
    | `summary_from`: from how many failing fields a short "check the fields" summary shows above the
    | form as well (null: never). `focus_first_invalid`: after a submit with errors, a few lines of
    | script move focus to the first invalid field (the forms work the same without it).
    */
    'errors' => [
        'summary_from' => 3,
        'focus_first_invalid' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Passwords
    |--------------------------------------------------------------------------
    |
    | The rules for a site account's new password (registering, a reset link,
    | the profile page): at least `min` characters (never fewer than 8), not
    | the account's email address or name, and, with `uncompromised`, not in
    | a known data leak (Have I Been Pwned, by k-anonymity: only the first 5
    | characters of the password's SHA-1 hash leave the server; when it can't
    | be reached, passwords are accepted). No upper/lower case, number or
    | symbol rules. Staff (users who open the admin) keep the panel's password
    | policy, Settings → Security, on the site too.
    |
    */

    'passwords' => [
        'min' => 8,
        'uncompromised' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Sign in with Google
    |--------------------------------------------------------------------------
    |
    | Used when config/services.php has no `google` block of its own. The
    | callback URL to give Google is /account/login/google/callback.
    |
    */

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    ],

];
