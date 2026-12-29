@use(Sunrice\Account\Routing\AccountRoutes)
@extends(\Sunrice\Account\View\Layout::site())
@include('account::partials.push-styles')

@section('content')
    <section class="account-auth">
        <h1 class="account-visually-hidden">{{ $seoTitle }}</h1>
        @if ($registration)
            <nav class="account-tabs" aria-label="{{ __('account::auth.login.title_open') }}">
                @foreach (['login' => __('account::auth.login.tab'), 'register' => __('account::auth.register.tab')] as $name => $label)
                    <a class="account-tabs__tab" href="{{ AccountRoutes::url('sunrice.account.'.$name) }}"
                       @if ($tab === $name) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
        @include('account::partials.messages')
        @include('account::auth.intro')
        @if ($tab === 'register')
            @include('account::auth.register-form', ['active' => true])
            @includeWhen($checkEmail, 'account::auth.check-email')
        @elseif ($loginEmail || ($errors->any() && is_string(old('email'))))
            @include('account::auth.login-form', ['bag' => 'default', 'active' => true])
        @else
            <form method="POST" action="{{ AccountRoutes::url('sunrice.account.login.attempt') }}" class="account-form">
                @csrf
                @php($bag = 'continue')
                <label class="account-field"><span>{{ __('account::auth.fields.email') }}</span>
                    <input type="email" name="email" value="{{ is_string(old('email')) ? old('email') : '' }}"
                           @include('account::partials.aria', ['name' => 'email'])
                           required maxlength="190" autocomplete="email" autofocus>
                    @include('account::partials.field-error', ['name' => 'email'])
                </label>
                <button type="submit" class="account-button account-button--primary">{{ __('account::auth.login.continue') }}</button>
            </form>
        @endif
    </section>
@endsection
