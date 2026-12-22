<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:11:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Reference\ReferenceChecker;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Fixtures\Entity\Gadget;
use Dmstr\Collections\Tests\Fixtures\Entity\Pairing;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The checks of reference values at save time, over HTTP: every refused
 * value is 422 with a violation at its path below `data`, and neither an
 * item nor an index entry is written.
 */
#[Group('database')]
final class ReferenceValidationTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string READ_WRITE = CollectionsPermissions::ITEM_WRITE.','.CollectionsPermissions::ITEM_READ;

    private ContentCollection $people;

    private SchemaVersion $peopleVersion;

    /** @var array<string, string> placeholder => value */
    private array $placeholders = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));

        $entityManager = $this->entityManager();
        ReferenceFixtures::collection($entityManager, 'products', ReferenceFixtures::productSchema());
        [$this->people, $this->peopleVersion] = ReferenceFixtures::collection($entityManager, 'people');
        [$places, $placesVersion] = ReferenceFixtures::collection($entityManager, 'places');

        $widget = new Widget('widget');
        $gadget = new Gadget('gadget');
        $entityManager->persist($widget);
        $entityManager->persist($gadget);
        $entityManager->persist(new Pairing(3, 4));
        $entityManager->flush();
        $person = ReferenceFixtures::item($entityManager, $this->people, $this->peopleVersion, ['name' => 'Alice']);
        $place = ReferenceFixtures::item($entityManager, $places, $placesVersion, ['name' => 'Home']);

        $this->placeholders = [
            '{widget}' => (string) $widget->getId(),
            '{gadget}' => $gadget->getId()->toRfc4122(),
            '{GADGET}' => strtoupper($gadget->getId()->toRfc4122()),
            '{person}' => $person->getId()->toRfc4122(),
            '{PERSON}' => strtoupper($person->getId()->toRfc4122()),
            '{partial}' => substr($person->getId()->toRfc4122(), 0, 8),
            '{place}' => $place->getId()->toRfc4122(),
        ];
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function refusedValues(): iterable
    {
        yield 'foreign host' => ['widget', 'https://evil.example/api/widgets/{widget}'];
        yield 'local absolute URL' => ['widget', 'http://localhost/api/widgets/{widget}'];
        yield 'network path' => ['widget', '//evil.example/api/widgets/{widget}'];
        yield 'query' => ['widget', '/api/widgets/{widget}?x=1'];
        yield 'fragment' => ['widget', '/api/widgets/{widget}#f'];
        yield 'format suffix' => ['widget', '/api/widgets/{widget}.jsonld'];
        yield 'trailing slash' => ['widget', '/api/widgets/{widget}/'];
        yield 'uppercase UUID' => ['address/gadget', '/api/gadgets/{GADGET}'];
        yield 'uppercase item UUID' => ['owner', '/api/collections/people/items/{PERSON}'];
        yield 'percent-encoded path' => ['widget', '/api/%77idgets/{widget}'];
        yield 'double slash' => ['widget', '/api//widgets/{widget}'];
        yield 'dot segment' => ['widget', '/api/./widgets/{widget}'];
        yield 'leading zero' => ['widget', '/api/widgets/0{widget}'];
        yield 'relative' => ['widget', 'api/widgets/{widget}'];
        yield 'item collection IRI' => ['owner', '/api/collections/people/items'];
        yield 'genid' => ['widget', '/api/.well-known/genid/abc'];
        yield 'empty string' => ['widget', ''];
        yield 'not a string' => ['widget', 5];
        yield 'partial UUID' => ['owner', '/api/collections/people/items/{partial}'];
        yield 'unknown id' => ['widget', '/api/widgets/999999999'];
        yield 'wrong entity' => ['widget', '/api/gadgets/{gadget}'];
        yield 'item of another collection' => ['owner', '/api/collections/places/items/{place}'];
        yield 'item id under a foreign slug' => ['owner', '/api/collections/places/items/{person}'];
        yield 'item as entity' => ['widget', '/api/collections/people/items/{person}'];
        yield 'unknown short name' => ['thing', '/api/widgets/{widget}'];
        yield 'unknown collection' => ['ghost', '/api/collections/people/items/{person}'];
        yield 'composite key' => ['pairing', '/api/pairings/first=3;second=4'];
        yield 'element of an array' => ['related', ['/api/widgets/{widget}', '/api/gadgets/{gadget}'], 'related/1'];
        yield 'nested in an array' => ['contacts', [['person' => '/api/collections/people/items/{person}'], ['person' => '/api/widgets/{widget}']], 'contacts/1/person'];
    }

    #[DataProvider('refusedValues')]
    public function testRefusedValue(string $field, mixed $value, ?string $path = null): void
    {
        $body = $this->post(self::nest($field, $this->expand($value)), self::READ_WRITE);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['data/'.($path ?? $field)], array_column($body['violations'] ?? [], 'propertyPath'));
        if (\is_string($value) || \is_array($value)) {
            self::assertSame([ReferenceChecker::MESSAGE_INVALID], array_column($body['violations'], 'message'));
        }
        $this->assertNothingStored();
    }

    public function testWithoutItemReadExistingAndMissingTargetsLookAlike(): void
    {
        $existing = $this->post(['owner' => $this->expand('/api/collections/people/items/{person}')], CollectionsPermissions::ITEM_WRITE);
        $existingStatus = $this->client->getResponse()->getStatusCode();
        $missing = $this->post(['owner' => '/api/collections/people/items/'.Uuid::v7()->toRfc4122()], CollectionsPermissions::ITEM_WRITE);

        self::assertSame(422, $existingStatus);
        self::assertResponseStatusCodeSame(422);
        self::assertSame($existing['violations'], $missing['violations']);
        self::assertSame([ReferenceChecker::MESSAGE_INVALID], array_column($existing['violations'], 'message'));
        $this->assertNothingStored();
    }

    /** The answer does not tell an item the caller may not read from one that does not exist. */
    public function testTargetInAnUnreadableCollectionIsLikeAMissingOne(): void
    {
        $existing = $this->expand('/api/collections/people/items/{person}');
        $missing = '/api/collections/people/items/'.Uuid::v7()->toRfc4122();
        $contacts = static fn (string $iri): array => ['contacts' => [['person' => $iri], ['person' => $iri]]];

        foreach ([
            [TestKernel::HOST_RECIPES_READ, self::READ_WRITE],
            [TestKernel::HOST_RECIPES_READ, self::READ_WRITE.','.TestKernel::HOST_RECIPES_WRITE.','.TestKernel::HOST_STAFF_READ],
            [TestKernel::HOST_RECIPES_READ, self::READ_WRITE.','.CollectionsPermissions::SCHEMA_WRITE],
            [TestKernel::HOST_RECIPES_READ, CollectionsPermissions::ITEM_WRITE.','.TestKernel::HOST_RECIPES_READ],
            ['gone:read', self::READ_WRITE.',gone:read'],
        ] as [$readPermission, $permissions]) {
            $this->assign('people', $readPermission);
            foreach ([['owner' => $existing], $contacts($existing)] as $index => $data) {
                $body = $this->post($data, $permissions);
                $answer = $this->fingerprint('people');
                $this->post(0 === $index ? ['owner' => $missing] : $contacts($missing), $permissions);

                self::assertSame($this->fingerprint('people'), $answer);
                self::assertResponseStatusCodeSame(422);
                self::assertSame([ReferenceChecker::MESSAGE_INVALID], array_values(array_unique(array_column($body['violations'], 'message'))));
            }
        }
        $this->assertNothingStored();

        $this->assign('people', TestKernel::HOST_RECIPES_READ, TestKernel::HOST_RECIPES_WRITE);
        // Pointing at an item needs no permission to write it.
        $this->post(['owner' => $existing], self::READ_WRITE.','.TestKernel::HOST_RECIPES_READ);
        self::assertResponseStatusCodeSame(201);
        $this->assertNothingStored(1, 1);
        $this->post(['owner' => $missing], self::READ_WRITE.','.TestKernel::HOST_RECIPES_READ);
        self::assertResponseStatusCodeSame(422);
        $this->assertNothingStored(1, 1);
    }

    public function testWithItemReadAnItemReferenceIsStored(): void
    {
        $this->post(['owner' => $this->expand('/api/collections/people/items/{person}')], self::READ_WRITE);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(1, $this->rowCount('collections_item_reference'));
    }

    public function testEntityReferencesNeedNoItemRead(): void
    {
        $this->post(['widget' => $this->expand('/api/widgets/{widget}')], CollectionsPermissions::ITEM_WRITE);

        self::assertResponseStatusCodeSame(201);
    }

    public function testAtMostOneHundredReferences(): void
    {
        $iri = $this->expand('/api/widgets/{widget}');

        // Duplicates count: 100 values pass and give one entry.
        $this->post(['related' => array_fill(0, ReferenceChecker::MAX_REFERENCES, $iri)], self::READ_WRITE);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(1, $this->rowCount('collections_item_reference'));

        $body = $this->post(['widget' => $iri, 'related' => array_fill(0, ReferenceChecker::MAX_REFERENCES, $iri)], self::READ_WRITE);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([['propertyPath' => 'data', 'message' => ReferenceChecker::MESSAGE_TOO_MANY]], array_map(
            static fn (array $violation): array => ['propertyPath' => $violation['propertyPath'], 'message' => $violation['message']],
            $body['violations'],
        ));
        $this->assertNothingStored(1, 1);
    }

    public function testLengthLimit(): void
    {
        $prefix = '/api/widgets/';
        $atLimit = $prefix.str_repeat('x', ReferenceChecker::MAX_LENGTH - \strlen($prefix));

        $body = $this->post(['widget' => $atLimit], self::READ_WRITE);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([ReferenceChecker::MESSAGE_INVALID], array_column($body['violations'], 'message'));

        $body = $this->post(['widget' => $atLimit.'x'], self::READ_WRITE);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['data/widget'], array_column($body['violations'], 'propertyPath'));
        self::assertSame([ReferenceChecker::MESSAGE_TOO_LONG], array_column($body['violations'], 'message'));
        $this->assertNothingStored();
    }

    /** Besides the fixture items of `people` and `places`, only $items items and $entries index entries exist. */
    private function assertNothingStored(int $items = 0, int $entries = 0): void
    {
        self::assertSame(2 + $items, $this->rowCount('collections_item'));
        self::assertSame($entries, $this->rowCount('collections_item_reference'));
    }

    private function rowCount(string $table): int
    {
        return (int) TestDatabase::connection($this->client->getKernel())->fetchOne('SELECT count(*) FROM '.$table);
    }

    /** @return array<string, mixed> $value at the slash-separated $field */
    private static function nest(string $field, mixed $value): array
    {
        foreach (array_reverse(explode('/', $field)) as $name) {
            $value = [$name => $value];
        }
        \assert(\is_array($value));

        return $value;
    }

    private function expand(mixed $value): mixed
    {
        if (\is_string($value)) {
            return strtr($value, $this->placeholders);
        }
        if (\is_array($value)) {
            return array_map($this->expand(...), $value);
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private function post(array $data, string $permissions): array
    {
        $this->client->request('POST', '/api/collections/products/items', [], [], [
            'HTTP_ACCEPT' => 'application/ld+json',
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => $permissions,
        ], (string) json_encode(['data' => (object) $data]));
        $decoded = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($decoded) ? $decoded : [];
    }
}
