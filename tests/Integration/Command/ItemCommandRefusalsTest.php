<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 13:11:10 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration\Command;

use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ConsoleRuns;
use Dmstr\Collections\Tests\Kernel\ItemCommandRuns;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Fixtures\Entity\Gadget;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\SecondProcess;
use Dmstr\Collections\Tests\Kernel\StoredReferences;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** What REST refuses about items, a command refuses with the same text and paths, and neither changes a row. */
#[Group('database')]
final class ItemCommandRefusalsTest extends WebTestCase
{
    use ApiRequests;
    use ConsoleRuns;
    use ItemCommandRuns;
    use StoredCollections;

    private const string ID = '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5';
    private const string UNKNOWN = '019b4a7c-0000-7000-8000-000000000001';
    private const string BROKEN = '{"data": ';

    /** @return iterable<string, array{int, string, string, 3?: ?string}> status, method, path below `/collections/`, body */
    public static function refusals(): iterable
    {
        foreach (['POST' => 'news/items', 'PUT' => 'news/items/'.self::ID] as $method => $path) {
            foreach ([
                'no body' => '',
                'broken body' => self::BROKEN,
                'list' => '[]',
                'null' => 'null',
                'no data' => '{}',
                'data as list' => '{"data": []}',
                'data as null' => '{"data": null}',
                'another key' => '{"data": {}, "id": "x"}',
                'invalid UTF-8' => "{\"data\": {\"title\": \"\xff\"}}",
            ] as $name => $body) {
                yield $method.' '.$name => [400, $method, $path, $body];
            }
            yield $method.' wrong type' => [422, $method, $path, '{"data": {"title": 5}}'];
            yield $method.' several at one path and deeper' => [422, $method, $path, '{"data": {"code": "ab", "list": [{"n": "x"}, {"n": 11}], "a/b~c": 1}}'];
            yield $method.' names 0 and 1' => [422, $method, $path, '{"data": {"0": "x", "1": []}}'];
            yield $method.' foreign reference' => [422, $method, $path, '{"data": {"owner": "/api/collections/news/items/'.self::ID.'"}}'];
            yield $method.' unknown reference' => [422, $method, $path, '{"data": {"owner": "/api/collections/people/items/'.self::UNKNOWN.'"}}'];
            yield $method.' shortened reference' => [422, $method, $path, '{"data": {"owner": "/api/collections/people/items/019b4a7e"}}'];
            yield $method.' no reference at all' => [422, $method, $path, '{"data": {"owner": "x"}}'];
        }

        yield 'new item in unknown collection before the body' => [404, 'POST', 'unknown/items', self::BROKEN];
        yield 'new item without a published version' => [422, 'POST', 'drafts/items', '{"data": {}}'];
        yield 'new item without a published version, after the body' => [400, 'POST', 'drafts/items', self::BROKEN];
        yield 'change without a published version' => [422, 'PUT', 'drafts/items/019b4a7f', '{"data": {}}'];

        foreach (['PUT' => self::BROKEN, 'DELETE' => null, 'GET' => null] as $method => $body) {
            yield $method.' in unknown collection' => [404, $method, 'unknown/items/'.self::ID, $body];
            yield $method.' unknown id' => [404, $method, 'news/items/'.self::UNKNOWN, $body];
            yield $method.' under a foreign slug' => [404, $method, 'people/items/'.self::ID, $body];
            yield $method.' ambiguous id' => [409, $method, 'news/items/019b4a7d', $body];
        }
    }

