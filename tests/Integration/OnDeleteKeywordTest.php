<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:24:19 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The keyword `x-on-delete` over HTTP: a schema with one of the three rules
 * is saved, copied and published, one with another value is not, while a
 * version that is published already (stored past the check) keeps its
 * reference fields.
 * Every place and value is in {@see \Dmstr\Collections\Tests\Unit\Schema\SchemaCheckerTest}.
 */
#[Group('database')]
final class OnDeleteKeywordTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string VERSIONS = '/api/collections/products/schema-versions';
    private const string ITEMS = '/api/collections/products/items';
    private const string UNKNOWN = 'detach';

    private string $widget;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        // Another test may have left the document of its own collections in the cache.
        $this->invalidateDocuments();

        $widget = new Widget('first');
        $this->entityManager()->persist($widget);
        $this->entityManager()->flush();
        $this->widget = '/api/widgets/'.$widget->getId();
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        $this->invalidateDocuments();
        parent::tearDown();
    }

    /** @return iterable<string, array{string}> */
    public static function rules(): iterable
    {
        yield 'restrict' => ['restrict'];
        yield 'nullify' => ['nullify'];
        yield 'cascade' => ['cascade'];
    }

    #[DataProvider('rules')]
    public function testRuleIsAcceptedFromTheDraftToTheItem(string $rule): void
    {
        $this->collection('products');

        $draft = $this->send('POST', self::VERSIONS, ['schema' => self::schema($rule)]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(self::schema($rule), $draft['schema']);
        $draft = $this->send('PUT', self::VERSIONS.'/1', ['draftToken' => $draft['draftToken'], 'schema' => self::schema($rule) + ['title' => 'Products']]);
        self::assertResponseStatusCodeSame(200);
        $this->send('POST', self::VERSIONS.'/1/publish', ['draftToken' => $draft['draftToken']]);
        self::assertResponseIsSuccessful();

        $this->assertReferencesAreIndexed();
        $this->assertDocumented();
    }

    #[DataProvider('rules')]
    public function testPublishedVersionWithARuleIsCopied(string $rule): void
    {
        ReferenceFixtures::collection($this->entityManager(), 'products', self::schema($rule));

        $copy = $this->send('POST', self::VERSIONS, new \stdClass());

        self::assertResponseStatusCodeSame(201);
        self::assertSame(self::schema($rule), $copy['schema']);
    }

    #[DataProvider('rules')]
    public function testStoredDraftWithARuleIsPublished(string $rule): void
    {
        $this->storeDraft(self::schema($rule));

        $this->send('POST', self::VERSIONS.'/1/publish', ['draftToken' => $this->draftToken('products')]);

        self::assertResponseIsSuccessful();
        self::assertSame(['published'], array_column($this->rows()['collections_schema_version'], 'status'));
    }

    public function testOtherValuesAreNotSaved(): void
    {
        $this->collection('products', draft: true);
        $this->collection('pages');
        $token = $this->draftToken('products');
        $before = $this->rows();

        foreach ([self::UNKNOWN, 'Cascade', null] as $value) {
            $this->assertRefused($this->send('POST', '/api/collections/pages/schema-versions', ['schema' => self::schema($value)]));
            $this->assertRefused($this->send('PUT', self::VERSIONS.'/1', ['draftToken' => $token, 'schema' => self::schema($value)]));
        }

        self::assertSame($before, $this->rows());
    }

    #[DataProvider('rules')]
    public function testRuleElsewhereIsNotSaved(string $rule): void
    {
        $this->collection('products');
        $before = $this->rows();

        $answer = $this->send('POST', self::VERSIONS, ['schema' => self::schema($rule) + ['x-on-delete' => $rule]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['schema/x-on-delete'], array_column($answer['violations'], 'propertyPath'));
        self::assertSame(['The "x-on-delete" at "/x-on-delete" is not allowed: it may stand on a reference field only.'], array_column($answer['violations'], 'message'));
        self::assertSame($before, $this->rows());
    }

    public function testPublishedVersionWithAnotherValueIsNotCopied(): void
    {
        ReferenceFixtures::collection($this->entityManager(), 'products', self::schema(self::UNKNOWN));
        $before = $this->rows();

        $this->assertRefused($this->send('POST', self::VERSIONS, new \stdClass()));

        self::assertSame($before, $this->rows());
    }

    public function testStoredDraftWithAnotherValueIsNotPublished(): void
    {
        $this->storeDraft(self::schema(self::UNKNOWN));
        $before = $this->rows();

        $this->assertRefused($this->send('POST', self::VERSIONS.'/1/publish', ['draftToken' => $this->draftToken('products')]));

        self::assertSame($before, $this->rows());
    }

    public function testPublishedVersionWithAnotherValueKeepsItsReferences(): void
    {
        $schema = self::schema(self::UNKNOWN);
        // Also at a place that is no reference field.
        $schema['x-on-delete'] = 'cascade';
        ReferenceFixtures::collection($this->entityManager(), 'products', $schema);

        $this->assertReferencesAreIndexed();
        $this->assertDocumented();
    }

    /** @param array<string, mixed> $schema stored past the check */
    private function storeDraft(array $schema): void
    {
        $collection = new ContentCollection('products', 'Products');
        $this->entityManager()->persist($collection);
        $this->entityManager()->persist(new SchemaVersion($collection, 1, $schema));
        $this->entityManager()->flush();
    }

    /** @return array<string, mixed> */
    private static function schema(?string $onDelete): array
    {
        $reference = ['type' => 'string', 'format' => 'iri-reference', 'x-resource' => 'Widget'];

        return ['type' => 'object', 'properties' => [
            'widget' => $reference + ['x-on-delete' => $onDelete],
            'related' => ['type' => 'array', 'items' => $reference + ['x-on-delete' => 'restrict']],
        ]];
    }

    /** Creating and replacing an item writes the entries, and a wrong value is still refused. */
    private function assertReferencesAreIndexed(): void
    {
        $item = $this->send('POST', self::ITEMS, ['data' => ['widget' => $this->widget]]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame([['/widget', $this->widget]], $this->entries());

        $this->send('PUT', $item['@id'], ['data' => ['widget' => $this->widget, 'related' => [$this->widget]]]);
        self::assertResponseStatusCodeSame(200);
        self::assertSame([['/related/*', $this->widget], ['/widget', $this->widget]], $this->entries());

        $answer = $this->send('POST', self::ITEMS, ['data' => ['widget' => '/api/widgets/999999']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['data/widget'], array_column($answer['violations'], 'propertyPath'));
    }

    private function assertDocumented(): void
    {
        $this->client->request('GET', '/api/docs.jsonopenapi', [], [], [
            'HTTP_ACCEPT' => 'application/vnd.openapi+json',
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => implode(',', CollectionsPermissions::ALL),
        ]);
        self::assertResponseStatusCodeSame(200);
        $document = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($document);
        self::assertArrayHasKey(self::ITEMS, $document['paths'] ?? []);
        self::assertArrayHasKey(self::ITEMS.'/{id}', $document['paths']);
    }

    /** @param array<mixed> $body */
    private function assertRefused(array $body): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['schema/properties/widget/x-on-delete'], array_column($body['violations'], 'propertyPath'));
        self::assertSame(['The "x-on-delete" at "/properties/widget/x-on-delete" must be "restrict", "nullify" or "cascade".'], array_column($body['violations'], 'message'));
        self::assertStringNotContainsString(self::UNKNOWN, $this->bodyWithoutTrace());
    }

    /**
     * @param array<string, mixed>|\stdClass $body
     *
     * @return array<mixed>
     */
    private function send(string $method, string $uri, array|\stdClass $body): array
    {
        return $this->json($method, $uri, implode(',', CollectionsPermissions::ALL), json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /** @return list<array{string, string}> field path and IRI of every reference entry */
    private function entries(): array
    {
        return TestDatabase::connection($this->client->getKernel())->fetchAllNumeric('SELECT field_path, target_iri FROM collections_item_reference ORDER BY field_path, target_iri');
    }

    private function invalidateDocuments(): void
    {
        $invalidator = self::getContainer()->get(OpenApiDocumentInvalidatorInterface::class);
        self::assertInstanceOf(OpenApiDocumentInvalidatorInterface::class, $invalidator);
        $invalidator->invalidate();
    }
}
