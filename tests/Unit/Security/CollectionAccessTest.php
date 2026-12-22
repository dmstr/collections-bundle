<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:59:26 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Security;

use Dmstr\Collections\Security\CollectionAccess;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Security\RegisteredPermissions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\AuthorizationChecker;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Strategy\AffirmativeStrategy;
use Symfony\Component\Security\Core\Authorization\Voter\RoleVoter;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;

/** The matrix of permissions is in {@see \Dmstr\Collections\Tests\Integration\CollectionVoterTest}. */
final class CollectionAccessTest extends TestCase
{
    private const string READ = 'shop:read';
    private const string WRITE = 'shop:write';

    /** @var list<string> */
    private array $granted = [];

    public function testHoldsWhatIsRegisteredAndGranted(): void
    {
        $access = $this->access();
        $this->granted = [self::READ, 'gone:read', 'ROLE_ADMIN'];

        self::assertTrue($access->holds(self::READ));
        self::assertFalse($access->holds(self::WRITE), 'registered, not granted');
        self::assertFalse($access->holds('gone:read'), 'granted, not registered');
        self::assertFalse($access->holds('ROLE_ADMIN'));
        self::assertFalse($access->holds(''));
    }

    public function testRemembersNothing(): void
    {
        $access = $this->access();
        foreach ([[], [self::READ], [self::WRITE, self::READ], []] as $granted) {
            $this->granted = $granted;
            self::assertSame(\in_array(self::READ, $granted, true), $access->holds(self::READ));
            self::assertSame(array_values(array_intersect([self::READ, self::WRITE], $granted)), $access->grantedPermissions());
        }
    }

    /** Passing the permission of the collection does not need the one of the bundle, reading does. */
    public function testPassingIsOnlyThePartOfTheCollection(): void
    {
        $access = $this->access();
        self::assertTrue($access->passesRead(null));
        self::assertFalse($access->passesRead(self::READ));
        self::assertFalse($access->canRead(null));

        $this->granted = [self::READ];
        self::assertTrue($access->passesRead(self::READ));
        self::assertFalse($access->canRead(self::READ));

        $this->granted = [self::READ, CollectionsPermissions::ITEM_READ];
        self::assertTrue($access->canRead(self::READ));
    }

    public function testWithoutATokenNothingIsHeld(): void
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willThrowException(new AuthenticationCredentialsNotFoundException());
        $access = new CollectionAccess($this->registered(), $checker);

        self::assertFalse($access->holds(self::READ));
        self::assertTrue($access->passesRead(null));
        self::assertFalse($access->canRead(null));
        self::assertFalse($access->canWrite(null, null));
        self::assertSame([], $access->grantedPermissions());
    }

    /** A host may grant a role through another voter, and everything no voter knows. */
    public function testUnregisteredNamesGrantNothingWhateverTheVotersSay(): void
    {
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('alice', null, ['ROLE_ADMIN']), 'api', ['ROLE_ADMIN']));
        $checker = new AuthorizationChecker($tokens, new AccessDecisionManager([new RoleVoter()], new AffirmativeStrategy(allowIfAllAbstainDecisions: true)));
        $access = new CollectionAccess($this->registered(), $checker);
        self::assertTrue($access->canRead(null));
        self::assertTrue($access->canWrite(self::READ, self::WRITE));

        foreach (['ROLE_ADMIN', 'gone:read'] as $name) {
            self::assertTrue($checker->isGranted($name));
            self::assertFalse($access->holds($name));
            self::assertFalse($access->passesRead($name));
            self::assertFalse($access->canRead($name));
            self::assertFalse($access->canWrite($name, null));
            self::assertFalse($access->canWrite(null, $name));
            self::assertNotContains($name, $access->grantedPermissions());
        }
    }

    private function access(): CollectionAccess
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(fn (string $permission): bool => \in_array($permission, $this->granted, true));

        return new CollectionAccess($this->registered(), $checker);
    }

    private function registered(): RegisteredPermissions
    {
        return new RegisteredPermissions([...CollectionsPermissions::ALL, self::READ, self::WRITE]);
    }
}
