<?php

declare(strict_types=1);

namespace Sunrice\Account\Support;

use Sunrice\Admin\Panel;

/**
 * Whether the site runs on the Sunrice CMS, which accounts work without:
 * its plugin is on the panel. The package being installed isn't enough.
 *
 * @internal
 */
final class Cms
{
    /** CmsPlugin::ID, which can't be read while the CMS isn't installed. */
    public const PLUGIN = 'cms';

    public static function registered(): bool
    {
        return app(Panel::class)->hasPlugin(self::PLUGIN);
    }
}
