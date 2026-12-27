<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities;

use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Statamic\Facades\Blueprint;
use Statamic\Facades\YAML;
use Statamic\Fields\BlueprintRepository;
use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\MultisiteIdentities\Support\IdentityGlobalSet;
use UAMSWeb\Aether\MultisiteIdentities\Support\Imaging\BrandLogoRasterizer;
use UAMSWeb\Aether\MultisiteIdentities\Support\Imaging\LogoRasterConfig;
use UAMSWeb\Aether\MultisiteIdentities\Support\Imaging\SvgRasterizer;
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
     * The add-on's tags, which schema templates and other stored content call. Statamic
     * parses that Antlers as user content, where only listed tags run.
     *
     * @var list<string>
     */
    private const array CONTENT_TAGS = [
        'footer_logo',
        'footer_logo:*',
        'get_global',
        'get_global:*',
        'get_schema_logo_urls',
        'get_schema_logo_urls:*',
        'global_origin',
        'global_origin:*',
        'logo_raster_fallback',
        'logo_raster_fallback:*',
    ];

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
        // One multisite tree per request, so its cache is read at most once
        $this->app->scoped(SiteTreeCache::class);

        // One brand logo rasterizer, caching its PNGs under the web root so no storage:link
        // symlink is needed, and rasterizing through Imagick
        $this->app->singleton(BrandLogoRasterizer::class, fn (): BrandLogoRasterizer => new BrandLogoRasterizer(
            SvgRasterizer::imagick(),
            Storage::build([
                'driver' => 'local',
                'root' => public_path(),
                'url' => '/',
                'visibility' => 'public',
            ]),
            LogoRasterConfig::cacheDirectory(),
            LogoRasterConfig::height(),
        ));
    }

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Serve the identity globals blueprint for the configured set
        $this->registerIdentityBlueprint();

        // Let the add-on's tags run in content
        $this->allowContentTags();
    }

    /**
     * Add the add-on's tags to Statamic's content allow list, keeping what the host
     * lists. A host blocks one by listing its name followed by `:*` in
     * `statamic.antlers.guardedContentTags`.
     */
    public function allowContentTags(): void
    {
        // An unset list means Statamic's defaults, which `@default` keeps.
        // Statamic casts a single string to a list, so it is read the same way here.
        $listed = (array) (config('statamic.antlers.allowedContentTags') ?? '@default');

        // Add only the entries the host does not already list
        $missing = array_filter(self::CONTENT_TAGS, static fn (string $tag): bool => ! \in_array($tag, $listed, true));

        config()->set('statamic.antlers.allowedContentTags', [...array_values($listed), ...$missing]);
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
        // Read the handle of the identity global set, which refuses one that names no set
        $handle = IdentityGlobalSet::handle();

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
