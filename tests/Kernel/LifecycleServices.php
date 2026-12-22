<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:18:21 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;
use Dmstr\Collections\Lifecycle\CollectionLifecycle;
use Dmstr\Collections\Lifecycle\DraftPublication;
use Dmstr\Collections\Lifecycle\LifecycleTransaction;
use Dmstr\Collections\Lifecycle\StoredVersions;
use Dmstr\Collections\Publish\SchemaVersionPublisher;
use Dmstr\Collections\Schema\PublishedSchemaVersions;
use Dmstr\Collections\Schema\SchemaChecker;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Security\RegisteredPermissions;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The lifecycle services wired as in the bundle, with an invalidator of the
 * test's choice. In the container they are private and unused, so it drops
 * them.
 */
final class LifecycleServices
{
    public static function lifecycle(ManagerRegistry $registry, OpenApiDocumentInvalidatorInterface $invalidator): CollectionLifecycle
    {
        $transaction = new LifecycleTransaction($registry, $invalidator);
        $versions = new StoredVersions(new PublishedSchemaVersions($registry));
        $checker = new SchemaChecker();

        return new CollectionLifecycle($transaction, $versions, new DraftPublication($transaction, $checker, $versions), $checker, self::registeredPermissions());
    }

    /** What the test kernel registers. */
    private static function registeredPermissions(): RegisteredPermissions
    {
        return new RegisteredPermissions([...CollectionsPermissions::ALL, ...TestKernel::HOST_PERMISSIONS]);
    }

    public static function publisher(ManagerRegistry $registry, OpenApiDocumentInvalidatorInterface $invalidator): SchemaVersionPublisher
    {
        $transaction = new LifecycleTransaction($registry, $invalidator);
        $versions = new StoredVersions(new PublishedSchemaVersions($registry));

        return new SchemaVersionPublisher($transaction, new DraftPublication($transaction, new SchemaChecker(), $versions));
    }
}
