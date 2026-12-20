<?php

declare(strict_types=1);

namespace Misaf\VendraUser\Actions;

use DateTimeInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Misaf\VendraSupport\Contracts\TenantResolver;
use Misaf\VendraUser\Models\User;

final readonly class UpdateUserEmailAction
{
    public function __construct(private TenantResolver $tenantResolver) {}

    public function execute(User $user, string $email, bool|DateTimeInterface $verified = true): User
    {
        $update = fn (): User => DB::transaction(function () use ($user, $email, $verified): User {
            $lockedUser = $user->refreshForUpdate();

            throw_if($lockedUser->trashed(), (new ModelNotFoundException)->setModel(User::class));

            $lockedUser->forceFill([
                'email' => $email,
                'email_verified_at' => match ($verified) {
                    true => now(),
                    false => null,
                    default => $verified,
                },
            ])->save();

            $lockedUser->tokens()->where('name', User::STOREFRONT_SESSION_TOKEN)->delete();

            return $lockedUser;
        });

        $tenant = $user->tenant()->first();

        return $tenant === null ? $update() : $this->tenantResolver->execute($tenant, $update);
    }
}
