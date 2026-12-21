<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:20:18 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Tests\Kernel\TestKernel;
use Dmstr\Collections\Tests\Unit\Security\CollectionsPermissionsTest;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The bundle announces exactly its four permissions at the container tag
 * `za7_core.permission`, as a host's permission registry collects them
 * ({@see TestKernel::process()}).
 */
final class PermissionTagTest extends KernelTestCase
{
    public function testTagsExactlyTheFourPermissions(): void
    {
        self::bootKernel();

        $registered = self::getContainer()->getParameter(TestKernel::PERMISSIONS_REGISTERED_PARAMETER);

        self::assertSame(CollectionsPermissionsTest::EXPECTED, $registered);
    }

    public function testEveryTaggedPermissionMatchesThePermissionPattern(): void
    {
        self::bootKernel();

        $registered = self::getContainer()->getParameter(TestKernel::PERMISSIONS_REGISTERED_PARAMETER);
        self::assertIsArray($registered);
        self::assertNotEmpty($registered);

        foreach ($registered as $permission) {
            self::assertIsString($permission);
            self::assertMatchesRegularExpression(CollectionsPermissionsTest::PERMISSION_PATTERN, $permission);
        }
    }
}
