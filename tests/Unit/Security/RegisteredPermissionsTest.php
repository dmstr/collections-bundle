<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:59:26 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Security;

use Dmstr\Collections\Security\RegisteredPermissions;
use PHPUnit\Framework\TestCase;

final class RegisteredPermissionsTest extends TestCase
{
    public function testHasExactlyTheRegisteredPermissions(): void
    {
        $permissions = new RegisteredPermissions(['0', 'shop:read']);

        self::assertSame(['0', 'shop:read'], $permissions->all());
        self::assertTrue($permissions->has('shop:read'));
        self::assertTrue($permissions->has('0'));
        foreach (['', '00', ' shop:read', "shop:read\0", 'SHOP:READ', 'shop', 'shop:read:all'] as $unknown) {
            self::assertFalse($permissions->has($unknown), var_export($unknown, true));
        }
    }

    public function testHasNothingByDefault(): void
    {
        self::assertSame([], (new RegisteredPermissions())->all());
        self::assertFalse((new RegisteredPermissions())->has(''));
    }
}
