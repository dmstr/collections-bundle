<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:45:01 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use ApiPlatform\Metadata\Exception\ItemNotFoundException;
use ApiPlatform\Metadata\IriConverterInterface;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The id in the URI of `GET`, `PUT` and `DELETE`, complete or shortened: the
 * three agree on which item is meant, and only within its collection.
 */
#[Group('database')]
final class ItemIdApiTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string CHAIR = '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5';
    /** Starts like CHAIR up to the 16th digit. */
    private const string TABLE = '019b4a7c-3f2e-7d15-9a6b-c0d1e2f3a4b5';
    /** In another collection, and like CHAIR up to the 11th digit. */
    private const string PAGE = '019b4a7c-3f2f-7d15-8a6b-c0d1e2f3a4b5';
    /** Alone in its collection with its beginning. */
    private const string LAMP = '02aabbcc-3f2e-7d15-8a6b-c0d1e2f3a4b5';

    private const string BOTH = CollectionsPermissions::ITEM_READ.','.CollectionsPermissions::ITEM_WRITE;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));

        foreach (['products' => [self::CHAIR, self::TABLE, self::LAMP], 'pages' => [self::PAGE]] as $slug => $ids) {
            ReferenceFixtures::collection($this->entityManager(), $slug);
            foreach ($ids as $id) {
                $this->insertItem($slug, $id);
            }
        }
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    /** @return iterable<string, array{string, string, string|int}> slug, what is sent as id, and the item it means or the status of the refusal */
    public static function ids(): iterable
    {
        yield 'complete' => ['products', self::CHAIR, self::CHAIR];
        yield 'complete, uppercase' => ['products', strtoupper(self::CHAIR), self::CHAIR];
        foreach ([8, 9, 12, 16, 22, 26, 31, 32, 35] as $length) {
            yield $length.' characters' => ['products', substr(self::LAMP, 0, $length), self::LAMP];
        }
        foreach ([8, 12, 16, 22, 26, 31, 32] as $length) {
            yield $length.' digits' => ['products', substr(str_replace('-', '', self::LAMP), 0, $length), self::LAMP];
        }
        yield 'uppercase digits' => ['products', '02AABBCC3F', self::LAMP];
        yield 'one of two that start the same' => ['products', '019b4a7c-3f2e-7d15-9', self::TABLE];
        yield 'the same beginning in another collection' => ['pages', '019b4a7c', self::PAGE];

        foreach (['019b4a7c', '019b4a7c-', '019B4A7C3F2E', '019b4a7c-3f2e-7d15-', '019b4a7c3f2e7d15'] as $id) {
            yield 'ambiguous '.$id => ['products', $id, 409];
        }

        yield 'too short' => ['products', substr(self::LAMP, 0, 7), 404];
        yield 'too long' => ['products', self::LAMP.'0', 404];
        yield '33 digits' => ['products', str_replace('-', '', self::LAMP).'0', 404];
        yield 'nothing starts with it' => ['products', '03aabbcc', 404];
        yield 'only in another collection' => ['products', '019b4a7c-3f2f', 404];
        yield 'complete, of another collection' => ['products', self::PAGE, 404];
        yield 'hyphen at a wrong place' => ['products', '02aabbc-c3f2e', 404];
        yield 'only one hyphen' => ['products', '02aabbcc-3f2e7d15', 404];
        yield 'hyphens only' => ['products', '--------', 404];
        yield 'braces' => ['products', '%7B'.self::LAMP.'%7D', 404];
        yield 'not hexadecimal' => ['products', '02aabbcg', 404];
        yield 'null byte' => ['products', '02aabbcc%00', 404];
        yield 'no UTF-8' => ['products', '02aabbcc%FF', 404];
        yield 'line break' => ['products', '02aabbcc%0A', 404];
        yield 'wildcard' => ['products', '02aabbcc%25', 404];
        $uuid = Uuid::fromString(self::LAMP);
        yield 'Base58' => ['products', $uuid->toBase58(), 404];
        yield 'Base32' => ['products', $uuid->toBase32(), 404];
    }

    #[DataProvider('ids')]
    public function testEveryMethodMeansTheSameItem(string $slug, string $id, string|int $expected): void
    {
        $uri = '/api/collections/'.$slug.'/items/'.$id;
        $before = $this->rows();

        if (\is_int($expected)) {
            foreach (['GET' => null, 'PUT' => '{"data": {"title": "New"}}', 'DELETE' => null] as $method => $content) {
                $this->json($method, $uri, self::BOTH, $content);
                self::assertResponseStatusCodeSame($expected, $method);
                $this->assertNoInternalsInBody();
                // Not even that there are such items, beyond what was sent.
                self::assertStringNotContainsString('3f2e-7d15-8a6b', str_replace($id, '', $this->bodyWithoutTrace()));
            }
            self::assertSame($before, $this->rows());

            return;
        }

        $iri = '/api/collections/'.$slug.'/items/'.$expected;
        self::assertSame([$iri, $expected], $this->idsIn($this->json('GET', $uri, self::BOTH)));
        self::assertResponseStatusCodeSame(200);

        $answer = $this->json('PUT', $uri, self::BOTH, '{"data": {"title": "New"}}');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([$iri, $expected], $this->idsIn($answer));
        self::assertSame([$expected], array_column(array_filter($this->rows()['collections_item'], static fn (array $row): bool => '{}' !== $row['data']), 'id'));

        $this->json('DELETE', $uri, self::BOTH);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(
            array_values(array_diff(array_column($before['collections_item'], 'id'), [$expected])),
            array_column($this->rows()['collections_item'], 'id'),
        );
    }

    public function testShortenedIdIsNoIri(): void
    {
        $iriConverter = self::getContainer()->get('api_platform.iri_converter');
        self::assertInstanceOf(IriConverterInterface::class, $iriConverter);
        TestSecurity::grant($this->client->getKernel(), CollectionsPermissions::ITEM_READ);

        $prefix = '/api/collections/products/items/';
        self::assertSame($prefix.self::LAMP, $iriConverter->getIriFromResource($iriConverter->getResourceFromIri($prefix.self::LAMP)));
        foreach (['02aabbcc', substr(self::LAMP, 0, 35), str_replace('-', '', self::LAMP), '019b4a7c', '019b4a7c-3f2e-7d15-', self::PAGE] as $id) {
            try {
                $iriConverter->getResourceFromIri($prefix.$id);
                self::fail('The IRI with '.$id.' resolved.');
            } catch (ItemNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @param array<mixed> $answer
     *
     * @return array{string, string}
     */
    private function idsIn(array $answer): array
    {
        return [$answer['@id'], $answer['id']];
    }
}
