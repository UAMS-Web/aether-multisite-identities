<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities;

use InvalidArgumentException;
use Statamic\Facades\Blueprint;
use Statamic\Facades\YAML;
use Statamic\Fields\BlueprintRepository;
use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\MultisiteIdentities\Support\SiteTreeCache;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Register the add-on's tags, fieldtypes, listeners, routes and
 * the like here, using the properties `AddonServiceProvider` documents, or in
 * `bootAddon()` for anything that needs Statamic booted first.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js.
    // The one marker below removes all four item mutants, for that one reason.
    // check-mutate-ignore-breadth reports a marker that removes more than one, so it is recorded
    // in tests/mutate-ignore-breadth.baseline.json; remove that entry when the marker goes.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * Register the add-on's bindings.
     */
    #[\Override]
    public function register(): void
    {
        // Let Statamic register the add-on first
        parent::register();

        // One multisite tree per request, so its cache is read at most once
        $this->app->scoped(SiteTreeCache::class);
    }

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Serve the identity globals blueprint for the configured set
        $this->registerIdentityBlueprint();
    }

    /**
     * Serve the add-on's identity globals blueprint as the blueprint of the
     * global set that `global_set_handle` names.
     *
     * It is registered as a fallback, so a host's own
     * `resources/blueprints/globals/<handle>.yaml` still takes precedence.
     *
     * @throws InvalidArgumentException When `global_set_handle` is not a non-empty string.
     */
    public function registerIdentityBlueprint(): void
    {
        // Read the handle of the identity global set
        $handle = config('aether-multisite-identities.global_set_handle');

        // Refuse a handle that names no set, saying which setting to fix
        if (! is_string($handle) || $handle === '') {
            throw new InvalidArgumentException('aether-multisite-identities.global_set_handle must name a global set; it is '.get_debug_type($handle).'.');
        }

        // Resolve the blueprint from the add-on's file when the host has none of its own
        app(BlueprintRepository::class)->setFallback(
            'globals.'.$handle,
            fn () => Blueprint::make()->setContents(YAML::file(self::identityBlueprintPath())->parse()),
        );
    }

    /**
     * The path of the add-on's identity globals blueprint.
     *
     * @return string The absolute path of `uams_multisite_settings.yaml`.
     */
    public static function identityBlueprintPath(): string
    {
        return __DIR__.'/../resources/blueprints/globals/uams_multisite_settings.yaml';
    }
}
