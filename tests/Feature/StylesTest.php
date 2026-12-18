<?php

declare(strict_types=1);

beforeEach(function () {
    $this->css = view('account::partials.styles')->render();
});

it('gives the card and the account grid their own breathing room in any layout', function () {
    expect($this->css)->toContain('--account-card-width:')->toContain('--account-page-space:')->toContain('--account-edge:')
        ->toContain('margin-block: var(--account-page-space)')
        ->toContain('margin-inline: max(var(--account-edge), calc((100% - var(--account-card-width)) / 2))')
        ->toContain('margin-inline: var(--account-edge)');
});

it('leaves the package layout a centring frame, so no spacing doubles and no phone rule strips the card\'s room', function () {
    expect($this->css)->toContain('.account-main { max-width: 64rem; margin-inline: auto;')
        ->not->toContain('padding: 2.5rem 1rem 4rem')
        ->not->toContain('.account-auth { margin: 0 auto; }');
});

it('makes controls, tabs and menu links at least 44px touch targets', function () {
    expect($this->css)->toContain('--account-touch: 44px');

    foreach (['.account-button {', '.account-field :is(input, select) {', '.account-check {',
        'a.account-tabs__tab {', '.account-nav__link {', 'button.account-link {'] as $rule) {
        expect($this->css)->toContain($rule);
    }
    expect(substr_count($this->css, 'min-block-size: var(--account-touch)'))->toBeGreaterThanOrEqual(6);
});

it('sets 20px between fields and 4px from a field to its help and its error', function () {
    expect($this->css)->toContain('--account-field-gap: 20px')->toContain('--account-error-gap: 4px')
        ->toContain('.account-field > .account-field__help { margin-block-start: calc(var(--account-error-gap) - var(--account-label-gap)); }')
        ->toContain('.account-field > .account-field__error { margin-block-start: calc(var(--account-error-gap) - var(--account-label-gap)); }')
        ->toContain('.account-form > .account-field__error { margin-block-start: calc(var(--account-error-gap) - var(--account-field-gap)); }');
});

it('reads recovery links at full strength and groups two in a row', function () {
    expect($this->css)->toContain('.account-auth__link { font-size: .9rem; font-weight: 500; color: var(--account-fg); }')
        ->toContain('.account-form > .account-auth__link + .account-auth__link')
        ->toContain('.account-auth .account-auth__alt :is(a, .account-link) { color: var(--account-fg); font-weight: 500; }');
});

it('balances headings and keeps one visible focus ring', function () {
    expect($this->css)->toContain('text-wrap: balance')->toContain('text-wrap: pretty')
        ->toContain(':focus-visible')->toContain('outline: var(--account-focus-ring)')
        ->toContain('outline-offset: var(--account-focus-offset)');
});

it('uses RTL logical properties for all directional spacing', function () {
    foreach (['margin-top', 'margin-bottom', 'margin-left', 'margin-right', 'padding-top', 'padding-bottom',
        'padding-left', 'padding-right', 'border-top:', 'border-bottom', 'border-left', 'border-right',
        'top:', 'left:', 'right:'] as $physical) {
        expect($this->css)->not->toContain($physical);
    }
    expect($this->css)->toContain('padding-inline-start: 2.5rem')->toContain('inset-inline-start: 1rem')
        ->toContain('inset-block-start:')->toContain('border-inline-start: 4px solid var(--account-accent)')
        ->toContain('border-block-end')->toContain('margin-block-start');
});

it('keeps the theme override tokens a site already sets', function () {
    foreach (['--account-fg:', '--account-muted:', '--account-bg:', '--account-card:', '--account-line:',
        '--account-field-line:', '--account-accent:', '--account-on-accent:', '--account-danger:',
        '--account-danger-bg:', '--account-success:', '--account-success-bg:', '--account-focus-ring:',
        '--account-focus-offset:', '--account-error-icon:', '--account-card-padding:', '--account-title-size:',
        '--account-title-gap:', '--account-intro-gap:', '--account-label-gap:', '--account-error-gap:',
        '--account-field-gap:', '--account-button-gap:', '--account-links-gap:'] as $token) {
        expect($this->css)->toContain($token);
    }
});

it('ships the polish on the sign-in page', function () {
    $this->get('/account/login')->assertOk()
        ->assertSee('--account-touch: 44px', false)
        ->assertSee('--account-field-gap: 20px', false)
        ->assertSee('margin-inline: max(var(--account-edge)', false);
});
