<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:18:21 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Doctrine\PublishedSchemaVersionChangedException;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A published version can neither be changed nor deleted through the entity
 * manager, past the services: {@see \Dmstr\Collections\Doctrine\PublishedSchemaVersionGuard}
 * and {@see \Dmstr\Collections\Doctrine\SchemaVersionDeletionGuard}. A stale
 * object is one loaded as draft before the version was published elsewhere.
 */
#[Group('database')]
final class PublishedSchemaVersionGuardTest extends KernelTestCase
{
    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
        TestDatabase::purge($this->connection());
    }

    protected function tearDown(): void
    {
        // A refused flush closes the entity manager: purge with a new kernel.
        self::ensureKernelShutdown();
        TestDatabase::purge(TestDatabase::connection(self::bootKernel()));
        parent::tearDown();
    }

    /** @return iterable<string, array{string, bool, bool}> field, stale object, open transaction */
    public static function changes(): iterable
    {
        foreach (['schema', 'status', 'version', 'collection'] as $field) {
            foreach (self::situations() as $name => [$stale, $transaction]) {
                yield $field.', '.$name => [$field, $stale, $transaction];
            }
        }
    }

    /** @return iterable<string, array{bool, bool}> stale object, open transaction */
    public static function situations(): iterable
    {
        yield 'fresh object' => [false, false];
        yield 'fresh object, open transaction' => [false, true];
        yield 'stale object' => [true, false];
        yield 'stale object, open transaction' => [true, true];
    }

    #[DataProvider('changes')]
    public function testPublishedVersionCannotBeChanged(string $field, bool $stale, bool $transaction): void
    {
        $version = $this->publishedVersion($stale);
        $before = $this->rows();
        if ($transaction) {
            $this->connection()->beginTransaction();
        }

        $value = match ($field) {
            'schema' => '{"type":"string"}',
            'status' => $stale ? SchemaVersionStatus::Published : SchemaVersionStatus::Draft,
            'version' => 7,
            'collection' => $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => 'other']),
        };
        (new \ReflectionProperty(SchemaVersion::class, $field))->setValue($version, $value);

        $this->assertFlushRefused(PublishedSchemaVersionChangedException::class);
        self::assertSame($before, $this->rows());
    }

    #[DataProvider('situations')]
    public function testPublishedVersionCannotBeDeleted(bool $stale, bool $transaction): void
    {
        $version = $this->publishedVersion($stale);
        $before = $this->rows();
        if ($transaction) {
            $this->connection()->beginTransaction();
        }

        $this->entityManager()->remove($version);

        // Without a transaction the status could change before the DELETE.
        $this->assertFlushRefused($transaction ? PublishedSchemaVersionChangedException::class : \LogicException::class);
        self::assertSame($before, $this->rows());
    }

    public function testDraftIsDeletedOnlyInsideATransaction(): void
    {
        $draft = $this->draft();
        $this->entityManager()->remove($draft);
        try {
            $this->entityManager()->flush();
            self::fail('The deletion without a transaction was not refused.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('transaction', $e->getMessage());
        }
        self::assertCount(1, $this->rows());

        // The refusal came before the flush began: the deletion is still pending.
        $this->entityManager()->wrapInTransaction(static function (): void {});
        self::assertSame([], $this->rows());
    }

    /** @param class-string<\Throwable> $class */
    private function assertFlushRefused(string $class): void
    {
        try {
            $this->entityManager()->flush();
        } catch (\LogicException $e) {
            self::assertInstanceOf($class, $e);
            if ($this->connection()->isTransactionActive()) {
                $this->connection()->rollBack();
            }

            return;
        }

        self::fail('The flush was not refused.');
    }

    private function publishedVersion(bool $stale): SchemaVersion
    {
        $draft = $this->draft();
        // The revision stays, so that not Doctrine's version check refuses.
        $this->connection()->executeStatement("UPDATE collections_schema_version SET status = 'published'");
        if (!$stale) {
            $this->entityManager()->refresh($draft);
        }

        return $draft;
    }

    private function draft(): SchemaVersion
    {
        $collection = new ContentCollection('products', 'Products');
        $draft = new SchemaVersion($collection, 1, ['type' => 'object']);
        $this->entityManager()->persist($collection);
        $this->entityManager()->persist(new ContentCollection('other', 'Other'));
        $this->entityManager()->persist($draft);
        $this->entityManager()->flush();

        return $draft;
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return $this->connection()->fetchAllAssociative('SELECT xmin, v.* FROM collections_schema_version v');
    }

    private function entityManager(): EntityManagerInterface
    {
        return TestDatabase::entityManager(self::$kernel ?? self::bootKernel());
    }

    private function connection(): Connection
    {
        return TestDatabase::connection(self::$kernel ?? self::bootKernel());
    }
}
