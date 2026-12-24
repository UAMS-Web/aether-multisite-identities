<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Events\GlobalSetDeleted;
use Statamic\Events\GlobalSetSaved;
use Statamic\Events\GlobalVariablesDeleted;
use Statamic\Events\GlobalVariablesSaved;
use Statamic\Events\StacheCleared;
use Statamic\Events\StacheWarmed;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Globals\Variables;
use Statamic\Sites\Site as SiteObject;
use Statamic\Stache\Stores\Store;
use UAMSWeb\Aether\MultisiteIdentities\Support\SiteTreeCache;
use UAMSWeb\Aether\MultisiteIdentities\Support\SiteTreeSnapshot;

uses(MockeryPHPUnitIntegration::class);

/**
 * The multisite tree search reads, built from the identity global set and cached
 * (UAMS-Web/uams-statamic#480), ported with the class from the host's
 * tests/Feature/Support/Multisite/SiteTreeCacheTest.php (#6).
 *
 * Each case mocks the global set and points the two Stache stores the fingerprint reads at a
 * throwaway directory. The host's cases that state its real tree's figures read its content
 * repository, so they stay in the host.
 *
 * @command  vendor/bin/pest tests/Integration/SiteTreeCacheTest.php
 */
/**
 * A Stache store, as the store its key names.
 *
 * @param  string  $key  The store's key.
 */
function siteTreeStore(string $key): Store
{
    $store = Stache::store($key);
    expect($store)->toBeInstanceOf(Store::class);

    /** @var Store $store */
    return $store;
}

$stores = [];

beforeEach(function () use (&$stores): void {
    Cache::forget(SiteTreeCache::KEY);
    $stores = [
        'globals' => siteTreeStore('globals')->directory(),
        'global-variables' => siteTreeStore('global-variables')->directory(),
    ];
});

afterEach(function () use (&$stores): void {
    foreach ($stores as $store => $directory) {
        siteTreeStore($store)->directory($directory);
    }

    Cache::forget(SiteTreeCache::KEY);
});

/**
 * Mock the global set: each site's origin and stored `subject`, as `value()` reads it.
 *
 * @param  array<string, array{0: string|null|false, 1: mixed}>  $sites  Handle => [origin locale,
 *                                                                       null for a root, false for no localization; the `subject` value()`].
 * @param  int|null  $finds  How many times the set may be looked up, or null for any number.
 * @param  string  $setHandle  The handle the set is looked up by.
 */
function siteTreeMockGlobals(array $sites, ?int $finds = null, string $setHandle = 'uams_multisite_settings'): void
{
    $set = Mockery::mock(Statamic\Contracts\Globals\GlobalSet::class);

    // A stray site the contract allows but no handle can come from, ahead of the real ones
    $siteObjects = [new stdClass];

    foreach ($sites as $handle => [$originLocale, $subject]) {
        $site = Mockery::mock(SiteObject::class);
        $site->shouldReceive('handle')->andReturn($handle);
        $siteObjects[] = $site;

        if ($originLocale === false) {
            $set->shouldReceive('in')->with($handle)->andReturnNull();

            continue;
        }

        $origin = null;
        if (\is_string($originLocale)) {
            $origin = Mockery::mock(Variables::class);
            $origin->shouldReceive('locale')->andReturn($originLocale);
        }

        $variables = Mockery::mock(Variables::class);
        $variables->shouldReceive('origin')->andReturn($origin);
        // A closure answers at read time, so a test can change the subject between requests
        $subject instanceof Closure
            ? $variables->shouldReceive('value')->with('subject')->andReturnUsing($subject)
            : $variables->shouldReceive('value')->with('subject')->andReturn($subject);
        $set->shouldReceive('in')->with($handle)->andReturn($variables);
    }

    Site::shouldReceive('all')->andReturn(collect($siteObjects));
    $find = GlobalSet::shouldReceive('find')->with($setHandle)->andReturn($set);

    if ($finds !== null) {
        $find->times($finds);
    }
}

/**
 * Point the two Stache stores at a throwaway directory holding a copy of each file the
 * fingerprint reads, and return the directory.
 *
 * @param  string  $handle  The handle the set's files are named after.
 */
