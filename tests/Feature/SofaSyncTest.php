<?php

use App\Enums\DataSource;
use App\Filament\Resources\MajorOperatingSystemResource\Pages\ListMajorOperatingSystems;
use App\Models\HardwareModel;
use App\Models\MajorOperatingSystem;
use App\Models\MinorOperatingSystem;
use App\Models\User;
use App\Notifications\MajorVersionAwaitingApproval;
use App\Notifications\SofaSyncFailed;
use App\Services\Sofa\SofaFeed;
use App\Services\Sofa\SofaFeedException;
use App\Services\Sofa\SofaSync;
use Database\Seeders\ConfigurationsSeeder;
use Database\Seeders\HardwareModelSeeder;
use Database\Seeders\MajorOperatingSystemSeeder;
use Database\Seeders\MinorOperatingSystemSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/**
 * A small SOFA feed in the real feed's shape (v2). The database is seeded with
 * data up to 2026-12-14 (27.3, 26.7.4, 15.8.4).
 */
function sofaFeed(array $releases27 = [], array $models = [], array $extraOsVersions = []): array
{
    $release = fn (string $version, string $date, ?string $url = null, string $scope = 'universal') => [
        'ProductVersion' => $version,
        'ReleaseDate' => "{$date}T00:00:00Z",
        'SecurityInfo' => $url ?? 'https://support.apple.com/en-us/100100',
        'DeviceScope' => $scope,
    ];

    return [
        'UpdateHash' => hash('sha256', serialize(func_get_args())),
        'OSVersions' => [
            ...$extraOsVersions,
            ['OSVersion' => 'Golden Gate 27', 'SecurityReleases' => [
                ...array_map(fn (array $r) => $release(...$r), $releases27),
                $release('27.3', '2026-12-14', 'https://support.apple.com/en-us/150143'),
                $release('27.2.1', '2026-11-09'),
            ]],
            ['OSVersion' => 'Tahoe 26', 'SecurityReleases' => [
                $release('26.7.4', '2026-12-14', 'https://support.apple.com/en-us/150144'),
            ]],
            ['OSVersion' => 'Sequoia 15', 'SecurityReleases' => [
                $release('15.8.4', '2026-12-14'),
            ]],
        ],
        'Models' => [
            'Mac17,5' => ['MarketingName' => 'MacBook Neo', 'OSVersions' => [27, 26]],
            'MacPro7,1' => ['MarketingName' => 'Mac Pro (2019)', 'OSVersions' => [26, 15]],
            'MacPro7,1-Rack' => ['MarketingName' => 'Mac Pro (Rack, 2019)', 'OSVersions' => [26, 15]],
            ...$models,
        ],
        'Devices' => [
            'J900AP' => ['DeviceID' => 'Mac19,1', 'MarketingName' => 'MacBook Air (13-inch, M6)'],
        ],
    ];
}

function syncWith(array $feed, bool $dryRun = false, bool $force = true)
{
    return (new SofaSync(SofaFeed::parse($feed, SofaSync::cutoff())))->run(dryRun: $dryRun, force: $force);
}

