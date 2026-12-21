<?php

use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\ActivityResource;
use App\Filament\Resources\ActivityResource\Pages\ListActivities;
use App\Filament\Resources\ActivityResource\Pages\ViewActivity;
use App\Filament\Resources\ConfigurationResource\Pages\EditConfiguration;
use App\Models\Configuration;
use App\Models\HardwareModel;
use App\Models\MajorOperatingSystem;
use App\Models\MinorOperatingSystem;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

function auditAdmin(): User
{
    $user = User::factory()->create();
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    return $user;
}

it('records who created, changed and deleted a configuration', function () {
    $admin = auditAdmin();
    $this->actingAs($admin);

    $configuration = Configuration::create(['name' => 'Customer A', 'slug' => 'cust-a']);
    $configuration->update(['minor_update_deferral_days' => 14]);
    $configuration->delete();

    $entries = Activity::inLog('audit')->forSubject($configuration)->orderBy('id')->get();

    expect($entries->pluck('event')->all())->toBe(['created', 'updated', 'deleted'])
        ->and($entries->every(fn (Activity $a) => $a->causer?->is($admin)))->toBeTrue();

    expect($entries[0]->attribute_changes['attributes'])->toMatchArray(['name' => 'Customer A', 'slug' => 'cust-a'])
        ->and($entries[1]->attribute_changes['attributes'])->toBe(['minor_update_deferral_days' => 14])
        ->and($entries[1]->attribute_changes['old'])->toBe(['minor_update_deferral_days' => null])
        ->and($entries[2]->attribute_changes['old'])->toMatchArray(['slug' => 'cust-a'])
        ->and($entries[1]->getProperty('ip'))->toBe('127.0.0.1');
});

it('records changes made through the admin panel', function () {
    $admin = auditAdmin();
    $configuration = Configuration::create(['name' => 'Customer B', 'slug' => 'cust-b']);

    $this->actingAs($admin);

    Livewire::test(EditConfiguration::class, ['record' => $configuration->getRouteKey()])
        ->fillForm(['name' => 'Customer B (renamed)'])
        ->call('save')
        ->assertHasNoFormErrors();

    $entry = Activity::forSubject($configuration)->forEvent('updated')->sole();

    expect($entry->causer->is($admin))->toBeTrue()
        ->and($entry->attribute_changes['old']['name'])->toBe('Customer B')
        ->and($entry->attribute_changes['attributes']['name'])->toBe('Customer B (renamed)');
});

it('records changes to operating systems and hardware models', function () {
    $this->actingAs(auditAdmin());

    $major = MajorOperatingSystem::create([
        'name' => 'macOS Test',
        'version' => '99',
        'major_upgrade_app_path' => '/Applications/Install macOS Test.app',
    ]);
    $minor = MinorOperatingSystem::create([
        'major_operating_system_id' => $major->id,
        'version' => '99.1',
        'release_date' => '2026-12-01',
    ]);
    $hardware = HardwareModel::create(['name' => 'Test Mac', 'model_identifier' => ['Mac99,1']]);

    foreach ([$major, $minor, $hardware] as $model) {
        expect(Activity::forSubject($model)->forEvent('created')->exists())->toBeTrue();
    }
});

it('records user changes without secret values', function () {
    $admin = auditAdmin();
    $this->actingAs($admin);

    $user = User::factory()->create(['name' => 'Someone']);
    $user->update(['password' => 'a-new-Password-123!']);
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXQ');
    $user->update(['name' => 'Someone Else']);

    $entries = Activity::forSubject($user)->orderBy('id')->get();

    expect($entries->pluck('event')->all())->toBe(['created', 'updated', 'updated', 'updated'])
        ->and($entries[1]->getProperty('changed_secrets'))->toBe(['password'])
        ->and($entries[2]->getProperty('changed_secrets'))->toBe(['app_authentication_secret'])
        ->and($entries[3]->attribute_changes['attributes'])->toBe(['name' => 'Someone Else']);

    $everything = Activity::all()->toJson();

    expect($everything)
        ->not->toContain('a-new-Password-123!')
        ->not->toContain('JBSWY3DPEHPK3PXQ')
        ->not->toContain($user->password);
});

