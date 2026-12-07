# User administration

## Administrator operations

Use `AddTenantAdministratorAction`, `PromoteTenantAdministratorAction`,
`DemoteTenantAdministratorAction`, `RemoveTenantAdministratorAction`, and
`SetUserAccountEnabledAction` for tenant membership changes. These actions lock
the tenant membership boundary and prevent the final enabled administrator from
being removed, demoted, or disabled. `UpdateUserEmailAction` and
`UpdateUserPasswordAction` provide normalized/validated credential changes,
framework hashing, and remember-token rotation without exposing stored hashes.

The Admin user resource uses `DeleteUserAction` for row, page, and bulk deletion,
and the guarded demotion action before saving administrator role removals. A
blocked edit rolls back all changes; bulk deletion keeps one enabled administrator
and reports the refused deletion. Administrator counting includes role holders
without a membership pivot.

A store's staff are its users who hold a role. The package reports them as
`PlanLimit::StaffPerStore` usage, and adding or promoting an administrator, or
giving a user a role on the admin panel's user pages, is refused past the
plan's staff limit. At the limit the user form disables its roles field, with
the limit as a hint, for anyone not already staff. Customers hold no role and
never count.

Forms and commands validate user credentials through `Support\UserRules`.
`username()` supplies the shared 3–12 character `alpha_dash` rules; the username
length constants also drive form inputs. `password()` uses the application
`Password::default()` policy, and `Support\PasswordGenerator::generate()` derives
its length and character set from that same policy, so seeded and command-issued passwords
pass the rules a supplied password must meet. Callers add required/optional, confirmation, and
scoped uniqueness rules; reseller registration additionally requires ASCII.
`UserRules::email()` is the strict email rule, and `UserRules::unique()` checks
a value within one tenant, or among tenantless users when the tenant is null;
`UserRules::exists()` is its counterpart, requiring a value some user in that same
scope holds. Soft-deleted users release their username and email, matching the
`users_active_username_unique` and `users_active_email_unique` indexes.

Look a tenantless identity up with the `User` model's `tenantless()` scope —
`User::query()->tenantless()->where('email', $email)->first()`. It drops the
tenant and team scopes and keeps `tenant_id` null, so a console or reseller
lookup never returns a tenant user who happens to share the email, whatever
tenant is current.

To find a user by an email, a username or both, chain the `identifiedBy()` scope:
`User::query()->tenantless()->identifiedBy($email, $username)->first()` returns the
user every given identifier names, or null when they name different users. It
throws without an identifier rather than matching every user.

The `verified()` and `unverified()` scopes split users on `email_verified_at`;
the user overview widget counts through them.

## Two-factor authentication

`User` implements Filament's `HasAppAuthentication` and
`HasAppAuthenticationRecovery`. The authenticator secret and the hashed
recovery codes live in `app_authentication_secret` and
`app_authentication_recovery_codes`, both encrypted and hidden from
serialization. A panel turns the feature on with
`->multiFactorAuthentication(AppAuthentication::make()->recoverable())`, and the
user then manages it from the profile page. A panel that registers no provider
never challenges, whatever the user has set up.

`ResetUserAppAuthenticationAction` removes a user's authenticator and recovery
codes, for someone who lost both. In tests, `User::factory()->withAppAuthentication()`
creates a user who already has an authenticator.

## Profile page

Every panel registers `Filament\Pages\Auth\EditProfile` with
`->profile(EditProfile::class)`. Filament's default page edits a `name` users do
not have; this one shows the username and email read-only and changes the
password through `UpdateUserPasswordAction`, keeping the session signed in.

## Optional tags

When Tagger is installed, the user form and table expose tags automatically. User imports neither Vendra Tagger nor Spatie Tags; the integration is resolved through Support.

Create tags with the reserved `user` type before assigning them:

```php
use Misaf\VendraTagger\Models\Tagger;

Tagger::findOrCreate('VIP', type: 'user', locale: 'en');
```

Demo seeders use bundled JSON fixtures in production and when their declared factory classes are unavailable. Local monorepo development continues to use factories when they are autoloadable.
