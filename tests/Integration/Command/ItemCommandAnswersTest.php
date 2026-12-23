<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 13:11:10 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration\Command;

use ApiPlatform\Metadata\Error;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use Dmstr\Collections\Reference\DeletionResult;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\State\ItemBody;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ConsoleRuns;
use Dmstr\Collections\Tests\Kernel\ItemCommandRuns;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\StoredReferences;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

/** The item commands and REST, from the same stored rows: the same bytes and the same rows afterwards. Lists are in {@see ItemCommandListsTest}. */
#[Group('database')]
final class ItemCommandAnswersTest extends WebTestCase
{
    use ApiRequests;
    use ConsoleRuns;
    use ItemCommandRuns;
    use StoredCollections;

    /** Every operation of the bundle and the command that does the same. */
    private const array OPERATIONS = [
        'collections_collection_list' => 'collections:collections',
        'collections_collection_get' => 'collections:collections',
        'collections_collection_create' => 'collections:collections:create',
        'collections_collection_update' => 'collections:collections:update',
        'collections_collection_delete' => 'collections:collections:delete',
        'collections_schema_version_list' => 'collections:schema-versions',
        'collections_schema_version_get' => 'collections:schema-versions',
        'collections_schema_version_create' => 'collections:schema-versions:create',
        'collections_schema_version_replace' => 'collections:schema-versions:replace',
        'collections_schema_version_discard' => 'collections:schema-versions:discard',
        'collections_schema_version_publish' => 'collections:schema-versions:publish',
        'collections_item_list' => 'collections:items',
        'collections_item_get' => 'collections:items',
        'collections_item_create' => 'collections:items:create',
        'collections_item_replace' => 'collections:items:replace',
        'collections_item_delete' => 'collections:items:delete',
        'collections_reference_list' => 'collections:collection-items',
    ];

    private const string ID = '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5';
    private const string SCHEMA = '{"type":"object","properties":{"0":{"type":"number"},"1":{"type":"object","properties":{}},"title":{"type":["string","null"]}}}';
    private const string DATA = '{"0": 1.0, "1": {}, "title": null, "list": [], "nested": [{}, [], {"0": 1.0}], "Größe": "<b>\'&\"/\u2028\u009b"}';

    public function testEveryOperationHasItsCommand(): void
    {
        $names = self::getContainer()->get('api_platform.metadata.resource.name_collection_factory');
        $metadata = self::getContainer()->get('api_platform.metadata.resource.metadata_collection_factory');
        self::assertInstanceOf(ResourceNameCollectionFactoryInterface::class, $names);
        self::assertInstanceOf(ResourceMetadataCollectionFactoryInterface::class, $metadata);

        $operations = [];
        foreach ($names->create() as $class) {
            if (!str_starts_with($class, 'Dmstr\\Collections\\') || str_starts_with($class, 'Dmstr\\Collections\\Tests\\')) {
                continue;
            }
            foreach ($metadata->create($class) as $resource) {
                foreach ($resource->getOperations() ?? [] as $operation) {
                    if (!$operation instanceof Error) {
                        $operations[] = $operation->getName();
                    }
                }
            }
        }
        self::assertEqualsCanonicalizing(array_keys(self::OPERATIONS), $operations);
        self::assertCount(17, $operations);

        [, $list] = $this->application(['command' => 'list', 'namespace' => 'collections', '--raw' => true]);
        preg_match_all('/^(collections:\S+)/m', $list, $commands);
        self::assertEqualsCanonicalizing(array_values(array_unique(self::OPERATIONS)), $commands[1]);
    }

    /** @return iterable<string, array{string}> */
    public static function values(): iterable
    {
        yield 'everything' => [self::DATA];
        yield 'nothing' => ['{}'];
        yield 'names 0 and 1' => ['{"0": 1.0, "1": {}}'];
        yield 'umlauts and an escaped line' => ['{"title": "Größe\nÄ <info>"}'];
    }

    #[DataProvider('values')]
    public function testSameAnswer(string $data): void
    {
        $this->published('news', self::SCHEMA);
        $this->insertItem('news', self::ID, data: '{"title": "old"}');
        $item = ['slug' => 'news', 'id' => self::ID];
        $uri = '/api/collections/news/items';
        $body = '{"data": '.$data.'}';

        $this->assertSameAnswer(201, ['POST', $uri, $body], 'collections:items:create', ['slug' => 'news', '--data' => $body]);
        $this->assertSameAnswer(200, ['PUT', $uri.'/'.self::ID, $body], 'collections:items:replace', $item + ['--data' => $body]);
        $this->assertSameAnswer(204, ['DELETE', $uri.'/'.self::ID], 'collections:items:delete', $item);

        StoredReferences::setData(TestDatabase::connection($this->client->getKernel()), self::ID, $data);
        $this->assertSameAnswer(200, ['GET', $uri.'/'.self::ID], 'collections:items', $item);
        [, $entries] = $this->rest('GET', $uri);
        self::assertSame([0, '{"entries":'.$entries.',"total":1,"page":1,"pageSize":30}'."\n", ''], $this->command('collections:items', ['slug' => 'news', '--format' => 'json']));
    }