function siteTreeThrowawayStores(string $handle = 'uams_multisite_settings'): string
{
    $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'site-tree-'.uniqid();
    $files = new Filesystem;
    $files->ensureDirectoryExists($root.'/medicine');
    file_put_contents($root.'/'.$handle.'.yaml', "sites:\n  default: null\n  medicine: default\n");
    file_put_contents($root.'/medicine/'.$handle.'.yaml', "subject: major_entity\n");

    siteTreeStore('globals')->directory($root);
    siteTreeStore('global-variables')->directory($root);

    return $root;
}

/**
 * A fresh cache, as the next request gets one.
 */
function nextRequestTree(): SiteTreeSnapshot
{
    return (new SiteTreeCache)->snapshot();
}

it("reads each site's origin and subject through value(), and a missing localization as a root with none", function (): void {
    siteTreeThrowawayStores();
    siteTreeMockGlobals([
        'detached' => [false, null],
        'default' => [null, 'root'],
        'inside' => ['default', 'root'],
        'inside_blog' => ['inside', 'root'],
        'medicine' => ['default', 'major_entity'],
        'odd' => ['default', ['not', 'a', 'string']],
    ]);

    $tree = nextRequestTree();

    expect($tree->parents)->toBe(['detached' => null, 'default' => null, 'inside' => 'default', 'inside_blog' => 'inside', 'medicine' => 'default', 'odd' => 'default'])
        ->and($tree->subjects)->toBe(['detached' => null, 'default' => 'root', 'inside' => 'root', 'inside_blog' => 'root', 'medicine' => 'major_entity', 'odd' => null])
        ->and($tree->nearestTier('inside_blog'))->toBe('inside');
});

it('builds no tree from a missing global set', function (): void {
    siteTreeThrowawayStores();
    $default = Mockery::mock(SiteObject::class);
    $default->shouldReceive('handle')->andReturn('default');
    Site::shouldReceive('all')->andReturn(collect([$default]));
    GlobalSet::shouldReceive('find')->with('uams_multisite_settings')->andReturnNull();

    expect(nextRequestTree()->parents)->toBe(['default' => null]);
});

it('reads the global set once while the files are unchanged, and once per request instance', function (): void {
    siteTreeThrowawayStores();
    siteTreeMockGlobals(['default' => [null, 'root'], 'medicine' => ['default', 'major_entity'], 'dept' => ['medicine', 'sub_entity']], finds: 1);

    $cache = new SiteTreeCache;
    $first = $cache->snapshot();

    expect($cache->snapshot())->toBe($first)
        ->and(nextRequestTree()->covered('medicine'))->toBe(['medicine', 'dept'])
        ->and(Cache::get(SiteTreeCache::KEY))->toHaveKeys(['fingerprint', 'parents', 'subjects']);
});

it('rebuilds when a file the global set is stored in changes, with no event and no manual clear', function (string $file, ?string $contents): void {
    $root = siteTreeThrowawayStores();
    siteTreeMockGlobals(['default' => [null, 'root'], 'medicine' => ['default', 'major_entity']], finds: 2);

    nextRequestTree();
    $contents === null ? unlink($root.'/'.$file) : file_put_contents($root.'/'.$file, $contents);
    nextRequestTree();
    nextRequestTree();

    (new Filesystem)->deleteDirectory($root);
})->with([
    'an origin in the set file' => ['uams_multisite_settings.yaml', "sites:\n  default: null\n  medicine: health\n"],
    'a subject in a variables file' => ['medicine/uams_multisite_settings.yaml', "subject: sub_entity\n"],
    'a variables file emptied' => ['medicine/uams_multisite_settings.yaml', ''],
    'a variables file removed' => ['medicine/uams_multisite_settings.yaml', null],
    "a variables file given the set file's contents" => ['medicine/uams_multisite_settings.yaml', "sites:\n  default: null\n  medicine: default\n"],
]);

it('rebuilds over a stored entry that is malformed or from other files', function (mixed $stored): void {
    siteTreeThrowawayStores();
    siteTreeMockGlobals(['default' => [null, 'root'], 'medicine' => ['default', 'major_entity'], 'dept' => ['medicine', 'sub_entity']], finds: 1);
    Cache::forever(SiteTreeCache::KEY, $stored);

    expect(nextRequestTree()->covered('medicine'))->toBe(['medicine', 'dept']);
})->with([
    'another fingerprint' => [['fingerprint' => 'stale', 'parents' => ['medicine' => null], 'subjects' => ['medicine' => null]]],
    'not an array' => ['tree'],
    'no fingerprint' => [['fingerprint' => null, 'subjects' => []]],
]);

