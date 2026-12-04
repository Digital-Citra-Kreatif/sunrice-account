{{--
    Above a form: the page's status message (account.status), a problem to show (account.error), and
    at most one error banner (FormErrors::banner): a problem that isn't one field's (the `auth` and
    `captcha` keys: a wrong password, too many attempts, an unverified email), or a short summary from
    sunrice-account.errors.summary_from failing fields. Fewer failing fields: their own messages are
    enough. Then the focus-first-invalid script (partials.focus-invalid).
--}}
@php($formBanner = \Sunrice\Account\View\FormErrors::banner($errors))
@if (session('account.status'))
    <p class="account-message account-message--success" role="status">{{ session('account.status') }}</p>
@endif
@if (session('account.error'))
    <p class="account-message account-message--error" role="alert">{{ session('account.error') }}</p>
@endif
@if ($formBanner)
    <p @class(['account-message', 'account-message--error', 'account-message--summary' => $formBanner['summary']]) role="alert" id="account-form-error">{{ $formBanner['message'] }}</p>
@endif
@include(\Sunrice\Account\View\Layout::view('partials.focus-invalid'))
