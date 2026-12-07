{{--
    After a submit that came back with errors, moves focus to the first invalid field on screen (it
    reads out its message) and scrolls it, with its message, to the middle of the screen, and clears a field's error colour once it is edited. Progressive: without
    JavaScript the messages and aria attributes are all there. Off with
    sunrice-account.errors.focus_first_invalid; publish this partial to replace it. Pushed to the
    layout's `head` stack, like the styles.
--}}
@if (config('sunrice-account.errors.focus_first_invalid', true) && \Sunrice\Account\View\FormErrors::any($errors))
    @pushOnce('head', 'sunrice-account-focus-invalid')
        <script nonce="{{ cms_nonce() }}">
            (() => {
                let first = null;
                const focus = () => {
                    // Not when someone has already moved on (an autofocus input doesn't count).
                    const active = document.activeElement;
                    if (first && active !== first && (! active || active === document.body || active.hasAttribute('autofocus'))) {
                        // The field with its message in the middle of the screen: focus alone scrolls only
                        // until the input's edge shows, leaving the message under a sticky bottom bar.
                        first.focus({ preventScroll: true });
                        (first.closest('.account-field') ?? first).scrollIntoView({ block: 'center' });
                    }
                };
                document.addEventListener('DOMContentLoaded', () => {
                    const invalid = [...document.querySelectorAll('.account-form [aria-invalid="true"]')]
                        .filter((input) => input.getClientRects().length > 0 && ! input.closest('[hidden], [inert]'));
                    invalid.forEach((input) => input.addEventListener('input', () => input.removeAttribute('aria-invalid'), { once: true }));
                    first = invalid[0] ?? null;
                    focus();
                });
                // An autofocus input takes focus at the first render, after DOMContentLoaded.
                window.addEventListener('load', () => requestAnimationFrame(focus), { once: true });
            })();
        </script>
    @endPushOnce
@endif
