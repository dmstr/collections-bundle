<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:16:26 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Security;

/**
 * The permissions this bundle checks.
 *
 * They are abstract: the bundle grants none of them to any role. Each is
 * announced at the container tag `za7_core.permission`
 * ({@see \Dmstr\Collections\CollectionsBundle::PERMISSION_TAG}), and the host
 * application maps them to its roles and decides them with its own voter.
 */
final class CollectionsPermissions
{
    /** Create, change and delete collections, create, change and discard drafts, and see what is not published. */
    public const string SCHEMA_WRITE = 'collections:schema_write';

    /** Publish a draft schema version. */
    public const string SCHEMA_PUBLISH = 'collections:schema_publish';

    /** Read published collections, their schema versions and their items. */
    public const string ITEM_READ = 'collections:item_read';

    /** Create, update and delete the items of a collection. */
    public const string ITEM_WRITE = 'collections:item_write';

    /** @var list<string> */
    public const array ALL = [
        self::SCHEMA_WRITE,
        self::SCHEMA_PUBLISH,
        self::ITEM_READ,
        self::ITEM_WRITE,
    ];
}
