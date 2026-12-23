<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:38:15 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\ApiPlatformUtils\OpenApi\Filter\OpenApiDocumentCache;
use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Filter\FilterOperator;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * The concrete list operation of a collection names exactly the query
 * parameters by which its items can be filtered and sorted: those of the
 * newest published version, and only to callers who may read the items.
 */
#[Group('database')]
final class ListParametersOpenApiTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string READ = CollectionsPermissions::ITEM_READ;
    private const string LIST = '/api/collections/things/items';
    private const string GENERIC_LIST = '/api/collections/{slug}/items';
    private const string REFERENCE_LIST = '/api/collection-items';

    private const array ORDER = ['type' => 'string', 'enum' => ['asc', 'desc']];

    /** One field per kind, and some that are none. */
    private const string SCHEMA = <<<'JSON'
        {
            "type": "object",
            "properties": {
                "title": {"type": "string"},
                "day": {"type": "string", "format": "date"},
                "at": {"type": ["string", "null"], "format": "date-time"},
                "size": {"enum": ["small", "large", null]},
                "price": {"$ref": "#/$defs/price"},
                "stock": {"type": "integer"},
                "active": {"type": "boolean"},
                "page": {"type": "string"},
                "refersTo": {"type": "string"},
                "tags": {"type": "array", "items": {"type": "string"}},
                "meta": {"type": "object"},
                "mixed": {"type": ["string", "number"]},
                "either": {"oneOf": [{"type": "string"}]},
                "widget": {"type": "string", "format": "iri-reference", "x-resource": "Widget"},
                "a[b": {"type": "string"}
            },
            "$defs": {"price": {"type": "number"}}
        }
        JSON;

    protected function setUp(): void
    {
        $this->start();
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        $this->invalidate();
        parent::tearDown();
    }

    public function testParametersPerKind(): void
    {
        $this->publish(self::SCHEMA);

        $text = ['type' => 'string'];
        $date = ['type' => 'string', 'format' => 'date'];
        $dateTime = ['type' => 'string', 'format' => 'date-time'];
        $enum = ['type' => 'string', 'enum' => ['small', 'large']];
        $number = ['type' => 'number'];
        self::assertSame([
            'title' => $text,
            'title[contains]' => $text,
            'day[after]' => $date,
            'day[before]' => $date,
            'at[after]' => $dateTime,
            'at[before]' => $dateTime,
            'size' => $enum,
            'size[]' => ['type' => 'array', 'items' => $enum],
            'price' => $number,
            'price[gte]' => $number,
            'price[lte]' => $number,
            'stock' => $number,
            'stock[gte]' => $number,
            'stock[lte]' => $number,
            'active' => ['type' => 'boolean'],
            'order[title]' => self::ORDER,
            'order[day]' => self::ORDER,
            'order[at]' => self::ORDER,
            'order[size]' => self::ORDER,
            'order[price]' => self::ORDER,
            'order[stock]' => self::ORDER,
            'order[page]' => self::ORDER,
            'order[refersTo]' => self::ORDER,
        ], $this->fieldParameters($this->document()));
    }

    public function testDocumentStaysValid(): void
    {
        $this->publish(self::SCHEMA);
        $document = $this->document(implode(',', CollectionsPermissions::ALL));

        $parameters = $document['paths'][self::LIST]['get']['parameters'];
        $places = array_map(static fn (array $parameter): string => $parameter['in'].' '.$parameter['name'], $parameters);
        self::assertSame(array_unique($places), $places);
        self::assertContains('query page', $places);
        self::assertContains('query refersTo', $places);
        foreach ($parameters as $parameter) {
            self::assertSame('query', $parameter['in']);
            self::assertFalse($parameter['required'] ?? false, $parameter['name']);
            self::assertNotSame('', $parameter['description']);
            self::assertStringNotContainsString('$ref', (string) json_encode($parameter));
            // What makes a client send a list as `size[]=a&size[]=b`.
            self::assertSame(['form', true], [$parameter['style'], $parameter['explode']]);
        }

        // The other operations of the collection have no such parameters.
        self::assertSame([], $document['paths'][self::LIST]['post']['parameters'] ?? []);
        self::assertSame(['id'], array_column($document['paths'][self::LIST.'/{id}']['get']['parameters'], 'name'));
    }

    /** The list over all collections belongs to none: it stays as it is and is shown to whoever may read items. */
    public function testReferenceListIsNoOperationOfACollection(): void
    {
        $before = $this->document()['paths'][self::REFERENCE_LIST];
        $this->publish(self::SCHEMA);
        $document = $this->document();

        self::assertSame($before, $document['paths'][self::REFERENCE_LIST]);
        self::assertSame(['get'], array_keys($before));
        self::assertSame(Item::OPERATION_REFERENCE_LIST, $before['get']['operationId']);
        self::assertSame(['refersTo', 'page'], array_column($before['get']['parameters'], 'name'));
        self::assertSame([true, false], array_column($before['get']['parameters'], 'required'));
        self::assertArrayHasKey(400, $before['get']['responses']);
        self::assertSame($before['get']['parameters'][0]['schema'], array_column($document['paths'][self::LIST]['get']['parameters'], 'schema', 'name')['refersTo']);

        // The permission of a collection does not matter, that of the operation does.
        $this->assign('things', TestKernel::HOST_RECIPES_READ);
        $document = $this->document();
        self::assertSame($before, $document['paths'][self::REFERENCE_LIST]);
        self::assertArrayNotHasKey(self::LIST, $document['paths']);
        foreach (['', CollectionsPermissions::ITEM_WRITE, CollectionsPermissions::SCHEMA_WRITE] as $permissions) {
            $paths = $this->document($permissions)['paths'];
            self::assertArrayNotHasKey(self::REFERENCE_LIST, $paths);
            self::assertArrayNotHasKey('get', $paths[self::GENERIC_LIST] ?? []);
        }
    }

    /** Every declared parameter has an effect, and every one that has an effect is declared. */
    public function testDeclaredParametersAreThoseThatWork(): void
    {
        // Schema and the values of the items a and b, of which a is the older one.
        $fields = [
            'title' => ['{"type": "string"}', 'x', 'y'],
            'day' => ['{"type": "string", "format": "date"}', '2026-01-01', '2026-01-02'],
            'at' => ['{"type": "string", "format": "date-time"}', '2026-01-01T00:00:00Z', '2026-01-02T00:00:00Z'],
            'size' => ['{"enum": ["l", "s"]}', 'l', 's'],
            'price' => ['{"type": "number"}', 1.5, 2],
            'stock' => ['{"type": "integer"}', 1, 2],
            'active' => ['{"type": "boolean"}', true, false],
            'tags' => ['{"type": "array"}', ['x'], ['y']],
            'meta' => ['{"type": "object"}', ['x' => 'x'], ['x' => 'y']],
            'mixed' => ['{"type": ["string", "number"]}', 'x', 'y'],
            'either' => ['{"oneOf": [{"type": "string"}]}', 'x', 'y'],
            'none' => ['true', 'x', 'y'],
        ];
        foreach (['x.y', 'a b', 'größe', '"', '%', '&=+#', '5', 'a[b', ' ', 'page', 'order', 'refersTo', 'itemsPerPage', 'pagination', 'partial'] as $name) {
            $fields[$name] = ['{"type": "string"}', 'x', 'y'];
        }
        $members = [];
        foreach ($fields as $name => [$schema]) {
            $members[] = json_encode((string) $name, \JSON_THROW_ON_ERROR).': '.$schema;
        }
        $this->publish('{"type": "object", "properties": {'.implode(', ', $members).'}}');
        $ids = [];
        foreach ([1, 2] as $index) {
            $ids[] = $id = '019b4a7c-0000-7000-8000-00000000000'.$index;
            $this->insertItem('things', $id, 1, (string) json_encode((object) array_map(static fn (array $field): mixed => $field[$index], $fields), \JSON_THROW_ON_ERROR));
        }
        $declared = $this->fieldParameters($this->document());

        $working = [];
        foreach ($fields as $name => [, $a, $b]) {
            $values = array_map(static fn (mixed $value): string => \is_string($value) ? $value : (string) json_encode($value), [$a, $b]);
            $candidates = ['order['.$name.']' => ['asc', 'desc']];
            // These mean paging, sorting or references as such, whatever the schema.
            if (!\in_array($name, ['page', 'order', 'refersTo', 'itemsPerPage', 'pagination', 'partial'], true)) {
                foreach (FilterOperator::cases() as $operator) {
                    $candidates[$operator->parameterName((string) $name)] = $values;
                }
            }
            foreach ($candidates as $parameter => $values) {
                foreach ($values as $value) {
                    $found = $this->list([$parameter => $value]);
                    if (isset($declared[$parameter])) {
                        self::assertNotNull($found, $parameter.'='.$value);
                    }
                    if (null !== $found && $ids !== $found) {
                        $working[$parameter] = true;
                    }
                }
            }
        }

        self::assertEqualsCanonicalizing(array_keys($declared), array_keys($working));
    }

    /** The host names the paging parameters; a field of such a name can only be sorted by. */
    public function testRenamedPagingParametersAreNoFilters(): void
    {
        self::ensureKernelShutdown();
        $this->start(['environment' => TestKernel::LIST_PARAMETERS_ENVIRONMENT]);
        $this->publish('{"properties": {"page": {"type": "string"}, "p": {"type": "string"}, "size": {"type": "string"}}}');

        $names = array_column($this->document()['paths'][self::LIST]['get']['parameters'], 'name');

        self::assertSame(['refersTo', 'p', 'size', 'page', 'page[contains]', 'order[page]', 'order[p]', 'order[size]'], $names);
    }

    public function testParametersFollowTheNewestPublishedVersion(): void
    {
        $generic = $this->document()['paths'][self::GENERIC_LIST]['get'];

        $token = $this->draft('{"properties": {"title": {"type": "string"}}}');
        self::assertArrayNotHasKey(self::LIST, $this->document()['paths']);

        $this->publishDraft(1, $token);
        self::assertSame(['title', 'title[contains]', 'order[title]'], array_keys($this->fieldParameters($this->document())));

        $token = $this->draft('{"properties": {"title": {"type": "number"}, "done": {"type": "boolean"}}}', 2);
        self::assertSame(['title', 'title[contains]', 'order[title]'], array_keys($this->fieldParameters($this->document())));

        $this->publishDraft(2, $token);
        $document = $this->document();
        self::assertSame(['title', 'title[gte]', 'title[lte]', 'done', 'order[title]'], array_keys($this->fieldParameters($document)));
        self::assertSame($generic, $document['paths'][self::GENERIC_LIST]['get']);

        // No field to filter or sort by: the same parameters as the generic operation, without the slug.
        $this->publishDraft(3, $this->draft('{"type": "object"}', 3));
        self::assertSame([], $this->fieldParameters($this->document()));
    }

    public function testParametersAreHiddenWithoutReadAccess(): void
    {
        $this->publish('{"properties": {"size": {"enum": ["topsecret"]}}}');
        $this->assign('things', TestKernel::HOST_RECIPES_READ);
        $write = CollectionsPermissions::ITEM_WRITE;

        $this->document(self::READ.','.TestKernel::HOST_RECIPES_READ);
        self::assertStringContainsString('topsecret', $this->raw());

        foreach ([null, '', self::READ, $write, implode(',', CollectionsPermissions::ALL)] as $permissions) {
            $document = $this->document($permissions);
            self::assertArrayNotHasKey(self::LIST, $document['paths']);
            self::assertStringNotContainsString('topsecret', $this->raw());
            self::assertStringNotContainsString('size[]', $this->raw());
        }

        // Who may only write sees the data of the item, but no list.
        $document = $this->document($write.','.TestKernel::HOST_RECIPES_READ);
        self::assertSame(['post'], array_keys($document['paths'][self::LIST]));
        self::assertStringNotContainsString('size[]', $this->raw());
    }

    /** @param array<string, mixed> $options of the kernel */
    private function start(array $options = []): void
    {
        $this->client = self::createClient($options);
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        // The default pool compiles every document into a class, which PHP keeps until the process ends.
        self::getContainer()->set(OpenApiDocumentCache::POOL, new TagAwareAdapter(new FilesystemAdapter('collections-list-parameters')));
        $this->invalidate();
    }

    private function invalidate(): void
    {
        $invalidator = self::getContainer()->get(OpenApiDocumentInvalidatorInterface::class);
        self::assertInstanceOf(OpenApiDocumentInvalidatorInterface::class, $invalidator);
        $invalidator->invalidate();
    }

    /** Creates the collection `things` with $schema as its published version 1. */
    private function publish(string $schema): void
    {
        $this->publishDraft(1, $this->draft($schema));
    }

    /** Creates draft $number of `things`, which draft 1 creates, over REST and returns its token. */
    private function draft(string $schema, int $number = 1): string
    {
        $permissions = CollectionsPermissions::SCHEMA_WRITE.','.self::READ;
        if (1 === $number) {
            $this->json('POST', '/api/collections', $permissions, '{"slug": "things", "name": "Things"}');
            self::assertResponseStatusCodeSame(201);
        }
        $draft = $this->json('POST', '/api/collections/things/schema-versions', $permissions, '{"schema": '.$schema.'}');
        self::assertResponseStatusCodeSame(201);
        self::assertSame($number, $draft['version']);

        return $draft['draftToken'];
    }

    private function publishDraft(int $number, string $token): void
    {
        $this->json('POST', '/api/collections/things/schema-versions/'.$number.'/publish', implode(',', CollectionsPermissions::ALL), (string) json_encode(['draftToken' => $token]));
        self::assertResponseStatusCodeSame(200);
    }

    /**
     * The document as alice with $permissions, or anonymous with null.
     *
     * @return array<mixed>
     */
    private function document(?string $permissions = self::READ): array
    {
        $server = ['HTTP_ACCEPT' => 'application/vnd.openapi+json'];
        if (null !== $permissions) {
            $server += ['HTTP_X_TEST_USER' => 'alice', 'HTTP_X_TEST_PERMISSIONS' => $permissions];
        }
        $this->client->request('GET', '/api/docs.jsonopenapi', [], [], $server);
        self::assertResponseStatusCodeSame(200);

        return json_decode($this->raw(), true, 512, \JSON_THROW_ON_ERROR);
    }

    private function raw(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    /**
     * The parameters the list of `things` has besides those of the generic
     * list, which must be there first and unchanged.
     *
     * @param array<mixed> $document
     *
     * @return array<string, array<mixed>> schemas by parameter name
     */
    private function fieldParameters(array $document): array
    {
        $generic = array_values(array_filter(
            $document['paths'][self::GENERIC_LIST]['get']['parameters'],
            static fn (array $parameter): bool => 'slug' !== $parameter['name'],
        ));
        $parameters = $document['paths'][self::LIST]['get']['parameters'];
        self::assertSame($generic, \array_slice($parameters, 0, \count($generic)));

        return array_column(\array_slice($parameters, \count($generic)), 'schema', 'name');
    }

    /**
     * The ids of the listed items, null when the request is refused. The
     * name is encoded as a whole, as generated clients do.
     *
     * @param array<string> $parameters
     *
     * @return list<string>|null
     */
    private function list(array $parameters): ?array
    {
        $query = [];
        foreach ($parameters as $name => $value) {
            $query[] = rawurlencode((string) $name).'='.rawurlencode($value);
        }
        $body = $this->json('GET', self::LIST.'?'.implode('&', $query), self::READ);
        $status = $this->client->getResponse()->getStatusCode();
        self::assertContains($status, [200, 400], implode('&', $query));

        return 200 === $status ? array_column($body['hydra:member'], 'id') : null;
    }
}