    public function testLimitsOfTheBody(): void
    {
        $this->published('news', self::SCHEMA);
        $uri = '/api/collections/news/items';
        $size = static fn (int $bytes): string => str_pad('{"data": {}}', $bytes);
        // The envelope and the data are the first two levels.
        $depth = static fn (int $levels): string => '{"data": {"deep": '.str_repeat('[', $levels - 2).str_repeat(']', $levels - 2).'}}';

        foreach ([$size(ItemBody::MAX_BYTES), $depth(ItemBody::MAX_DEPTH)] as $body) {
            $this->assertSameAnswer(201, ['POST', $uri, $body], 'collections:items:create', ['slug' => 'news', '--data' => $body]);
        }
        foreach ([413 => $size(ItemBody::MAX_BYTES + 1), 400 => $depth(ItemBody::MAX_DEPTH + 1)] as $status => $body) {
            $this->assertSameRefusal($status, ['POST', $uri, $body], 'collections:items:create', ['slug' => 'news', '--data' => $body]);
        }
    }

    /** @return iterable<string, array{int, string}> status and the id as it is written */
    public static function ids(): iterable
    {
        yield 'complete' => [200, self::ID];
        yield 'upper case' => [200, strtoupper(self::ID)];
        yield 'without hyphens' => [200, str_replace('-', '', self::ID)];
        yield '8 digits' => [200, '019b4a7c'];
        yield '8 digits in upper case' => [200, '019B4A7C'];
        yield '8 digits and the hyphen' => [200, '019b4a7c-'];
        yield 'cut off in the second group' => [200, '019b4a7c-3f'];
        yield '10 digits' => [200, '019b4a7c3f'];
        yield '7 digits' => [404, '019b4a7'];
        yield '7 digits and a hyphen' => [404, '019b4a7-'];
        yield 'hyphen at another place' => [404, '019b4a7c3-f2e'];
        yield 'Base58' => [404, Uuid::fromString(self::ID)->toBase58()];
        yield 'Base32' => [404, Uuid::fromString(self::ID)->toBase32()];
        yield 'one digit more' => [404, self::ID.'0'];
        yield 'no digits' => [404, 'zzzzzzzz'];
        yield 'several items' => [409, '019b4a7d'];
        yield 'several items, with the hyphen' => [409, '019b4a7d-'];
        yield 'one of several' => [200, '019b4a7d-1'];
        yield 'item of another collection' => [404, '019b4a7e'];
        yield 'item of another collection, complete' => [404, '019b4a7e-0000-7000-8000-000000000001'];
    }

    #[DataProvider('ids')]
    public function testIds(int $status, string $id): void
    {
        $this->published('news', self::SCHEMA);
        $this->published('other', self::SCHEMA);
        foreach ([self::ID, '019b4a7d-1000-7000-8000-000000000001', '019b4a7d-2000-7000-8000-000000000001'] as $stored) {
            $this->insertItem('news', $stored);
        }
        $this->insertItem('other', '019b4a7e-0000-7000-8000-000000000001');
        $uri = '/api/collections/news/items/'.$id;
        $item = ['slug' => 'news', 'id' => $id];
        $body = '{"data": {"title": "new"}}';

        $calls = [
            [200, ['GET', $uri], 'collections:items', $item],
            [200, ['PUT', $uri, $body], 'collections:items:replace', $item + ['--data' => $body]],
            [204, ['DELETE', $uri], 'collections:items:delete', $item],
        ];
        foreach ($calls as [$success, $request, $command, $arguments]) {
            200 === $status
                ? $this->assertSameAnswer($success, $request, $command, $arguments)
                : $this->assertSameRefusal($status, $request, $command, $arguments);
        }
        if (200 === $status) {
            // Always the complete id.
            self::assertSame(36, \strlen(json_decode($this->command('collections:items', $item + ['--format' => 'json'])[1], true)['id']));
        }
    }