it("changes the next request's result when a subject or an origin is saved", function (string $event): void {
    siteTreeThrowawayStores();
    $medicine = 'major_entity';
    siteTreeMockGlobals(['default' => [null, 'root'], 'medicine' => ['default', function () use (&$medicine): string {
        return $medicine;
    }], 'dept' => ['medicine', 'sub_entity']]);
    expect(nextRequestTree()->nearestTier('dept'))->toBe('medicine');

    // The same files, so only the event can tell the cache the tree moved
    $medicine = 'sub_entity';
    expect(nextRequestTree()->nearestTier('dept'))->toBe('medicine');

    $set = Mockery::mock(Statamic\Contracts\Globals\GlobalSet::class)->shouldIgnoreMissing();
    $set->shouldReceive('handle')->andReturn('probe');
    $variables = Mockery::mock(Variables::class)->shouldIgnoreMissing();
    $variables->shouldReceive('globalSet')->andReturn($set);
    event(match ($event) {
        'set saved' => new GlobalSetSaved($set),
        'set deleted' => new GlobalSetDeleted($set),
        'variables saved' => new GlobalVariablesSaved($variables),
        'variables deleted' => new GlobalVariablesDeleted($variables),
        'stache cleared' => new StacheCleared,
        'stache warmed' => new StacheWarmed,
        default => throw new RuntimeException('No event named '.$event),
    });

    expect(Cache::has(SiteTreeCache::KEY))->toBeFalse()
        ->and(nextRequestTree()->nearestTier('dept'))->toBeNull();
})->with(['set saved', 'set deleted', 'variables saved', 'variables deleted', 'stache cleared', 'stache warmed']);

it("reads the global set the config names, and fingerprints that set's files", function (): void {
    // Name another set, with files of its own
    config()->set('aether-multisite-identities.global_set_handle', 'site_identity');
    $root = siteTreeThrowawayStores('site_identity');
    siteTreeMockGlobals(['default' => [null, 'root'], 'medicine' => ['default', 'major_entity']], finds: 2, setHandle: 'site_identity');

    // Expect the tree from that set, then a rebuild once one of its files changes
    expect(nextRequestTree()->parents)->toBe(['default' => null, 'medicine' => 'default']);
    file_put_contents($root.'/medicine/site_identity.yaml', "subject: sub_entity\n");
    nextRequestTree();

    (new Filesystem)->deleteDirectory($root);
});

it('keeps the cache key the host stored the tree under', function (): void {
    // A changed key would leave the host's entry behind as an orphan
    expect(SiteTreeCache::KEY)->toBe('multisite.search-site-tree');
});

it('serves one cache instance per request scope', function (): void {
    // Resolve the cache twice in one scope, then again in the next
    $first = app(SiteTreeCache::class);
    $again = app(SiteTreeCache::class);
    app()->forgetScopedInstances();

    // Expect one instance within a scope and a new one after it
    expect($again)->toBe($first)
        ->and(app(SiteTreeCache::class))->not->toBe($first);
});

it('rebuilds over an entry with the current fingerprint and a malformed tree', function (string $broken): void {
    // Store a good entry, then break one half of its tree under the same fingerprint
    siteTreeThrowawayStores();
    siteTreeMockGlobals(['default' => [null, 'root'], 'medicine' => ['default', 'major_entity'], 'dept' => ['medicine', 'sub_entity']], finds: 2);
    nextRequestTree();
    $stored = Cache::get(SiteTreeCache::KEY);
    expect($stored)->toBeArray();

    /** @var array<string, mixed> $stored */
    $stored[$broken] = 'tree';
    Cache::forever(SiteTreeCache::KEY, $stored);

    // Expect the tree built again from the set
    expect(nextRequestTree()->covered('medicine'))->toBe(['medicine', 'dept']);
})->with(['parents', 'subjects']);

it('refuses a global set handle that names no set, naming the setting', function (mixed $handle, string $type): void {
    // Point the config at a value that names no set
    siteTreeThrowawayStores();
    config()->set('aether-multisite-identities.global_set_handle', $handle);

    // Read the tree, keeping the message of the error it throws
    $message = null;
    try {
        nextRequestTree();
    } catch (InvalidArgumentException $invalidArgumentException) {
        $message = $invalidArgumentException->getMessage();
    }

    // Expect the whole message: the setting's name and the type it holds
    expect($message)->toBe("aether-multisite-identities.global_set_handle must name a global set; it is {$type}.");
})->with([
    'unset' => [null, 'null'],
    'empty' => ['', 'string'],
]);
