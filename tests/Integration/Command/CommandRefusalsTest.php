<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:53:23 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration\Command;

use Dmstr\Collections\State\LifecycleBody;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ConsoleRuns;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * What REST refuses, a command refuses with the same text and paths, and
 * neither changes a row. `news` has version 1 and the draft 2, `items` an
 * item but no published version, `other` nothing.
 */
#[Group('database')]
final class CommandRefusalsTest extends WebTestCase
{
    use ApiRequests;
    use ConsoleRuns;
    use StoredCollections;

    private const string BROKEN = '{"slug": ';

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        $this->collection('news', published: 1, draft: true);
        $this->collection('items', draft: true);
        $this->insertItem('items', '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5');
        $this->collection('other');
        $this->entityManager()->clear();
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    /** @return iterable<string, array{int, string, string, ?string, string, array<string, string>}> */
    public static function refusals(): iterable
    {
        $create = static fn (int $status, string $body): array => [$status, 'POST', '', $body, 'collections:collections:create', []];
        yield 'empty body' => $create(400, '');
        yield 'broken body' => $create(400, self::BROKEN);
        yield 'list as body' => $create(400, '[]');
        yield 'null as body' => $create(400, 'null');
        yield 'invalid UTF-8' => $create(400, "{\"slug\": \"\xff\"}");
        yield 'missing slug' => $create(422, '{}');
        yield 'unknown keys' => $create(422, '{"slug": "new", "name": "New", "a": 1, "<error>b\u001b[2J": 2, "0": 3}');
        yield 'wrong type' => $create(422, '{"slug": "new", "name": 5}');
        yield 'numeric text as priority' => $create(422, '{"slug": "new", "name": "New", "priority": "1"}');
        yield 'invalid slug' => $create(422, '{"slug": "No Slug", "name": "New"}');
        yield 'blank name' => $create(422, '{"slug": "new", "name": " "}');
        yield 'existing slug' => $create(409, '{"slug": "news", "name": "New"}');

        yield 'unknown collection' => [404, 'GET', '/unknown', null, 'collections:collections', ['slug' => 'unknown']];
        yield 'update unknown before the body' => [404, 'PATCH', '/unknown', self::BROKEN, 'collections:collections:update', ['slug' => 'unknown']];
        yield 'update with empty body' => [400, 'PATCH', '/news', '', 'collections:collections:update', ['slug' => 'news']];
        yield 'update slug' => [422, 'PATCH', '/news', '{"slug": "new"}', 'collections:collections:update', ['slug' => 'news']];
        yield 'update to unregistered permission' => [422, 'PATCH', '/news', '{"readPermission": "gone:read"}', 'collections:collections:update', ['slug' => 'news']];
        yield 'delete unknown' => [404, 'DELETE', '/unknown', null, 'collections:collections:delete', ['slug' => 'unknown']];
        yield 'delete with published version' => [409, 'DELETE', '/news', null, 'collections:collections:delete', ['slug' => 'news']];
        yield 'delete with items' => [409, 'DELETE', '/items', null, 'collections:collections:delete', ['slug' => 'items']];

        $versions = 'collections:schema-versions';
        yield 'versions of unknown collection' => [404, 'GET', '/unknown/schema-versions', null, $versions, ['slug' => 'unknown']];
        foreach (['3', '01', '1abc', '0', '99999999999'] as $number) {
            yield 'show version '.$number => [404, 'GET', '/news/schema-versions/'.$number, null, $versions, ['slug' => 'news', 'version' => $number]];
        }
        yield 'draft in unknown collection before the body' => [404, 'POST', '/unknown/schema-versions', self::BROKEN, $versions.':create', ['slug' => 'unknown']];
        yield 'draft with empty body' => [400, 'POST', '/other/schema-versions', '', $versions.':create', ['slug' => 'other']];
        yield 'copy without a version' => [422, 'POST', '/other/schema-versions', '{}', $versions.':create', ['slug' => 'other']];
        yield 'second draft' => [409, 'POST', '/news/schema-versions', '{"schema": {"type": "object"}}', $versions.':create', ['slug' => 'news']];
        yield 'schema as list' => [422, 'POST', '/other/schema-versions', '{"schema": []}', $versions.':create', ['slug' => 'other']];
        yield 'invalid schema' => [422, 'POST', '/other/schema-versions', '{"schema": {"type": "object", "properties": {"title": {"type": "no type"}}}}', $versions.':create', ['slug' => 'other']];

        foreach ([['replace', 'PUT', ''], ['publish', 'POST', '/publish']] as [$verb, $method, $suffix]) {
            $change = static fn (int $status, string $number, string $body): array => [$status, $method, '/news/schema-versions/'.$number.$suffix, $body, $versions.':'.$verb, ['slug' => 'news', 'version' => $number]];
            $outdated = 'replace' === $verb ? '{"draftToken": "x", "schema": {"type": "object"}}' : '{"draftToken": "x"}';
            yield $verb.' in unknown collection' => [404, $method, '/unknown/schema-versions/1'.$suffix, self::BROKEN, $versions.':'.$verb, ['slug' => 'unknown', 'version' => '1']];
            yield $verb.' no number' => $change(404, '01', self::BROKEN);
            yield $verb.' published before the body' => $change(409, '1', self::BROKEN);
            yield $verb.' published before the token' => $change(409, '1', '{}');
            yield $verb.' with empty body' => $change(400, '2', '');
            yield $verb.' without token' => $change(422, '2', '{}');
            yield $verb.' with empty token' => $change(422, '2', '{"draftToken": ""}');
            yield $verb.' with outdated token' => $change(409, '2', $outdated);
            yield $verb.' missing draft' => $change(409, '3', $outdated);
        }

        $discard = static fn (int $status, string $number, ?string $token, string $slug = 'news'): array => [$status, 'DELETE', '/'.$slug.'/schema-versions/'.$number.(null === $token ? '' : '?draftToken='.$token), null, $versions.':discard', ['slug' => $slug, 'version' => $number] + (null === $token ? [] : ['--draft-token' => $token])];
        yield 'discard in unknown collection' => $discard(404, '1', null, 'unknown');
        yield 'discard published before the token' => $discard(409, '1', null);
        yield 'discard without token' => $discard(422, '2', null);
        yield 'discard with empty token' => $discard(422, '2', '');
        yield 'discard with outdated token' => $discard(409, '2', 'x');
        yield 'discard missing draft' => $discard(409, '3', 'x');
    }

