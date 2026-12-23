{{--
    A verification link opened where the account's password isn't known yet: give it here to finish. The
    form is the sign-in form's (same route, limits and captcha), for one address. $email (the address the
    link was sent to), $hasPassword (false: an account that never set one), $codes (sign-in codes are on),
    $captcha, $adminLogin (the admin's sign-in, while the site shares its guard; else null).
--}}
@extends(\Sunrice\Account\View\Layout::site())
@include(\Sunrice\Account\View\Layout::view('partials.push-styles'))

@section('content')
    @php($resetUrl = \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.password.request').'?'.http_build_query(['email' => $email]))
    <section class="account-auth">
        <h1 class="account-auth__title">{{ __('account::auth.verify.password.title') }}</h1>
        <p>{{ __('account::auth.verify.password.'.($hasPassword ? 'instructions' : 'none')) }}</p>
        @include(\Sunrice\Account\View\Layout::view('partials.messages'))
        <form method="POST" action="{{ \Sunrice\Account\Routing\AccountRoutes::url($hasPassword ? 'sunrice.account.login.attempt' : 'sunrice.account.code.send') }}" class="account-form">
            @csrf
            <label class="account-field"><span>{{ __('account::auth.fields.email') }}</span>
                <input type="email" name="email" @include(\Sunrice\Account\View\Layout::view('partials.aria'), ['name' => 'email']) value="{{ $email }}" readonly autocomplete="username">
                @include(\Sunrice\Account\View\Layout::view('partials.field-error'), ['name' => 'email'])
                @if ($adminLogin && $errors->first('email') === __('account::auth.login.staff'))
                    <a class="account-auth__link" href="{{ $adminLogin }}">{{ __('account::auth.login.admin') }}</a>
                @endif
            </label>
            @if ($hasPassword)
                <label class="account-field"><span>{{ __('account::auth.fields.password') }}</span>
                    <input type="password" name="password" @include(\Sunrice\Account\View\Layout::view('partials.aria'), ['name' => 'password']) required autocomplete="current-password" autofocus>
                    @include(\Sunrice\Account\View\Layout::view('partials.field-error'), ['name' => 'password'])
                </label>
                <label class="account-check"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> {{ __('account::auth.login.remember') }}</label>
            @endif
            {{ $captcha }}
            @if ($hasPassword)
                <button type="submit" class="account-button account-button--primary">{{ __('account::auth.verify.password.submit') }}</button>
            @endif
            <div class="account-auth__help">
                @if ($hasPassword)
                    <h2>{{ __('account::auth.verify.password.unknown') }}</h2>
                @endif
                <p class="account-auth__hint">{{ __('account::auth.verify.password.'.($hasPassword ? 'unknown' : 'none').($codes ? '_code' : '_reset')) }}</p>
            </div>
            @if ($codes)
                {{-- The same email, without the password. --}}
                <button type="submit" class="account-button" formaction="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.code.send') }}" formnovalidate>{{ __('account::auth.login.with_code') }}</button>
            @endif
            <a class="account-button" href="{{ $resetUrl }}">{{ __('account::auth.verify.password.reset') }}</a>
        </form>
        <p class="account-auth__alt">{{ __('account::auth.verify.password.ignore') }}</p>
    </section>
@endsection