beforeEach(function () {
    Carbon::setTestNow('2026-12-21');
    Notification::fake();

    $this->seed([
        MajorOperatingSystemSeeder::class,
        MinorOperatingSystemSeeder::class,
        HardwareModelSeeder::class,
        ConfigurationsSeeder::class,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

it('changes nothing when the database already matches the feed', function () {
    $result = syncWith(sofaFeed());

    expect($result->changes)->toBe([])
        ->and($result->differences)->toBe([]);
});

it('adds new minor releases, which the json endpoint then targets', function () {
    $result = syncWith(sofaFeed(releases27: [['27.4', '2026-12-20', 'https://support.apple.com/en-us/150200']]));

    $minor = MinorOperatingSystem::where('version', '27.4')->sole();

    expect($result->changes)->toBe(['Added macOS 27.4 (released 2026-12-20)'])
        ->and($minor->source)->toBe(DataSource::Sofa)
        ->and($minor->majorOperatingSystem->version)->toBe('27')
        ->and($minor->release_date->format('Y-m-d'))->toBe('2026-12-20')
        ->and($minor->about_update_url)->toBe('https://support.apple.com/en-us/150200');

    $requirements = $this->getJson('/macos/config/generic/model/Mac17,5')->assertOk()->json('osVersionRequirements');

    expect($requirements[0]['requiredMinimumOSVersion'])->toBe('27.4');

    // The change is in the audit log, marked as coming from the sync.
    $entry = Activity::inLog('audit')->forSubject($minor)->sole();

    expect($entry->event)->toBe('created')
        ->and($entry->getProperty('via'))->toBe('SOFA sync');
});

it('updates rows from the seeder but never rows maintained in the panel', function () {
    $seeded = MinorOperatingSystem::where('version', '27.3')->sole();
    $seeded->update(['about_update_url' => '']);

    $manual = MinorOperatingSystem::where('version', '26.7.4')->sole();
    $this->actingAs(User::factory()->create());
    $manual->update(['release_date' => '2026-12-15']);
    auth()->logout();

    expect($manual->fresh()->source)->toBe(DataSource::Manual);

    $result = syncWith(sofaFeed());

    expect($seeded->fresh())
        ->about_update_url->toBe('https://support.apple.com/en-us/150143')
        ->source->toBe(DataSource::Sofa)
        ->and($manual->fresh()->release_date->format('Y-m-d'))->toBe('2026-12-15')
        ->and($result->differences)->toHaveCount(1);

    // The difference is noted once, not on every run.
    syncWith(sofaFeed());

    expect(Activity::inLog('audit')->where('event', 'sofa_differs')->forSubject($manual)->count())->toBe(1);
});

it('adds a new major version inactive and asks the admins to approve it', function () {
    $admin = User::factory()->create();

    $result = syncWith(sofaFeed(extraOsVersions: [
        ['OSVersion' => 'Big Bend 28', 'SecurityReleases' => [
            ['ProductVersion' => '28.0', 'ReleaseDate' => '2026-12-18T00:00:00Z', 'DeviceScope' => 'universal'],
        ]],
    ], models: [
        'Mac17,5' => ['MarketingName' => 'MacBook Neo', 'OSVersions' => [28, 27]],
        'Mac18,5' => ['MarketingName' => 'Mac mini (M6)', 'OSVersions' => [28, 27]],
    ]));

    $major = MajorOperatingSystem::where('version', '28')->sole();

    expect($major)
        ->name->toBe('macOS 28 Big Bend')
        ->major_upgrade_app_path->toBe('/Applications/Install macOS Big Bend.app')
        ->is_active->toBeFalse()
        ->and($result->newMajors)->toBe(['macOS 28 Big Bend'])
        ->and(MinorOperatingSystem::where('version', '28.0')->exists())->toBeTrue();

    Notification::assertSentTo($admin, MajorVersionAwaitingApproval::class);

    // Inactive: Macs are still asked for macOS 27 only.
    $requirements = $this->getJson('/macos/config/generic/model/Mac17,5')->assertOk()->json('osVersionRequirements');
    expect($requirements[0]['targetedOSVersionsRule'])->toBe('27');

    // Models that SOFA does not list for 28 are capped at 27; the others stay uncapped.
    $macPro = HardwareModel::whereJsonContains('model_identifier', 'MacPro7,1')->sole();
    expect($macPro->maxMajorOperatingSystem->version)->toBe('26')
        ->and(HardwareModel::whereJsonContains('model_identifier', 'Mac17,5')->sole()->max_major_operating_system)->toBeNull();

    $major->update(['is_active' => true]);

    $requirements = $this->getJson('/macos/config/generic/model/Mac17,5')->assertOk()->json('osVersionRequirements');
    expect($requirements[0]['requiredMinimumOSVersion'])->toBe('28.0');
});

it('matches hardware by identifier, adds unknown models and caps dropped ones', function () {
    $result = syncWith(sofaFeed(models: [
        // Mac17,5 dropped from 27: gets capped at 26
        'Mac17,5' => ['MarketingName' => 'MacBook Neo', 'OSVersions' => [26]],
        // unknown identifier with a board id from Devices
        'Mac19,1' => ['MarketingName' => 'MacBook Air (13-inch, M6)', 'OSVersions' => [27]],
        // pseudo identifiers are ignored
        'VMM-x86_64' => ['MarketingName' => 'Virtual Machine (x86_64)', 'OSVersions' => [27]],
    ]));

    $neo = HardwareModel::whereJsonContains('model_identifier', 'Mac17,5')->sole();
    $new = HardwareModel::whereJsonContains('model_identifier', 'Mac19,1')->sole();

    expect($neo->name)->toBe('MacBook Neo (A18 Pro)') // our name is kept
        ->and($neo->maxMajorOperatingSystem->version)->toBe('26')
        ->and($new->name)->toBe('MacBook Air (13-inch, M6)')
        ->and($new->board_identifier)->toBe(['J900AP'])
        ->and($new->max_major_operating_system)->toBeNull()
        ->and($new->source)->toBe(DataSource::Sofa)
        ->and(HardwareModel::whereJsonContains('model_identifier', 'MacPro7,1')->count())->toBe(1)
        ->and(HardwareModel::where('name', 'like', '%Virtual Machine (x86%')->exists())->toBeFalse()
        ->and($result->changes)->toHaveCount(2);

    // Running it again changes nothing and creates no duplicates.
    expect(syncWith(sofaFeed(models: [
        'Mac17,5' => ['MarketingName' => 'MacBook Neo', 'OSVersions' => [26]],
        'Mac19,1' => ['MarketingName' => 'MacBook Air (13-inch, M6)', 'OSVersions' => [27]],
    ]))->changes)->toBe([]);
});

it('leaves hardware models maintained in the panel alone', function () {
    $neo = HardwareModel::whereJsonContains('model_identifier', 'Mac17,5')->sole();
    $this->actingAs(User::factory()->create());
    $neo->update(['name' => 'MacBook Neo']);
    auth()->logout();

    $result = syncWith(sofaFeed(models: ['Mac17,5' => ['MarketingName' => 'MacBook Neo', 'OSVersions' => [26]]]));

    expect($neo->fresh()->max_major_operating_system)->toBeNull()
        ->and($result->differences)->toHaveCount(1);
});

it('skips implausible feed entries', function () {
    $result = syncWith(sofaFeed(releases27: [
        ['27.5', '2027-01-30'],                                       // in the future
        ['27.4.1', '2026-12-19', null, 'Mac17,5'],                    // not for all Macs
        ['27.4', '2026-12-18', 'https://evil.example/27.4'],          // foreign link
        ['27.2.2', '2026-12-17'],                                     // later than 27.3
    ]));

    expect(MinorOperatingSystem::whereIn('version', ['27.5', '27.4.1', '27.2.2'])->exists())->toBeFalse()
        ->and(MinorOperatingSystem::where('version', '27.4')->sole()->about_update_url)->toBe('')
        ->and($result->warnings)->toHaveCount(3);
});

it('ignores releases older than the sync window', function () {
    MinorOperatingSystem::where('version', '15.8.4')->delete();

    $result = syncWith(sofaFeed(extraOsVersions: [
        ['OSVersion' => 'Sonoma 14', 'SecurityReleases' => [
            ['ProductVersion' => '14.0', 'ReleaseDate' => '2023-09-30T00:00:00Z', 'DeviceScope' => 'universal'],
        ]],
    ]));

    expect(MinorOperatingSystem::where('version', '14.0')->sole()->release_date->format('Y-m-d'))->toBe('2023-09-26')
        ->and(MinorOperatingSystem::where('version', '15.8.4')->exists())->toBeTrue()
        ->and($result->changes)->toHaveCount(1);
});

it('writes nothing in a dry run', function () {
    $result = syncWith(sofaFeed(releases27: [['27.4', '2026-12-20']]), dryRun: true);

    expect($result->changes)->toHaveCount(1)
        ->and(MinorOperatingSystem::where('version', '27.4')->exists())->toBeFalse()
        ->and(Activity::where('event', 'sofa_synced')->exists())->toBeFalse();
});

it('skips the sync when the feed has not changed', function () {
    syncWith(sofaFeed(), force: false);

    expect(syncWith(sofaFeed(), force: false)->feedUnchanged)->toBeTrue()
        ->and(syncWith(sofaFeed(), force: true)->feedUnchanged)->toBeFalse();
});

it('rejects a feed without data', function () {
    SofaFeed::parse(['OSVersions' => [], 'Models' => []]);
})->throws(SofaFeedException::class);

it('mails the admins once a day when the scheduled sync fails', function () {
    $admin = User::factory()->create();
    Http::fake(['*' => Http::response('down', 503)]);

    $this->artisan('nudge:sync-sofa')->assertFailed();
    $this->artisan('nudge:sync-sofa')->assertFailed();

    Notification::assertSentToTimes($admin, SofaSyncFailed::class, 1);
    expect(MinorOperatingSystem::count())->toBeGreaterThan(0);
});

it('syncs from the live feed url via the command', function () {
    Http::fake(['sofafeed.macadmins.io/*' => Http::response(sofaFeed(releases27: [['27.4', '2026-12-20']]))]);

    $this->artisan('nudge:sync-sofa')
        ->expectsOutputToContain('Added macOS 27.4')
        ->assertSuccessful();

    expect(MinorOperatingSystem::where('version', '27.4')->exists())->toBeTrue();
});

it('can be started from the admin panel', function () {
    $admin = User::factory()->create();
    $admin->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $this->actingAs($admin);

    Http::fake(['sofafeed.macadmins.io/*' => Http::response(sofaFeed(releases27: [['27.4', '2026-12-20']]))]);

    Livewire::test(ListMajorOperatingSystems::class)
        ->callAction('syncSofa')
        ->assertNotified('SOFA sync finished');

    $minor = MinorOperatingSystem::where('version', '27.4')->sole();

    // Started by an admin, but still a SOFA row, not a manual one.
    expect($minor->source)->toBe(DataSource::Sofa)
        ->and(Activity::inLog('audit')->forSubject($minor)->sole()->causer?->is($admin))->toBeTrue();
});

it('lets an admin approve an inactive major version', function () {
    $admin = User::factory()->create();
    $admin->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $this->actingAs($admin);

    $major = MajorOperatingSystem::create([
        'name' => 'macOS 28 Big Bend', 'version' => '28', 'is_active' => false,
        'about_update_url' => 'https://www.apple.com/macos/',
        'major_upgrade_app_path' => '/Applications/Install macOS Big Bend.app',
    ]);

    Livewire::test(ListMajorOperatingSystems::class)
        ->assertTableActionVisible('approve', $major)
        ->callTableAction('approve', $major, data: [
            'major_upgrade_app_path' => '/Applications/Install macOS Big Bend.app',
            'about_update_url' => 'https://www.apple.com/macos/big-bend/',
        ])
        ->assertHasNoTableActionErrors();

    expect($major->fresh())
        ->is_active->toBeTrue()
        ->about_update_url->toBe('https://www.apple.com/macos/big-bend/');
});
