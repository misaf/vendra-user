# Vendra User

Tenant-aware user management for Vendra applications.

## Features

- User model, authentication fields, and tenant-aware storage
- Filament user administration on configured panels
- Role and permission integration through Spatie Permission
- User creation, admin assignment, and permission seeding commands
- Optional tags resolved through the shared Support capability contract
- Domain actions for tenant administrator membership and credential/account changes
- Authenticator-app two-factor authentication with recovery codes, for panels that opt in

## Requirements

PHP 8.4+ and Laravel 13, with Filament 5 for panel integration.
See [`composer.json`](composer.json) for dependency constraints.

Optional integrations

- `misaf/vendra-tagger` — enables assigning `user`-typed tags through `misaf/vendra-support`

## Installation

```bash
composer require misaf/vendra-user
php artisan vendor:publish --tag=vendra-user-migrations
php artisan migrate
```

Optionally publish configuration and translations:

```bash
php artisan vendor:publish --tag=vendra-user-config
php artisan vendor:publish --tag=vendra-user-translations
```

The service provider and Filament plugin are auto-registered. When an available
tenant resolver is bound, users are scoped and stamped automatically. If the
provider is installed after migrations have run, use
`php artisan vendra-tenant:enable {tenant}`.

Create users, assign the configured admin role, or seed module data with:

```bash
php artisan vendra-user:create
php artisan vendra-user:assign-admin
php artisan vendra-user:seed
```

## Usage

Create a user or assign the configured administrator role from the host.

```bash
php artisan vendra-user:create
php artisan vendra-user:assign-admin
```

With a tenant resolver, the model scopes and stamps users automatically.
Use the administration guide for managing membership, credentials, and
two-factor authentication.

## Further reading

[Administrator operations, two-factor authentication, and optional tags](docs/user-administration.md)

## Development checks

From the Vendra monorepo root, run `php artisan test --parallel --compact --testsuite=vendra-user`.

## License

MIT. See [LICENSE](LICENSE).
