<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:16:49 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use ApiPlatform\Metadata\Exception\ItemNotFoundException;
use ApiPlatform\Metadata\IriConverterInterface;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Lifecycle\LifecycleConflictException;
use Dmstr\Collections\Publish\PublishableSchemaRules;
use Dmstr\Collections\Schema\SchemaJson;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\State\LifecycleBody;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The resource `SchemaVersion` over HTTP: fields, what stays hidden, the
 * draft token, the lossless schema, and that a refused request changes
 * nothing. Who may call which operation is in {@see PermissionMatrixTest}.
 */
#[Group('database')]
final class SchemaVersionApiTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string READ = CollectionsPermissions::ITEM_READ;
    private const string WRITE = CollectionsPermissions::SCHEMA_WRITE;
    private const string PUBLISH = CollectionsPermissions::SCHEMA_PUBLISH;
    private const string EDITOR = self::READ.','.self::WRITE.','.self::PUBLISH;

    private const string URI = '/api/collections/products/schema-versions';

    /** Everything that is easily lost between a request and the next answer. */
    private const string SCHEMA = '{"type":"object","title":"Größe <b> & \'x\' a/b","required":[],"$defs":{"b":{},"a":{"$ref":"#/properties/1"}},'
        .'"properties":{"0":{"type":"string"},"1":{"default":[],"examples":[{},[]]},"a/b~c":{"minimum":1.0,"maximum":2},"Ü":{}},"x-note":{"0":{"list":[],"map":{}}}}';

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    public function testVersionShowsItsFieldsAndNoUuid(): void
    {
        $this->collection('products', published: 1, draft: true);

        self::assertSame([
            '@id' => self::URI.'/1',
            '@type' => 'SchemaVersion',
            'schema' => ['type' => 'object', 'title' => 'Version 1'],
            'status' => 'published',
            'version' => 1,
        ], self::fields($this->json('GET', self::URI.'/1', self::EDITOR)));

        self::assertSame([
            '@id' => self::URI.'/2',
            '@type' => 'SchemaVersion',
            'draftToken' => $this->draftToken('products'),
            'schema' => ['type' => 'object', 'title' => 'Version 2'],
            'status' => 'draft',
            'version' => 2,
        ], self::fields($this->json('GET', self::URI.'/2', self::EDITOR)));
    }

    public function testListIsOrderedByNumberAndHoldsNoSchema(): void
    {
        $this->collection('products', published: 2, draft: true);
        $this->collection('pages', published: 1);

        $list = $this->json('GET', self::URI, self::EDITOR);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(3, $list['hydra:totalItems']);
        self::assertSame([
            ['@id' => self::URI.'/1', '@type' => 'SchemaVersion', 'status' => 'published', 'version' => 1],
            ['@id' => self::URI.'/2', '@type' => 'SchemaVersion', 'status' => 'published', 'version' => 2],
            ['@id' => self::URI.'/3', '@type' => 'SchemaVersion', 'draftToken' => $this->draftToken('products'), 'status' => 'draft', 'version' => 3],
        ], array_map(self::fields(...), $list['hydra:member']));

        // Plain JSON shows the same fields.
        $this->client->request('GET', self::URI, [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_TEST_USER' => 'alice', 'HTTP_X_TEST_PERMISSIONS' => self::READ]);
        self::assertResponseStatusCodeSame(200);
        self::assertJsonStringEqualsJsonString('[{"version":1,"status":"published"},{"version":2,"status":"published"}]', (string) $this->client->getResponse()->getContent());
    }

    public function testPagesHoldEveryVisibleVersionOnce(): void
    {
        $this->collection('products', published: 31, draft: true);

        foreach ([[self::READ, 31, [30, 1]], [self::EDITOR, 32, [30, 2]]] as [$permissions, $total, $sizes]) {
            $numbers = [];
            foreach ($sizes as $index => $size) {
                $list = $this->json('GET', self::URI.'?page='.($index + 1), $permissions);
                self::assertSame($total, $list['hydra:totalItems']);
                self::assertCount($size, $list['hydra:member']);
                $numbers = [...$numbers, ...array_column($list['hydra:member'], 'version')];
            }
            self::assertSame(range(1, $total), $numbers);
        }
    }

    /** From an empty collection to the second version, with nothing but requests. */
    public function testTheWholeWay(): void
    {
        $this->json('POST', '/api/collections', self::EDITOR, '{"slug": "products", "name": "Products"}');
        self::assertResponseStatusCodeSame(201);

        $draft = $this->json('POST', self::URI, self::EDITOR, '{"schema": {"type": "object"}}');
        self::assertResponseStatusCodeSame(201);
        self::assertResponseHeaderSame('Location', self::URI.'/1');
        self::assertSame([1, 'draft'], [$draft['version'], $draft['status']]);

        $changed = $this->replace(1, $draft['draftToken'], self::SCHEMA);
        self::assertResponseStatusCodeSame(200);
        self::assertNotSame($draft['draftToken'], $changed['draftToken']);
        self::assertNull($this->currentVersion());

        $published = $this->publish(1, $changed['draftToken']);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(self::URI.'/1', $published['@id']);
        self::assertSame([1, 'published'], [$published['version'], $published['status']]);
        self::assertArrayNotHasKey('draftToken', $published);
        self::assertSame(1, $this->currentVersion());

        // Without a schema the draft is a copy.
        $copy = $this->json('POST', self::URI, self::EDITOR, '{}');
        self::assertResponseStatusCodeSame(201);
        self::assertSame([2, 'draft', $published['schema']], [$copy['version'], $copy['status'], $copy['schema']]);
        $this->publish(2, $copy['draftToken']);
        $this->assertConflict('The schema is the same as in the current version 1; there is nothing to publish.');

        $this->discard(2, $copy['draftToken']);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());

        self::assertSame([1], array_column($this->json('GET', self::URI, self::EDITOR)['hydra:member'], 'version'));
        self::assertSame(1, $this->currentVersion());
    }

    public function testSchemaIsTheSameInEveryAnswer(): void
    {
        $this->collection('products');

        $draft = $this->json('POST', self::URI, self::EDITOR, '{"schema": '.self::SCHEMA.'}');
        $this->assertSchemaInAnswer(self::SCHEMA);
        $changed = $this->replace(1, $draft['draftToken'], '{"properties":{"0":{}},"minimum":1.0}');
        $this->assertSchemaInAnswer('{"properties":{"0":{}},"minimum":1.0}');
        $changed = $this->replace(1, $changed['draftToken'], self::SCHEMA);
        $this->assertSchemaInAnswer(self::SCHEMA);
        $this->publish(1, $changed['draftToken']);
        $this->assertSchemaInAnswer(self::SCHEMA);
        $this->json('GET', self::URI.'/1', self::READ);
        $this->assertSchemaInAnswer(self::SCHEMA);
        $this->json('POST', self::URI, self::EDITOR, '{}');
        $this->assertSchemaInAnswer(self::SCHEMA);

        $this->client->request('GET', self::URI.'/1', [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_TEST_USER' => 'alice', 'HTTP_X_TEST_PERMISSIONS' => self::READ]);
        self::assertStringStartsWith('application/json', (string) $this->client->getResponse()->headers->get('Content-Type'));
        $this->assertSchemaInAnswer(self::SCHEMA);
    }

    public function testEmptySchemaIsAnObject(): void
    {
        $this->collection('products');

        $this->json('POST', self::URI, self::EDITOR, '{"schema": {}}');

        self::assertResponseStatusCodeSame(201);
        self::assertStringContainsString('"schema":{}', (string) $this->client->getResponse()->getContent());
    }

    public function testSchemaAtTheLimits(): void
    {
        $this->collection('products');
        $levels = PublishableSchemaRules::MAX_DEPTH - 1;
        $nested = str_repeat('{"not":', $levels).'{}'.str_repeat('}', $levels);
        $envelope = \strlen('{"not":'.'{},"title":""}') - \strlen('{}');
        $inner = substr($nested, \strlen('{"not":'), -1);
        $title = str_repeat('ü/', 100);
        $title .= str_repeat('x', PublishableSchemaRules::MAX_BYTES - $envelope - \strlen($inner) - \strlen($title));
        $schema = '{"not":'.$inner.',"title":"'.$title.'"}';
        self::assertSame(PublishableSchemaRules::MAX_BYTES, \strlen($schema));

        $draft = $this->json('POST', self::URI, self::EDITOR, '{"schema": '.$schema.'}');
        self::assertResponseStatusCodeSame(201);
        $this->assertSchemaInAnswer($schema);
        $this->publish(1, $draft['draftToken']);
        self::assertResponseStatusCodeSame(200);
        $this->assertSchemaInAnswer($schema);

        $body = $this->json('POST', self::URI, self::EDITOR, '{"schema": '.str_replace('"title":"', '"title":"x', $schema).'}');
        $this->assertInvalid('schema', $body);
        $body = $this->json('POST', self::URI, self::EDITOR, '{"schema": {"not":'.$nested.'}}');
        $this->assertInvalid('schema'.str_repeat('/not', PublishableSchemaRules::MAX_DEPTH), $body);
    }

    public function testHiddenCollectionIsLikeAnUnknownOne(): void
    {
        $this->collection('hidden', draft: true);
        $this->collection('empty');
        $token = $this->draftToken('hidden');

        foreach ([
            ['GET', '', self::READ, null],
            ['GET', '/1', self::READ, null],
            ['GET', '/1', self::READ.','.self::PUBLISH.','.CollectionsPermissions::ITEM_WRITE, null],
            ['POST', '/1/publish', self::PUBLISH, '{"draftToken": "'.$token.'"}'],
            ['POST', '/1/publish', self::PUBLISH, '[]'],
        ] as [$method, $path, $permissions, $content]) {
            $answers = [];
            foreach (['unknown', 'hidden', 'empty'] as $slug) {
                $this->json($method, '/api/collections/'.$slug.'/schema-versions'.$path, $permissions, $content);
                self::assertResponseStatusCodeSame(404);
                $answers[] = $this->fingerprint($slug);
            }
            self::assertCount(1, array_unique($answers, \SORT_REGULAR), $method.' '.$path);
        }
    }

    /** Below a visible collection a draft is like a number that does not exist. */
    public function testDraftOfAVisibleCollectionStaysHidden(): void
    {
        $this->collection('products', published: 1, draft: true);
        $this->collection('pages', published: 1);
        $token = $this->draftToken('products');

        $answers = [];
        foreach (['products', 'pages'] as $slug) {
            // The ETag of a list depends on the slug in it, so the list is compared by its content.
            $list = $this->json('GET', '/api/collections/'.$slug.'/schema-versions', self::READ.','.self::PUBLISH);
            self::assertSame([1, [1]], [$list['hydra:totalItems'], array_column($list['hydra:member'], 'version')]);
            foreach ([
                ['GET', '/2', self::READ, null],
                ['GET', '/2', self::READ.','.self::PUBLISH, null],
                ['POST', '/2/publish', self::READ.','.self::PUBLISH, '{"draftToken": "wrong"}'],
                ['POST', '/2/publish', self::PUBLISH, '{"draftToken": 1}'],
                ['POST', '/2/publish', self::PUBLISH, '{}'],
                ['POST', '/2/publish', self::PUBLISH, '{'],
            ] as [$method, $path, $permissions, $content]) {
                $this->json($method, '/api/collections/'.$slug.'/schema-versions'.$path, $permissions, $content);
                self::assertStringNotContainsString($token, (string) $this->client->getResponse()->getContent());
                $answers[$slug][] = $this->fingerprint($slug);
            }
        }

        self::assertSame($answers['pages'], $answers['products']);
        self::assertSame([404, 404, 409, 422, 422, 400], array_column($answers['products'], 0));
    }

    /** Who got the token from an editor may publish without seeing the draft. */
    public function testPublishingNeedsNoRightToSeeTheDraft(): void
    {
        $this->collection('products', published: 1, draft: true);

        $published = $this->publish(2, $this->draftToken('products'), self::PUBLISH);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['@id' => self::URI.'/2', '@type' => 'SchemaVersion', 'version' => 2], self::fields($published));
    }

    public function testAnswersToChangesShowNothingWithoutReadPermission(): void
    {
        $this->collection('products', published: 1);
        $expected = ['@id' => self::URI.'/2', '@type' => 'SchemaVersion', 'version' => 2];

        self::assertSame($expected, self::fields($this->json('POST', self::URI, self::WRITE, '{}')));
        self::assertResponseStatusCodeSame(201);
        self::assertSame($expected, self::fields($this->replace(2, $this->draftToken('products'), '{"title": "New"}', self::WRITE)));
        self::assertResponseStatusCodeSame(200);
    }

    public function testPublishedVersionCannotBeChanged(): void
    {
        $this->collection('products', published: 1, draft: true);
        $before = $this->rows();
        $current = $this->draftToken('products');

        // Whatever is sent, the valid token of the draft included.
        foreach ([
            ['PUT', '', ['{"draftToken": "'.$current.'", "schema": {"title": "New"}}', '{"draftToken": "x", "schema": {}}', '{}', '[]', '{', '', str_repeat(' ', LifecycleBody::MAX_BYTES + 1)]],
            ['POST', '/publish', ['{"draftToken": "'.$current.'"}', '{}', '{']],
            ['DELETE', '?draftToken='.$current, [null]],
            ['DELETE', '?draftToken[]=x', [null]],
            ['DELETE', '', [null]],
        ] as [$method, $suffix, $bodies]) {
            foreach ($bodies as $content) {
                $this->json($method, self::URI.'/1'.$suffix, self::EDITOR, $content);
                $this->assertConflict(LifecycleConflictException::versionPublished()->getMessage());
            }
        }
        self::assertSame($before, $this->rows());

        // The token is still valid.
        $this->replace(2, $current, '{"title": "New"}');
        self::assertResponseStatusCodeSame(200);
        self::assertSame($before['collections_schema_version'][0], $this->rows()['collections_schema_version'][0]);
    }

    public function testTokenIsOutdatedAfterEveryChange(): void
    {
        $this->collection('products');
        $first = $this->json('POST', self::URI, self::EDITOR, '{"schema": {"title": "First"}}')['draftToken'];

        $second = $this->replace(1, $first, '{"title": "Second"}')['draftToken'];
        $this->assertOutdated(1, $first);
        // Nothing changes, so the token stays.
        self::assertSame($second, $this->replace(1, $second, '{"title": "Second"}')['draftToken']);

        $this->discard(1, $second);
        self::assertResponseStatusCodeSame(204);
        $this->assertOutdated(1, $second);

        $again = $this->json('POST', self::URI, self::EDITOR, '{"schema": {"title": "First"}}');
        self::assertSame(1, $again['version']);
        $this->assertOutdated(1, $first);
        $this->assertOutdated(1, $second);

        $this->publish(1, $again['draftToken']);
        self::assertResponseStatusCodeSame(200);
        $this->json('POST', self::URI, self::EDITOR, '{"schema": {"title": "Next"}}');
        $this->assertOutdated(2, $again['draftToken']);
    }

    public function testTokenBelongsToOneDraft(): void
    {
        $this->collection('products', draft: true);
        $this->collection('pages', draft: true);

        $this->assertOutdated(1, $this->draftToken('pages'));
    }

    /** The service finds the draft by its token, so the number must be compared. */
    public function testTokenOfTheDraftIsRefusedAtAnotherNumber(): void
    {
        $this->collection('products', published: 1, draft: true);

        $this->assertOutdated(3, $this->draftToken('products'));
        $this->replace(1, $this->draftToken('products'), '{"title": "New"}');
        $this->assertConflict(LifecycleConflictException::versionPublished()->getMessage());
    }

    /** @return iterable<string, array{string}> */
    public static function unusableTokens(): iterable
    {
        yield 'missing' => ['{"schema": {}}'];
        foreach (['empty' => '""', 'null' => 'null', 'number' => '1', 'list' => '["x"]', 'object' => '{}', 'boolean' => 'true'] as $case => $value) {
            yield $case => ['{"draftToken": '.$value.', "schema": {}}'];
        }
    }

    #[DataProvider('unusableTokens')]
    public function testTokenIsRequiredInTheBody(string $content): void
    {
        $this->collection('products', draft: true);
        $before = $this->rows();

        // The same with a draft and without one.
        foreach ([1, 7] as $number) {
            $this->assertInvalid('draftToken', $this->json('PUT', self::URI.'/'.$number, self::EDITOR, $content));
            $this->assertInvalid('draftToken', $this->json('POST', self::URI.'/'.$number.'/publish', self::EDITOR, str_replace([', "schema": {}', '"schema": {}'], '', $content)));
        }
        self::assertSame($before, $this->rows());
    }

    public function testTokenIsRequiredInTheQuery(): void
    {
        $this->collection('products', draft: true);
        $before = $this->rows();

        foreach (['', '?draftToken', '?draftToken=', '?draftToken[]=x', '?draftToken[a]=x', '?drafttoken=x'] as $query) {
            // A token in the body does not count.
            $this->assertInvalid('draftToken', $this->json('DELETE', self::URI.'/1'.$query, self::EDITOR, '{"draftToken": "'.$this->draftToken('products').'"}'));
        }
        foreach (['x', '%00', '%FF'] as $token) {
            $this->json('DELETE', self::URI.'/1?draftToken='.$token, self::EDITOR);
            $this->assertConflict(LifecycleConflictException::outdatedDraft()->getMessage());
        }
        self::assertSame($before, $this->rows());
    }

    /** @return iterable<string, array{string, string}> value of `schema`, path of the violation */
    public static function invalidSchemas(): iterable
    {
        foreach (['null', '[]', '[{}]', '"{}"', 'true', '1'] as $value) {
            yield $value => [$value, 'schema'];
        }
        yield 'wrong type below the root' => ['{"properties": {"a/b": {"type": "text"}}}', 'schema/properties/a~1b/type'];
        yield 'external reference' => ['{"properties": {"a": {"$ref": "https://example.org/x.json"}}}', 'schema/properties/a/$ref'];
    }

    #[DataProvider('invalidSchemas')]
    public function testInvalidSchemaIsUnprocessable(string $schema, string $path): void
    {
        $this->collection('products', draft: true);
        $this->collection('pages', published: 1);
        $before = $this->rows();

        $this->assertInvalid($path, $this->json('POST', '/api/collections/pages/schema-versions', self::EDITOR, '{"schema": '.$schema.'}'));
        $this->assertInvalid($path, $this->replace(1, $this->draftToken('products'), $schema));
        self::assertSame($before, $this->rows());
    }

    public function testMissingSchemaAndUnknownKeys(): void
    {
        $this->collection('products', draft: true);
        $this->collection('pages');
        $before = $this->rows();
        $token = $this->draftToken('products');

        $this->assertInvalid('schema', $this->json('PUT', self::URI.'/1', self::EDITOR, '{"draftToken": "'.$token.'"}'));
        // Nothing to copy.
        $this->assertInvalid('schema', $this->json('POST', '/api/collections/pages/schema-versions', self::EDITOR, '{}'));
        $this->assertInvalid('version', $this->json('POST', '/api/collections/pages/schema-versions', self::EDITOR, '{"schema": {}, "version": 4}'));
        $this->assertInvalid('status', $this->json('PUT', self::URI.'/1', self::EDITOR, '{"draftToken": "'.$token.'", "schema": {}, "status": "published"}'));
        $this->assertInvalid('schema', $this->json('POST', self::URI.'/1/publish', self::EDITOR, '{"draftToken": "'.$token.'", "schema": {}}'));
        self::assertSame($before, $this->rows());
    }

    public function testSecondDraftIsAConflict(): void
    {
        $this->collection('products', published: 1, draft: true);
        $before = $this->rows();

        foreach (['{}', '{"schema": {"title": "New"}}'] as $content) {
            $this->json('POST', self::URI, self::EDITOR, $content);
            $this->assertConflict(LifecycleConflictException::draftExists()->getMessage());
        }
        self::assertSame($before, $this->rows());
    }

    public function testUnreadableBodyIsRefused(): void
    {
        $this->collection('products', draft: true);
        $this->collection('pages', published: 1);
        $before = $this->rows();
        $deep = str_repeat('[', LifecycleBody::MAX_DEPTH).str_repeat(']', LifecycleBody::MAX_DEPTH);

        foreach ([['POST', '/api/collections/pages/schema-versions'], ['PUT', self::URI.'/1'], ['POST', self::URI.'/1/publish']] as [$method, $uri]) {
            foreach (['' => 400, '{' => 400, '[]' => 400, 'null' => 400, '"x"' => 400, '{"schema": '.$deep.'}' => 400, '{"schema": "'.str_repeat('x', LifecycleBody::MAX_BYTES).'"}' => 413] as $content => $status) {
                $this->json($method, $uri, self::EDITOR, $content);
                self::assertResponseStatusCodeSame($status);
                $this->assertNoInternalsInBody();
            }
            foreach (['', 'application/merge-patch+json', 'application/x-www-form-urlencoded', 'text/plain'] as $contentType) {
                $this->json($method, $uri, self::EDITOR, '{"draftToken": "x", "schema": {}}', $contentType);
                self::assertResponseStatusCodeSame(415);
                $this->assertNoInternalsInBody();
            }
        }
        self::assertSame($before, $this->rows());
    }

    #[DataProvider('unusableNumbers')]
    public function testUnusableNumberIsNotFound(string $number): void
    {
        $this->collection('products', draft: true);
        $before = $this->rows();
        $token = $this->draftToken('products');

        $this->json('GET', self::URI.'/99', self::EDITOR);
        $unknown = $this->fingerprint('/99');
        foreach ([
            ['GET', '', null],
            ['PUT', '', '{"draftToken": "'.$token.'", "schema": {}}'],
            ['PUT', '', '{'],
            ['DELETE', '?draftToken='.$token, null],
            ['DELETE', '', null],
            ['POST', '/publish', '{"draftToken": "'.$token.'"}'],
        ] as [$method, $suffix, $content]) {
            $this->json($method, self::URI.'/'.$number.$suffix, self::EDITOR, $content);
            self::assertResponseStatusCodeSame(404);
            $this->assertNoInternalsInBody();
            if ('GET' === $method) {
                self::assertSame($unknown, $this->fingerprint('/'.$number));
            }
        }
        self::assertSame($before, $this->rows());
    }

    /** @return iterable<string, array{string}> */
    public static function unusableNumbers(): iterable
    {
        foreach (['0', '01', '1abc', '-1', '+1', '1.0', '%201', '1%00', '2147483648', '99999999999', '99999999999999999999', 'draft'] as $number) {
            yield 'number '.$number => [$number];
        }
    }

    public function testSlugTheDatabaseCannotTakeIsNotFound(): void
    {
        foreach (['a%00b', 'a%FFb'] as $slug) {
            $uri = '/api/collections/'.$slug.'/schema-versions';
            foreach ([['GET', $uri], ['GET', $uri.'/1'], ['POST', $uri], ['PUT', $uri.'/1'], ['DELETE', $uri.'/1'], ['POST', $uri.'/1/publish']] as [$method, $path]) {
                $this->json($method, $path, self::EDITOR, 'GET' === $method ? null : '{}');
                self::assertResponseStatusCodeSame(404);
                $this->assertNoInternalsInBody();
            }
        }
    }

    public function testIriResolvesOnlyVisibleVersions(): void
    {
        $collection = $this->collection('products', published: 1, draft: true);
        $draft = $this->entityManager()->getRepository(SchemaVersion::class)->findOneBy(['collection' => $collection, 'version' => 2]);
        self::assertInstanceOf(SchemaVersion::class, $draft);
        $iriConverter = self::getContainer()->get('api_platform.iri_converter');
        \assert($iriConverter instanceof IriConverterInterface);
        self::assertSame(self::URI.'/2', $iriConverter->getIriFromResource($draft));

        TestSecurity::grant($this->client->getKernel(), self::WRITE);
        self::assertSame($draft, $iriConverter->getResourceFromIri(self::URI.'/2'));

        TestSecurity::grant($this->client->getKernel(), self::READ);
        self::assertInstanceOf(SchemaVersion::class, $iriConverter->getResourceFromIri(self::URI.'/1'));
        $this->expectException(ItemNotFoundException::class);
        $iriConverter->getResourceFromIri(self::URI.'/2');
    }

    public function testDocumentationDescribesTheOperationsTheCallerMayUse(): void
    {
        $byPermission = [
            '' => [],
            self::READ => [SchemaVersion::OPERATION_GET, SchemaVersion::OPERATION_LIST],
            self::WRITE => [SchemaVersion::OPERATION_CREATE, SchemaVersion::OPERATION_REPLACE, SchemaVersion::OPERATION_DISCARD],
            self::PUBLISH => [SchemaVersion::OPERATION_PUBLISH],
        ];
        foreach ($byPermission as $permission => $names) {
            self::assertEqualsCanonicalizing($names, array_keys($this->documentedOperations($permission)), $permission);
        }

        $operations = $this->documentedOperations(self::EDITOR);
        foreach ([
            SchemaVersion::OPERATION_GET => [200, 403, 404],
            SchemaVersion::OPERATION_LIST => [200, 403],
            SchemaVersion::OPERATION_CREATE => [201, 400, 403, 409, 422],
            SchemaVersion::OPERATION_REPLACE => [200, 400, 403, 404, 409, 422],
            SchemaVersion::OPERATION_DISCARD => [204, 403, 404, 409, 422],
            SchemaVersion::OPERATION_PUBLISH => [200, 400, 403, 409, 422],
        ] as $name => $statuses) {
            self::assertEqualsCanonicalizing($statuses, array_keys($operations[$name]['responses']), $name);
        }
        foreach ([
            SchemaVersion::OPERATION_CREATE => ['schema'],
            SchemaVersion::OPERATION_REPLACE => ['draftToken', 'schema'],
            SchemaVersion::OPERATION_PUBLISH => ['draftToken'],
        ] as $name => $keys) {
            $content = $operations[$name]['requestBody']['content'];
            self::assertSame(['application/ld+json', 'application/json'], array_keys($content));
            self::assertSame($keys, array_keys($content['application/json']['schema']['properties']));
        }
        $parameters = array_column($operations[SchemaVersion::OPERATION_DISCARD]['parameters'], null, 'name');
        self::assertEqualsCanonicalizing(['slug', 'version', 'draftToken'], array_keys($parameters));
        self::assertSame(['query', true], [$parameters['draftToken']['in'], $parameters['draftToken']['required']]);
        // The list documents no schema, the single version an object.
        $schemas = json_decode((string) $this->client->getResponse()->getContent(), true)['components']['schemas'];
        $documented = static function (array $response) use ($schemas): array {
            $reference = $response['content']['application/json']['schema'];

            return $schemas[basename($reference['$ref'] ?? $reference['items']['$ref'])]['properties'];
        };
        self::assertEqualsCanonicalizing(['version', 'status', 'draftToken'], array_keys($documented($operations[SchemaVersion::OPERATION_LIST]['responses'][200])));
        $single = $documented($operations[SchemaVersion::OPERATION_GET]['responses'][200]);
        self::assertEqualsCanonicalizing(['version', 'status', 'draftToken', 'schema'], array_keys($single));
        self::assertSame('object', $single['schema']['type']);
        self::assertStringContainsString('without the field `schema`', $operations[SchemaVersion::OPERATION_LIST]['description']);
    }

    /** @return array<string, array<mixed>> the documented operations of schema versions by name */
    private function documentedOperations(string $permissions): array
    {
        $this->client->request('GET', '/api/docs.jsonopenapi', [], [], [
            'HTTP_ACCEPT' => 'application/vnd.openapi+json',
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => $permissions,
        ]);
        self::assertResponseStatusCodeSame(200);
        $document = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($document);
        $operations = [];
        foreach ($document['paths'] as $path) {
            $operations += array_column($path, null, 'operationId');
        }

        return array_filter($operations, static fn (string $name): bool => str_starts_with($name, 'collections_schema_version_'), \ARRAY_FILTER_USE_KEY);
    }

    /** @return array<mixed> */
    private function replace(int $number, string $token, string $schema, string $permissions = self::EDITOR): array
    {
        return $this->json('PUT', self::URI.'/'.$number, $permissions, '{"draftToken": "'.$token.'", "schema": '.$schema.'}');
    }

    /** @return array<mixed> */
    private function publish(int $number, string $token, string $permissions = self::EDITOR): array
    {
        return $this->json('POST', self::URI.'/'.$number.'/publish', $permissions, '{"draftToken": "'.$token.'"}');
    }

    private function discard(int $number, string $token): void
    {
        $this->json('DELETE', self::URI.'/'.$number.'?draftToken='.$token, self::EDITOR);
    }

    /** The current version in the list of the collections. */
    private function currentVersion(): ?int
    {
        return $this->json('GET', '/api/collections', self::EDITOR)['hydra:member'][0]['currentVersion'];
    }

    /** Changing, discarding and publishing with $token are refused and change nothing. */
    private function assertOutdated(int $number, string $token): void
    {
        $before = $this->rows();
        foreach ([
            fn () => $this->replace($number, $token, '{"title": "Other"}'),
            // The token counts before the schema.
            fn () => $this->replace($number, $token, '{"type": "text"}'),
            fn () => $this->publish($number, $token),
            fn () => $this->discard($number, $token),
        ] as $change) {
            $change();
            $this->assertConflict(LifecycleConflictException::outdatedDraft()->getMessage());
        }
        self::assertSame($before, $this->rows());
    }

    private function assertConflict(string $message): void
    {
        self::assertResponseStatusCodeSame(409);
        $body = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($body);
        self::assertSame($message, $body['detail']);
        $this->assertNoInternalsInBody();
    }

    /** @param array<mixed> $body */
    private function assertInvalid(string $path, array $body): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame([$path], array_column($body['violations'], 'propertyPath'));
        self::assertNotSame('', $body['violations'][0]['message']);
        $this->assertNoInternalsInBody();
    }

    /**
     * Compares the text of the answer: decoded to PHP arrays, `{}` and `[]`
     * would be the same. Only the escapes of API Platform are undone.
     */
    private function assertSchemaInAnswer(string $schema): void
    {
        self::assertResponseIsSuccessful();
        $raw = (string) $this->client->getResponse()->getContent();
        $sent = json_decode($schema, false, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($schema, SchemaJson::encode($sent));

        $escaped = json_encode($sent, \JSON_THROW_ON_ERROR | \JSON_HEX_TAG | \JSON_HEX_APOS | \JSON_HEX_AMP | \JSON_HEX_QUOT | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION);
        self::assertStringContainsString('"schema":'.$escaped, $raw);
    }

    /**
     * The body without what JSON-LD adds, sorted by key.
     *
     * @param array<mixed> $body
     *
     * @return array<mixed>
     */
    private static function fields(array $body): array
    {
        unset($body['@context']);
        ksort($body);

        return $body;
    }
}
