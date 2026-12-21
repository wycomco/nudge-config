<?php

use App\Models\Configuration;
use App\Models\HardwareModel;
use App\Models\MajorOperatingSystem;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-12-21');

    foreach (['26', '27'] as $version) {
        MajorOperatingSystem::create(['name' => "macOS $version", 'version' => $version, 'about_update_url' => 'https://www.apple.com/os/macos/', 'major_upgrade_app_path' => "/Applications/Install macOS $version.app"]);
    }

    $releases = [
        ['26', '26.7.3', '2026-11-09'],
        ['26', '26.7.4', '2026-12-14'],
        ['27', '27.0', '2026-12-01'],
        ['27', '27.0.1', '2026-12-20'],
    ];

    foreach ($releases as [$major, $version, $date]) {
        MajorOperatingSystem::where('version', $major)->first()->minorOperatingSystems()->create(['version' => $version, 'release_date' => $date, 'about_update_url' => '']);
    }

    HardwareModel::create(['name' => 'Test Mac', 'model_identifier' => ['Mac99,1'], 'board_identifier' => ['J999AP'], 'max_major_operating_system' => null]);
});

afterEach(fn () => Carbon::setTestNow());

function targetFor(int $deferralDays, ?string $maxMajor = null): array
{
    Configuration::create([
        'name' => 'Test',
        'slug' => 'test',
        'minor_update_deferral_days' => $deferralDays,
        'max_major_operating_system' => $maxMajor ? MajorOperatingSystem::where('version', $maxMajor)->value('id') : null,
    ]);

    return test()->getJson('/macos/config/test/model/Mac99,1')->assertOk()->json('osVersionRequirements.0');
}

it('targets the newest release of the newest major os', function () {
    expect(targetFor(0)['requiredMinimumOSVersion'])->toBe('27.0.1');
});

it('honours the deferral within the newest major os', function () {
    expect(targetFor(7)['requiredMinimumOSVersion'])->toBe('27.0');
});

it('falls back to the previous major os while the newest one has no release older than the deferral', function () {
    $target = targetFor(30);

    expect($target['requiredMinimumOSVersion'])->toBe('26.7.3')
        ->and($target['targetedOSVersionsRule'])->toBe('26');
});

it('falls back below the configured max major os as well', function () {
    Carbon::setTestNow('2026-12-10');

    expect(targetFor(10, '27')['requiredMinimumOSVersion'])->toBe('26.7.3');
});

it('returns 404 when no release is old enough at all', function () {
    Configuration::create(['name' => 'Test', 'slug' => 'test', 'minor_update_deferral_days' => 365]);

    $this->getJson('/macos/config/test/model/Mac99,1')->assertNotFound();
});