    public function testOutdatedItemIsShownAndLiftedOrRefused(): void
    {
        $this->published('news', '{"type":"object"}');
        $item = $this->item('news', '{"title": "old"}');
        $this->publishNext('news', 2, '{"type":"object","required":["sku"]}');
        $arguments = ['slug' => 'news', 'id' => basename($item)];

        $this->assertSameAnswer(200, ['GET', $item], 'collections:items', $arguments);
        $shown = json_decode($this->command('collections:items', $arguments + ['--format' => 'json'])[1], true);
        self::assertSame([1, 'outdated', 'newer_schema_version'], [$shown['schemaVersion'], $shown['status'], $shown['statusCause']]);
        self::assertStringContainsString('newer_schema_version', $this->command('collections:items', ['slug' => 'news'])[1]);

        $this->assertSameRefusal(422, ['PUT', $item, '{"data": {"title": "new"}}'], 'collections:items:replace', $arguments + ['--data' => '{"data": {"title": "new"}}']);
        $body = '{"data": {"sku": "1"}}';
        $this->assertSameAnswer(200, ['PUT', $item, $body], 'collections:items:replace', $arguments + ['--data' => $body]);
        $lifted = json_decode($this->command('collections:items:replace', $arguments + ['--data' => $body, '--format' => 'json'])[1], true);
        self::assertSame([2, 'valid', null], [$lifted['schemaVersion'], $lifted['status'], $lifted['statusCause']]);
    }

    /** `nullify` empties one item and breaks another, `cascade` deletes two in a row. */
    public function testDeletionActsOnReferringItems(): void
    {
        $this->published('people', '{"type":"object"}');
        $this->published('products', (string) json_encode(['type' => 'object', 'properties' => [
            'owner' => StoredReferences::field('people', 'nullify'),
            'maker' => StoredReferences::field('people', 'cascade'),
            'part' => StoredReferences::field('products', 'cascade'),
        ]]));
        $this->published('contracts', (string) json_encode(['type' => 'object', 'required' => ['owner'], 'properties' => ['owner' => StoredReferences::field('people', 'nullify')]]));
        $person = $this->item('people');
        $owned = $this->item('products', '{"owner": "'.$person.'"}');
        $made = $this->item('products', '{"maker": "'.$person.'"}');
        $this->item('products', '{"part": "'.$made.'"}');
        $contract = $this->item('contracts', '{"owner": "'.$person.'"}');

        $arguments = ['slug' => 'people', 'id' => basename($person)];
        $this->assertSameAnswer(204, ['DELETE', $person], 'collections:items:delete', $arguments);
        self::assertSame([0, "The item is deleted.\n", ''], $this->command('collections:items:delete', $arguments));

        self::assertEqualsCanonicalizing([basename($owned), basename($contract)], array_column($this->rows()['collections_item'], 'id'));
        self::assertSame([], $this->rows()['collections_item_reference']);
        $this->assertSameAnswer(200, ['GET', $contract], 'collections:items', ['slug' => 'contracts', 'id' => basename($contract)]);
        $shown = json_decode($this->command('collections:items', ['slug' => 'contracts', 'id' => basename($contract), '--format' => 'json'])[1], true);
        self::assertSame(['outdated', 'reference_removed'], [$shown['status'], $shown['statusCause']]);
    }

    public function testDeletionUpToItsLimit(): void
    {
        $this->published('nodes', (string) json_encode(['type' => 'object', 'properties' => ['nullify' => StoredReferences::field('nodes', 'nullify'), 'cascade' => StoredReferences::field('nodes', 'cascade')]]));
        $root = $this->item('nodes');
        $connection = TestDatabase::connection($this->client->getKernel());
        $arguments = ['slug' => 'nodes', 'id' => basename($root)];
        StoredReferences::insertMany($connection, 'nodes', 400, ['cascade'], $root);
        StoredReferences::insertMany($connection, 'nodes', DeletionResult::MAX_ITEMS - 400 + 1, ['nullify'], $root);

        $this->assertSameRefusal(409, ['DELETE', $root], 'collections:items:delete', $arguments);
        self::assertSame(DeletionResult::MAX_ITEMS, json_decode($this->command('collections:items:delete', $arguments + ['--format' => 'json'])[2], true)['limit']);

        $connection->executeStatement("DELETE FROM collections_item WHERE id IN (SELECT id FROM collections_item WHERE data ->> 'cascade' IS NOT NULL LIMIT 1)");
        self::assertSame([0, '', ''], $this->command('collections:items:delete', $arguments + ['--format' => 'json']));
        self::assertSame(DeletionResult::MAX_ITEMS - 400 + 1, (int) $connection->fetchOne("SELECT COUNT(*) FROM collections_item WHERE data = '{}'"));
        self::assertSame(DeletionResult::MAX_ITEMS - 400 + 1, (int) $connection->fetchOne('SELECT COUNT(*) FROM collections_item'));
    }

