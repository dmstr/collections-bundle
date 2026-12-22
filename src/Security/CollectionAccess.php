<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:58:24 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Security;

use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;

/**
 * The one place of the rule who may read and write the items of a
 * collection: the permission of the bundle is always needed, and in addition
 * the permissions the collection names, if any.
 *
 * A permission counts only when it is registered *and* granted. The name
 * stored with a collection may be one the host no longer knows, or was
 * written past the API; asking the voters alone could then grant it, as a
 * role of the caller for example, or because every voter abstains.
 *
 * Nothing is remembered between calls, because the service may outlive the
 * request and its user.
 */
final readonly class CollectionAccess
{
    public function __construct(
        private RegisteredPermissions $registeredPermissions,
        private AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    /** Whether $permission is registered and granted to the caller. */
    public function holds(string $permission): bool
    {
        if (!$this->registeredPermissions->has($permission)) {
            return false;
        }

        try {
            return $this->authorizationChecker->isGranted($permission);
        } catch (AuthenticationCredentialsNotFoundException) {
            // No token, as on the command line or in a worker.
            return false;
        }
    }

    /**
     * Whether the caller passes the read permission a collection names, null
     * for none. This is only the part of the collection: reading also needs
     * `collections:item_read`, see {@see self::canRead()}.
     */
    public function passesRead(?string $readPermission): bool
    {
        return null === $readPermission || $this->holds($readPermission);
    }

    /** Whether the caller may read the items of a collection that names $readPermission. */
    public function canRead(?string $readPermission): bool
    {
        return $this->holds(CollectionsPermissions::ITEM_READ) && $this->passesRead($readPermission);
    }

    /**
     * Whether the caller may write the items of a collection that names these
     * permissions. The read permission of the collection is needed as well,
     * otherwise writing would reveal a collection the caller must not
     * discover; `collections:item_read` is not.
     */
    public function canWrite(?string $readPermission, ?string $writePermission): bool
    {
        return $this->holds(CollectionsPermissions::ITEM_WRITE)
            && $this->passesRead($readPermission)
            && (null === $writePermission || $this->holds($writePermission));
    }

    /**
     * Every registered permission the caller holds, for queries: a collection
     * passes {@see self::passesRead()} exactly when its read permission is
     * null or in this list.
     *
     * @return list<string>
     */
    public function grantedPermissions(): array
    {
        return array_values(array_filter($this->registeredPermissions->all(), $this->holds(...)));
    }
}
