<?php

use App\Models\Configuration;
use Database\Seeders\ConfigurationsSeeder;
use Database\Seeders\HardwareModelSeeder;
use Database\Seeders\MajorOperatingSystemSeeder;
use Database\Seeders\MinorOperatingSystemSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-01-15');

    $this->seed([
        MajorOperatingSystemSeeder::class,
        MinorOperatingSystemSeeder::class,
        HardwareModelSeeder::class,
        ConfigurationsSeeder::class,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

it('serves the nudge json for a known configuration and hardware model', function () {
    $response = $this->getJson('/macos/config/generic/model/Mac17,2')
        ->assertOk()
        ->assertJsonStructure(['optionalFeatures', 'userExperience', 'userInterface', 'osVersionRequirements']);

    $requirements = $response->json('osVersionRequirements');

    expect($requirements)->toHaveCount(2)
        ->and($requirements[0]['requiredMinimumOSVersion'])->toBe('26.2')
        ->and($requirements[0]['targetedOSVersionsRule'])->toBe('26')
        // release date 2025-12-12 + 0 deferral days + 7 user deferral days
        ->and($requirements[0]['requiredInstallationDate'])->toBe('2025-12-19T00:00:00Z')
        ->and($requirements[1]['targetedOSVersionsRule'])->toBe('default')
        ->and($requirements[1]['aboutUpdateURLs'])->toHaveCount(count(config('nudge.locales')));
});

it('caps the target os at the maximum supported by the hardware model', function () {
    // MacBook Air (Retina, 13-inch, 2018/2019) are limited to macOS 14
    $requirements = $this->getJson('/macos/config/generic/model/MacBookAir8,1')
        ->assertOk()
        ->json('osVersionRequirements');

    expect($requirements[0]['targetedOSVersionsRule'])->toBe('14');
});

it('caps the target os at the maximum of the configuration and inherits from parents', function () {
    $parent = Configuration::where('slug', 'generic')->first();
    $parent->update(['max_major_operating_system' => \App\Models\MajorOperatingSystem::where('version', '15')->value('id')]);

    Configuration::create(['name' => 'Child', 'slug' => 'child', 'parent_configuration' => $parent->id]);

    $requirements = $this->getJson('/macos/config/child/model/Mac17,2')
        ->assertOk()
        ->json('osVersionRequirements');

    expect($requirements[0]['targetedOSVersionsRule'])->toBe('15');
});

it('returns 404 for unknown configurations and hardware models', function () {
    $this->getJson('/macos/config/doesnotexist/model/Mac17,2')->assertNotFound();
    $this->getJson('/macos/config/generic/model/Unknown1,1')->assertNotFound();
});

it('rate limits the public endpoint per client', function () {
    config(['nudge.rate_limit_per_minute' => 3]);

    foreach (range(1, 3) as $i) {
        $this->getJson('/macos/config/doesnotexist/model/Mac17,2')->assertNotFound();
    }

    $this->getJson('/macos/config/generic/model/Mac17,2')->assertTooManyRequests();
});

it('omits null values that nudge cannot parse', function () {
    $config = Configuration::where('slug', 'generic')->first();
    $nudgeConfig = $config->nudge_config;
    $nudgeConfig[] = ['type' => 'userInterface', 'data' => ['actionButtonPath' => null, 'simpleMode' => true, 'updateElements' => [['_language' => 'en', 'subHeader' => null, 'mainHeader' => 'Update']]]];
    $config->update(['nudge_config' => $nudgeConfig]);

    $json = $this->getJson('/macos/config/generic/model/Mac17,2')->assertOk()->json('userInterface');

    expect($json)->not->toHaveKey('actionButtonPath')
        ->and($json['simpleMode'])->toBeTrue()
        ->and($json['updateElements'][0])->toBe(['_language' => 'en', 'mainHeader' => 'Update']);
});