    /** Items of an unpublished, a protected and an orphaned collection, whose permission nobody registers. */
    public function testWorksEverywhereWithoutALogin(): void
    {
        $this->storeHidden();
        foreach (['drafts', 'staff', 'gone'] as $slug) {
            $id = json_decode($this->command('collections:items', ['slug' => $slug, '--format' => 'json'])[1], true)['entries'][0]['id'];
            self::assertStringContainsString('"title":"'.$slug.'"', $this->command('collections:items', ['slug' => $slug, 'id' => $id, '--format' => 'json'])[1]);
            self::assertSame(0, $this->command('collections:items:delete', ['slug' => $slug, 'id' => $id])[0], $slug);
        }

        $gone = $this->item('gone');
        self::assertSame(0, $this->command('collections:items:replace', ['slug' => 'gone', 'id' => basename($gone), '--data' => '{"data": {"title": "new"}}'])[0]);
        self::assertSame(404, $this->rest('GET', $gone)[0]);

        $this->published('links', (string) json_encode(['type' => 'object', 'properties' => ['to' => StoredReferences::field('gone', null)]]));
        $this->assign('links', 'gone:read', 'gone:write');
        $link = $this->item('links', '{"to": "'.$gone.'"}');
        self::assertCount(1, $this->rows()['collections_item_reference']);

        [$exitCode, $output, $errors] = $this->command('collections:items:delete', ['slug' => 'gone', 'id' => basename($gone), '--format' => 'json']);
        self::assertSame([1, ''], [$exitCode, $output]);
        $refusal = json_decode($errors, true);
        self::assertSame([[['item' => $link, 'collection' => 'links', 'fields' => ['/to']]], 1], [$refusal['blockers'], $refusal['totalBlockers']]);

        [, $list] = $this->command('collections:collection-items', ['iri' => $gone, '--format' => 'json']);
        self::assertSame([$link], array_column(json_decode($list, true)['entries'], 'iri'));
    }

    /** Nothing a command read or kept is left for a client in the same process. */
    public function testRequestsAfterACommandAreAnsweredAsBefore(): void
    {
        [$staff, $gone] = $this->storeHidden();
        $this->published('links', '{"type":"object"}');
        $link = $this->item('links', '{"a": 1}');
        $answers = function () use ($staff, $gone, $link): array {
            $answers = [];
            foreach ([CollectionsPermissions::ITEM_READ, CollectionsPermissions::ITEM_WRITE, '', null] as $permissions) {
                foreach (['/collections/drafts/items', '/collections/staff/items', '/collections/gone/items', '/collections/links/items', substr($staff, 4), substr($gone, 4), substr($link, 4), '/collection-items?refersTo=/x'] as $path) {
                    $this->json('GET', '/api'.$path, $permissions);
                    $answers[$permissions.' '.$path] = $this->fingerprint('no slug');
                }
            }

            return $answers;
        };
        $before = $answers();
        foreach ([$staff, $gone, $link] as $iri) {
            [, , , $slug, , $id] = explode('/', $iri);
            self::assertSame(0, $this->command('collections:items', ['slug' => $slug])[0]);
            self::assertSame(0, $this->command('collections:items', ['slug' => $slug, 'id' => $id])[0]);
        }
        self::assertSame(0, $this->command('collections:collection-items', ['iri' => '/x'])[0]);
        self::assertSame(1, $this->command('collections:items', ['slug' => 'staff', 'id' => 'unknown'])[0]);
        self::assertSame($before, $answers());
        self::assertSame([404, 200], [$before[CollectionsPermissions::ITEM_READ.' '.substr($staff, 4)][0], $before[CollectionsPermissions::ITEM_READ.' '.substr($link, 4)][0]]);
    }

    /** @return array{string, string} IRIs of the items in `staff` and `gone` */
    private function storeHidden(): array
    {
        $this->collection('drafts', draft: true);
        $this->insertItem('drafts', self::ID, data: '{"title": "drafts"}');
        $this->published('staff', '{"type":"object"}');
        $this->published('gone', '{"type":"object"}');
        $this->assign('staff', TestKernel::HOST_STAFF_READ, TestKernel::HOST_STAFF_WRITE);
        $this->assign('gone', 'gone:read', 'gone:write');

        return [$this->item('staff', '{"title": "staff"}'), $this->item('gone', '{"title": "gone"}')];
    }
}
