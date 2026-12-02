{{--
    The sign-in page. While the portal has the registration form ($registration), two tabs: signing in
    (auth.login-form) and creating an account (auth.register-form); $tab is the one open ('login' from
    /login, 'register' from /register). The tabs are links to those two addresses, so they work without
    JavaScript; with it they switch in place. Each form's errors show only in the tab that was open.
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
        <div id="account-panel-login" @if ($registration) role="tabpanel" aria-labelledby="account-tab-login" @endif @if ($tab !== 'login') hidden @endif>
            @include(\Sunrice\Account\View\Layout::view('auth.login-form'), ['bag' => $tab === 'login' ? 'default' : 'other-tab', 'active' => $tab === 'login'])
        </div>
        @if ($registration)
            <div id="account-panel-register" role="tabpanel" aria-labelledby="account-tab-register" @if ($tab !== 'register') hidden @endif>
                @include(\Sunrice\Account\View\Layout::view('auth.register-form'), ['bag' => $tab === 'register' ? 'default' : 'other-tab', 'active' => $tab === 'register'])
            </div>
            <script nonce="{{ cms_nonce() }}">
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
