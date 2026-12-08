{{--
    Signing in (the sign-in page's first tab): Google ($google), then the email and password, and while
    codes are on ($codes) a second button that sends a code to the email instead. $captcha,
    $verifyEmail, $adminLogin (the admin's sign-in, while the site shares its guard; else null),
    $bag (the error bag shown here: 'default'), $active (the tab is open), $loginEmail (an email to fill in:
    ?email=, or the one a registration found taken). The input kept after an error
    is read with FormErrors::old(), so an email typed in the registration tab never shows here.
--}}
@if ($google)
    <a class="account-button account-button--google" href="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.google') }}">{{ __('account::auth.login.with_google') }}</a>
    <p class="account-auth__or">{{ __('account::auth.login.or') }}</p>
@endif
{{-- No honeypot here: password managers fill and send sign-in forms at once, and sign-in is throttled. --}}
<form method="POST" action="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.login.attempt') }}" class="account-form">
    @csrf
    {{-- Enter in a field presses a form's first submit button: this one, so it signs in with the password typed
         (and, with none typed, goes on to a code when codes are on), whichever button is drawn first. --}}
    <button type="submit" formnovalidate tabindex="-1" aria-hidden="true" style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);border:0;padding:0;margin:-1px;"></button>
    <label class="account-field"><span>{{ __('account::auth.fields.email') }}</span>
        <input type="email" name="email" @include(\Sunrice\Account\View\Layout::view('partials.aria'), ['name' => 'email']) value="{{ \Sunrice\Account\View\FormErrors::old($errors, 'login', 'email', $loginEmail ?? null) }}" required autocomplete="email" @if ($active) autofocus @endif>
        @include(\Sunrice\Account\View\Layout::view('partials.field-error'), ['name' => 'email'])
        @if ($adminLogin && $errors->getBag($bag)->first('email') === __('account::auth.login.staff'))
            <a class="account-auth__link" href="{{ $adminLogin }}">{{ __('account::auth.login.admin') }}</a>
        @endif
    </label>
    <label class="account-field"><span>{{ __('account::auth.fields.password') }}</span>
        <input type="password" name="password" @include(\Sunrice\Account\View\Layout::view('partials.aria'), ['name' => 'password']) required autocomplete="current-password">
        @include(\Sunrice\Account\View\Layout::view('partials.field-error'), ['name' => 'password'])
    </label>
    <label class="account-check"><input type="checkbox" name="remember" value="1" @checked(\Sunrice\Account\View\FormErrors::old($errors, 'login', 'remember'))> {{ __('account::auth.login.remember') }}</label>
    {{ $captcha }}
    <button type="submit" class="account-button account-button--primary">{{ __('account::auth.login.submit') }}</button>
    @if ($codes)
        {{-- The same email, without the password. --}}
        <button type="submit" class="account-button" formaction="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.code.send') }}" formnovalidate>{{ __('account::auth.login.with_code') }}</button>
    @endif
    <a class="account-auth__link" href="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.password.request') }}">{{ __('account::auth.login.forgot') }}</a>
    @if ($verifyEmail)
        <a class="account-auth__link" href="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.verification.notice') }}">{{ __('account::auth.login.no_link') }}</a>
    @endif
</form>
