{{--
    Sign in: with an emailed code ($codes: the first button, and the way in for a new address while $codeRegistration),
    with a password (folded under the code while codes are on) and Google ($google). $captcha (the widget, empty when off),
    $registration, $verifyEmail, $adminLogin (the admin's sign-in, while the site shares its guard; else null).
--}}
@php
    // The code makes a new address's account: the page is the way in for everyone, so no separate signup link.
    $opensAccounts = $codes && ($codeRegistration ?? $registration);
    // Back from a wrong password: show the password again.
    $passwordOpen = $errors->has('password') || $errors->first('email') === __('account::auth.login.failed');
@endphp
@extends(\Sunrice\Account\View\Layout::site())
@include(\Sunrice\Account\View\Layout::view('partials.push-styles'))

@section('content')
    <section class="account-auth">
        <h1 class="account-auth__title">{{ __($opensAccounts ? 'account::auth.login.title_open' : 'account::auth.login.title') }}</h1>
        @include(\Sunrice\Account\View\Layout::view('partials.messages'))
        {{-- No honeypot here: password managers fill and send sign-in forms at once, and sign-in is throttled. --}}
        <form method="POST" action="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.login.attempt') }}" class="account-form">
            @csrf
            {{-- Enter in a field presses a form's first submit button: this one, so it signs in with the password typed
                 (and, with none typed, goes on to a code when codes are on), whichever button is drawn first. --}}
            <button type="submit" formnovalidate tabindex="-1" aria-hidden="true" style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);border:0;padding:0;margin:-1px;"></button>
            <label class="account-field"><span>{{ __('account::auth.fields.email') }}</span>
                <input type="email" name="email" @include(\Sunrice\Account\View\Layout::view('partials.aria'), ['name' => 'email']) value="{{ old('email') }}" required autocomplete="email" autofocus>
                @include(\Sunrice\Account\View\Layout::view('partials.field-error'), ['name' => 'email'])
                @if ($adminLogin && $errors->first('email') === __('account::auth.login.staff'))
                    <a class="account-auth__link" href="{{ $adminLogin }}">{{ __('account::auth.login.admin') }}</a>
                @endif
            </label>
            @if ($codes)
                {{-- The one-field way in: the email, then a code. "Keep me signed in" and the captcha count for both ways. --}}
                <label class="account-check"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> {{ __('account::auth.login.remember') }}</label>
                {{ $captcha }}
                <button type="submit" class="account-button account-button--primary" formaction="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.code.send') }}" formnovalidate>{{ __('account::auth.login.with_code') }}</button>
                <details class="account-auth__password" @if ($passwordOpen) open @endif>
                <summary>{{ __('account::auth.login.use_password') }}</summary>
            @endif
            <div class="account-auth__password-fields">
                <label class="account-field"><span>{{ __('account::auth.fields.password') }}</span>
                    <input type="password" name="password" required autocomplete="current-password">
                </label>
                @unless ($codes)
                    <label class="account-check"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> {{ __('account::auth.login.remember') }}</label>
                    {{ $captcha }}
                @endunless
                <button type="submit" class="account-button {{ $codes ? '' : 'account-button--primary' }}">{{ __('account::auth.login.submit') }}</button>
                <a class="account-auth__link" href="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.password.request') }}">{{ __('account::auth.login.forgot') }}</a>
                @if ($verifyEmail)
                    <a class="account-auth__link" href="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.verification.notice') }}">{{ __('account::auth.login.no_link') }}</a>
                @endif
            </div>
            @if ($codes)
                </details>
            @endif
        </form>
        @if ($google)
            <p class="account-auth__or">{{ __('account::auth.login.or') }}</p>
            <a class="account-button account-button--google" href="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.google') }}">{{ __('account::auth.login.with_google') }}</a>
        @endif
        @if ($registration && ! $opensAccounts)
            <p class="account-auth__alt">{{ __('account::auth.login.no_account') }}
                <a href="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.register') }}">{{ __('account::auth.login.register') }}</a></p>
        @endif
    </section>
@endsection