it('does not record remember-token rotation as a user change', function () {
    $user = User::factory()->create();
    Activity::query()->delete();

    $user->forceFill(['remember_token' => 'rotated'])->save();

    expect(Activity::count())->toBe(0);
});

it('records successful and failed sign-ins', function () {
    $user = User::factory()->create(['password' => 'correct-Password-1!']);

    Filament::setCurrentPanel('admin');

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'wrong-password'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    Livewire::test(Login::class)
        ->fillForm(['email' => 'nobody@example.com', 'password' => 'whatever'])
        ->call('authenticate');

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'correct-Password-1!'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $failed = Activity::inLog('auth')->forEvent('login_failed')->orderBy('id')->get();

    expect($failed)->toHaveCount(2)
        ->and($failed[0]->subject->is($user))->toBeTrue()
        ->and($failed[0]->causer)->toBeNull()
        ->and($failed[0]->getProperty('email'))->toBe($user->email)
        ->and($failed[1]->subject)->toBeNull()
        ->and($failed[1]->getProperty('email'))->toBe('nobody@example.com');

    $login = Activity::inLog('auth')->forEvent('login')->sole();

    expect($login->causer->is($user))->toBeTrue();

    expect(Activity::all()->toJson())
        ->not->toContain('wrong-password')
        ->not->toContain('correct-Password-1!');
});

it('records a wrong multi-factor code as a failed sign-in', function () {
    $user = User::factory()->create(['password' => 'correct-Password-1!']);
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    Filament::setCurrentPanel('admin');

    $component = Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'correct-Password-1!'])
        ->call('authenticate');

    $component
        ->fillForm(['code' => '000000'], 'multiFactorChallengeForm')
        ->call('authenticate');

    expect(Activity::inLog('auth')->forEvent('mfa_failed')->sole()->subject->is($user))->toBeTrue()
        ->and(Activity::inLog('auth')->forEvent('login')->exists())->toBeFalse();
});

it('records sign-in attempts blocked by the rate limit', function () {
    Filament::setCurrentPanel('admin');

    foreach (range(1, 6) as $attempt) {
        Livewire::test(Login::class)
            ->fillForm(['email' => 'attacker@example.com', 'password' => "guess-{$attempt}"])
            ->call('authenticate');
    }

    expect(Activity::inLog('auth')->forEvent('login_failed')->count())->toBe(5)
        ->and(Activity::inLog('auth')->forEvent('login_rate_limited')->sole()->getProperty('email'))
        ->toBe('attacker@example.com');
});

it('records data updates made by the update seeder', function () {
    $this->seed(\Database\Seeders\UpdateSeeder::class);

    expect(Activity::inLog('audit')->forEvent('seeded')->count())->toBe(1);
});

it('shows old and new values on the entry page', function () {
    $this->actingAs(auditAdmin());

    $configuration = Configuration::create(['name' => 'Old name', 'slug' => 'oldnew']);
    $configuration->update(['name' => 'New name']);
    $entry = Activity::forSubject($configuration)->forEvent('updated')->sole();

    $this->get(ActivityResource::getUrl('view', ['record' => $entry]))
        ->assertOk()
        ->assertSeeInOrder(['Before', 'Old name', 'After', 'New name']);
});

it('shows the audit log read-only in the admin panel', function () {
    $admin = auditAdmin();
    $this->actingAs($admin);

    $configuration = Configuration::create(['name' => 'Visible', 'slug' => 'visible']);
    $entry = Activity::forSubject($configuration)->sole();

    $this->get(ActivityResource::getUrl('index'))->assertOk();
    $this->get(ActivityResource::getUrl('view', ['record' => $entry]))->assertOk()->assertSee('Visible');

    Livewire::test(ListActivities::class)->assertCanSeeTableRecords([$entry]);
    Livewire::test(ViewActivity::class, ['record' => $entry->getRouteKey()])->assertOk();

    expect(ActivityResource::canCreate())->toBeFalse()
        ->and(ActivityResource::canEdit($entry))->toBeFalse()
        ->and(ActivityResource::canDelete($entry))->toBeFalse()
        ->and(ActivityResource::canDeleteAny())->toBeFalse()
        ->and(array_keys(ActivityResource::getPages()))->toBe(['index', 'view']);
});

it('keeps the audit log behind the admin login', function () {
    $this->get('/admin/audit-log')->assertRedirect('/admin/login');
});
