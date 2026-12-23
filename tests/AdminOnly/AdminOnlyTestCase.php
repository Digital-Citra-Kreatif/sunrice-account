<?php

declare(strict_types=1);

namespace Sunrice\Account\Tests\AdminOnly;

use Sunrice\Account\Tests\TestCase;
use Sunrice\Cms\CmsServiceProvider;
use Workbench\App\Providers\AdminPanelProvider;

/**
 * An app with the admin and accounts, its CMS plugin not on the panel. In
 * the full run the CMS package is there but unused, and Laravel discovers
 * its provider; the CI job "admin only" removes it from vendor first.
 */
class AdminOnlyTestCase extends TestCase
{
    protected function getPackageProviders($app): array
    {
        $providers = array_diff(parent::getPackageProviders($app), [AdminPanelProvider::class]);
        if (! class_exists(CmsServiceProvider::class)) {
            $providers = array_diff($providers, [CmsServiceProvider::class]);
        }

        return [...array_values($providers), AdminOnlyPanelProvider::class];
    }
}
