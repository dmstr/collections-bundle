<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:16:43 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;
use Dmstr\Collections\Doctrine\PublishedSchemaVersionChangedException;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Publish\PublishableSchemaRules;
use Dmstr\Collections\Publish\PublishRefusedException;
use Dmstr\Collections\Publish\SchemaVersionPublisher;
use Dmstr\Collections\Tests\Kernel\LifecycleServices;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * {@see SchemaVersionPublisher} against the database, with an invalidator
 * that counts its calls: a successful publish writes the status and
 * invalidates once; every refusal leaves the stored version as it was and
 * invalidates nothing. Also {@see \Dmstr\Collections\Doctrine\PublishedSchemaVersionGuard},
 * which refuses to flush a change of a published version.
 */
#[Group('database')]
final class SchemaVersionPublisherTest extends KernelTestCase
{
    private const array SCHEMA = [
        'type' => 'object',
        'properties' => ['title' => ['type' => 'string']],
    ];

    private OpenApiDocumentInvalidatorInterface $invalidator;

    /** @var object{calls: int} */
    private object $counter;

    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
        TestDatabase::purge($this->connection());

        $counter = new \stdClass();
        $counter->calls = 0;
        $this->counter = $counter;
        $this->invalidator = new class($counter) implements OpenApiDocumentInvalidatorInterface {
            public function __construct(private readonly \stdClass $counter)
            {
            }

            public function invalidate(): void
            {
                ++$this->counter->calls;
            }
        };
    }

    protected function tearDown(): void
    {
        // A refused flush closes the entity manager: purge with a new kernel.
        self::ensureKernelShutdown();
        TestDatabase::purge(TestDatabase::connection(self::bootKernel()));
        parent::tearDown();
    }

    public function testPublishWritesTheStatusAndInvalidatesOnce(): void
    {
        $version = $this->draft(self::SCHEMA);

        $this->publisher()->publish($version);

        self::assertSame(1, $this->counter->calls);
        self::assertSame(['published', self::SCHEMA], $this->stored($version));
        self::assertSame(SchemaVersionStatus::Published, $version->getStatus());
    }

    public function testPublishingTwiceIsRefused(): void
    {
        $version = $this->draft(self::SCHEMA);
        $this->publisher()->publish($version);

        $this->assertRefused($version, 'already published');

        self::assertSame(1, $this->counter->calls);
        self::assertSame(['published', self::SCHEMA], $this->stored($version));
    }

    public function testPublishedVersionWithSchemaChangedInMemoryIsRefused(): void
    {
        $version = $this->draft(self::SCHEMA);
        $this->publisher()->publish($version);

        $version->setSchema(['type' => 'string']);
        $this->assertRefused($version, 'immutable');

        self::assertSame(1, $this->counter->calls);
        self::assertSame(['published', self::SCHEMA], $this->stored($version));
    }

    public function testVersionThatIsNotStoredIsRefused(): void
    {
        $collection = new ContentCollection('products', 'Products');

        $this->assertRefused(new SchemaVersion($collection, 1, self::SCHEMA), 'not stored');

        self::assertSame(0, $this->counter->calls);
    }

    /**
     * Schema, expected JSON pointer of the refusal, strings the message
     * must not contain.
     *
     * @return iterable<string, array{array<mixed>, ?string, list<string>}>
     */
    public static function refusedSchemas(): iterable
    {
        yield 'URL reference' => [['$ref' => 'https://example.org/x.json'], '/$ref', ['example.org']];
        yield 'file reference' => [['properties' => ['a' => ['$ref' => 'other.json']]], '/properties/a/$ref', ['other.json']];
        yield 'file URI reference' => [['properties' => ['a' => ['$ref' => 'file:///etc/passwd']]], '/properties/a/$ref', ['passwd']];
        yield 'anchor reference' => [['$ref' => '#node'], '/$ref', ['node']];
        yield 'reference to nothing' => [['properties' => ['a' => ['$ref' => '#/$defs/missing']]], '/properties/a/$ref', ['missing']];
        yield '$id redirect' => [['$id' => 'https://example.org/s.json', 'properties' => ['a' => ['$ref' => '#/$defs/a']], '$defs' => ['a' => ['type' => 'string']]], '/$id', ['example.org']];
        yield 'nested $id' => [['$defs' => ['a' => ['$id' => 'other.json']]], '/$defs/a/$id', ['other.json']];
        yield '$anchor' => [['$defs' => ['a' => ['$anchor' => 'x']]], '/$defs/a/$anchor', []];
        yield '$dynamicRef' => [['properties' => ['a' => ['$dynamicRef' => '#meta']]], '/properties/a/$dynamicRef', ['meta']];
        yield '$recursiveRef' => [['properties' => ['a' => ['$recursiveRef' => '#']]], '/properties/a/$recursiveRef', []];
        yield 'too large' => [['type' => 'object', 'description' => str_repeat('x', PublishableSchemaRules::MAX_BYTES)], null, ['xxxx']];
        yield 'too deep' => [self::nested(PublishableSchemaRules::MAX_DEPTH + 1), '/'.implode('/', array_fill(0, PublishableSchemaRules::MAX_DEPTH, 'not')), []];
        yield 'unknown type' => [['type' => 'nonsense'], '/type', ['nonsense']];
        yield 'unknown type in a subschema' => [['$defs' => ['a' => ['type' => 'nonsense']]], '/$defs/a/type', ['nonsense']];
    }

    /**
     * @param array<mixed> $schema
     * @param list<string> $hidden
     */
    #[DataProvider('refusedSchemas')]
    public function testRefusedSchemaIsNotPublished(array $schema, ?string $pointer, array $hidden): void
    {
        $version = $this->draft($schema);

        $exception = $this->assertRefused($version, null);

        self::assertSame($pointer, $exception->getPointer());
        if (null !== $pointer) {
            self::assertStringContainsString('"'.$pointer.'"', $exception->getMessage());
        }
        foreach ($hidden as $needle) {
            self::assertStringNotContainsString($needle, $exception->getMessage());
        }
        self::assertSame(0, $this->counter->calls);
        self::assertSame(SchemaVersionStatus::Draft, $version->getStatus());
        self::assertSame('draft', $this->stored($version)[0]);
    }

    public function testSchemaWithinTheLimitsIsPublished(): void
    {
        $schema = self::nested(PublishableSchemaRules::MAX_DEPTH);
        $schema['$defs'] = ['a/b' => ['type' => 'string'], 'c d' => ['type' => 'number']];
        $schema['properties'] = ['x' => ['$ref' => '#/$defs/a~1b'], 'y' => ['$ref' => '#/$defs/c%20d'], 'z' => ['$ref' => '#']];

        $this->publisher()->publish($this->draft($schema));

        self::assertSame(1, $this->counter->calls);
    }

    public function testVersionChangedInTheDatabaseMeanwhileIsRefused(): void
    {
        $version = $this->draft(self::SCHEMA);
        $this->connection()->executeStatement(
            'UPDATE collections_schema_version SET schema = :schema WHERE id = :id',
            ['schema' => '{"type": "string"}', 'id' => $version->getId()->toRfc4122()],
        );

        $this->assertRefused($version, 'meanwhile');

        self::assertSame(0, $this->counter->calls);
        self::assertSame(['draft', ['type' => 'string']], $this->stored($version));
    }

    public function testVersionPublishedMeanwhileIsRefused(): void
    {
        $version = $this->draft(self::SCHEMA);
        $this->connection()->executeStatement(
            "UPDATE collections_schema_version SET status = 'published' WHERE id = :id",
            ['id' => $version->getId()->toRfc4122()],
        );

        $this->assertRefused($version, 'meanwhile');

        self::assertSame(0, $this->counter->calls);
    }

    public function testSchemaOfTheCurrentVersionIsRefused(): void
    {
        $first = $this->draft(self::SCHEMA);
        $this->publisher()->publish($first);
        $second = new SchemaVersion($first->getCollection(), 2, self::SCHEMA);
        $this->entityManager()->persist($second);
        $this->entityManager()->flush();

        $this->assertRefused($second, 'same as in the current version 1');

        self::assertSame(1, $this->counter->calls);
        self::assertSame(['draft', self::SCHEMA], $this->stored($second));
        self::assertSame(SchemaVersionStatus::Draft, $second->getStatus());
    }

    public function testGuardRefusesToFlushAChangedSchemaOfAPublishedVersion(): void
    {
        $version = $this->draft(self::SCHEMA);
        $this->publisher()->publish($version);

        $version->setSchema(['type' => 'string']);
        $this->expectFlushRefused();

        self::assertSame(['published', self::SCHEMA], $this->stored($version));
    }

    public function testGuardRefusesToFlushAnUnpublishedVersion(): void
    {
        $version = $this->draft(self::SCHEMA);
        $this->publisher()->publish($version);

        $version->setStatus(SchemaVersionStatus::Draft);
        $this->expectFlushRefused();

        self::assertSame(['published', self::SCHEMA], $this->stored($version));
    }

    public function testGuardLetsDraftsChange(): void
    {
        $version = $this->draft(self::SCHEMA);

        $version->setSchema(['type' => 'string']);
        $this->entityManager()->flush();
        $version->setStatus(SchemaVersionStatus::Published);
        $this->entityManager()->flush();

        self::assertSame(['published', ['type' => 'string']], $this->stored($version));
    }

    private function expectFlushRefused(): void
    {
        try {
            $this->entityManager()->flush();
            self::fail('The flush was not refused.');
        } catch (PublishedSchemaVersionChangedException $e) {
            self::assertStringContainsString('is published', $e->getMessage());
        }
    }

    private function assertRefused(SchemaVersion $version, ?string $message): PublishRefusedException
    {
        try {
            $this->publisher()->publish($version);
        } catch (PublishRefusedException $e) {
            if (null !== $message) {
                self::assertStringContainsString($message, $e->getMessage());
            }

            return $e;
        }

        self::fail('The publish was not refused.');
    }

    /** @return array<mixed> $depth objects nested in each other through `not` */
    private static function nested(int $depth): array
    {
        $schema = ['type' => 'null'];
        for ($level = 1; $level < $depth; ++$level) {
            $schema = ['not' => $schema];
        }

        return $schema;
    }

    /**
     * Status and schema as stored, read past the entity manager.
     *
     * @return array{string, array<mixed>}
     */
    private function stored(SchemaVersion $version): array
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT status, schema FROM collections_schema_version WHERE id = :id',
            ['id' => $version->getId()->toRfc4122()],
        );
        self::assertIsArray($row);
        $schema = json_decode((string) $row['schema'], true);
        self::assertIsArray($schema);

        return [(string) $row['status'], $schema];
    }

    /** @param array<mixed> $schema a stored draft version 1 of a new collection */
    private function draft(array $schema): SchemaVersion
    {
        $collection = new ContentCollection('products', 'Products');
        $version = new SchemaVersion($collection, 1, $schema);
        $this->entityManager()->persist($collection);
        $this->entityManager()->persist($version);
        $this->entityManager()->flush();

        return $version;
    }

    private function publisher(): SchemaVersionPublisher
    {
        return LifecycleServices::publisher($this->registry(), $this->invalidator);
    }

    private function registry(): ManagerRegistry
    {
        $registry = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);

        return $registry;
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
