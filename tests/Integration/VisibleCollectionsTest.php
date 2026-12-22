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
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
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
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn (string $attribute): bool => 'no token' === $permission
            ? throw new AuthenticationCredentialsNotFoundException()
            : $attribute === $permission);
        $registry = self::getContainer()->get('doctrine');
        \assert($registry instanceof ManagerRegistry);

        return new VisibleCollections($registry, new CollectionAccess(new RegisteredPermissions(CollectionsPermissions::ALL), $checker));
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
