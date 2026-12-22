<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:21:08 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Doctrine\PublishedSchemaVersionChangedException;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Lifecycle\CollectionLifecycle;
use Dmstr\Collections\Lifecycle\CollectionNotFoundException;
use Dmstr\Collections\Lifecycle\LifecycleConflictException;
use Dmstr\Collections\Tests\Kernel\CountingInvalidator;
use Dmstr\Collections\Tests\Kernel\LifecycleServices;
use Dmstr\Collections\Tests\Kernel\SecondProcess;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Two callers change the same collection at the same time, on two real
 * connections. The first one is stopped after its flush and before its
 * commit until the second one waits for its locks, so the order is fixed
 * and nothing depends on timing.
 */
#[Group('database')]
final class LifecycleRaceTest extends KernelTestCase
{
    private const string SAVED = '{"type":"object","title":"saved"}';
    private const string CHANGED = '{"type":"object","title":"changed"}';

    private CollectionLifecycle $lifecycle;
    private ?SecondProcess $second = null;

    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
        TestDatabase::purge($this->connection());

        $registry = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $this->lifecycle = LifecycleServices::lifecycle($registry, new CountingInvalidator());
    }

    protected function tearDown(): void
    {
        $this->second?->stop();
        self::ensureKernelShutdown();
        TestDatabase::purge(TestDatabase::connection(self::bootKernel()));
        parent::tearDown();
    }

    /**
     * First operation, second operation, how the second one is refused, and
     * the versions stored afterwards (null: the collection is gone).
     *
     * @return iterable<string, array{string, string, class-string<\Throwable>, list<array{int, string, string}>|null}>
     */
    public static function races(): iterable
    {
        $published = [[1, 'published', self::SAVED]];

        yield 'publish, then change' => ['publishDraft', 'replaceDraftSchema', LifecycleConflictException::class, $published];
        yield 'change, then publish' => ['replaceDraftSchema', 'publishDraft', LifecycleConflictException::class, [[1, 'draft', self::CHANGED]]];
        yield 'publish, then discard' => ['publishDraft', 'discardDraft', LifecycleConflictException::class, $published];
        yield 'discard, then publish' => ['discardDraft', 'publishDraft', LifecycleConflictException::class, []];
        yield 'publish, then delete the collection' => ['publishDraft', 'deleteCollection', LifecycleConflictException::class, $published];
        yield 'delete the collection, then publish' => ['deleteCollection', 'publishDraft', CollectionNotFoundException::class, null];
        yield 'publish, then change past the service' => ['publishDraft', 'ormChange', PublishedSchemaVersionChangedException::class, $published];
        yield 'publish, then delete past the service' => ['publishDraft', 'ormRemove', PublishedSchemaVersionChangedException::class, $published];
    }

    /**
     * @param class-string<\Throwable>                  $refusal
     * @param list<array{int, string, string}>|null $versions
     */
    #[DataProvider('races')]
    public function testTheSecondCallerDecidesByWhatTheFirstCommitted(string $first, string $second, string $refusal, ?array $versions): void
    {
        $this->lifecycle->createCollection('products', 'Products');
        $token = $this->lifecycle->draftToken($this->lifecycle->createDraft('products', self::schema(self::SAVED)));
        $arguments = static fn (string $operation): array => match ($operation) {
            'publishDraft', 'discardDraft' => ['products', $token],
            'replaceDraftSchema' => ['products', $token, self::schema(self::CHANGED)],
            'deleteCollection' => ['products'],
            'ormChange' => [self::schema(self::CHANGED)],
            'ormRemove' => [],
        };

        $result = $this->race(fn () => $this->lifecycle->{$first}(...$arguments($first)), $second, $arguments($second));

        self::assertSame($refusal, $result['error']);
        self::assertSame(0, $result['invalidations']);
        // A refusal by the service keeps the entity manager usable; Doctrine closes it when a flush fails.
        self::assertSame(!str_starts_with($second, 'orm'), $result['open']);
        self::assertSame($versions ?? [], $this->storedVersions());
        self::assertSame(null === $versions ? 0 : 1, $this->countCollections());
    }

    public function testOnlyOneOfTwoDraftsIsCreated(): void
    {
        $this->lifecycle->createCollection('products', 'Products');

        $result = $this->race(
            fn () => $this->lifecycle->createDraft('products', self::schema(self::SAVED)),
            'createDraft',
            ['products', self::schema(self::CHANGED)],
        );

        self::assertSame([LifecycleConflictException::class, true], [$result['error'], $result['open']]);
        self::assertSame([[1, 'draft', self::SAVED]], $this->storedVersions());
    }

    public function testSecondDraftIsCreatedWhenTheFirstIsRolledBack(): void
    {
        $this->lifecycle->createCollection('products', 'Products');

        try {
            $this->beforeCommit(function (): void {
                $this->startSecond('createDraft', ['products', self::schema(self::CHANGED)]);

                throw new \DomainException('Rolled back by the test.');
            });
            $this->lifecycle->createDraft('products', self::schema(self::SAVED));
            self::fail('The first draft was committed.');
        } catch (\DomainException) {
        }

        self::assertNull($this->second?->result()['error']);
        self::assertSame([[1, 'draft', self::CHANGED]], $this->storedVersions());
    }

    /** @return iterable<string, array{bool, ?class-string<\Throwable>, string}> first insert committed, refusal, stored name */
    public static function equalSlugs(): iterable
    {
        yield 'the first is committed' => [true, LifecycleConflictException::class, 'First'];
        yield 'the first is rolled back' => [false, null, 'Second'];
    }

    /**
     * No row to lock here: the second insert waits for the first one in the
     * unique index.
     *
     * @param class-string<\Throwable>|null $refusal
     */
    #[DataProvider('equalSlugs')]
    public function testOnlyOneOfTwoEqualSlugsIsCreated(bool $commit, ?string $refusal, string $name): void
    {
        $this->connection()->beginTransaction();
        $this->entityManager()->persist(new ContentCollection('products', 'First'));
        $this->entityManager()->flush();
        $this->startSecond('createCollection', ['products', 'Second']);
        $commit ? $this->connection()->commit() : $this->connection()->rollBack();

        $result = $this->second?->result();

        self::assertSame(['error' => $refusal, 'open' => true, 'invalidations' => 0], $result);
        self::assertSame([$name], $this->connection()->fetchFirstColumn('SELECT name FROM collections_collection'));
    }

    /**
     * Runs $first through the real service and $second against it.
     *
     * @param list<mixed> $arguments
     *
     * @return array{error: ?string, open: bool, invalidations: int}
     */
    private function race(\Closure $first, string $second, array $arguments): array
    {
        $this->beforeCommit(fn () => $this->startSecond($second, $arguments));
        $first();
        self::assertNotNull($this->second, 'The first caller did not flush.');

        return $this->second->result();
    }

    /** @param list<mixed> $arguments */
    private function startSecond(string $operation, array $arguments): void
    {
        self::assertNull($this->second);
        $this->second = new SecondProcess($operation, $arguments);
        $this->second->waitUntilBlockedBy($this->connection());
    }

    /** After the flush the changes are written and the rows locked, but not committed. */
    private function beforeCommit(\Closure $callback): void
    {
        $this->entityManager()->getEventManager()->addEventListener(Events::postFlush, new class($callback) {
            public function __construct(private readonly \Closure $callback)
            {
            }

            public function postFlush(): void
            {
                ($this->callback)();
            }
        });
    }

    private static function schema(string $json): \stdClass
    {
        $schema = json_decode($json, false, 512, \JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $schema);

        return $schema;
    }

    /** @return list<array{int, string, string}> number, status and schema */
    private function storedVersions(): array
    {
        return array_map(
            static fn (array $row): array => [(int) $row[0], (string) $row[1], (string) $row[2]],
            $this->connection()->fetchAllNumeric('SELECT version, status, schema FROM collections_schema_version ORDER BY version'),
        );
    }

    private function countCollections(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM collections_collection');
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
