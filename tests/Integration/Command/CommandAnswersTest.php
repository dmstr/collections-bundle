<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:53:23 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration\Command;

use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ConsoleRuns;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Every operation as command and over REST, from the same stored rows: the same bytes and the same rows afterwards. */
#[Group('database')]
final class CommandAnswersTest extends WebTestCase
{
    use ApiRequests;
    use ConsoleRuns;
    use StoredCollections;

    private const string SCHEMA = '{"type":"object","title":"Größe <b>\'&\"","examples":[1.0,{}, []],"default":{},"properties":{"0":{"type":"number","maximum":1.0},"1":{"type":"object","properties":{}}}}';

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

    /** @return iterable<string, array{string, string, ?string, string, array<string, string>}> `<token>` stands for the stored token of `news` */
    public static function operations(): iterable
    {
        yield 'show collection' => ['GET', '/news', null, 'collections:collections', ['slug' => 'news']];
        yield 'show collection without null fields' => ['GET', '/staff', null, 'collections:collections', ['slug' => 'staff']];
        yield 'show unpublished collection' => ['GET', '/empty', null, 'collections:collections', ['slug' => 'empty']];
        yield 'create collection' => ['POST', '', '{"slug": "new", "name": "Größe <info>&\u009b\u007f\u2028"}', 'collections:collections:create', []];
        yield 'create collection with all values' => ['POST', '', '{"slug": "new", "name": "New", "group": "Ä", "priority": -3}', 'collections:collections:create', []];
        yield 'update collection' => ['PATCH', '/news', '{"name": "Neu", "group": null, "priority": 7, "readPermission": "host:staff:read"}', 'collections:collections:update', ['slug' => 'news']];
        yield 'update nothing' => ['PATCH', '/news', '{}', 'collections:collections:update', ['slug' => 'news']];
        yield 'delete collection' => ['DELETE', '/empty', null, 'collections:collections:delete', ['slug' => 'empty']];
        yield 'show published version' => ['GET', '/news/schema-versions/1', null, 'collections:schema-versions', ['slug' => 'news', 'version' => '1']];
        yield 'show draft' => ['GET', '/news/schema-versions/2', null, 'collections:schema-versions', ['slug' => 'news', 'version' => '2']];
        yield 'create draft' => ['POST', '/empty/schema-versions', '{"schema": '.self::SCHEMA.'}', 'collections:schema-versions:create', ['slug' => 'empty']];
        yield 'create draft as copy' => ['POST', '/staff/schema-versions', '{}', 'collections:schema-versions:create', ['slug' => 'staff']];
        yield 'replace draft' => ['PUT', '/news/schema-versions/2', '{"draftToken": "<token>", "schema": '.self::SCHEMA.'}', 'collections:schema-versions:replace', ['slug' => 'news', 'version' => '2']];
        yield 'publish draft' => ['POST', '/news/schema-versions/2/publish', '{"draftToken": "<token>"}', 'collections:schema-versions:publish', ['slug' => 'news', 'version' => '2']];
        yield 'discard draft' => ['DELETE', '/news/schema-versions/2?draftToken=<token>', null, 'collections:schema-versions:discard', ['slug' => 'news', 'version' => '2', '--draft-token' => '<token>']];
    }

    #[DataProvider('operations')]
    public function testSameAnswer(string $method, string $path, ?string $body, string $command, array $arguments): void
    {
        $this->store();
        $token = $this->draftToken('news');
        [$path, $body] = str_replace('<token>', $token, [$path, (string) $body]);
        $arguments = str_replace('<token>', $token, $arguments);
        $stored = $this->rows();

        [$status, $expected] = $this->rest($method, '/api/collections'.$path, '' === $body ? null : $body);
        self::assertContains($status, [200, 201, 204], $expected);
        $rows = $this->rows();

        $this->restore($stored);
        self::assertSame($stored, $this->rows());
        [$exitCode, $output, $errors] = $this->command($command, $arguments + ['--format' => 'json'], $body);

        self::assertSame([0, ''], [$exitCode, $errors]);
        // A new draft has a new id, which is part of the token.
        self::assertSame(self::masked('' === $expected ? '' : $expected."\n"), self::masked($output));
        if ('POST' !== $method || str_ends_with($path, '/publish')) {
            self::assertSame('' === $expected ? '' : $expected."\n", $output);
        }
        self::assertSame(self::masked((string) json_encode($rows)), self::masked((string) json_encode($this->rows())));

        $this->restore($stored);
        [$exitCode, $output, $errors] = $this->command($command, $arguments, $body);
        self::assertSame([0, ''], [$exitCode, $errors]);
        self::assertNotSame('', trim($output));
    }

