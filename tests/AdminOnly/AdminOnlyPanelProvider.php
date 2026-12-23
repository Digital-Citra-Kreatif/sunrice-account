<?php

declare(strict_types=1);

namespace Sunrice\Account\Tests\AdminOnly;

use Sunrice\Account\AccountPlugin;
use Sunrice\Account\Admin\AccountUserResource;
use Sunrice\Admin\Panel;
use Sunrice\Admin\PanelProvider;

/** A panel with accounts and no CMS. */
final class AdminOnlyPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->path('admin')->userResource(AccountUserResource::class)->plugin(AccountPlugin::make());
    }
}
