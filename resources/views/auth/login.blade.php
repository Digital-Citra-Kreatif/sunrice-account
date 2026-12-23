{{--
    The sign-in page. While the portal has the registration form ($registration), two tabs: signing in
    (auth.login-form) and creating an account (auth.register-form); $tab is the one open: the tab of the
    form that came back with errors, else 'login' from /login and 'register' from /register
    (FormErrors::tab). The tabs are links to those two addresses, so they work without JavaScript; with
    it they switch in place. Each form shows only its own errors and input: the registration form's
    are in their own bag (FormErrors::REGISTER). auth.intro (empty here) is a theme's place for a line
    above the forms, so it needn't copy this page.
--}}
@extends(\Sunrice\Account\View\Layout::site())
@include(\Sunrice\Account\View\Layout::view('partials.push-styles'))

@section('content')
    @php($query = request()->getQueryString())
    <section class="account-auth">
        @if ($registration)
            <h1 class="account-visually-hidden">{{ __('account::auth.login.title_open') }}</h1>
            <div class="account-tabs" role="tablist">
                @foreach (['login' => __('account::auth.login.tab'), 'register' => __('account::auth.register.tab')] as $name => $label)
                    <a class="account-tabs__tab" role="tab" id="account-tab-{{ $name }}" aria-controls="account-panel-{{ $name }}" aria-selected="{{ $tab === $name ? 'true' : 'false' }}" tabindex="{{ $tab === $name ? '0' : '-1' }}" data-account-tab
                        href="{{ \Sunrice\Account\Routing\AccountRoutes::url('sunrice.account.'.$name).($query ? '?'.$query : '') }}">{{ $label }}</a>
                @endforeach
            </div>
        @else
            <h1 class="account-auth__title">{{ __($codes && $codeRegistration ? 'account::auth.login.title_open' : 'account::auth.login.title') }}</h1>
        @endif
        @include(\Sunrice\Account\View\Layout::view('partials.messages'))
        @include(\Sunrice\Account\View\Layout::view('auth.intro'))
        <div id="account-panel-login" @if ($registration) role="tabpanel" aria-labelledby="account-tab-login" @endif @if ($tab !== 'login') hidden @endif>
            @include(\Sunrice\Account\View\Layout::view('auth.login-form'), ['bag' => 'default', 'active' => $tab === 'login'])
        </div>
        @if ($registration)
            <div id="account-panel-register" role="tabpanel" aria-labelledby="account-tab-register" @if ($tab !== 'register') hidden @endif>
                @include(\Sunrice\Account\View\Layout::view('auth.register-form'), ['active' => $tab === 'register'])
            </div>
            <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
                (() => {
                    const tabs = [...document.querySelectorAll('[data-account-tab]')];
                    const open = (tab, focus) => {
                        for (const each of tabs) {
                            const on = each === tab;
                            each.setAttribute('aria-selected', on ? 'true' : 'false');
                            each.tabIndex = on ? 0 : -1;
                            document.getElementById(each.getAttribute('aria-controls')).hidden = ! on;
                        }
                        history.replaceState(history.state, '', tab.href);
                        if (focus) tab.focus();
                    };
                    // "Sign in" under "This email already has an account": the sign-in tab, its email filled in already.
                    for (const link of document.querySelectorAll('[data-account-open-tab]')) {
                        link.addEventListener('click', (event) => {
                            const tab = tabs.find((each) => each.id === 'account-tab-' + link.dataset.accountOpenTab);
                            if (! tab || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
                            event.preventDefault();
                            open(tab, false);
                            const panel = document.getElementById(tab.getAttribute('aria-controls'));
                            const field = panel.querySelector('input[name="email"]');
                            if (field && ! field.value) field.value = new URL(link.href).searchParams.get('email') || '';
                            (panel.querySelector(field && field.value ? 'input[type="password"]' : 'input[name="email"]') || tab).focus();
                        });
                    }
                    tabs.forEach((tab, i) => {
                        tab.addEventListener('click', (event) => {
                            if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
                            event.preventDefault();
                            open(tab, false);
                        });
                        tab.addEventListener('keydown', (event) => {
                            const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
                            if (! step) return;
                            event.preventDefault();
                            open(tabs[(i + step + tabs.length) % tabs.length], true);
                        });
                    });
                })();
            </script>
        @endif
    </section>
@endsection