    public function testListsHaveTheEntriesOfRest(): void
    {
        $this->store();
        foreach (['' => ['collections:collections', [], 4], '/news/schema-versions' => ['collections:schema-versions', ['slug' => 'news'], 2]] as $path => [$command, $arguments, $total]) {
            [$status, $entries] = $this->rest('GET', '/api/collections'.$path);
            self::assertSame(200, $status);
            [$exitCode, $output, $errors] = $this->command($command, $arguments + ['--format' => 'json']);
            self::assertSame([0, ''], [$exitCode, $errors]);
            self::assertSame('{"entries":'.$entries.',"total":'.$total.',"page":1,"pageSize":30}'."\n", $output);
        }
    }

    /** The console shows what is hidden from clients: unpublished, protected, and with a permission nobody registers. */
    public function testShowsEverythingWithoutALogin(): void
    {
        $this->store();
        $list = json_decode($this->command('collections:collections', ['--format' => 'json'])[1], true);
        self::assertSame(['empty', 'gone', 'staff', 'news'], array_column($list['entries'], 'slug'));
        self::assertSame('gone:read', json_decode($this->command('collections:collections', ['slug' => 'gone', '--format' => 'json'])[1], true)['readPermission']);

        $token = $this->draftToken('gone');
        $versions = json_decode($this->command('collections:schema-versions', ['slug' => 'gone', '--format' => 'json'])[1], true);
        self::assertSame([['version' => 1, 'status' => 'published'], ['version' => 2, 'status' => 'draft', 'draftToken' => $token]], $versions['entries']);
        [$exitCode, $output] = $this->command('collections:schema-versions', ['slug' => 'gone', 'version' => '2']);
        self::assertSame(0, $exitCode);
        self::assertStringContainsString($token, $output);
    }

    /** Nothing a command read, serialized or kept is left for a client in the same process. */
    public function testRequestsAfterACommandAreAnsweredAsBefore(): void
    {
        $this->store();
        $answers = function (): array {
            $answers = [];
            foreach ([CollectionsPermissions::ITEM_READ, CollectionsPermissions::SCHEMA_WRITE, '', null] as $permissions) {
                foreach (['', '/news', '/empty', '/staff', '/gone', '/news/schema-versions', '/news/schema-versions/1', '/news/schema-versions/2', '/gone/schema-versions/2'] as $path) {
                    foreach (['application/json', 'application/ld+json'] as $accept) {
                        $server = ['HTTP_ACCEPT' => $accept] + (null === $permissions ? [] : ['HTTP_X_TEST_USER' => 'bob', 'HTTP_X_TEST_PERMISSIONS' => $permissions]);
                        $this->client->request('GET', '/api/collections'.$path, [], [], $server);
                        $answers[$permissions.' '.$path.' '.$accept] = $this->fingerprint('no slug');
                    }
                }
            }

            return $answers;
        };
        $commands = function (): void {
            foreach (['empty', 'staff', 'gone', 'news'] as $slug) {
                self::assertSame(0, $this->command('collections:collections', ['slug' => $slug, '--format' => 'json'])[0]);
                self::assertSame(0, $this->command('collections:schema-versions', ['slug' => $slug, '--format' => 'json'])[0]);
            }
            foreach (['1', '2'] as $version) {
                self::assertStringContainsString('"status"', $this->command('collections:schema-versions', ['slug' => 'news', 'version' => $version, '--format' => 'json'])[1]);
            }
            $this->command('collections:collections');
            self::assertSame(1, $this->command('collections:collections', ['slug' => 'unknown'])[0]);
        };

        // Once with the caches filled by a command, once by the requests.
        $commands();
        $first = $answers();
        $commands();
        self::assertSame($first, $answers());
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::assertSame($first, $answers(), 'without any command before');
    }

    /** `news` has a draft, `staff` permissions of the host, `gone` such that nobody registers, `empty` no version. */
    private function store(): void
    {
        $this->collection('news', published: 1, draft: true, name: 'Größe', group: 'site', priority: 3);
        $this->collection('staff', published: 1, group: 'zzz');
        $this->assign('staff', TestKernel::HOST_STAFF_READ, TestKernel::HOST_STAFF_WRITE);
        $this->collection('gone', published: 1, draft: true);
        $this->assign('gone', 'gone:read', 'gone:write');
        $this->collection('empty');
        $this->entityManager()->clear();
    }

    private static function masked(string $text): string
    {
        return (string) preg_replace(['/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/', '/\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\+\d\d/'], ['<uuid>', '<time>'], $text);
    }
}
