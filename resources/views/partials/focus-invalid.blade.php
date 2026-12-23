{{--
    After a submit that came back with errors, moves focus to the first invalid field on screen (it
    reads out its message) and scrolls it, with its message, to the middle of the screen (again once
    the page has loaded, unless the visitor has scrolled), and clears a field's error colour once it is
    edited. Progressive: without JavaScript the messages and aria attributes are all there. Off with
    sunrice-account.errors.focus_first_invalid; publish this partial to replace it. Pushed to the
    layout's `head` stack, like the styles.
--}}
@if (config('sunrice-account.errors.focus_first_invalid', true) && \Sunrice\Account\View\FormErrors::any($errors))
    @pushOnce('head', 'sunrice-account-focus-invalid')
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
            (() => {
                let first = null;
                let moved = false;
                // The field with its message in the middle of the screen, at once: focus alone scrolls only until
                // the input's edge shows (its message stays under a sticky bottom bar), and a smooth scroll
                // (scroll-behavior: smooth) is cut short by the page still loading.
                const show = () => (first.closest('.account-field') ?? first).scrollIntoView({ block: 'center', behavior: 'instant' });
                const focus = () => {
                    if (! first) return;
                    // Not when someone has already moved on (an autofocus input doesn't count).
                    const active = document.activeElement;
                    if (active === first) {
                        if (! moved) show();
                    } else if (! active || active === document.body || active.hasAttribute('autofocus')) {
                        first.focus({ preventScroll: true });
                        show();
                    }
                };
                for (const type of ['wheel', 'touchmove', 'keydown']) {
                    addEventListener(type, () => { moved = true; }, { once: true, passive: true });
                }
                document.addEventListener('DOMContentLoaded', () => {
                    const invalid = [...document.querySelectorAll('.account-form [aria-invalid="true"]')]
                        .filter((input) => input.getClientRects().length > 0 && ! input.closest('[hidden], [inert]'));
                    invalid.forEach((input) => input.addEventListener('input', () => input.removeAttribute('aria-invalid'), { once: true }));
                    first = invalid[0] ?? null;
                    focus();
                });
                // An autofocus input takes focus at the first render, and fonts and styles can move the field: again once loaded.
                window.addEventListener('load', () => requestAnimationFrame(focus), { once: true });
            })();
        </script>
    @endPushOnce
@endif
