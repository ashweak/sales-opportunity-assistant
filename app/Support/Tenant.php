<?php

namespace App\Support;

use App\Models\Business;

/**
 * Holds the business the current request acts for, plus the actor's role.
 * Tenant-owned models are automatically scoped to it (see BelongsToBusiness).
 */
class Tenant
{
    public ?Business $business = null;
    public ?string $role = null;

    public static function current(): self
    {
        return app(self::class);
    }

    public static function business(): ?Business
    {
        return app(self::class)->business;
    }

    public static function id(): ?int
    {
        return app(self::class)->business?->id;
    }

    public static function role(): ?string
    {
        return app(self::class)->role;
    }

    public static function set(?Business $business, ?string $role = null): void
    {
        $t = app(self::class);
        $t->business = $business;
        $t->role = $role;
    }

    /** Capability check against config/roles.php */
    public static function can(string $capability): bool
    {
        $role = self::role();
        if (! $role) {
            return false;
        }

        return in_array($role, config("roles.capabilities.$capability", []), true);
    }
}
