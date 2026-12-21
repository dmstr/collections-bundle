<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:11:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Logs a user in for service tests without HTTP: the token carries the
 * permissions the way {@see TestHeaderAuthenticator} stores them, so
 * {@see TestPermissionVoter} grants exactly those.
 *
 *     TestSecurity::grant(self::$kernel, CollectionsPermissions::ITEM_READ);
 */
final class TestSecurity
{
    public static function grant(KernelInterface $kernel, string ...$permissions): void
    {
        $token = new UsernamePasswordToken(new InMemoryUser('alice', null, []), 'api', []);
        $token->setAttribute(TestHeaderAuthenticator::PERMISSIONS_ATTRIBUTE, array_values($permissions));
        self::tokenStorage($kernel)->setToken($token);
    }

    public static function logout(KernelInterface $kernel): void
    {
        self::tokenStorage($kernel)->setToken(null);
    }

    private static function tokenStorage(KernelInterface $kernel): TokenStorageInterface
    {
        $storage = $kernel->getContainer()->get('test.service_container')->get('security.token_storage');
        if (!$storage instanceof TokenStorageInterface) {
            throw new \LogicException('The container holds no token storage.');
        }

        return $storage;
    }
}
