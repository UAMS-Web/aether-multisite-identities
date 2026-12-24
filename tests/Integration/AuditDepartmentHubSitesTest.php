<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\PendingCommand;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\Variables;
use Statamic\Sites\Site as SiteObject;
use UAMSWeb\Aether\MultisiteIdentities\Commands\AuditDepartmentHubSites;
use UAMSWeb\Aether\MultisiteIdentities\Support\DepartmentHubAudit;

use function Pest\Laravel\artisan;

uses(MockeryPHPUnitIntegration::class);

covers(AuditDepartmentHubSites::class, DepartmentHubAudit::class);

/**
 * Coverage for the `multisite:audit-department-hubs` command (UAMS-Web/uams-statamic-archive#1556),
 * ported with it from the host's tests/Feature/Console/AuditDepartmentHubSitesTest.php (#12).
 *
 * The host's cases stubbed `uams-web/aether-people`'s `DepartmentHubResolver`; here the command
 * reads the identity global set itself, so each case mocks the set and the site list instead.
 *
 * @command  vendor/bin/pest tests/Integration/AuditDepartmentHubSitesTest.php
 */

/**
 * Mock the identity global set: each site's stored `department_organization` and `schema_subject`.
 *
 * @param  array<string, array{0: mixed, 1: mixed}|false>  $sites  Handle => [organization, subject],
 *                                                                 or false for no localization.
 * @param  string  $setHandle  The handle the set is looked up by.
 */
function hubAuditMockGlobals(array $sites, string $setHandle = 'uams_multisite_settings'): void
{
    $set = Mockery::mock(Statamic\Contracts\Globals\GlobalSet::class);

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

/**
 * Run the audit command and return its PendingCommand for fluent assertions.
 */
function runHubAudit(): PendingCommand
{
    $pending = artisan('multisite:audit-department-hubs');
    expect($pending)->toBeInstanceOf(PendingCommand::class);

    /** @var PendingCommand $pending */
    return $pending;
}

it('succeeds when every hub site is schema-complete', function (): void {
    hubAuditMockGlobals([
        'default' => [null, null],
        'medicine_hub' => [['org-1'], ['subject-1']],
        'surgery_hub' => ['org-2', 'subject-2'],
    ]);

    runHubAudit()
        ->expectsOutputToContain('All Departmental News Hub sites have a populated schema_subject.')
        ->doesntExpectOutputToContain('nothing to audit')
        ->assertExitCode(0);
});

it('fails and lists each hub site missing a schema_subject, in site order', function (): void {
    hubAuditMockGlobals([
        'complete_hub' => [['org-1'], ['subject-1']],
        'broken_hub' => [['org-2'], []],
        'not_a_hub' => [[], null],
        'also_broken' => [['org-3'], null],
    ]);

    runHubAudit()
        ->expectsOutputToContain('2 Departmental News Hub site(s) are missing a schema_subject and would emit a broken entity node:')
        ->expectsOutputToContain('  - broken_hub')
        ->expectsOutputToContain('  - also_broken')
        ->doesntExpectOutputToContain('  - complete_hub')
        ->doesntExpectOutputToContain('  - not_a_hub')
        ->assertExitCode(1);

    expect(app(DepartmentHubAudit::class)->hubs())->toBe(['complete_hub' => true, 'broken_hub' => false, 'also_broken' => false]);
});

it('exits zero and says so when no site is a hub', function (array $sites): void {
    /** @var array<string, array{0: mixed, 1: mixed}|false> $sites */
    hubAuditMockGlobals($sites);

    runHubAudit()
        ->expectsOutputToContain('No site is designated a Departmental News Hub, so there is nothing to audit.')
        ->doesntExpectOutputToContain('All Departmental News Hub sites')
        ->assertExitCode(0);
})->with([
    'sites with no organization' => [['default' => [null, null], 'medicine' => [[], ['subject-1']]]],
    'a site with no localization' => [['orphan' => false]],
    'no sites' => [[]],
]);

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

it('fails, naming the set, when the global set the config names does not exist', function (): void {
    // Name a set that does not exist
    config()->set('aether-multisite-identities.global_set_handle', 'missing_set');
    GlobalSet::shouldReceive('find')->with('missing_set')->andReturnNull();
    Site::shouldReceive('all')->never();

    // Expect a configuration failure, not an empty audit
    runHubAudit()
        ->expectsOutputToContain('The global set "missing_set" that aether-multisite-identities.global_set_handle names does not exist.')
        ->doesntExpectOutputToContain('nothing to audit')
        ->assertExitCode(1);
});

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

it("keeps the host command's signature", function (): void {
    expect(Artisan::all())->toHaveKey('multisite:audit-department-hubs');
});
