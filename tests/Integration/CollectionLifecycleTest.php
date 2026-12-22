<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:19:47 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Lifecycle\CollectionLifecycle;
use Dmstr\Collections\Lifecycle\CollectionNotFoundException;
use Dmstr\Collections\Lifecycle\InvalidLifecycleInputException;
use Dmstr\Collections\Lifecycle\LifecycleConflictException;
use Dmstr\Collections\Lifecycle\LifecycleRefusedException;
use Dmstr\Collections\Tests\Kernel\CountingInvalidator;
use Dmstr\Collections\Tests\Kernel\LifecycleServices;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * {@see CollectionLifecycle} against the database, in one process. The
 * stored rows are compared, not only the exceptions, and after every refusal
 * the same service must go on working. Races are in {@see LifecycleRaceTest}.
 */
#[Group('database')]
final class CollectionLifecycleTest extends KernelTestCase
{
    /** Key order and empty objects that PHP arrays or JSONB would lose. */
    private const string SCHEMA = '{"type":"object","properties":{"title":{"type":"string"},"any":{},"a":{"default":[]}},"additionalProperties":{}}';
    private const string OTHER_SCHEMA = '{"type":"object","required":["title"]}';

    private CountingInvalidator $invalidator;
    private CollectionLifecycle $lifecycle;

    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
        TestDatabase::purge($this->connection());

