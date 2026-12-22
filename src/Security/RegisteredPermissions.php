<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:58:24 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Security;

/**
 * The permissions the host application knows: everything announced at the
 * container tag {@see \Dmstr\Collections\CollectionsBundle::PERMISSION_TAG},
 * by this bundle or any other service, except roles and authentication
 * states. {@see RegisteredPermissionsPass} fills in the list; without it
 * nothing is registered.
 */
final readonly class RegisteredPermissions
{
    /** @param list<string> $permissions sorted and unique */
    public function __construct(private array $permissions = [])
    {
    }

    /** Whether exactly this permission is registered; upper and lower case differ. */
    public function has(string $permission): bool
    {
        return \in_array($permission, $this->permissions, true);
    }

    /** @return list<string> */
    public function all(): array
    {
        return $this->permissions;
    }
}
