<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:58:24 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Security;

use Dmstr\Collections\CollectionsBundle;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Collects the permissions announced at the container tag
 * {@see CollectionsBundle::PERMISSION_TAG} for {@see RegisteredPermissions}.
 *
 * A tag without a permission is skipped. Roles and authentication states are
 * left out even when they are announced: other voters than that of the host's
 * permissions grant them, and the bundle knows no roles.
 */
final class RegisteredPermissionsPass implements CompilerPassInterface
{
    private const array EXCLUDED_PREFIXES = ['ROLE_', 'IS_AUTHENTICATED'];

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(RegisteredPermissions::class)) {
            return;
        }

        $permissions = [];
        foreach ($container->findTaggedServiceIds(CollectionsBundle::PERMISSION_TAG) as $tags) {
            foreach ($tags as $attributes) {
                $permission = $attributes['permission'] ?? null;
                if (\is_string($permission) && self::isPermission($permission)) {
                    $permissions[] = $permission;
                }
            }
        }
        $permissions = array_unique($permissions);
        sort($permissions, \SORT_STRING);

        $container->getDefinition(RegisteredPermissions::class)->setArguments([$permissions]);
    }

    private static function isPermission(string $value): bool
    {
        return '' !== $value
            && !array_any(self::EXCLUDED_PREFIXES, static fn (string $prefix): bool => str_starts_with($value, $prefix));
    }
}
