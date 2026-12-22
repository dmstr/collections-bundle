<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:59:26 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Security\CollectionAccess;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Security\CollectionVoter;
use Dmstr\Collections\Security\RegisteredPermissions;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The {@see CollectionVoter} as the container wires it, asked through the
 * authorization checker: the permissions a collection names are needed in
 * addition to those of the bundle, and what the host does not register
 * grants nothing.
 */
#[Group('database')]
final class CollectionVoterTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string GLOBAL_READ = CollectionsPermissions::ITEM_READ;
    private const string GLOBAL_WRITE = CollectionsPermissions::ITEM_WRITE;
    private const string OWN_READ = TestKernel::HOST_RECIPES_READ;
    private const string OWN_WRITE = TestKernel::HOST_RECIPES_WRITE;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    /** @return iterable<string, array{?string, ?string, list<string>, list<string>}> named permissions, then all that is needed to read and to write */
    public static function assignments(): iterable
    {
        yield 'none' => [null, null, [self::GLOBAL_READ], [self::GLOBAL_WRITE]];
        yield 'read' => [self::OWN_READ, null, [self::GLOBAL_READ, self::OWN_READ], [self::GLOBAL_WRITE, self::OWN_READ]];
        yield 'write' => [null, self::OWN_WRITE, [self::GLOBAL_READ], [self::GLOBAL_WRITE, self::OWN_WRITE]];
        yield 'both' => [self::OWN_READ, self::OWN_WRITE, [self::GLOBAL_READ, self::OWN_READ], [self::GLOBAL_WRITE, self::OWN_READ, self::OWN_WRITE]];
        yield 'the same twice' => [self::OWN_READ, self::OWN_READ, [self::GLOBAL_READ, self::OWN_READ], [self::GLOBAL_WRITE, self::OWN_READ]];
    }

    /**
     * Every combination of the global permissions and those of the
     * collection. The other permissions never help.
     *
     * @param list<string> $toRead
     * @param list<string> $toWrite
     */
    #[DataProvider('assignments')]
    public function testEveryNeededPermissionMustBeHeld(?string $readPermission, ?string $writePermission, array $toRead, array $toWrite): void
    {
        $collection = $this->unsaved($readPermission, $writePermission);
        $others = [CollectionsPermissions::SCHEMA_WRITE, CollectionsPermissions::SCHEMA_PUBLISH, TestKernel::HOST_STAFF_READ, TestKernel::HOST_STAFF_WRITE];

        foreach (self::subsets([self::GLOBAL_READ, self::GLOBAL_WRITE, self::OWN_READ, self::OWN_WRITE]) as $held) {
            foreach ([$held, [...$held, ...$others]] as $granted) {
                TestSecurity::grant($this->client->getKernel(), ...$granted);
                $case = implode(', ', $granted);
                self::assertSame([] === array_diff($toRead, $granted), $this->mayRead($collection), 'read with '.$case);
                self::assertSame([] === array_diff($toWrite, $granted), $this->mayWrite($collection), 'write with '.$case);
            }
        }
    }

    /** The cases of the matrix that matter most, written out. */
    public function testNeitherPermissionReplacesTheOther(): void
    {
        $collection = $this->unsaved(self::OWN_READ, self::OWN_WRITE);

        $this->assertAccess(false, false, $collection, self::GLOBAL_READ, self::GLOBAL_WRITE);
        $this->assertAccess(false, false, $collection, self::OWN_READ, self::OWN_WRITE);
        $this->assertAccess(true, false, $collection, self::GLOBAL_READ, self::GLOBAL_WRITE, self::OWN_READ);
        $this->assertAccess(false, false, $collection, self::GLOBAL_READ, self::GLOBAL_WRITE, self::OWN_WRITE);
        $this->assertAccess(false, true, $collection, self::GLOBAL_WRITE, self::OWN_READ, self::OWN_WRITE);
        $this->assertAccess(true, true, $collection, self::GLOBAL_READ, self::GLOBAL_WRITE, self::OWN_READ, self::OWN_WRITE);
    }

    public function testPermissionWrittenPastTheApiGrantsNothing(): void
    {
        $this->collection('products', published: 1);
        $token = new UsernamePasswordToken(new InMemoryUser('alice', null, ['ROLE_ADMIN']), 'api', ['ROLE_ADMIN']);

        foreach (['gone:read', 'ROLE_ADMIN', 'IS_AUTHENTICATED_FULLY', 'PUBLIC_ACCESS', CollectionVoter::COLLECTION_READ, ''] as $name) {
            foreach ([[$name, null, false], [null, $name, true]] as [$readPermission, $writePermission, $mayRead]) {
                $this->assign('products', $readPermission, $writePermission);
                $collection = $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => 'products']);
                self::assertInstanceOf(ContentCollection::class, $collection);
                self::assertSame([$readPermission, $writePermission], [$collection->getReadPermission(), $collection->getWritePermission()]);

                // The caller claims the unregistered name as well.
                TestSecurity::grant($this->client->getKernel(), $name, ...CollectionsPermissions::ALL, ...TestKernel::HOST_PERMISSIONS);
                $storage = $this->tokenStorage();
                $token->setAttributes($storage->getToken()?->getAttributes() ?? []);
                $storage->setToken($token);
                if (\in_array($name, ['ROLE_ADMIN', 'IS_AUTHENTICATED_FULLY', 'PUBLIC_ACCESS'], true)) {
                    self::assertTrue($this->checker()->isGranted($name), 'Another voter grants '.$name);
                }

                self::assertSame($mayRead, $this->mayRead($collection), $name);
                self::assertFalse($this->mayWrite($collection), $name);
            }
        }
    }

    public function testWithoutATokenEverythingIsDenied(): void
    {
        TestSecurity::logout($this->client->getKernel());

        foreach ([[null, null], [self::OWN_READ, null], [null, self::OWN_WRITE], ['gone:read', 'gone:write']] as $permissions) {
            $collection = $this->unsaved(...$permissions);
            self::assertFalse($this->mayRead($collection));
            self::assertFalse($this->mayWrite($collection));
        }
    }

    /** The answer follows the user, though the services stay the same. */
    public function testDecidesAnewForEveryUser(): void
    {
        $collection = $this->unsaved(self::OWN_READ, null);

        $this->assertAccess(true, false, $collection, self::GLOBAL_READ, self::OWN_READ);
        $this->assertAccess(false, false, $collection, self::GLOBAL_READ);
        TestSecurity::logout($this->client->getKernel());
        self::assertFalse($this->mayRead($collection));
        $this->assertAccess(true, false, $collection, self::GLOBAL_READ, self::OWN_READ);
    }

    public function testAbstainsFromEverythingElse(): void
    {
        $voter = new CollectionVoter(new CollectionAccess(new RegisteredPermissions([self::GLOBAL_READ, self::GLOBAL_WRITE]), $this->checker()));
        TestSecurity::grant($this->client->getKernel(), self::GLOBAL_READ, self::GLOBAL_WRITE);
        $collection = $this->unsaved(null, null);
        $attributes = [CollectionVoter::COLLECTION_READ, CollectionVoter::COLLECTION_WRITE];

        foreach ($attributes as $attribute) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote(new NullToken(), $collection, [$attribute]));
            foreach ([null, 'products', new \stdClass(), ContentCollection::class, [$collection]] as $subject) {
                self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote(new NullToken(), $subject, [$attribute]));
                self::assertFalse($this->checker()->isGranted($attribute, $subject));
            }
        }
        foreach ([self::GLOBAL_READ, 'ROLE_ADMIN', 'collection_read', ''] as $attribute) {
            self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote(new NullToken(), $collection, [$attribute]));
        }
        self::assertTrue($voter->supportsType(ContentCollection::class));
        self::assertFalse($voter->supportsType('null'));
        self::assertFalse($voter->supportsType(\stdClass::class));
    }

    /** Otherwise a host could map them to roles, or a collection could name them. */
    public function testItsAttributesAreNoPermissions(): void
    {
        $registered = self::getContainer()->get(RegisteredPermissions::class);
        self::assertInstanceOf(RegisteredPermissions::class, $registered);

        foreach ([CollectionVoter::COLLECTION_READ, CollectionVoter::COLLECTION_WRITE] as $attribute) {
            self::assertStringNotContainsString(':', $attribute);
            self::assertFalse($registered->has($attribute));
        }
    }

    private function assertAccess(bool $read, bool $write, ContentCollection $collection, string ...$granted): void
    {
        TestSecurity::grant($this->client->getKernel(), ...$granted);
        self::assertSame([$read, $write], [$this->mayRead($collection), $this->mayWrite($collection)], implode(', ', $granted));
    }

    private function mayRead(ContentCollection $collection): bool
    {
        return $this->checker()->isGranted(CollectionVoter::COLLECTION_READ, $collection);
    }

    private function mayWrite(ContentCollection $collection): bool
    {
        return $this->checker()->isGranted(CollectionVoter::COLLECTION_WRITE, $collection);
    }

    private function unsaved(?string $readPermission, ?string $writePermission): ContentCollection
    {
        $collection = new ContentCollection('products', 'Products');
        $collection->setReadPermission($readPermission);
        $collection->setWritePermission($writePermission);

        return $collection;
    }

    /**
     * @param list<string> $permissions
     *
     * @return iterable<list<string>>
     */
    private static function subsets(array $permissions): iterable
    {
        for ($bits = 0; $bits < 2 ** \count($permissions); ++$bits) {
            yield array_values(array_filter($permissions, static fn (int $index): bool => 0 !== ($bits & 2 ** $index), \ARRAY_FILTER_USE_KEY));
        }
    }

    private function checker(): AuthorizationCheckerInterface
    {
        $checker = self::getContainer()->get('security.authorization_checker');
        self::assertInstanceOf(AuthorizationCheckerInterface::class, $checker);

        return $checker;
    }

    private function tokenStorage(): TokenStorageInterface
    {
        $storage = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $storage);

        return $storage;
    }
}
