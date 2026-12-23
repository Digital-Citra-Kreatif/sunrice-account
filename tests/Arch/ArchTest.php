<?php

declare(strict_types=1);

use Sunrice\Account\AccountServiceProvider;
use Sunrice\Account\Support\Locales;

arch('every file declares strict types')
    ->expect('Sunrice\Account')
    ->toUseStrictTypes();

arch('accounts never depend on the plugins built on them')
    ->expect('Sunrice\Account')
    ->not->toUse(['Sunrice\Commerce']);

arch('the CMS is optional: only what asks for it first uses it')
    ->expect('Sunrice\Account')
    ->not->toUse(['Sunrice\Cms'])
    ->ignoring([AccountServiceProvider::class, Locales::class]);

arch('no debugging left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();
