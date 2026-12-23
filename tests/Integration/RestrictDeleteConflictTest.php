<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:41:50 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Item\ItemReferencedException;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * An item that other items refer to is not deleted: 409 with those the
 * caller may read and the number of all, and nothing is changed. The same
 * for an entity of the host that asks the guard. Savers at the same time are
 * in {@see ReferenceRaceTest}.
 */
#[Group('database')]
final class RestrictDeleteConflictTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string WRITE = CollectionsPermissions::ITEM_WRITE;
    private const string BOTH = CollectionsPermissions::ITEM_READ.','.self::WRITE;
    private const string STAFF = ','.TestKernel::HOST_STAFF_READ;

    private string $person;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));

        foreach (['products', 'secrets'] as $slug) {
            ReferenceFixtures::collection($this->entityManager(), $slug, ReferenceFixtures::productSchema());
        }
        $this->assign('secrets', TestKernel::HOST_STAFF_READ);
        ReferenceFixtures::collection($this->entityManager(), 'people', [
            'type' => 'object',
            'properties' => ['boss' => ['type' => 'string', 'format' => 'iri-reference', 'x-collection' => 'people']],
        ]);
        $this->person = $this->create('people', []);
    }

    protected function tearDown(): void
    {
        TestSecurity::logout($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    /** @return iterable<string, array{string}> */
    public static function formats(): iterable
    {
        yield 'JSON-LD' => ['application/ld+json'];
        yield 'JSON' => ['application/json'];
    }

    #[DataProvider('formats')]
    public function testAnswerNamesTheBlockersAndNothingChanges(string $accept): void
    {
        $chair = $this->create('products', ['title' => 'Chair with a price', 'owner' => $this->person, 'contacts' => [['person' => $this->person], ['person' => $this->person]]]);
        $before = $this->rows();

        $this->client->request('DELETE', $this->person, server: ['HTTP_ACCEPT' => $accept, 'HTTP_X_TEST_USER' => 'alice', 'HTTP_X_TEST_PERMISSIONS' => self::BOTH]);

        self::assertResponseStatusCodeSame(409);
        $answer = json_decode($this->bodyWithoutTrace(), true);
        self::assertSame('/errors/409', $answer['type']);
        self::assertSame('An error occurred', $answer['title']);
        self::assertSame(409, $answer['status']);
        self::assertSame('It cannot be deleted, because items refer to it.', $answer['detail']);
        self::assertSame([['item' => $chair, 'collection' => 'products', 'fields' => ['/contacts/*/person', '/owner']]], $answer['blockers']);
        self::assertSame(1, $answer['totalBlockers']);
        self::assertStringNotContainsString('Chair', $this->bodyWithoutTrace());
        $this->assertNoInternalsInBody();
        self::assertSame($before, $this->rows());
        self::assertTrue($this->entityManager()->isOpen());
    }

    /** Apart from what it says, the answer has the form of the other 409 of the operation. */
    public function testFormIsThatOfEveryConflict(): void
    {
        $this->create('products', ['owner' => $this->person]);
        foreach (['019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5', '019b4a7c-3f2e-7d15-9a6b-c0d1e2f3a4b5'] as $id) {
            $this->insertItem('people', $id);
        }

        $ambiguous = $this->json('DELETE', '/api/collections/people/items/019b4a7c', self::BOTH);
        self::assertResponseStatusCodeSame(409);
        $headers = $this->client->getResponse()->headers->all();
        $blocked = $this->json('DELETE', $this->person, self::BOTH);
        self::assertResponseStatusCodeSame(409);

        unset($headers['date'], $ambiguous['trace'], $blocked['trace']);
        self::assertSame($headers, array_diff_key($this->client->getResponse()->headers->all(), ['date' => true]));
        self::assertSame(['@context', '@id', '@type', 'type', 'title', 'status', 'detail', 'description', 'blockers', 'totalBlockers'], array_keys($blocked));
        foreach (['@id', 'type', 'status'] as $key) {
            self::assertSame($ambiguous[$key], $blocked[$key], $key);
        }
    }

    /** @return iterable<string, array{int}> */
    public static function numbers(): iterable
    {
        yield 'none' => [0];
        yield 'one' => [1];
        yield 'as many as are listed' => [20];
        yield 'one more' => [21];
    }

    #[DataProvider('numbers')]
    public function testListIsLimitedAndTheTotalIsNot(int $number): void
    {
        $iris = [];
        for ($i = 0; $i < $number; ++$i) {
            $iris[] = $this->create('products', ['owner' => $this->person, 'contacts' => [['person' => $this->person]]]);
        }
        sort($iris);

        $answer = $this->json('DELETE', $this->person, self::BOTH);

        if (0 === $number) {
            self::assertResponseStatusCodeSame(204);

            return;
        }
        self::assertResponseStatusCodeSame(409);
        self::assertSame($number, $answer['totalBlockers']);
        self::assertSame(\array_slice($iris, 0, 20), array_column($answer['blockers'], 'item'));
    }

    public function testReferenceToItselfDoesNotCount(): void
    {
        $this->json('PUT', $this->person, self::BOTH, self::body(['boss' => $this->person]));
        self::assertResponseStatusCodeSame(200);
        $other = $this->create('people', ['boss' => $this->person]);

        $answer = $this->json('DELETE', $this->person, self::BOTH);
        self::assertResponseStatusCodeSame(409);
        self::assertSame([[['item' => $other, 'collection' => 'people', 'fields' => ['/boss']]], 1], [$answer['blockers'], $answer['totalBlockers']]);

        $this->json('DELETE', $other, self::BOTH);
        self::assertResponseStatusCodeSame(204);
        $this->json('DELETE', $this->person, self::BOTH);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([[], []], [$this->rows()['collections_item'], $this->rows()['collections_item_reference']]);
    }

    /** @return iterable<string, array{string, list<string>}> permissions, slugs of the listed blockers */
    public static function callers(): iterable
    {
        yield 'reads one of the collections' => [self::BOTH, ['products']];
        yield 'reads both' => [self::BOTH.self::STAFF, ['products', 'secrets']];
        yield 'reads nothing' => [self::WRITE, []];
        yield 'reads nothing, passes the collection' => [self::WRITE.self::STAFF, []];
        yield 'maintains collections' => [self::WRITE.','.CollectionsPermissions::SCHEMA_WRITE, []];
        yield 'maintains collections and reads' => [self::BOTH.','.CollectionsPermissions::SCHEMA_WRITE, ['products']];
    }

    /** @param list<string> $slugs */
    #[DataProvider('callers')]
    public function testOnlyTheTotalTellsOfWhatIsHidden(string $permissions, array $slugs): void
    {
        $iris = [];
        foreach (['products', 'secrets', 'secrets'] as $slug) {
            $iris[$slug][] = $this->create($slug, ['owner' => $this->person]);
        }
        $before = $this->rows();

        $answer = $this->json('DELETE', $this->person, $permissions);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(3, $answer['totalBlockers']);
        $listed = array_column($answer['blockers'], 'item');
        $expected = array_merge(...array_values(array_intersect_key($iris, array_flip($slugs))));
        self::assertEqualsCanonicalizing($expected, $listed);
        $everything = $this->bodyWithoutTrace().json_encode($this->client->getResponse()->headers->all(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
        foreach (array_diff_key($iris, array_flip($slugs)) as $slug => $hidden) {
            self::assertStringNotContainsString($slug, $everything);
            foreach ($hidden as $iri) {
                self::assertStringNotContainsString(basename($iri), $everything);
            }
        }
        self::assertSame($before, $this->rows());
    }

    /** What is refused before never tells that something refers to the item. */
    public function testOrderOfTheRefusals(): void
    {
        $this->create('products', ['owner' => $this->person]);
        $twin = substr($this->person, 0, -1).('0' === substr($this->person, -1) ? '1' : '0');
        $this->insertItem('people', basename($twin));

        $this->json('DELETE', $this->person, null);
        self::assertResponseStatusCodeSame(401);
        $this->json('DELETE', $this->person, CollectionsPermissions::ITEM_READ);
        self::assertResponseStatusCodeSame(403);

        $answer = $this->json('DELETE', substr($this->person, 0, -1), self::BOTH);
        self::assertResponseStatusCodeSame(409);
        self::assertArrayNotHasKey('totalBlockers', $answer);
        $this->json('DELETE', str_replace('people', 'products', $this->person), self::BOTH);
        self::assertResponseStatusCodeSame(404);

        $this->assign('people', null, TestKernel::HOST_STAFF_WRITE);
        self::assertArrayNotHasKey('totalBlockers', $this->json('DELETE', $this->person, self::BOTH));
        self::assertResponseStatusCodeSame(403);
        $this->assign('people', TestKernel::HOST_STAFF_READ);
        self::assertArrayNotHasKey('totalBlockers', $this->json('DELETE', $this->person, self::BOTH));
        self::assertResponseStatusCodeSame(404);
    }

    /** A version published past the services keeps its keyword, and a value that names no rule restricts. */
    public function testUnknownDeleteRuleOfAPublishedVersionRestricts(): void
    {
        $owner = ['type' => 'string', 'format' => 'iri-reference', 'x-collection' => 'people', 'x-on-delete' => 'detach'];
        ReferenceFixtures::collection($this->entityManager(), 'notes', ['type' => 'object', 'properties' => ['owner' => $owner]]);
        $note = $this->create('notes', ['owner' => $this->person]);
        $before = $this->rows();

        $answer = $this->json('DELETE', $this->person, self::BOTH);

        self::assertResponseStatusCodeSame(409);
        self::assertSame([['item' => $note, 'collection' => 'notes', 'fields' => ['/owner']]], $answer['blockers']);
        self::assertSame($before, $this->rows());
    }

    /** A host that asks the guard gives the same answer for its entity. */
    public function testEntityOfTheHostIsAnsweredTheSame(): void
    {
        $widget = new Widget('first');
        $this->entityManager()->persist($widget);
        $this->entityManager()->flush();
        $uri = '/api/widgets/'.$widget->getId();
        $chair = $this->create('products', ['owner' => $this->person, 'widget' => $uri, 'related' => [$uri, $uri]]);
        $this->create('secrets', ['owner' => $this->person, 'widget' => $uri]);

        $answers = [];
        foreach ([$this->person, $uri] as $target) {
            $answers[] = $this->json('DELETE', $target, self::BOTH);
            self::assertResponseStatusCodeSame(409);
        }
        self::assertSame([['item' => $chair, 'collection' => 'products', 'fields' => ['/related/*', '/widget']]], $answers[1]['blockers']);
        self::assertSame(2, $answers[1]['totalBlockers']);
        unset($answers[0]['trace'], $answers[0]['blockers'], $answers[1]['trace'], $answers[1]['blockers']);
        self::assertSame($answers[0], $answers[1]);
        self::assertTrue($this->entityManager()->isOpen());
        self::assertSame(1, (int) TestDatabase::connection($this->client->getKernel())->fetchOne('SELECT COUNT(*) FROM fixture_widget'));

        TestDatabase::connection($this->client->getKernel())->executeStatement('DELETE FROM collections_item_reference');
        $this->json('DELETE', $uri, self::BOTH);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, (int) TestDatabase::connection($this->client->getKernel())->fetchOne('SELECT COUNT(*) FROM fixture_widget'));
    }

    /** The refusal is that of the service, whoever calls it, also without a login. */
    public function testServiceRefusesWithoutHttp(): void
    {
        $this->create('products', ['owner' => $this->person]);
        TestSecurity::logout($this->client->getKernel());
        $writer = self::getContainer()->get(ItemWriter::class);
        self::assertInstanceOf(ItemWriter::class, $writer);
        $people = $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => 'people']);
        self::assertNotNull($people);
        $before = $this->rows();

        try {
            $writer->delete($people, basename($this->person));
            self::fail('The item was deleted.');
        } catch (ItemReferencedException $e) {
            self::assertSame([[], 1], [$e->blockers->blockers, $e->blockers->totalBlockers]);
        }
        self::assertSame($before, $this->rows());
        self::assertTrue($this->entityManager()->isOpen());
        self::assertFalse($this->entityManager()->getConnection()->isTransactionActive());
    }

    public function testDocumentDescribesTheConflict(): void
    {
        $this->client->request('GET', '/api/docs.jsonopenapi', server: ['HTTP_ACCEPT' => 'application/vnd.openapi+json', 'HTTP_X_TEST_USER' => 'alice', 'HTTP_X_TEST_PERMISSIONS' => self::BOTH]);
        $document = json_decode((string) $this->client->getResponse()->getContent(), true);

        self::assertStringNotContainsString('eletion_blocked', (string) json_encode(array_keys($document['paths'])));
        foreach (['{slug}', 'products'] as $slug) {
            $delete = $document['paths']['/api/collections/'.$slug.'/items/{id}']['delete'];
            self::assertStringContainsString('other items refer to', $delete['description']);
            foreach (['shortened', '`blockers`', '`totalBlockers`'] as $text) {
                self::assertStringContainsString($text, $delete['responses'][409]['description']);
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return string the IRI
     */
    private function create(string $slug, array $data): string
    {
        $answer = $this->json('POST', '/api/collections/'.$slug.'/items', self::BOTH.self::STAFF, self::body($data));
        self::assertResponseStatusCodeSame(201);

        return $answer['@id'];
    }

    /** @param array<string, mixed> $data */
    private static function body(array $data): string
    {
        return json_encode(['data' => (object) $data], \JSON_THROW_ON_ERROR);
    }
}
