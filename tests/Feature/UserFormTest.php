<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Misaf\VendraUser\Actions\CreateUserAction;
use Misaf\VendraUser\Filament\Clusters\Resources\Users\Pages\CreateUser;
use Misaf\VendraUser\Filament\Clusters\Resources\Users\Pages\EditUser;
use Misaf\VendraUser\Models\User;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    $this->tenant = setUpFilamentAdminTestContext();
});

it('validates usernames through the shared user rules', function (string $username, string $rule): void {
    livewire(CreateUser::class)
        ->fillForm(['username' => $username, 'email' => 'new-user@gmail.com', 'password' => 'secret-password'])
        ->call('create')
        ->assertHasFormErrors(['username' => $rule]);

    expect(User::query()->where('email', 'new-user@gmail.com')->exists())->toBeFalse();
})->with([
    'short' => ['ab', 'min'],
    'long' => ['username12345', 'max'],
    'punctuation' => ['user.name', 'alpha_dash'],
]);

it('applies the application password policy through the shared user rules', function (): void {
    $passwordDefaults = Password::$defaultCallback;
    Password::defaults(fn () => Password::min(20));

    try {
        livewire(CreateUser::class)
            ->fillForm(['username' => 'new-user', 'email' => 'new-user@gmail.com', 'password' => 'secret-password'])
            ->call('create')
            ->assertHasFormErrors(['password']);

        expect(User::query()->where('email', 'new-user@gmail.com')->exists())->toBeFalse();
    } finally {
        Password::$defaultCallback = $passwordDefaults;
    }
});

it('rejects a duplicate username within the current tenant', function (): void {
    User::factory()->create(['username' => 'demo-user']);

    livewire(CreateUser::class)
        ->fillForm([
            'username' => 'demo-user',
            'email' => 'demo-user@gmail.com',
            'password' => 'secret-password',
        ])
        ->call('create')
        ->assertHasFormErrors(['username']);
});

it('reuses the username and email of a soft-deleted user in the same tenant', function (): void {
    User::factory()->create(['username' => 'demo-user', 'email' => 'demo-user@gmail.com'])->delete();

    livewire(CreateUser::class)
        ->fillForm([
            'username' => 'demo-user',
            'email' => 'demo-user@gmail.com',
            'password' => 'secret-password',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(User::query()->where('username', 'demo-user')->count())->toBe(1)
        ->and(User::onlyTrashed()->where('username', 'demo-user')->count())->toBe(1);
});

it('allows the same username in another tenant', function (): void {
    $otherTenant = createTestTenant();

    // Filament associates created users with the panel tenant, so point it at the other tenant.
    Filament::setTenant($otherTenant);

    $otherUser = resolve(CreateUserAction::class)->execute(
        tenant: $otherTenant,
        username: 'demo-user',
        email: 'other-tenant@example.com',
        password: 'secret-password',
    );

    Filament::setTenant($this->tenant);

    expect($otherUser->tenant_id)->toBe($otherTenant->getKey());

    livewire(CreateUser::class)
        ->fillForm([
            'username' => 'demo-user',
            'email' => 'demo-user@gmail.com',
            'password' => 'secret-password',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(User::query()->withoutGlobalScopes()->where('username', 'demo-user')->count())->toBe(2);
});

it('creates the user in the panel tenant with a hashed password', function (): void {
    livewire(CreateUser::class)
        ->fillForm([
            'username' => 'demo-user',
            'email' => 'demo-user@gmail.com',
            'password' => 'secret-password',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::query()->where('username', 'demo-user')->sole();

    expect($user->tenant_id)->toBe($this->tenant->getKey())
        ->and(Hash::check('secret-password', $user->password))->toBeTrue()
        ->and($user->email_verified_at)->toBeNull();
});

it('rotates the remember token when an administrator changes the password', function (): void {
    $user = User::factory()->create(['username' => 'demo-user', 'email' => 'demo-user@gmail.com', 'remember_token' => 'old-token']);

    livewire(EditUser::class, ['record' => $user->getKey()])
        ->fillForm(['password' => 'new-secret-password'])
        ->call('save')
        ->assertHasNoFormErrors();

    $user->refresh();

    expect(Hash::check('new-secret-password', $user->password))->toBeTrue()
        ->and($user->remember_token)->not->toBe('old-token');
});

it('revokes storefront credentials for the customer whose email an administrator changes', function (): void {
    $customer = User::factory()->create(['username' => 'shopper', 'email' => 'previous@gmail.com']);
    $otherCustomer = User::factory()->create();
    $storefrontToken = $customer->createToken(User::STOREFRONT_SESSION_TOKEN, [User::STOREFRONT_SESSION_ABILITY], now()->addHour())->accessToken;
    $otherStorefrontToken = $otherCustomer->createToken(User::STOREFRONT_SESSION_TOKEN, [User::STOREFRONT_SESSION_ABILITY], now()->addHour())->accessToken;
    $otherToken = $customer->createToken('integration')->accessToken;

    livewire(EditUser::class, ['record' => $customer->getKey()])
        ->fillForm(['email' => 'updated@gmail.com', 'email_verified_at' => '2025-01-02 12:30:00'])
        ->call('save')
        ->assertHasNoFormErrors();

    $customer->refresh();

    expect($customer->email)->toBe('updated@gmail.com')
        ->and($customer->email_verified_at?->toDateTimeString())->toBe('2025-01-02 12:30:00');
    $this->assertModelMissing($storefrontToken);
    $this->assertModelExists($otherStorefrontToken);
    $this->assertModelExists($otherToken);
});

it('keeps storefront credentials when the submitted email normalizes to the current address', function (): void {
    $customer = User::factory()->create(['username' => 'shopper', 'email' => 'shopper@gmail.com']);
    $storefrontToken = $customer->createToken(User::STOREFRONT_SESSION_TOKEN, [User::STOREFRONT_SESSION_ABILITY], now()->addHour())->accessToken;

    livewire(EditUser::class, ['record' => $customer->getKey()])
        ->fillForm(['email' => 'Shopper@gmail.com'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($customer->refresh()->email)->toBe('shopper@gmail.com');
    $this->assertModelExists($storefrontToken);
});

it('keeps the password when the field is left blank', function (): void {
    $user = User::factory()->create(['username' => 'demo-user', 'email' => 'demo-user@gmail.com', 'remember_token' => 'old-token']);
    $passwordHash = $user->password;

    livewire(EditUser::class, ['record' => $user->getKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    $user->refresh();

    expect($user->password)->toBe($passwordHash)
        ->and($user->remember_token)->toBe('old-token');
});
