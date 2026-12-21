<?php

use App\Models\User;

it('does not offer self registration', function (string $method, string $uri) {
    $this->call($method, $uri)->assertNotFound();
})->with([
    ['GET', '/register'],
    ['POST', '/register'],
    ['GET', '/admin/register'],
    ['GET', '/user/profile'],
    ['GET', '/api/user'],
]);

it('redirects guests from the admin panel to the login page', function (string $uri) {
    $this->get($uri)->assertRedirect('/admin/login');
})->with([
    '/admin',
    '/admin/configurations',
    '/admin/hardware-models',
    '/admin/major-operating-systems',
]);

it('shows the filament login page', function () {
    $this->get('/admin/login')->assertOk();
});

it('redirects legacy entry points to the admin panel', function () {
    $this->get('/')->assertRedirect('/admin');
    $this->get('/login')->assertRedirect('/admin/login');
});

it('lets administrators with multi-factor authentication open the admin panel', function () {
    $user = User::factory()->create();
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    $this->actingAs($user)
        ->get('/admin/configurations')
        ->assertOk();
});

it('asks users without multi-factor authentication to set it up', function () {
    config(['nudge.mfa_required' => true]);

    $this->actingAs(User::factory()->create())
        ->get('/admin/configurations')
        ->assertRedirect('/admin/multi-factor-authentication/set-up');
});

it('creates users with a random password when none is given', function () {
    $this->artisan('make:user')
        ->expectsQuestion('What is the new user\'s email address?', 'new@example.com')
        ->expectsQuestion('What is the new user\'s name?', 'New User')
        ->expectsQuestion('What is the new user\'s password? (leave blank to generate a random one)', '')
        ->expectsConfirmation('Send a password reset email so the user can choose a password?', 'no')
        ->assertSuccessful();

    $user = User::where('email', 'new@example.com')->firstOrFail();

    expect(\Illuminate\Support\Facades\Hash::check('', $user->password))->toBeFalse();
});

it('rejects weak passwords in make:user', function () {
    $this->artisan('make:user')
        ->expectsQuestion('What is the new user\'s email address?', 'weak@example.com')
        ->expectsQuestion('What is the new user\'s name?', 'Weak')
        ->expectsQuestion('What is the new user\'s password? (leave blank to generate a random one)', 'admin')
        ->assertFailed();

    expect(User::where('email', 'weak@example.com')->exists())->toBeFalse();
});

it('prevents inheritance cycles between configurations', function () {
    $user = User::factory()->create();
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    $a = \App\Models\Configuration::create(['name' => 'A', 'slug' => 'a']);
    $b = \App\Models\Configuration::create(['name' => 'B', 'slug' => 'b', 'parent_configuration' => $a->id]);

    $this->actingAs($user);

    \Livewire\Livewire::test(\App\Filament\Resources\ConfigurationResource\Pages\EditConfiguration::class, ['record' => $a->getRouteKey()])
        ->fillForm(['parent_configuration' => $b->id])
        ->call('save')
        ->assertHasFormErrors(['parent_configuration']);

    expect($a->fresh()->parent_configuration)->toBeNull();
});