    #[DataProvider('refusals')]
    public function testSameRefusal(int $status, string $method, string $path, ?string $body = null): void
    {
        $this->published('news', (string) json_encode(['type' => 'object', 'properties' => [
            'title' => ['type' => 'string'],
            'code' => ['type' => 'string', 'minLength' => 3, 'pattern' => '^[0-9]+$', 'enum' => ['123']],
            'list' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['n' => ['type' => 'integer', 'maximum' => 10]]]],
            'a/b~c' => ['type' => 'string'],
            'owner' => StoredReferences::field('people', null),
            '0' => ['type' => 'number'],
            '1' => ['type' => 'object'],
        ]]));
        $this->published('people', '{"type":"object"}');
        $this->collection('drafts', draft: true);
        foreach ([self::ID, '019b4a7d-1000-7000-8000-000000000001', '019b4a7d-2000-7000-8000-000000000001'] as $id) {
            $this->insertItem('news', $id);
        }
        $this->insertItem('people', '019b4a7e-0000-7000-8000-000000000001');
        $this->insertItem('drafts', '019b4a7f-0000-7000-8000-000000000001');

        [$slug, , $id] = explode('/', $path) + [2 => null];
        $this->assertSameRefusal(
            $status,
            [$method, '/api/collections/'.$path, $body],
            'collections:items'.['GET' => '', 'POST' => ':create', 'PUT' => ':replace', 'DELETE' => ':delete'][$method],
            ['slug' => $slug] + (null === $id ? [] : ['id' => $id]) + (null === $body ? [] : ['--data' => $body]),
        );
    }

    public function testSeveralViolationsAtOnePath(): void
    {
        $this->published('news', '{"type":"object","properties":{"code":{"type":"string","minLength":3,"pattern":"^[0-9]+$"}}}');
        $arguments = ['slug' => 'news', '--data' => '{"data": {"code": "ab"}}'];
        $this->assertSameRefusal(422, ['POST', '/api/collections/news/items', $arguments['--data']], 'collections:items:create', $arguments);
        $violations = json_decode($this->command('collections:items:create', $arguments + ['--format' => 'json'])[2], true)['violations'];
        self::assertCount(2, $violations);
        self::assertCount(1, array_unique(array_column($violations, 'propertyPath')));
        self::assertCount(2, explode("\n", trim($this->command('collections:items:create', $arguments)[2])));
    }

    /** More blockers than are listed. */
    public function testBlockedDeletion(): void
    {
        $this->published('people', '{"type":"object"}');
        $this->published('products', (string) json_encode(['type' => 'object', 'properties' => ['a' => StoredReferences::field('people', 'restrict'), 'b' => StoredReferences::field('people', null)]]));
        $person = $this->item('people');
        StoredReferences::insertMany(TestDatabase::connection($this->client->getKernel()), 'products', 23, ['a', 'b'], $person);
        $arguments = ['slug' => 'people', 'id' => basename($person)];

        $this->assertSameRefusal(409, ['DELETE', $person], 'collections:items:delete', $arguments);
        $refusal = json_decode($this->command('collections:items:delete', $arguments + ['--format' => 'json'])[2], true);
        self::assertSame([20, 23], [\count($refusal['blockers']), $refusal['totalBlockers']]);
        [, , $errors] = $this->command('collections:items:delete', $arguments);
        self::assertStringContainsString("It cannot be deleted, because items refer to it.\n  ".$refusal['blockers'][0]['item']." (/a, /b)\n", $errors);
        self::assertStringEndsWith("20 of 23 items are listed.\n", $errors);
    }

    /** @return iterable<string, array{string, string, string}> command, the lock it waits for, the lock it holds */
    public static function collisions(): iterable
    {
        $gadget = 'SELECT id FROM fixture_gadget FOR UPDATE';
        $widget = 'SELECT id FROM fixture_widget FOR UPDATE';
        $item = 'SELECT id FROM collections_item FOR UPDATE';
        yield 'create' => ['create', $widget, $gadget];
        yield 'replace' => ['replace', $gadget, $item];
        yield 'delete' => ['delete', 'LOCK TABLE collections_item_reference IN ACCESS EXCLUSIVE MODE', $item];
    }

    /** The database gives up the command, as in {@see \Dmstr\Collections\Tests\Integration\ItemWriteConflictTest}. */
    #[DataProvider('collisions')]
    public function testCollisionCanBeRepeated(string $verb, string $awaited, string $held): void
    {
        $this->entityManager()->persist($gadget = new Gadget('g'));
        $this->entityManager()->persist($widget = new Widget('w'));
        $this->entityManager()->flush();
        $this->published('products', (string) json_encode(['type' => 'object', 'properties' => ['gadget' => StoredReferences::field('Gadget', null), 'widget' => StoredReferences::field('Widget', null)]]));
        $this->insertItem('products', self::ID);
        $body = '{"data": {"gadget": "/api/gadgets/'.$gadget->getId()->toRfc4122().'", "widget": "/api/widgets/'.$widget->getId().'"}}';
        $arguments = ['slug' => 'products', '--format' => 'json'] + ('create' === $verb ? [] : ['id' => self::ID]) + ('delete' === $verb ? [] : ['--data' => $body]);
        $before = $this->rows();

        $second = new SecondProcess(SecondProcess::LOCK_TWICE, [$awaited, $held]);
        try {
            $second->waitUntilItHoldsALock(TestDatabase::connection($this->client->getKernel()));
            [$exitCode, $output, $errors] = $this->command('collections:items:'.$verb, $arguments);
            self::assertNull($second->result()['error']);
        } finally {
            $second->stop();
        }

        self::assertSame([1, ''], [$exitCode, $output]);
        self::assertSame(['status' => 409, 'detail' => 'The request collided with a simultaneous one. Nothing was changed, and it can be repeated.'], json_decode($errors, true));
        self::assertSame($before, $this->rows());
        self::assertSame(0, $this->command('collections:items:'.$verb, $arguments)[0]);
        self::assertNotSame($before, $this->rows());
    }

    public function testMessagesAndTablesCannotForgeOutput(): void
    {
        // Without a bracket, which no name in a filter can have; the sequence resets the terminal.
        $name = "<error>x\ec\u{9b}\n| forged";
        $shown = '<error>x\u001bc\u009b\u000a| forged';
        $this->published('news', (string) json_encode(['type' => 'object', 'properties' => [$name => ['type' => 'number'], 'title' => ['type' => 'string']]]));
        $data = (string) json_encode(['title' => $name, 'other' => [$name => $name]]);
        $item = $this->item('news', $data);

        foreach ([[], ['id' => basename($item)]] as $arguments) {
            [$exitCode, $output] = $this->command('collections:items', ['slug' => 'news'] + $arguments, decorated: true);
            self::assertSame(0, $exitCode);
            $output = (string) preg_replace('/\e\[[0-9;]*m/', '', $output);
            self::assertStringContainsString('<error>x', $output);
            self::assertDoesNotMatchRegularExpression('/[^\P{Cc}\n]/u', $output);
            self::assertStringNotContainsString("\n| forged", $output);
        }

        $calls = [
            'violation' => ['collections:items:create', ['--data' => (string) json_encode(['data' => [$name => 'x']])], $shown],
            'filter without a value' => ['collections:items', ['--filter' => [$name]], $shown],
            'filter that cannot be applied' => ['collections:items', ['--filter' => [$name.'=x']], $shown],
            'id' => ['collections:items', ['id' => $name], 'Not Found'],
        ];
        foreach ($calls as $case => [$command, $arguments, $text]) {
            [, $output, $errors] = $this->command($command, ['slug' => 'news'] + $arguments, decorated: true);
            self::assertSame('', $output, $case);
            self::assertStringContainsString($text, $errors, $case);
            self::assertMatchesRegularExpression('/\A[\x20-\x7e]+\n\z/', $errors, $case);
            [, , $errors] = $this->command($command, ['slug' => 'news', '--format' => 'json'] + $arguments);
            self::assertMatchesRegularExpression('/\A[\x20-\x7e]+\n\z/', $errors, $case);
        }
    }
}
