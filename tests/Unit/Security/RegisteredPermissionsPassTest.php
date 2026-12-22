<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:59:26 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Security;

use Dmstr\Collections\CollectionsBundle;
use Dmstr\Collections\Security\RegisteredPermissions;
use Dmstr\Collections\Security\RegisteredPermissionsPass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class RegisteredPermissionsPassTest extends TestCase
{
    public function testCollectsThePermissionsOfEveryServiceSortedAndOnce(): void
    {
        $permissions = $this->registered([
            ['permission' => 'shop:write'],
            ['permission' => 'shop:read', 'label' => 'Read the shop'],
        ], [
            ['permission' => 'blog:read'],
            ['permission' => 'shop:read'],
        ]);

        self::assertSame(['blog:read', 'shop:read', 'shop:write'], $permissions->all());
        self::assertTrue($permissions->has('blog:read'));
    }

    public function testSkipsTagsWithoutAPermission(): void
    {
        self::assertSame(['shop:read'], $this->registered([
            [],
            ['permission' => null],
            ['permission' => 7],
            ['permission' => true],
            ['permission' => ''],
            ['name' => 'shop:write'],
            ['permission' => 'shop:read'],
        ])->all());
    }

    public function testLeavesOutRolesAndAuthenticationStates(): void
    {
        self::assertSame(['role:read', 'shop:ROLE_ADMIN'], $this->registered([
            ['permission' => 'ROLE_ADMIN'],
            ['permission' => 'ROLE_'],
            ['permission' => 'IS_AUTHENTICATED'],
            ['permission' => 'IS_AUTHENTICATED_FULLY'],
            ['permission' => 'IS_AUTHENTICATED_REMEMBERED'],
            ['permission' => 'role:read'],
            ['permission' => 'shop:ROLE_ADMIN'],
        ])->all());
    }

    public function testNothingAnnouncedRegistersNothing(): void
    {
        self::assertSame([], $this->registered()->all());
    }

    public function testDoesNothingWithoutTheService(): void
    {
        $container = new ContainerBuilder();
        $before = array_keys($container->getDefinitions());

        (new RegisteredPermissionsPass())->process($container);

        self::assertSame($before, array_keys($container->getDefinitions()));
    }

    public function testTheBundleAddsThePassBeforeOptimization(): void
    {
        $container = new ContainerBuilder();
        (new CollectionsBundle())->build($container);

        $added = array_filter(
            $container->getCompilerPassConfig()->getBeforeOptimizationPasses(),
            static fn (object $pass): bool => $pass instanceof RegisteredPermissionsPass,
        );
        self::assertCount(1, $added);
    }

    /** @param list<array<string, mixed>> ...$services the tags of each service */
    private function registered(array ...$services): RegisteredPermissions
    {
        $container = new ContainerBuilder();
        $container->register(RegisteredPermissions::class, RegisteredPermissions::class)->setArguments([[]]);
        foreach ($services as $index => $tags) {
            $definition = $container->register('host.'.$index, \stdClass::class);
            foreach ($tags as $attributes) {
                $definition->addTag(CollectionsBundle::PERMISSION_TAG, $attributes);
            }
        }
        (new RegisteredPermissionsPass())->process($container);

        $permissions = $container->get(RegisteredPermissions::class);
        self::assertInstanceOf(RegisteredPermissions::class, $permissions);

        return $permissions;
    }
}
