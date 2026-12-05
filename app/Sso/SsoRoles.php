<?php

namespace App\Sso;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * The roles a provider can give the people of Studio: administrator, or a member whose
 * default role on the projects is PM, developer or client. The roles on each project
 * stay with the project members (Projects → Access): the provider sets the account's role.
 */
final class SsoRoles
{
    public static function supported(): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_map(fn (UserRole $role): string => $role->value, UserRole::cases());
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return collect(UserRole::cases())->mapWithKeys(fn (UserRole $role): array => [$role->value => $role->label()])->all();
    }

    public static function fallback(): string
    {
        return UserRole::Dev->value;
    }

    public static function existing(?string $role): ?string
    {
        return UserRole::tryFrom((string) $role)?->value;
    }

    public static function current(User $user): string
    {
        return $user->role->value;
    }

    public static function assign(User $user, string $role): void
    {
        $user->forceFill(['role' => UserRole::from($role)])->save();
    }

    /**
     * @param  array{name: string, email: string}  $attributes
     */
    public static function create(array $attributes, string $role): User
    {
        $user = new User($attributes);
        $user->role = UserRole::from($role);
        // Nobody knows this password: the account is used through the provider, or after a reset.
        $user->password = Str::password(40);
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    public static function isLastAdministrator(User $user): bool
    {
        return $user->isAdmin() && User::query()->where('role', UserRole::Admin->value)->count() <= 1;
    }

    public static function isBlocked(User $user): bool
    {
        return false;
    }
}
