{{--
    Plain styles for the account-* classes, pushed to the layout's head (the
    package's minimal layout and a site's own alike). A theme restyles them
    by setting the --account-* tokens (colours, focus ring, error icon, card
    spacing: docs "Restyling the account pages"), or its own rules for the classes.
--}}
<style nonce="{{ cms_nonce() }}">
    /* The tokens, for any layout: the package's own and a theme's (which sets its own over them, on :root or below).
       Dark colours only in the package's layout: a theme decides its own scheme.
       --account-danger reads at AA (4.5:1 and more) on --account-card, --account-bg and --account-danger-bg. */
    :where(:root) {
        --account-fg: #18181b; --account-muted: #71717a; --account-bg: #fafafa; --account-card: #fff; --account-line: #e4e4e7; --account-field-line: #8a8a93;
        --account-accent: #18181b; --account-on-accent: #fff;
        --account-danger: #b42318; --account-danger-bg: #fef3f2; --account-success: #15803d; --account-success-bg: #f0fdf4;
        --account-focus-ring: 2px solid var(--account-accent); --account-focus-offset: 2px;
        --account-error-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Cpath fill-rule='evenodd' d='M8 1a7 7 0 1 0 0 14A7 7 0 0 0 8 1Zm-.75 3.25h1.5v5h-1.5v-5Zm0 6.25h1.5V12h-1.5v-1.5Z'/%3E%3C/svg%3E");
        /* The sign-in cards, on a 4/8px scale. */
        --account-card-padding: 32px; --account-title-size: 1.5rem; --account-title-gap: 8px; --account-intro-gap: 24px;
        --account-label-gap: 8px; --account-error-gap: 4px; --account-field-gap: 16px; --account-button-gap: 24px; --account-links-gap: 16px;
    }
    @media (max-width: 720px) { :where(:root) { --account-card-padding: 24px; } }
    .account-site { color-scheme: light dark; }
    @media (prefers-color-scheme: dark) { .account-site { --account-fg: #f4f4f5; --account-muted: #a1a1aa; --account-bg: #09090b; --account-card: #18181b; --account-line: #27272a; --account-field-line: #71717a; --account-accent: #f4f4f5; --account-on-accent: #18181b; --account-danger: #f87171; --account-danger-bg: #332325; --account-success: #4ade80; --account-success-bg: #14261b; } }
    .account-body { margin: 0; background: var(--account-bg); color: var(--account-fg); font: 16px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
    .account-main { max-width: 64rem; margin: 0 auto; padding: 2.5rem 1rem 4rem; box-sizing: border-box; }
    .account-main *, .account-main *::before, .account-main *::after { box-sizing: border-box; }
    .account-main h1 { font-size: 1.75rem; line-height: 1.2; margin: 0 0 1.25rem; letter-spacing: -0.01em; }
    .account-main h2 { font-size: 1.15rem; margin: 2rem 0 .75rem; }
    .account-main a:not(.account-button) { color: inherit; text-underline-offset: 3px; }
    .account-actions { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; }
    .account-auth { max-width: 26rem; margin: 2rem auto; padding: var(--account-card-padding); background: var(--account-card); border: 1px solid var(--account-line); border-radius: 12px; }
    /* The card's rhythm: title → 8 → intro → 24 → messages → 16 → the form; 16 before the links below it. */
    .account-auth > * { margin-block: 0; }
    .account-auth > * + * { margin-top: var(--account-intro-gap); }
    .account-auth > .account-auth__title + p:not([class]) { margin-top: var(--account-title-gap); }
    .account-auth > .account-message + *, .account-auth > .account-tabs + .account-message { margin-top: var(--account-field-gap); }
    .account-auth > .account-visually-hidden + * { margin-top: 0; }
    .account-auth > :is(.account-auth__alt, .account-auth__resend) { margin-top: var(--account-links-gap); }
    .account-auth .account-auth__title { margin: 0; font-size: var(--account-title-size); line-height: 1.25; font-weight: 600; letter-spacing: -0.01em; }
    .account-auth > p:not([class]) { color: var(--account-muted); font-size: .95rem; }
    /* Outside the sign-in card (which spaces its children itself, above), a form, a message and the tabs keep a margin below. */
    :where(.account-form, .account-message, .account-tabs) { margin: 0 0 1rem; }
    .account-form { display: flex; flex-direction: column; gap: var(--account-field-gap); }
    .account-auth .account-form > .account-button--primary { margin-top: calc(var(--account-button-gap) - var(--account-field-gap)); }
    .account-field { display: flex; flex-direction: column; gap: var(--account-label-gap); font-size: .9rem; font-weight: 500; }
    .account-field input, .account-field select, .account-field textarea { font: inherit; font-weight: 400; color: inherit; background: var(--account-card); border: 1px solid var(--account-field-line); border-radius: 8px; padding: .6rem .75rem; width: 100%; }
    /* One focus ring for fields, buttons, links and checkboxes; a field's border stays as it is. */
    :is(.account-auth, .account, .account-main) :is(a, button, input, select, textarea):focus-visible { outline: var(--account-focus-ring); outline-offset: var(--account-focus-offset); }
    /* An invalid field: the danger border and a soft ring of it (the focus ring instead while focused). */
    .account-field :is(input, select, textarea)[aria-invalid="true"] { border-color: var(--account-danger); box-shadow: 0 0 0 3px var(--account-danger-ring, color-mix(in srgb, var(--account-danger) 16%, transparent)); }
    .account-field :is(input, select, textarea)[aria-invalid="true"]:focus-visible { box-shadow: none; }
    .account-check input[aria-invalid="true"] { accent-color: var(--account-danger); outline: 1px solid var(--account-danger); outline-offset: 1px; }
    .account-field__help { color: var(--account-muted); font-weight: 400; font-size: .85rem; }
    /* A field's message: small, regular weight, the danger colour and icon, right under the field. */
    .account-field__error { display: flex; align-items: flex-start; gap: 6px; color: var(--account-danger); font-weight: 400; font-size: .85rem; line-height: 1.25rem; }
    .account-field > .account-field__error { margin-top: calc(var(--account-error-gap) - var(--account-label-gap)); }
    .account-form > .account-field__error { margin-top: calc(var(--account-error-gap) - var(--account-field-gap)); }
    .account-field__error::before, .account-message--error::before { content: ""; flex: none; width: 1rem; height: 1rem; background: currentColor; -webkit-mask: var(--account-error-icon) center / contain no-repeat; mask: var(--account-error-icon) center / contain no-repeat; }
    .account-field__error a { color: inherit; font-weight: 600; text-decoration: underline; text-underline-offset: 2px; }
    .account-field__error::before { width: .875rem; height: .875rem; margin-top: .1875rem; }
    .account-check { display: flex; gap: .5rem; align-items: center; font-size: .9rem; }
    .account-button { display: inline-flex; justify-content: center; align-items: center; gap: .5rem; font: inherit; font-weight: 600; font-size: .95rem; padding: .65rem 1rem; border-radius: 8px; border: 1px solid var(--account-line); background: var(--account-card); color: inherit; cursor: pointer; text-decoration: none; }
    .account-button--primary { background: var(--account-accent); border-color: var(--account-accent); color: var(--account-on-accent); }
    .account-button--danger { color: var(--account-danger); border-color: currentColor; }
    .account-link { font: inherit; background: none; border: 0; padding: 0; color: inherit; text-decoration: underline; text-underline-offset: 3px; cursor: pointer; }
    .account-auth__link { font-size: .9rem; color: var(--account-muted); }
    .account-auth__hint { color: var(--account-muted); font-size: .9rem; margin: 0 0 .75rem; }
    .account-auth .account-auth__or { display: flex; align-items: center; gap: .75rem; color: var(--account-muted); font-size: .85rem; margin: var(--account-intro-gap) 0; }
    .account-auth__or::before, .account-auth__or::after { content: ""; flex: 1; border-top: 1px solid var(--account-line); }
    .account-auth .account-button--google { display: flex; }
    .account-tabs { display: flex; gap: 1.5rem; border-bottom: 1px solid var(--account-line); }
    .account-auth a.account-tabs__tab { padding: .5rem 0; margin-bottom: -1px; border-bottom: 2px solid transparent; color: var(--account-muted); font-weight: 600; text-decoration: none; }
    .account-auth a.account-tabs__tab[aria-selected="true"] { color: inherit; border-bottom-color: currentColor; }
    .account-visually-hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    .account-auth__alt { margin: 1.25rem 0 0; font-size: .9rem; color: var(--account-muted); }
    /* Above a form: one compact tinted banner, no border; an error has the icon. */
    .account-message { padding: .75rem 1rem; border-radius: 8px; border: 0; background: var(--account-bg); font-size: .9rem; font-weight: 400; line-height: 1.25rem; }
    .account-message--success { background: var(--account-success-bg); color: var(--account-success); }
    .account-message--error { position: relative; padding-left: 2.5rem; background: var(--account-danger-bg); color: var(--account-danger); }
    .account-message--error::before { position: absolute; top: .875rem; left: 1rem; margin: 0; }
    .account-message a { color: inherit; text-decoration: underline; text-underline-offset: 3px; }
    .account { display: grid; grid-template-columns: 13rem 1fr; gap: 2.5rem; align-items: start; }
    .account-nav { position: sticky; top: 1.5rem; display: flex; flex-direction: column; gap: 1rem; }
    .account-nav__list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: .15rem; }
    .account-nav__link { display: block; padding: .5rem .75rem; border-radius: 8px; text-decoration: none; }
    .account-nav__link:hover { background: var(--account-line); }
    .account-nav .account-nav__link.is-active { background: var(--account-accent); color: var(--account-on-accent); }
    .account-nav__signout { padding: 0 .75rem; font-size: .9rem; color: var(--account-muted); }
    .account__page { min-width: 0; }
    .account__page > form, .account-cards > *, .account-card { background: var(--account-card); border: 1px solid var(--account-line); border-radius: 12px; padding: 1.5rem; }
    .account-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr)); gap: 1rem; margin-top: 1.5rem; }
    .account-announcement { background: var(--account-card); border: 1px solid var(--account-line); border-left: 4px solid var(--account-accent); border-radius: 8px; padding: 1rem 1.25rem; margin: 0 0 1.5rem; }
    .account-main .account-announcement__title { margin: 0 0 .35rem; font-size: 1rem; }
    .account__page > form > p:first-child { margin-top: 0; }
    .account-announcement__message { margin: 0; }
    .break-all { word-break: break-all; }
    @media (max-width: 720px) { .account { grid-template-columns: 1fr; gap: 1.5rem; } .account-nav { position: static; } .account-nav__list { flex-direction: row; flex-wrap: wrap; } .account-auth { margin: 0 auto; } }
</style>
