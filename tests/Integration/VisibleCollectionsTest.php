<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:08:49 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Security\CollectionAccess;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Security\RegisteredPermissions;
use Dmstr\Collections\State\VisibleCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;

#[Group('database')]
final class VisibleCollectionsTest extends KernelTestCase
{
    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
        TestDatabase::purge(TestDatabase::connection(self::$kernel));
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection(self::$kernel));
        parent::tearDown();
    }

    public function testDraftIsVisibleOnlyWithSchemaWrite(): void
    {
        $products = $this->collection('products', SchemaVersionStatus::Published, SchemaVersionStatus::Draft);
        $this->collection('pages', SchemaVersionStatus::Draft);

        foreach ([CollectionsPermissions::SCHEMA_WRITE => true, CollectionsPermissions::SCHEMA_PUBLISH => false, 'no token' => false] as $permission => $all) {
            $visible = $this->visibleTo($permission);
            self::assertSame($all, null !== $visible->find('pages'), $permission);
            self::assertSame($products, $visible->find('products'));

            $numbers = array_map(
                static fn (SchemaVersion $version): int => $version->getVersion(),
                $visible->versionsQuery($products)->orderBy('v.version')->getQuery()->getResult(),
            );
            self::assertSame($all ? [1, 2] : [1], $numbers, $permission);
            self::assertSame(1, $visible->findVersion($products, 1)?->getVersion());
            self::assertSame($all, null !== $visible->findVersion($products, 2), $permission);
            self::assertNull($visible->findVersion($products, 3));
        }
    }

    /**
     * The condition of the queries and {@see CollectionAccess::passesRead()}
     * are one rule in two forms: every stored read permission against every
     * set of permissions a caller holds.
     */
    public function testQueriesFollowTheRuleOfCollectionAccess(): void
    {
        $names = [TestKernel::HOST_RECIPES_READ, TestKernel::HOST_STAFF_READ, 'gone:read', 'ROLE_ADMIN', ''];
        $stored = [];
        foreach ([null, ...$names] as $index => $permission) {
            foreach (['published' => SchemaVersionStatus::Published, 'draft' => SchemaVersionStatus::Draft] as $status => $case) {
                $collection = $this->collection($status.'-'.$index, $case);
                $collection->setReadPermission($permission);
                $stored[$collection->getSlug()] = [$collection, 'published' === $status, $permission];
            }
        }
        TestDatabase::entityManager(self::$kernel)->flush();
        ksort($stored);

        $held = [CollectionsPermissions::SCHEMA_WRITE, ...$names];
        for ($bits = 0; $bits < 2 ** \count($held); ++$bits) {
            $granted = array_values(array_filter($held, static fn (int $index): bool => 0 !== ($bits & 2 ** $index), \ARRAY_FILTER_USE_KEY));
            $access = $this->access(...$granted);
            $visible = $this->visible($access);
            $maintains = \in_array(CollectionsPermissions::SCHEMA_WRITE, $granted, true);

            $collections = array_filter($stored, static fn (array $row): bool => $maintains || ($row[1] && $access->passesRead($row[2])));
            $ofItems = array_filter($stored, static fn (array $row): bool => ($maintains || $row[1]) && $access->passesRead($row[2]));

            $case = implode(', ', $granted);
            self::assertSame(array_keys($collections), self::slugs($visible->query()), $case);
            $all = TestDatabase::entityManager(self::$kernel)->createQueryBuilder()->select('c')->from(ContentCollection::class, 'c');
            self::assertSame(array_keys($ofItems), self::slugs($visible->restrictForItems($all, 'c')), $case);
        }

        // Without a token only what names no permission is left.
        self::assertSame(['published-0'], self::slugs($this->visibleTo('no token')->query()));
    }

    /** An entity that stays loaded, as in a worker, does not decide with the permissions it was loaded with. */
    public function testDecidesByTheStoredPermissions(): void
    {
        $collection = $this->collection('products', SchemaVersionStatus::Published);
        $visible = $this->visible($this->access(CollectionsPermissions::ITEM_WRITE));
        $connection = TestDatabase::connection(self::$kernel);
        self::assertSame($collection, $visible->findForItemWrite('products'));

        $connection->update('collections_collection', ['write_permission' => TestKernel::HOST_RECIPES_WRITE], ['slug' => 'products']);
        self::assertNull($collection->getWritePermission());
        self::assertSame($collection, $visible->findForItems('products'));
        try {
            $visible->findForItemWrite('products');
            self::fail('The outdated entity decided.');
        } catch (AccessDeniedException) {
        }

        $connection->update('collections_collection', ['read_permission' => TestKernel::HOST_RECIPES_READ], ['slug' => 'products']);
        self::assertNull($collection->getReadPermission());
        self::assertNull($visible->find('products'));
        self::assertNull($visible->findForItems('products'));
        self::assertNull($visible->findForItemWrite('products'));
        self::assertNull($visible->findVersion($collection, 1));
        self::assertSame([], $visible->versionsQuery($collection)->getQuery()->getResult());
    }

    /** @return iterable<string, array{mixed, ?int}> */
    public static function versionNumbers(): iterable
    {
        yield 'smallest' => ['1', 1];
        yield 'largest' => ['2147483647', 2147483647];
        yield 'too large for the column' => ['2147483648', null];
        yield 'too large for an integer' => ['99999999999999999999', null];
        foreach (['0', '01', '1abc', '-1', '+1', '1.0', ' 1', "1\n", '', 'draft'] as $text) {
            yield var_export($text, true) => [$text, null];
        }
        yield 'missing' => [null, null];
    }

    #[DataProvider('versionNumbers')]
    public function testVersionNumberIsReadStrictly(mixed $value, ?int $expected): void
    {
        self::assertSame($expected, VisibleCollections::versionNumber(['version' => $value], []));

        // API Platform has cast the variable; the text of the request counts.
        $request = new Request(attributes: ['version' => $value]);
        self::assertSame($expected, VisibleCollections::versionNumber(null === $value ? [] : ['version' => (int) $value], ['request' => $request]));
    }

    private function visibleTo(string $permission): VisibleCollections
    {
        return $this->visible($this->access($permission));
    }

    private function visible(CollectionAccess $access): VisibleCollections
    {
        $registry = self::getContainer()->get('doctrine');
        \assert($registry instanceof ManagerRegistry);

        return new VisibleCollections($registry, $access);
    }

    /** The voters grant exactly $granted, also what is not registered; `no token` stands for no login. */
    private function access(string ...$granted): CollectionAccess
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn (string $attribute): bool => ['no token'] === $granted
            ? throw new AuthenticationCredentialsNotFoundException()
            : \in_array($attribute, $granted, true));

        return new CollectionAccess(new RegisteredPermissions([...CollectionsPermissions::ALL, ...TestKernel::HOST_PERMISSIONS]), $checker);
    }

    /** @return list<string> the slugs $queryBuilder (alias `c`) finds, in order */
    private static function slugs(QueryBuilder $queryBuilder): array
    {
        return array_map(static fn (ContentCollection $collection): string => $collection->getSlug(), $queryBuilder->orderBy('c.slug')->getQuery()->getResult());
    }

    private function collection(string $slug, SchemaVersionStatus ...$statuses): ContentCollection
    {
        $entityManager = TestDatabase::entityManager(self::$kernel);
        $collection = new ContentCollection($slug, $slug);
        $entityManager->persist($collection);
        foreach ($statuses as $index => $status) {
            $version = new SchemaVersion($collection, $index + 1, ['type' => 'object']);
            $version->setStatus($status);
            $entityManager->persist($version);
        }
        $entityManager->flush();

        return $collection;
    }
}