    #[DataProvider('refusals')]
    public function testSameRefusal(int $status, string $method, string $path, ?string $body, string $command, array $arguments): void
    {
        $this->assertSameRefusal($status, [$method, '/api/collections'.$path, $body], $command, $arguments + (null === $body ? [] : ['--data' => $body]));
    }

    /** The draft cannot be published because its schema is that of the current version. */
    public function testPublishesNoSecondTime(): void
    {
        TestDatabase::connection($this->client->getKernel())->executeStatement("UPDATE collections_schema_version SET schema = '{\"type\":\"object\"}'");
        $body = json_encode(['draftToken' => $this->draftToken('news')], \JSON_THROW_ON_ERROR);
        $this->assertSameRefusal(409, ['POST', '/api/collections/news/schema-versions/2/publish', $body], 'collections:schema-versions:publish', ['slug' => 'news', 'version' => '2', '--data' => $body]);
    }

    public function testLimitsOfTheBody(): void
    {
        $value = '{"slug": "other", "name": "New"}';
        $size = static fn (int $bytes): string => str_pad($value, $bytes);
        $depth = static fn (int $levels): string => '{"slug": "other", "name": '.str_repeat('[', $levels - 1).str_repeat(']', $levels - 1).'}';

        $cases = [
            'size' => [409, $size(LifecycleBody::MAX_BYTES)],
            'size + 1' => [413, $size(LifecycleBody::MAX_BYTES + 1)],
            'depth' => [422, $depth(LifecycleBody::MAX_DEPTH)],
            'depth + 1' => [400, $depth(LifecycleBody::MAX_DEPTH + 1)],
        ];
        foreach ($cases as $name => [$status, $body]) {
            $this->assertSameRefusal($status, ['POST', '/api/collections', $body], 'collections:collections:create', ['--data' => $body], $name);
        }

        // Standard input is not read any further.
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, $size(3 * LifecycleBody::MAX_BYTES));
        rewind($stream);
        self::assertSame(2, $this->command('collections:collections:create', [], $stream)[0]);
        self::assertSame(LifecycleBody::MAX_BYTES + 1, ftell($stream));
    }

    public function testMessagesCannotForgeOutput(): void
    {
        $body = '{"slug": "new", "name": "New", "<error>b\u001b[2J\u009b\nfake": 2}';
        [$exitCode, , $errors] = $this->command('collections:collections:create', ['--data' => $body], decorated: true);
        self::assertSame([1, '<error>b\u001b[2J\u009b\u000afake: This key is not accepted here.'."\n"], [$exitCode, $errors]);

        [$exitCode, , $errors] = $this->command('collections:collections:create', ['--data' => $body, '--format' => 'json']);
        self::assertSame(1, $exitCode);
        self::assertMatchesRegularExpression('/\A[\x20-\x7e]+\n\z/', $errors);
    }

    /** What is no refusal is left to the console. */
    public function testFailurePassesThrough(): void
    {
        $this->entityManager()->getConnection()->beginTransaction();
        try {
            $this->expectException(\LogicException::class);
            $this->command('collections:collections:create', ['--data' => '{"slug": "new", "name": "New"}']);
        } finally {
            $this->entityManager()->getConnection()->rollBack();
        }
    }
}
