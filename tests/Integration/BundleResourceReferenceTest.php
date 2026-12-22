<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:12:19 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Lifecycle\InvalidLifecycleInputException;
use Dmstr\Collections\Reference\ReferenceChecker;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\CountingInvalidator;
use Dmstr\Collections\Tests\Kernel\LifecycleServices;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Collections and schema versions are no target of a reference: the answer
 * would tell whether an unpublished collection or a draft exists. A schema
 * that names them is refused, and one published before that rule (`legacy`,
 * stored past the check) accepts no value there.
 */
#[Group('database')]
final class BundleResourceReferenceTest extends WebTestCase
{
    use ApiRequests;

    private const array REFERENCE = ['type' => 'string', 'format' => 'iri-reference'];

    private string $personIri;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        // Another test may have left the document of its own collections in the cache.
        $this->invalidateDocuments();

        $entityManager = TestDatabase::entityManager($this->client->getKernel());
        ReferenceFixtures::collection($entityManager, 'legacy', ['type' => 'object', 'properties' => [
            'collection' => self::REFERENCE + ['x-resource' => ContentCollection::SHORT_NAME],
            'collections' => ['type' => 'array', 'items' => self::REFERENCE + ['x-resource' => ContentCollection::SHORT_NAME]],
            'version' => self::REFERENCE + ['x-resource' => SchemaVersion::SHORT_NAME],
            'person' => self::REFERENCE + ['x-collection' => 'people'],
        ]]);
        [$people, $peopleVersion] = ReferenceFixtures::collection($entityManager, 'people');
        $this->personIri = ReferenceFixtures::iri(ReferenceFixtures::item($entityManager, $people, $peopleVersion));

        $hidden = new ContentCollection('hidden', 'Hidden');
        $entityManager->persist($hidden);
        $entityManager->persist(new SchemaVersion($hidden, 1, ['type' => 'object']));
        $entityManager->flush();
        $entityManager->clear();
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        $this->invalidateDocuments();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function targets(): iterable
    {
        yield 'published collection' => ['collection', '/api/collections/people', '/api/collections/missing'];
        yield 'unpublished collection' => ['collection', '/api/collections/hidden', '/api/collections/missing'];
        yield 'collection in an array' => ['collections', '/api/collections/hidden', '/api/collections/missing'];
        yield 'published version' => ['version', '/api/collections/people/schema-versions/1', '/api/collections/people/schema-versions/9'];
        yield 'draft' => ['version', '/api/collections/hidden/schema-versions/1', '/api/collections/hidden/schema-versions/9'];
    }

    /** With every permission, so that the target itself is visible to the caller. */
    #[DataProvider('targets')]
    public function testExistingAndMissingTargetsLookAlike(string $field, string $existing, string $missing): void
    {
        $answers = [];
        foreach ([$existing, $missing] as $iri) {
            $body = $this->post([$field => 'collections' === $field ? [$iri] : $iri]);
            self::assertResponseStatusCodeSame(422);
            self::assertSame(['data/'.$field.('collections' === $field ? '/0' : '')], array_column($body['violations'] ?? [], 'propertyPath'));
            self::assertSame([ReferenceChecker::MESSAGE_INVALID], array_column($body['violations'], 'message'));
            // API Platform names every validation error after the PHP object that holds it.
            [$status, $content, $headers] = $this->fingerprint('legacy');
            $answers[] = [$status, preg_replace('~(validation_errors\\\\?/)[0-9a-f]{32}~', '$1<id>', $content), $headers];
        }

        self::assertSame($answers[0], $answers[1]);
        self::assertSame(0, $this->referenceCount());
    }

    public function testReferencesToItemsKeepWorking(): void
    {
        $this->post(['person' => $this->personIri]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(1, $this->referenceCount());
    }

    public function testPublishedCollectionStaysInTheDocumentation(): void
    {
        $this->client->request('GET', '/api/docs.jsonopenapi', [], [], [
            'HTTP_ACCEPT' => 'application/vnd.openapi+json',
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => implode(',', CollectionsPermissions::ALL),
        ]);

        self::assertResponseStatusCodeSame(200);
        $document = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($document);
        self::assertArrayHasKey('/api/collections/legacy/items', $document['paths'] ?? []);
    }

    public function testDraftNamingSuchAResourceIsRefused(): void
    {
        $registry = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $lifecycle = LifecycleServices::lifecycle($registry, new CountingInvalidator());
        $lifecycle->createCollection('products', 'Products');

        foreach ([ContentCollection::SHORT_NAME, SchemaVersion::SHORT_NAME] as $resource) {
            try {
                $lifecycle->createDraft('products', ['properties' => ['a/b' => ['items' => self::REFERENCE + ['x-resource' => $resource]]]]);
                self::fail('Not refused: '.$resource);
            } catch (InvalidLifecycleInputException $e) {
                self::assertSame(['schema', '/properties/a~1b/items'], [$e->getField(), $e->getPointer()]);
            }
        }
        self::assertSame(0, (int) TestDatabase::connection($this->client->getKernel())->fetchOne(
            "SELECT count(*) FROM collections_schema_version v JOIN collections_collection c ON c.id = v.collection_id WHERE c.slug = 'products'",
        ));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<mixed>
     */
    private function post(array $data): array
    {
        return $this->json('POST', '/api/collections/legacy/items', implode(',', CollectionsPermissions::ALL), (string) json_encode(['data' => $data]));
    }

    private function invalidateDocuments(): void
    {
        $invalidator = self::getContainer()->get(OpenApiDocumentInvalidatorInterface::class);
        self::assertInstanceOf(OpenApiDocumentInvalidatorInterface::class, $invalidator);
        $invalidator->invalidate();
    }

    private function referenceCount(): int
    {
        return (int) TestDatabase::connection($this->client->getKernel())->fetchOne('SELECT count(*) FROM collections_item_reference');
    }
}