        $registry = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $this->invalidator = new CountingInvalidator();
        $this->lifecycle = LifecycleServices::lifecycle($registry, $this->invalidator);
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
        TestDatabase::purge(TestDatabase::connection(self::bootKernel()));
        parent::tearDown();
    }

    public function testCollectionIsCreatedAndChanged(): void
    {
        $created = $this->lifecycle->createCollection('products', 'Products', 'Shop', -3);
        self::assertTrue($this->entityManager()->contains($created));
        self::assertSame(['products', 'Products', 'Shop', -3], $this->storedCollection());

        $this->lifecycle->updateCollection('products', group: null);
        self::assertSame(['products', 'Products', null, -3], $this->storedCollection());
        $this->lifecycle->updateCollection('products', priority: 5);
        self::assertSame(['products', 'Products', null, 5], $this->storedCollection());
        self::assertSame(0, $this->invalidator->calls);

        self::assertSame($created, $this->lifecycle->updateCollection('products', 'Goods', 'Store', 6));
        self::assertSame(['products', 'Goods', 'Store', 6], $this->storedCollection());
        self::assertSame(1, $this->invalidator->calls);
    }

    public function testTakenSlugIsAConflict(): void
    {
        $this->lifecycle->createCollection('products', 'Products');
        $before = $this->rows('collections_collection');

        $this->assertRefused(LifecycleConflictException::class, fn () => $this->lifecycle->createCollection('products', 'Others'));

        self::assertSame($before, $this->rows('collections_collection'));
        $this->lifecycle->createCollection('others', 'Others');
        self::assertCount(2, $this->rows('collections_collection'));
    }

    public function testRefusedValuesChangeNothing(): void
    {
        $this->assertRefused(InvalidLifecycleInputException::class, fn () => $this->lifecycle->createCollection('Not a slug', 'Products'));
        self::assertSame([], $this->rows('collections_collection'));

        $this->lifecycle->createCollection('products', 'Products');
        $before = $this->rows('collections_collection');
        $refusal = $this->assertRefused(InvalidLifecycleInputException::class, fn () => $this->lifecycle->updateCollection('products', 'Goods', ' '));
        self::assertInstanceOf(InvalidLifecycleInputException::class, $refusal);
        self::assertSame('group', $refusal->getField());

        // The valid name of the refused call must not follow with the next flush.
        $this->entityManager()->flush();
        self::assertSame($before, $this->rows('collections_collection'));
        self::assertSame(0, $this->invalidator->calls);
    }

    public function testPermissionsAreSetChangedAndRemoved(): void
    {
        $created = $this->lifecycle->createCollection('products', 'Products', 'Shop', 2);
        self::assertSame([null, null], $this->storedPermissions());

        self::assertSame($created, $this->lifecycle->updateCollection('products', readPermission: TestKernel::HOST_RECIPES_READ));
        self::assertSame([TestKernel::HOST_RECIPES_READ, null], $this->storedPermissions());
        $this->lifecycle->updateCollection('products', writePermission: TestKernel::HOST_RECIPES_WRITE);
        self::assertSame([TestKernel::HOST_RECIPES_READ, TestKernel::HOST_RECIPES_WRITE], $this->storedPermissions());
        $this->lifecycle->updateCollection('products', null, false, null, TestKernel::HOST_STAFF_READ, null);
        self::assertSame([TestKernel::HOST_STAFF_READ, null], $this->storedPermissions());

        // The same value again writes no row, and other changes leave it.
        $before = $this->rows('collections_collection');
        $this->lifecycle->updateCollection('products', readPermission: TestKernel::HOST_STAFF_READ);
        self::assertSame($before, $this->rows('collections_collection'));
        self::assertSame(0, $this->invalidator->calls);
        $this->lifecycle->updateCollection('products', 'Goods');
        self::assertSame([TestKernel::HOST_STAFF_READ, null], $this->storedPermissions());

        $this->lifecycle->updateCollection('products', readPermission: null);
        self::assertSame([null, null], $this->storedPermissions());
        self::assertSame(['products', 'Goods', 'Shop', 2], $this->storedCollection());
    }

    /** @return iterable<string, array{string}> */
    public static function unregisteredPermissions(): iterable
    {
        yield 'unknown' => ['nope:read'];
        yield 'role' => ['ROLE_ADMIN'];
        yield 'authentication state' => ['IS_AUTHENTICATED_FULLY'];
        yield 'attribute of the voter' => ['COLLECTION_READ'];
        yield 'empty' => [''];
        yield 'spaces' => ['  '];
        yield 'space around' => [' '.TestKernel::HOST_RECIPES_READ];
        yield 'line break after' => [TestKernel::HOST_RECIPES_READ."\n"];
        yield 'other case' => ['Host:Recipes:Read'];
        yield 'very long' => [str_repeat('x', 100_000)];
        yield 'null byte' => [TestKernel::HOST_RECIPES_READ."\0"];
        yield 'invalid UTF-8' => ["\xFF"];
    }

    #[DataProvider('unregisteredPermissions')]
    public function testUnregisteredPermissionIsRefused(string $permission): void
    {
        $this->lifecycle->createCollection('products', 'Products');
        $this->lifecycle->updateCollection('products', readPermission: TestKernel::HOST_STAFF_READ, writePermission: TestKernel::HOST_STAFF_WRITE);
        $before = $this->rows('collections_collection');

        foreach ([
            'readPermission' => fn () => $this->lifecycle->updateCollection('products', 'Goods', 'Shop', 7, $permission, TestKernel::HOST_RECIPES_WRITE),
            'writePermission' => fn () => $this->lifecycle->updateCollection('products', 'Goods', 'Shop', 7, TestKernel::HOST_RECIPES_READ, $permission),
        ] as $field => $call) {
            $refusal = $this->assertRefused(InvalidLifecycleInputException::class, $call);
            self::assertInstanceOf(InvalidLifecycleInputException::class, $refusal);
            self::assertSame([$field, null], [$refusal->getField(), $refusal->getPointer()]);
            self::assertSame('The value must be null or a registered permission.', $refusal->getMessage());

            // The valid values of the refused call must not follow with the next flush.
            $this->entityManager()->flush();
            self::assertSame($before, $this->rows('collections_collection'));
        }
        self::assertSame(0, $this->invalidator->calls);
    }

    public function testStoredPermissionThatIsNoLongerRegistered(): void
    {
        $this->lifecycle->createCollection('products', 'Products');
        $this->connection()->update('collections_collection', ['read_permission' => 'gone:read', 'write_permission' => 'gone:write'], ['slug' => 'products']);

        $this->lifecycle->updateCollection('products', 'Goods', 'Shop', 1);
        self::assertSame(['products', 'Goods', 'Shop', 1], $this->storedCollection());
        self::assertSame(['gone:read', 'gone:write'], $this->storedPermissions());

        // Sent again it is refused, though nothing would change.
        $refusal = $this->assertRefused(InvalidLifecycleInputException::class, fn () => $this->lifecycle->updateCollection('products', readPermission: 'gone:read'));
        self::assertInstanceOf(InvalidLifecycleInputException::class, $refusal);
        self::assertSame('readPermission', $refusal->getField());

        $this->lifecycle->updateCollection('products', readPermission: null, writePermission: TestKernel::HOST_RECIPES_WRITE);
        self::assertSame([null, TestKernel::HOST_RECIPES_WRITE], $this->storedPermissions());
    }

    public function testStoredSlugAgainstTheRulesStaysUsable(): void
    {
        $this->entityManager()->persist(new ContentCollection('Old_Slug', 'Old'));
        $this->entityManager()->flush();

        $this->lifecycle->updateCollection('Old_Slug', 'New');
        $draft = $this->lifecycle->createDraft('Old_Slug', self::schema());
        $this->lifecycle->publishDraft('Old_Slug', $this->lifecycle->draftToken($draft));

        self::assertSame('Old_Slug', $this->storedCollection()[0]);
    }

    /** @return iterable<string, array{string}> */
    public static function unknownSlugs(): iterable
    {
        yield 'unknown' => ['missing'];
        yield 'null byte' => ["a\0"];
        yield 'invalid UTF-8' => ["\xFF"];
    }

    #[DataProvider('unknownSlugs')]
    public function testUnknownCollectionIsNotFound(string $slug): void
    {
        foreach ([
            fn () => $this->lifecycle->updateCollection($slug, 'Name'),
            fn () => $this->lifecycle->deleteCollection($slug),
            fn () => $this->lifecycle->createDraft($slug, self::schema()),
            fn () => $this->lifecycle->createDraft($slug),
            fn () => $this->lifecycle->replaceDraftSchema($slug, 'x', self::schema()),
            fn () => $this->lifecycle->discardDraft($slug, 'x'),
            fn () => $this->lifecycle->publishDraft($slug, 'x'),
        ] as $call) {
            $this->assertRefused(CollectionNotFoundException::class, $call);
        }
    }

    public function testCollectionIsDeletedWithItsDraftOnly(): void
    {
        $this->lifecycle->createCollection('products', 'Products');
        $this->lifecycle->createDraft('products', self::schema());
        $this->lifecycle->deleteCollection('products');
        self::assertSame([], $this->rows('collections_collection'));
        self::assertSame([], $this->rows('collections_schema_version'));

        $this->collectionWithPublishedVersion();
        $this->lifecycle->createDraft('products');
        $before = [$this->rows('collections_collection'), $this->rows('collections_schema_version')];
        $this->assertRefused(LifecycleConflictException::class, fn () => $this->lifecycle->deleteCollection('products'));
        self::assertSame($before, [$this->rows('collections_collection'), $this->rows('collections_schema_version')]);
    }

    public function testCollectionWithItemsIsNotDeleted(): void
    {
        $collection = $this->lifecycle->createCollection('products', 'Products');
        $draft = $this->lifecycle->createDraft('products', self::schema());
        $this->entityManager()->persist(new Item($collection, $draft, []));
        $this->entityManager()->flush();

        $this->assertRefused(LifecycleConflictException::class, fn () => $this->lifecycle->deleteCollection('products'));

        self::assertCount(1, $this->rows('collections_collection'));
        self::assertCount(1, $this->rows('collections_schema_version'));
    }

    public function testDiscardedDraftsLeaveNoGapInThePublishedNumbers(): void
    {
        $this->lifecycle->createCollection('products', 'Products');
        foreach ([self::SCHEMA, self::OTHER_SCHEMA] as $schema) {
            for ($i = 0; $i < 2; ++$i) {
                $draft = $this->lifecycle->createDraft('products', self::schema('{"title":"x"}'));
                $this->lifecycle->discardDraft('products', $this->lifecycle->draftToken($draft));
            }
            $draft = $this->lifecycle->createDraft('products', self::schema($schema));
            $this->lifecycle->publishDraft('products', $this->lifecycle->draftToken($draft));
        }

        self::assertSame(
            [['version' => 1, 'status' => 'published'], ['version' => 2, 'status' => 'published']],
            $this->connection()->fetchAllAssociative('SELECT version, status FROM collections_schema_version ORDER BY version'),
        );
        self::assertSame(2, $this->invalidator->calls);
    }

    public function testDraftWithoutSchemaCopiesTheCurrentVersion(): void
    {
        $this->lifecycle->createCollection('products', 'Products');
        $refusal = $this->assertRefused(InvalidLifecycleInputException::class, fn () => $this->lifecycle->createDraft('products'));
        self::assertInstanceOf(InvalidLifecycleInputException::class, $refusal);
        self::assertSame('schema', $refusal->getField());

        $draft = $this->lifecycle->createDraft('products', self::schema());
        $this->lifecycle->publishDraft('products', $this->lifecycle->draftToken($draft));
        $copy = $this->lifecycle->createDraft('products');

        self::assertSame([2, self::SCHEMA], [$copy->getVersion(), $this->draftRow()['schema']]);
    }

    public function testSecondDraftIsAConflict(): void
    {
        $this->lifecycle->createCollection('products', 'Products');
        $this->lifecycle->createDraft('products', self::schema());
        $before = $this->rows('collections_schema_version');

        $this->assertRefused(LifecycleConflictException::class, fn () => $this->lifecycle->createDraft('products', self::schema(self::OTHER_SCHEMA)));

        self::assertSame($before, $this->rows('collections_schema_version'));
    }

    /** @return iterable<string, array{string}> how the token became outdated */
    public static function outdatedTokens(): iterable
    {
        yield 'after a save' => ['saved'];
        yield 'after discarding and creating a draft with the same number' => ['recreated'];
        yield 'after publishing and creating the next draft' => ['published'];
        yield 'of another collection' => ['foreign'];
        yield 'no token at all' => ['garbage'];
    }

    #[DataProvider('outdatedTokens')]
    public function testOutdatedTokenIsRefusedBeforeAnythingElse(string $case): void
    {
        $this->lifecycle->createCollection('products', 'Products');
        $this->lifecycle->createCollection('others', 'Others');
        $draft = $this->lifecycle->createDraft('products', self::schema());
        $token = $this->lifecycle->draftToken($draft);
        switch ($case) {
            case 'saved':
                $this->lifecycle->replaceDraftSchema('products', $token, self::schema(self::OTHER_SCHEMA));
                break;
            case 'recreated':
                $this->lifecycle->discardDraft('products', $token);
                $draft = $this->lifecycle->createDraft('products', self::schema());
                self::assertSame([1, 1], [$draft->getVersion(), $draft->getRevision()]);
                break;
            case 'published':
                $this->lifecycle->publishDraft('products', $token);
                $this->lifecycle->createDraft('products');
                break;
            case 'foreign':
                $token = $this->lifecycle->draftToken($this->lifecycle->createDraft('others', self::schema()));
                break;
            default:
                $token = "'\0";
        }
        $before = $this->rows('collections_schema_version');
        $calls = $this->invalidator->calls;

        foreach ([
            fn () => $this->lifecycle->replaceDraftSchema('products', $token, self::schema('{"title":"x"}')),
            // The schema is invalid as well, but the caller has to reload first.
            fn () => $this->lifecycle->replaceDraftSchema('products', $token, self::schema('{"type":"nope"}')),
            fn () => $this->lifecycle->discardDraft('products', $token),
            fn () => $this->lifecycle->publishDraft('products', $token),
        ] as $call) {
            $this->assertRefused(LifecycleConflictException::class, $call);
            self::assertSame($before, $this->rows('collections_schema_version'));
        }
        self::assertSame($calls, $this->invalidator->calls);

        $current = $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => 'products']);
        $draft = $this->entityManager()->getRepository(SchemaVersion::class)->findOneBy(['collection' => $current, 'status' => SchemaVersionStatus::Draft]);
        self::assertInstanceOf(SchemaVersion::class, $draft);
        $saved = $this->lifecycle->replaceDraftSchema('products', $this->lifecycle->draftToken($draft), self::schema('{"title":"x"}'));
        $this->lifecycle->publishDraft('products', $this->lifecycle->draftToken($saved));
    }

    public function testTokenOfAPublishedOrDiscardedDraftIsRefusedWithoutANewDraft(): void
    {
        $this->lifecycle->createCollection('products', 'Products');
        $draft = $this->lifecycle->createDraft('products', self::schema());
        $token = $this->lifecycle->draftToken($draft);
        $this->lifecycle->discardDraft('products', $token);
        $this->assertRefused(LifecycleConflictException::class, fn () => $this->lifecycle->discardDraft('products', $token));

        $draft = $this->lifecycle->createDraft('products', self::schema());
        $token = $this->lifecycle->draftToken($draft);
        $published = $this->lifecycle->publishDraft('products', $token);
        $before = $this->rows('collections_schema_version');
        foreach ([
            fn () => $this->lifecycle->replaceDraftSchema('products', $token, self::schema(self::OTHER_SCHEMA)),
            fn () => $this->lifecycle->discardDraft('products', $token),
            fn () => $this->lifecycle->publishDraft('products', $token),
        ] as $call) {
            $this->assertRefused(LifecycleConflictException::class, $call);
        }
        self::assertSame($before, $this->rows('collections_schema_version'));

        $this->expectException(\LogicException::class);
        $this->lifecycle->draftToken($published);
    }

    public function testSavingWithoutAChangeWritesNoRow(): void
    {
        $this->lifecycle->createCollection('products', 'Products', 'Shop', 1);
        $draft = $this->lifecycle->createDraft('products', self::schema());
        $this->connection()->executeStatement("UPDATE collections_collection SET updated_at = '2020-01-01'");
        // The spacing of a row converted from JSONB, in the key order of the schema.
        $spaced = str_replace(['":', ',"'], ['": ', ', "'], self::SCHEMA);
        $this->connection()->executeStatement("UPDATE collections_schema_version SET updated_at = '2020-01-01', schema = ?", [$spaced]);
        $before = [$this->rows('collections_collection'), $this->rows('collections_schema_version')];

        $this->lifecycle->updateCollection('products', 'Products', 'Shop', 1);
        $token = $this->lifecycle->draftToken($draft);
        $saved = $this->lifecycle->replaceDraftSchema('products', $token, self::schema());

        self::assertSame($before, [$this->rows('collections_collection'), $this->rows('collections_schema_version')]);
        self::assertSame($token, $this->lifecycle->draftToken($saved));
        self::assertSame(0, $this->invalidator->calls);

        // Another key order alone is a change.
        $reordered = '{"properties":{"title":{"type":"string"},"any":{},"a":{"default":[]}},"type":"object","additionalProperties":{}}';
        $this->lifecycle->replaceDraftSchema('products', $token, self::schema($reordered));
        self::assertSame([$reordered, 2], [$this->draftRow()['schema'], $this->draftRow()['revision']]);
        self::assertNotSame($before[1][0]['updated_at'], $this->draftRow()['updated_at']);
    }

    /** @return iterable<string, array{string, ?string}> schema, pointer of the refusal */
    public static function refusedSchemas(): iterable
    {
        yield 'error deep in a subschema' => ['{"$defs":{"a":{"oneOf":[{"properties":{"b":{"type":"nope"}}}]}}}', '/$defs/a/oneOf/0/properties/b/type'];
        yield 'external reference' => ['{"properties":{"a":{"$ref":"https://example.org/x"}}}', '/properties/a/$ref'];
        yield 'other draft' => ['{"$schema":"http://json-schema.org/draft-07/schema#"}', '/$schema'];
        yield 'too large' => ['{"title":"'.str_repeat('x', 65536).'"}', null];
        yield 'too deep' => [str_repeat('{"not":', 32).'{}'.str_repeat('}', 32), str_repeat('/not', 32)];
    }

    #[DataProvider('refusedSchemas')]
    public function testInvalidSchemaIsRefusedOnEverySave(string $schema, ?string $pointer): void
    {
        $this->lifecycle->createCollection('products', 'Products');
        $this->assertSchemaRefused($pointer, fn () => $this->lifecycle->createDraft('products', self::schema($schema)));
        self::assertSame([], $this->rows('collections_schema_version'));

        $draft = $this->lifecycle->createDraft('products', self::schema());
        $before = $this->rows('collections_schema_version');
        $token = $this->lifecycle->draftToken($draft);
        $this->assertSchemaRefused($pointer, fn () => $this->lifecycle->replaceDraftSchema('products', $token, self::schema($schema)));
        self::assertSame($before, $this->rows('collections_schema_version'));

        // Publishing checks itself: here the schema came past the service.
        $this->connection()->executeStatement('UPDATE collections_schema_version SET schema = ?', [$schema]);
        $before = $this->rows('collections_schema_version');
        $this->assertSchemaRefused($pointer, fn () => $this->lifecycle->publishDraft('products', $token));
        self::assertSame($before, $this->rows('collections_schema_version'));
        self::assertSame(0, $this->invalidator->calls);
    }

    public function testSchemaOfTheCurrentVersionIsNotPublishedAgain(): void
    {
        $this->collectionWithPublishedVersion();
        $draft = $this->lifecycle->createDraft('products');
        $token = $this->lifecycle->draftToken($draft);
        $calls = $this->invalidator->calls;

        $this->assertRefused(LifecycleConflictException::class, fn () => $this->lifecycle->publishDraft('products', $token));
        self::assertSame('draft', $this->draftRow()['status']);
        self::assertSame($calls, $this->invalidator->calls);

        // The same content in another order is another schema.
        $schema = self::schema();
        $type = $schema->type;
        unset($schema->type);
        $schema->type = $type;
        $draft = $this->lifecycle->replaceDraftSchema('products', $token, $schema);
        $this->lifecycle->publishDraft('products', $this->lifecycle->draftToken($draft));
        self::assertSame($calls + 1, $this->invalidator->calls);
    }

    /**
     * Pending changes of the caller are neither written nor lost: every
     * writing method refuses to start.
     */
    public function testPendingChangesOfTheCallerAreRefusedAndKept(): void
    {
        $collection = $this->lifecycle->createCollection('products', 'Products');
        $draft = $this->lifecycle->createDraft('products', self::schema());
        $token = $this->lifecycle->draftToken($draft);
        $collection->setPriority(9);
        $this->entityManager()->persist(new ContentCollection('pending', 'Pending'));
        $before = [$this->rows('collections_collection'), $this->rows('collections_schema_version')];

        $this->assertNoWriteStarts($token);

        self::assertSame($before, [$this->rows('collections_collection'), $this->rows('collections_schema_version')]);
        $this->entityManager()->flush();
        self::assertSame(
            [['slug' => 'pending', 'priority' => 0], ['slug' => 'products', 'priority' => 9]],
            $this->connection()->fetchAllAssociative('SELECT slug, priority FROM collections_collection ORDER BY slug'),
        );
        $this->lifecycle->publishDraft('products', $token);
    }

    public function testOpenTransactionOfTheCallerIsRefused(): void
    {
        $this->lifecycle->createCollection('products', 'Products');
        $token = $this->lifecycle->draftToken($this->lifecycle->createDraft('products', self::schema()));

        $this->connection()->beginTransaction();
        $this->assertNoWriteStarts($token);
        self::assertTrue($this->connection()->isTransactionActive());
        $this->connection()->rollBack();

        self::assertSame(0, $this->invalidator->calls);
        $this->lifecycle->publishDraft('products', $token);
    }

    private function assertNoWriteStarts(string $token): void
    {
        foreach ([
            fn () => $this->lifecycle->createCollection('new', 'New'),
            fn () => $this->lifecycle->updateCollection('products', 'New'),
            fn () => $this->lifecycle->deleteCollection('products'),
            fn () => $this->lifecycle->createDraft('products', self::schema()),
            fn () => $this->lifecycle->replaceDraftSchema('products', $token, self::schema(self::OTHER_SCHEMA)),
            fn () => $this->lifecycle->discardDraft('products', $token),
            fn () => $this->lifecycle->publishDraft('products', $token),
        ] as $call) {
            try {
                $call();
            } catch (\LogicException) {
                continue;
            }
            self::fail('The write was started.');
        }
    }

    private function assertSchemaRefused(?string $pointer, \Closure $call): void
    {
        $refusal = $this->assertRefused(InvalidLifecycleInputException::class, $call);
        self::assertInstanceOf(InvalidLifecycleInputException::class, $refusal);
        self::assertSame(['schema', $pointer], [$refusal->getField(), $refusal->getPointer()]);
    }

    /** @param class-string<LifecycleRefusedException> $class */
    private function assertRefused(string $class, \Closure $call): LifecycleRefusedException
    {
        try {
            $call();
        } catch (LifecycleRefusedException $e) {
            self::assertInstanceOf($class, $e);
            self::assertDoesNotMatchRegularExpression('/Dmstr|Doctrine|SQL|collections_|products|nope|example\.org/', $e->getMessage());
            self::assertTrue($this->entityManager()->isOpen());
            self::assertFalse($this->connection()->isTransactionActive());

            return $e;
        }

        self::fail('The call was not refused.');
    }

    private function collectionWithPublishedVersion(): void
    {
        $this->lifecycle->createCollection('products', 'Products');
        $draft = $this->lifecycle->createDraft('products', self::schema());
        $this->lifecycle->publishDraft('products', $this->lifecycle->draftToken($draft));
    }

    private static function schema(string $json = self::SCHEMA): \stdClass
    {
        $schema = json_decode($json, false, 512, \JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $schema);

        return $schema;
    }

    /** @return list<mixed> slug, name, group and priority of the only collection */
    private function storedCollection(): array
    {
        $rows = $this->rows('collections_collection');
        self::assertCount(1, $rows);

        return [$rows[0]['slug'], $rows[0]['name'], $rows[0]['group_name'], $rows[0]['priority']];
    }

    /** @return list<mixed> permission to read and to write of the only collection */
    private function storedPermissions(): array
    {
        $rows = $this->rows('collections_collection');
        self::assertCount(1, $rows);

        return [$rows[0]['read_permission'], $rows[0]['write_permission']];
    }

    /** @return array<string, mixed> */
    private function draftRow(): array
    {
        $row = $this->connection()->fetchAssociative("SELECT * FROM collections_schema_version WHERE status = 'draft'");
        self::assertIsArray($row);

        return $row;
    }

    /** @return list<array<string, mixed>> every column and `xmin`, which every write of a row changes */
    private function rows(string $table): array
    {
        return $this->connection()->fetchAllAssociative('SELECT xmin, t.* FROM '.$table.' t ORDER BY id');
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
