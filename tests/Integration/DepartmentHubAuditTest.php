<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\Variables;
use Statamic\Sites\Site as SiteObject;
use UAMSWeb\Aether\MultisiteIdentities\Support\DepartmentHubAudit;

uses(MockeryPHPUnitIntegration::class);

covers(DepartmentHubAudit::class);

/**
 * How `DepartmentHubAudit` reads the identity global set: which stored values count as empty, which
 * sites it skips, and which set the config names. The command's own outcomes are in
 * AuditDepartmentHubSitesTest.php (#31).
 *
 * @command  vendor/bin/pest tests/Integration/DepartmentHubAuditTest.php
 */
it('reads a stored entries value as empty only when it holds no id', function (mixed $stored, bool $empty): void {
    hubAuditMockGlobals(['hub' => [['org-1'], $stored]]);

    expect(app(DepartmentHubAudit::class)->hubs())->toBe(['hub' => ! $empty]);
})->with([
    'a one-item list' => [['subject-1'], false],
    'a bare id' => ['subject-1', false],
    'a numeric id' => [[42], false],
    'a list led by an id' => [['subject-1', ''], false],
    'null' => [null, true],
    'an empty list' => [[], true],
    'an empty string' => ['', true],
    'a list led by an empty string' => [['', 'subject-1'], true],
    'false' => [false, true],
    'a list led by false' => [[false], true],
    'a list led by a list' => [[['subject-1']], true],
]);

it('treats the organization the same way when deciding a site is a hub', function (mixed $stored, bool $hub): void {
    hubAuditMockGlobals(['site' => [$stored, null]]);

    expect(app(DepartmentHubAudit::class)->hubs())->toBe($hub ? ['site' => false] : []);
})->with([
    'a one-item list' => [['org-1'], true],
    'a bare id' => ['org-1', true],
    'an empty string' => ['', false],
    'false' => [false, false],
    'a list led by an empty string' => [[''], false],
]);

it('finds no hub, without a warning, when the site list is not iterable', function (): void {
    $set = Mockery::mock(Statamic\Contracts\Globals\GlobalSet::class);
    $set->shouldNotReceive('in');
    GlobalSet::shouldReceive('find')->with('uams_multisite_settings')->andReturn($set);
    Site::shouldReceive('all')->andReturnNull();

    expect(app(DepartmentHubAudit::class)->hubs())->toBe([]);
});

it('skips a site whose handle is not a string, and keeps walking', function (): void {
    $nullHandle = Mockery::mock(SiteObject::class);
    $nullHandle->shouldReceive('handle')->andReturnNull();
    $hub = Mockery::mock(SiteObject::class);
    $hub->shouldReceive('handle')->andReturn('hub');
    Site::shouldReceive('all')->andReturn(collect([$nullHandle, $hub]));

    $variables = Mockery::mock(Variables::class);
    $variables->shouldReceive('get')->with('department_organization')->andReturn(['org-1']);
    $variables->shouldReceive('get')->with('schema_subject')->andReturn(null);
    $set = Mockery::mock(Statamic\Contracts\Globals\GlobalSet::class);
    $set->shouldReceive('in')->once()->with('hub')->andReturn($variables);
    GlobalSet::shouldReceive('find')->with('uams_multisite_settings')->andReturn($set);

    expect(app(DepartmentHubAudit::class)->hubs())->toBe(['hub' => false]);
});

it('reads the global set the config names', function (): void {
    config()->set('aether-multisite-identities.global_set_handle', 'site_identity');
    hubAuditMockGlobals(['hub' => [['org-1'], null]], setHandle: 'site_identity');

    expect(app(DepartmentHubAudit::class)->hubs())->toBe(['hub' => false]);
});

it('refuses a global set handle that names no set, naming the setting', function (mixed $handle, string $type): void {
    // Point the config at a value that names no set
    config()->set('aether-multisite-identities.global_set_handle', $handle);

    // Audit, keeping the message of the error it throws
    $message = null;
    try {
        app(DepartmentHubAudit::class)->hubs();
    } catch (InvalidArgumentException $invalidArgumentException) {
        $message = $invalidArgumentException->getMessage();
    }

    // Expect the whole message: the setting's name and the type it holds
    expect($message)->toBe("aether-multisite-identities.global_set_handle must name a global set; it is {$type}.");
})->with([
    'unset' => [null, 'null'],
    'empty' => ['', 'string'],
]);
