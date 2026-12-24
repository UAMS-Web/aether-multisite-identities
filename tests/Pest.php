<?php

/**
 * Pest configuration for the add-on.
 *
 * Integration tests boot a minimal Statamic through Orchestra Testbench via
 * `Tests\TestCase`; Unit tests stay on PHPUnit's own base class and boot
 * nothing. Shared helpers and custom expectations go here when the suite
 * grows them.
 */

declare(strict_types=1);

use Statamic\Contracts\Globals\GlobalSet as GlobalSetContract;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\Variables;
use Statamic\Sites\Site as SiteObject;
use UAMSWeb\Aether\MultisiteIdentities\Tests\TestCase;

pest()->extend(TestCase::class)->in('Integration');

/**
 * Mock the identity global set for the department hub audit tests (#31): each site's stored
 * `department_organization` and `schema_subject`.
 *
 * @param  array<string, array{0: mixed, 1: mixed}|false>  $sites  Handle => [organization, subject],
 *                                                                 or false for no localization.
 * @param  string  $setHandle  The handle the set is looked up by.
 */
function hubAuditMockGlobals(array $sites, string $setHandle = 'uams_multisite_settings'): void
{
    $set = Mockery::mock(GlobalSetContract::class);

    // A stray entry the contract allows, and a blank handle, ahead of the real sites
    $blank = Mockery::mock(SiteObject::class);
    $blank->shouldReceive('handle')->andReturn('');
    $siteObjects = [new stdClass, $blank];

    foreach ($sites as $handle => $values) {
        $site = Mockery::mock(SiteObject::class);
        $site->shouldReceive('handle')->andReturn($handle);
        $siteObjects[] = $site;

        if ($values === false) {
            $set->shouldReceive('in')->with($handle)->andReturnNull();

            continue;
        }

        [$organization, $subject] = $values;
        $variables = Mockery::mock(Variables::class);
        $variables->shouldReceive('get')->with('department_organization')->andReturn($organization);
        $variables->shouldReceive('get')->with('schema_subject')->andReturn($subject);
        $set->shouldReceive('in')->with($handle)->andReturn($variables);
    }

    Site::shouldReceive('all')->andReturn(collect($siteObjects));
    GlobalSet::shouldReceive('find')->with($setHandle)->andReturn($set);
}
