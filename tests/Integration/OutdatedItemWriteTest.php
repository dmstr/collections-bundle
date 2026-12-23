<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:43:54 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * An item whose collection has got a newer published version: every answer
 * says that it is outdated, and a change decides by the newest version. When
 * it is valid there, it lifts the item, otherwise nothing at all changes.
 */
#[Group('database')]
final class OutdatedItemWriteTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string ITEMS = '/api/collections/products/items';
    private const string BOTH = CollectionsPermissions::ITEM_READ.','.CollectionsPermissions::ITEM_WRITE;
    private const array OUTDATED = ['outdated', 'A newer schema version is published.', 'newer_schema_version'];
    private const array VALID = ['valid', null, null];

    /** @var list<string> IRIs */
    private array $widgets = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));

        ReferenceFixtures::collection($this->entityManager(), 'products', ReferenceFixtures::productSchema());
        foreach (['first', 'second'] as $name) {
            $widget = new Widget($name);
            $this->entityManager()->persist($widget);
            $this->entityManager()->flush();
            $this->widgets[] = '/api/widgets/'.$widget->getId();
        }
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    /** @return iterable<string, array{bool, int}> whether the data stays the same, and how much of the id is sent */
    public static function validChanges(): iterable
    {
        yield 'same data' => [true, 36];
        yield 'same data, shortened id' => [true, 8];
        yield 'new data' => [false, 36];
        yield 'new data, shortened id' => [false, 8];
    }

    #[DataProvider('validChanges')]
    public function testValidPutLiftsTheItemToTheNewestVersion(bool $same, int $length): void
    {
        $stored = ['title' => 'Chair', 'widget' => $this->widgets[0], 'related' => [$this->widgets[0]]];
        $id = $this->create($stored);
        // The stored data breaks version 2, which is skipped, and the draft.
        $this->version(2, ['required' => ['sku']]);
        $this->version(3, ['required' => ['widget']]);
        $this->version(4, ['required' => ['draft']], SchemaVersionStatus::Draft);
        self::assertSame([1, ...self::OUTDATED], $this->state($id));
        $data = $same ? $stored : ['widget' => $this->widgets[1], 'related' => [$this->widgets[0], $this->widgets[1]]];

        $answer = $this->put(substr($id, 0, $length), $data);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([self::ITEMS.'/'.$id, 3, ...self::VALID], [$answer['@id'], $answer['schemaVersion'], $answer['status'], $answer['statusReason'], $answer['statusCause']]);
        self::assertEquals($data, $answer['data']);
        self::assertSame([3, ...self::VALID], $this->state($id));
        self::assertEquals($data, $this->json('GET', self::ITEMS.'/'.$id, self::BOTH)['data']);
        // As text, .../10 comes before .../9.
        $related = $this->widgets;
        sort($related, \SORT_STRING);
        self::assertSame(
            $same
                ? [['/related/*', $this->widgets[0]], ['/widget', $this->widgets[0]]]
                : [['/related/*', $related[0]], ['/related/*', $related[1]], ['/widget', $this->widgets[1]]],
            $this->entries(),
        );
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> data, and the paths of the violations */
    public static function invalidChanges(): iterable
    {
        // Every one is valid on the version of the item, and the first also on version 2.
        yield 'unchanged' => [['title' => 'Chair'], ['data']];
        yield 'changed' => [['title' => 'Table'], ['data']];
        yield 'new field with another type' => [['title' => 'Chair', 'sku' => 7], ['data/sku']];
        yield 'reference to nothing' => [['sku' => 'A-1', 'widget' => '/api/widgets/999999'], ['data/widget']];
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string>         $paths
     */
    #[DataProvider('invalidChanges')]
    public function testInvalidPutTellsTheErrorsOfTheNewestVersionAndChangesNothing(array $data, array $paths): void
    {
        $id = $this->create(['title' => 'Chair', 'widget' => $this->widgets[0]]);
        $this->version(2, ['required' => ['title']]);
        $this->version(3, ['required' => ['sku']], properties: ['sku' => ['type' => 'string']]);
        $this->version(4, ['required' => ['draft']], SchemaVersionStatus::Draft);
        $before = $this->rows();

        $answer = $this->put($id, $data);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($paths, array_column($answer['violations'], 'propertyPath'));
        // The newest version is what a new item is checked against, so the answers are the same.
        self::assertSame($answer['violations'], $this->json('POST', self::ITEMS, self::BOTH, self::body($data))['violations']);
        self::assertStringNotContainsString('draft', $this->bodyWithoutTrace());
        $this->assertNoInternalsInBody();
        self::assertSame($before, $this->rows());
        self::assertSame([1, ...self::OUTDATED], $this->state($id));
    }

    /** GET, list, POST and PUT, as JSON-LD and JSON; the keys of cause and reason are never missing. */
    public function testEveryAnswerTellsTheStatus(): void
    {
        $body = self::body(['title' => 'Chair']);
        $answers = function (string $format, string $id) use ($body): array {
            $this->request('GET', self::ITEMS, $format);
            $list = json_decode((string) $this->client->getResponse()->getContent(), true);
            $member = array_values(array_filter($list['hydra:member'] ?? $list, static fn (array $item): bool => $id === $item['id']));
            $found = [$member[0]];
            foreach ([['GET', '/'.$id, null], ['PUT', '/'.$id, $body], ['POST', '', $body]] as [$method, $path, $content]) {
                $this->request($method, self::ITEMS.$path, $format, $content);
                $found[] = json_decode((string) $this->client->getResponse()->getContent(), true);
            }

            return array_map(static function (array $answer): array {
                self::assertArrayHasKey('statusCause', $answer);
                self::assertArrayHasKey('statusReason', $answer);

                return [$answer['schemaVersion'], $answer['status'], $answer['statusReason'], $answer['statusCause']];
            }, $found);
        };

        foreach (['application/ld+json', 'application/json'] as $format) {
            $id = $this->create(['title' => 'Chair']);
            $version = $this->newestVersion();
            self::assertSame(array_fill(0, 4, [$version, ...self::VALID]), $answers($format, $id));

            $this->version($version + 1, [], SchemaVersionStatus::Draft);
            self::assertSame(array_fill(0, 4, [$version, ...self::VALID]), $answers($format, $id), 'A draft changes nothing.');

            TestDatabase::connection($this->client->getKernel())->executeStatement("UPDATE collections_schema_version SET status = 'published'");
            $lifted = [$version + 1, ...self::VALID];
            self::assertSame([[$version, ...self::OUTDATED], [$version, ...self::OUTDATED], $lifted, $lifted], $answers($format, $id));
        }
    }

    public function testListTellsTheStatusOfEveryItemWithTheSameNumberOfQueries(): void
    {
        $this->version(2, []);
        $this->version(3, []);
        $expected = $queries = [];
        // The log of the statements starts anew with every request but the first.
        $this->json('GET', self::ITEMS, self::BOTH);
        foreach ([1, 24] as $count) {
            for ($i = 0; $i < $count; ++$i) {
                $version = 1 + $i % 3;
                $id = \sprintf('019b4a7c-%04x-7d15-8a6b-c0d1e2f3a4b5', \count($expected));
                $this->insertItem('products', $id, $version);
                $expected[$id] = 3 === $version ? [3, ...self::VALID] : [$version, ...self::OUTDATED];
            }

            $list = $this->json('GET', self::ITEMS, self::BOTH);
            $queries[] = $this->countQueries();

            self::assertSame($expected, array_combine(
                array_column($list['hydra:member'], 'id'),
                array_map(static fn (array $item): array => [$item['schemaVersion'], $item['status'], $item['statusReason'], $item['statusCause']], $list['hydra:member']),
            ));
        }
        self::assertSame($queries[0], $queries[1]);
    }

    /** A reason stored without a cause does not make the item outdated, but is told for as long as it is. */
    public function testStoredReasonIsToldUntilTheItemIsLifted(): void
    {
        $id = $this->create(['title' => 'Chair']);
        TestDatabase::connection($this->client->getKernel())->executeStatement("UPDATE collections_item SET status_reason = 'The field sku is missing.'");
        self::assertSame([1, ...self::VALID], $this->state($id));

        $this->version(2, ['required' => ['sku']]);
        self::assertSame([1, 'outdated', 'The field sku is missing.', 'newer_schema_version'], $this->state($id));

        $this->put($id, ['title' => 'Chair']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([1, 'outdated', 'The field sku is missing.', 'newer_schema_version'], $this->state($id));

        $this->put($id, ['title' => 'Chair', 'sku' => 'A-1']);
        self::assertResponseStatusCodeSame(200);
        self::assertSame([null], array_column($this->rows()['collections_item'], 'status_reason'));
        self::assertSame([2, ...self::VALID], $this->state($id));

        $this->version(3, []);
        self::assertSame([2, ...self::OUTDATED], $this->state($id));
    }

    /** Every way to read the item tells it, also on the newest version, and it wins over a newer version. */
    public function testRemovedReferenceIsToldByEveryReadingOperation(): void
    {
        $id = $this->create(['title' => 'Chair', 'widget' => $this->widgets[0]]);
        $valid = $this->create(['title' => 'Table', 'widget' => $this->widgets[0]]);
        $states = function () use ($id, $valid): array {
            $answers = [
                [$this->json('GET', self::ITEMS.'/'.$id, self::BOTH), $this->json('GET', self::ITEMS.'/'.$valid, self::BOTH)],
                $this->json('GET', self::ITEMS, self::BOTH)['hydra:member'],
                $this->json('GET', '/api/collection-items?refersTo='.$this->widgets[0], self::BOTH)['hydra:member'],
            ];

            return array_map(static fn (array $items): array => array_column(
                array_map(static fn (array $item): array => [$item['id'], [$item['schemaVersion'], $item['status'], $item['statusReason'], $item['statusCause']]], $items),
                1,
                0,
            ), $answers);
        };
        $connection = TestDatabase::connection($this->client->getKernel());

        $connection->update('collections_item', ['status_cause' => 'reference_removed'], ['id' => $id]);
        $default = [1, 'outdated', 'A deletion removed a reference, and the data no longer matches its schema version.', 'reference_removed'];
        self::assertEquals(array_fill(0, 3, [$id => $default, $valid => [1, ...self::VALID]]), $states());

        $connection->update('collections_item', ['status_reason' => 'The field /sku is missing.'], ['id' => $id]);
        $stored = [1, 'outdated', 'The field /sku is missing.', 'reference_removed'];
        self::assertEquals(array_fill(0, 3, [$id => $stored, $valid => [1, ...self::VALID]]), $states());

        $this->version(2, []);
        self::assertEquals(array_fill(0, 3, [$id => $stored, $valid => [1, ...self::OUTDATED]]), $states());
    }

    /** An outdated item is deleted like any other. */
    public function testOutdatedItemIsDeleted(): void
    {
        $id = $this->create(['title' => 'Chair', 'widget' => $this->widgets[0]]);
        $this->version(2, ['required' => ['sku']]);

        $this->json('DELETE', self::ITEMS.'/'.$id, self::BOTH);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([[], []], [$this->rows()['collections_item'], $this->entries()]);
    }

    /**
     * Number, status, reason and cause of the item, which the single answer and the list agree on.
     *
     * @return array{int, string, ?string, ?string}
     */
    private function state(string $id): array
    {
        $item = $this->json('GET', self::ITEMS.'/'.$id, self::BOTH);
        self::assertResponseStatusCodeSame(200);
        $states = [];
        foreach ([$item, $this->json('GET', self::ITEMS, self::BOTH)['hydra:member'][0]] as $answer) {
            self::assertSame($id, $answer['id']);
            $states[] = [$answer['schemaVersion'], $answer['status'], $answer['statusReason'], $answer['statusCause']];
        }
        self::assertSame($states[0], $states[1]);

        return $states[0];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return string the complete id
     */
    private function create(array $data): string
    {
        $answer = $this->json('POST', self::ITEMS, self::BOTH, self::body($data));
        self::assertResponseStatusCodeSame(201);

        return $answer['id'];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<mixed>
     */
    private function put(string $id, array $data): array
    {
        return $this->json('PUT', self::ITEMS.'/'.$id, self::BOTH, self::body($data));
    }

    private function request(string $method, string $uri, string $format, ?string $content = null): void
    {
        $this->client->request($method, $uri, [], [], [
            'HTTP_ACCEPT' => $format,
            'CONTENT_TYPE' => $format,
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => self::BOTH,
        ], $content);
        self::assertResponseIsSuccessful();
    }

    /** @param array<string, mixed> $data */
    private static function body(array $data): string
    {
        return json_encode(['data' => (object) $data], \JSON_THROW_ON_ERROR);
    }

    /**
     * A version of `products` with the schema of the fixtures, extended.
     *
     * @param array<string, mixed>                $keywords
     * @param array<string, array<string, mixed>> $properties
     */
    private function version(int $number, array $keywords, SchemaVersionStatus $status = SchemaVersionStatus::Published, array $properties = []): void
    {
        $collection = $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => 'products']);
        self::assertInstanceOf(ContentCollection::class, $collection);
        $schema = ReferenceFixtures::productSchema();
        $schema['properties'] += $properties;
        $version = new SchemaVersion($collection, $number, $schema + $keywords);
        $version->setStatus($status);
        $this->entityManager()->persist($version);
        $this->entityManager()->flush();
    }

    private function newestVersion(): int
    {
        return (int) TestDatabase::connection($this->client->getKernel())->fetchOne('SELECT MAX(version) FROM collections_schema_version');
    }

    /** @return list<array{string, string}> field path and IRI of every reference entry */
    private function entries(): array
    {
        return TestDatabase::connection($this->client->getKernel())->fetchAllNumeric('SELECT field_path, target_iri FROM collections_item_reference ORDER BY field_path, target_iri');
    }

    /** The number of SQL statements of the last request. */
    private function countQueries(): int
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);

        return \count($holder->getData()['default'] ?? []);
    }
}
