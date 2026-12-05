{{--
    Creating an account (the sign-in page's second tab): Google while it creates accounts
    ($googleRegistration), then the form. $phone (off, optional, required), $marketing (offer the consent
    checkbox), $termsUrl (a terms page to agree to, or ''), $fields (plugins' fields), $registerCaptcha
    (the widget, empty when off), $bag (the error bag shown here).
--}}
@if ($googleRegistration)
    <a class="account-button account-button--google" href="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.google') }}">{{ __('account::auth.register.with_google') }}</a>
    <p class="account-auth__or">{{ __('account::auth.login.or') }}</p>
@endif
<form method="POST" action="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.register.store') }}" class="account-form">
    @csrf <x-honeypot />
    <label class="account-field"><span>{{ __('account::auth.fields.name') }}</span>
        <input type="text" name="name" @include(\Sunrice\Account\View\Layout::view('partials.aria'), ['name' => 'name']) value="{{ old('name') }}" required maxlength="120" autocomplete="name" @if ($active) autofocus @endif>
        @include(\Sunrice\Account\View\Layout::view('partials.field-error'), ['name' => 'name'])
    </label>
    <label class="account-field"><span>{{ __('account::auth.fields.email') }}</span>
        <input type="email" name="email" @include(\Sunrice\Account\View\Layout::view('partials.aria'), ['name' => 'email']) value="{{ old('email') }}" required maxlength="190" autocomplete="email">
        @include(\Sunrice\Account\View\Layout::view('partials.field-error'), ['name' => 'email'])
    </label>
    @if ($phone !== 'off')
        <label class="account-field"><span>{{ __('account::auth.fields.phone') }}</span>
            <input type="tel" name="phone" @include(\Sunrice\Account\View\Layout::view('partials.aria'), ['name' => 'phone']) value="{{ old('phone') }}" maxlength="30" autocomplete="tel" @required($phone === 'required')>
            @include(\Sunrice\Account\View\Layout::view('partials.field-error'), ['name' => 'phone'])
        </label>
    @endif
    <label class="account-field"><span>{{ __('account::auth.fields.password') }}</span>
        <input type="password" name="password" @include(\Sunrice\Account\View\Layout::view('partials.aria'), ['name' => 'password', 'help' => 'account-help-password']) required autocomplete="new-password">
        <small class="account-field__help" id="account-help-password">{{ \Sunrice\Account\Auth\PasswordRules::hint() }}</small>
        @include(\Sunrice\Account\View\Layout::view('partials.field-error'), ['name' => 'password'])
    </label>
    <label class="account-field"><span>{{ __('account::auth.fields.password_confirmation') }}</span>
        <input type="password" name="password_confirmation" required autocomplete="new-password">
    </label>
    @include(\Sunrice\Account\View\Layout::view('partials.fields'), ['fields' => $fields, 'values' => []])
    @if ($marketing)
        <label class="account-check"><input type="checkbox" name="accepts_marketing" value="1" @checked(old('accepts_marketing'))> {{ __('account::auth.register.marketing') }}</label>
    @endif
    @if ($termsUrl !== '')
        <label class="account-check"><input type="checkbox" name="terms" @include(\Sunrice\Account\View\Layout::view('partials.aria'), ['name' => 'terms']) value="1" @checked(old('terms')) required>
            {!! __('account::auth.register.terms', ['link' => '<a href="'.e($termsUrl).'" target="_blank" rel="noopener">'.e(__('account::auth.register.terms_name')).'</a>']) !!}</label>
        @include(\Sunrice\Account\View\Layout::view('partials.field-error'), ['name' => 'terms'])
    @endif
    {{ $registerCaptcha }}
    <button type="submit" class="account-button account-button--primary">{{ __('account::auth.register.submit') }}</button>
</form>
