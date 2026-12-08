{{--
    "This email already has an account. Sign in or reset your password." under the registration form's
    email, in place of partials.field-error, when the setting revealExistingEmail is on. "Sign in" opens
    the sign-in tab with the email filled in (in place with JavaScript, else /login?email=…), keeping the
    page's query (?return=/checkout); "reset your password" opens the forgot-password page with it.
    $email: the address typed. The words are translations (auth.register.taken_*), the links are built
    here. Restyle with .account-field__error and .account-field__error a.
--}}
@php
    $takenQuery = array_filter(request()->query(), fn ($value, $key) => $key !== 'email' && is_string($value), ARRAY_FILTER_USE_BOTH);
    $takenSignIn = \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.login').'?'.http_build_query([...$takenQuery, 'email' => $email]);
    $takenReset = \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.password.request').'?'.http_build_query(['email' => $email]);
@endphp
<span class="account-field__error" id="{{ \Sunrice\Account\View\FormErrors::id('email') }}"><span>{!! strtr(e(__('account::auth.register.taken_line')), [
    ':sign_in' => '<a href="'.e($takenSignIn).'" data-account-open-tab="login">'.e(__('account::auth.register.taken_sign_in')).'</a>',
    ':reset' => '<a href="'.e($takenReset).'">'.e(__('account::auth.register.taken_reset')).'</a>',
]) !!}</span></span>
