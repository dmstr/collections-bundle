<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:20:18 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Security;

use Dmstr\Collections\CollectionsBundle;
use Dmstr\Collections\Security\CollectionsPermissions;
use PHPUnit\Framework\TestCase;

final class CollectionsPermissionsTest extends TestCase
{
    /**
     * The form a host's permission registry accepts: `<area>:<action>` or
     * `<area>:<sub>:<action>`, lower case.
     */
    public const string PERMISSION_PATTERN = '/^[a-z][a-z0-9]*(?::[a-z][a-z0-9_]*){1,2}\z/';

    /** @var list<string> */
    public const array EXPECTED = [
        'collections:item_read',
        'collections:item_write',
        'collections:schema_publish',
        'collections:schema_write',
    ];

    public function testAllHoldsExactlyTheFourPermissions(): void
    {
        $all = CollectionsPermissions::ALL;
        sort($all);

        self::assertSame(self::EXPECTED, $all);
    }

    public function testAllHasNoDuplicates(): void
    {
        self::assertSame(CollectionsPermissions::ALL, array_values(array_unique(CollectionsPermissions::ALL)));
    }

    public function testEveryPermissionMatchesThePermissionPattern(): void
    {
        foreach (CollectionsPermissions::ALL as $permission) {
            self::assertMatchesRegularExpression(self::PERMISSION_PATTERN, $permission);
        }
    }

    public function testPermissionTagName(): void
    {
        self::assertSame('za7_core.permission', CollectionsBundle::PERMISSION_TAG);
    }
}
