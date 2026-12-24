<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use UAMSWeb\Aether\MultisiteIdentities\Support\DepartmentHubAudit;
use UAMSWeb\Aether\MultisiteIdentities\Support\IdentityGlobalSet;

/**
 * Report opt-in Departmental News Hub sites whose `schema_subject` is
 * unpopulated (UAMS-Web/uams-statamic-archive#1556, moved here in #12).
 *
 * A hub site keys its schema entity node on the per-site `schema_subject`
 * global; a hub that opts in (names a `department_organization`) but leaves
 * `schema_subject` empty would render a broken, subject-less entity node.
 *
 * Reports rather than blocks: it exits non-zero when any hub site is missing a
 * `schema_subject`, or when the identity global set does not exist, so it can
 * gate a pre-launch check, and zero when every hub site is schema-complete or
 * there are no hub sites. Statamic registers it, as
 * it does every command in the add-on's `src/Commands` directory.
 *
 * @command php artisan multisite:audit-department-hubs
 */
#[Description('Report Departmental News Hub sites whose schema_subject is unpopulated')]
#[Signature('multisite:audit-department-hubs')]
class AuditDepartmentHubSites extends Command
{
    /**
     * Execute the console command.
     *
     * @param  DepartmentHubAudit  $audit  Finds the hub sites and those missing a subject.
     * @return int SUCCESS when every hub site is schema-complete or there is none; FAILURE when any hub site is missing a `schema_subject` or the global set does not exist.
     */
    public function handle(DepartmentHubAudit $audit): int
    {
        $hubs = $audit->hubs();

        // Fail on a set that does not exist, which is a configuration error rather than an empty audit
        if ($hubs === null) {
            $this->error(\sprintf('The global set "%s" that aether-multisite-identities.global_set_handle names does not exist.', IdentityGlobalSet::handle()));

            return self::FAILURE;
        }

        // Say so when no site is a hub, as there is nothing to audit
        if ($hubs === []) {
            $this->info('No site is designated a Departmental News Hub, so there is nothing to audit.');

            return self::SUCCESS;
        }

        $missing = array_keys(array_filter($hubs, fn (bool $complete): bool => ! $complete));

        if ($missing === []) {
            $this->info('All Departmental News Hub sites have a populated schema_subject.');

            return self::SUCCESS;
        }

        // List each hub site that would emit a broken entity node
        $this->error(\sprintf(
            '%d Departmental News Hub site(s) are missing a schema_subject and would emit a broken entity node:',
            \count($missing)
        ));

        foreach ($missing as $handle) {
            $this->line('  - '.$handle);
        }

        return self::FAILURE;
    }
}
