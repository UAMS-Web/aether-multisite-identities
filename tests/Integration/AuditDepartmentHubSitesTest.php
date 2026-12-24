<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\PendingCommand;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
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
 * The audit's own reading of the set (value shapes, skipped sites, the configured handle) is in
 * DepartmentHubAuditTest.php, split out so neither class bounds the parallel run (#31).
 *
 * @command  vendor/bin/pest tests/Integration/AuditDepartmentHubSitesTest.php
 */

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

it("keeps the host command's signature", function (): void {
    expect(Artisan::all())->toHaveKey('multisite:audit-department-hubs');
});
