<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:53:23 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration\Command;

use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ConsoleRuns;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Lists by page and what tables make of the data. */
#[Group('database')]
final class CommandOutputTest extends WebTestCase
{
    use ApiRequests;
    use ConsoleRuns;
    use StoredCollections;

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    /** The application does not let the caller choose the page size here, so it is ignored. */
    public function testPagesWithDefaultSettings(): void
    {
        $this->boot('test', 31);
        self::assertSame([30, 31, 1, 30], $this->page([]));
        self::assertSame([1, 31, 2, 30], $this->page(['--page' => '2', '--page-size' => '5']));
        self::assertSame([0, 31, 9, 30], $this->page(['--page' => '9']));
        self::assertSame([1, 31, 2, 30], $this->page(['--page' => '2abc']));
        self::assertStringEndsWith("Page 2 with up to 30 entries, 31 in total.\n", $this->command('collections:collections', ['--page' => '2', '--page-size' => '5'])[1]);
        self::assertSame("Page 9 with up to 30 entries, 31 in total.\n", $this->command('collections:collections', ['--page' => '9'])[1]);

        foreach (['0', '-1', 'abc', '', '9223372036854775807'] as $page) {
            $this->assertSameRefusal(400, ['GET', '/api/collections?page='.$page], 'collections:collections', ['--page' => $page], $page);
            $this->assertSameRefusal(400, ['GET', '/api/collections/c01/schema-versions?page='.$page], 'collections:schema-versions', ['slug' => 'c01', '--page' => $page], $page);
            // The collection is looked for first.
            $this->assertSameRefusal(404, ['GET', '/api/collections/unknown/schema-versions?page='.$page], 'collections:schema-versions', ['slug' => 'unknown', '--page' => $page], $page);
        }
    }

    public function testParameterNamesOfTheHost(): void
    {
        $this->boot(TestKernel::LIST_PARAMETERS_ENVIRONMENT, 3);
        self::assertSame([1, 3, 2, 2], $this->page(['--page' => '2', '--page-size' => '2']));
        self::assertSame([3, 3, 1, 1000], $this->page(['--page-size' => '1000']));
        [$status, $entries] = $this->rest('GET', '/api/collections?p=2&size=2');
        self::assertSame(200, $status);
        self::assertStringStartsWith('{"entries":'.$entries.',', $this->command('collections:collections', ['--page' => '2', '--page-size' => '2', '--format' => 'json'])[1]);

        $this->assertSameRefusal(400, ['GET', '/api/collections?p=0'], 'collections:collections', ['--page' => '0']);
        $this->assertSameRefusal(400, ['GET', '/api/collections?size=-1'], 'collections:collections', ['--page-size' => '-1']);
    }

    public function testLargestPageSizeOfTheHost(): void
    {
        $this->boot(TestKernel::CONSOLE_ENVIRONMENT, 3);
        self::assertSame([2, 3, 1, TestKernel::MAX_PAGE_SIZE], $this->page(['--page-size' => '1000']));
        self::assertSame([1, 3, 3, 1], $this->page(['--page' => '3', '--page-size' => '1']));
        foreach (['0', 'abc'] as $size) {
            $entries = json_decode($this->rest('GET', '/api/collections?itemsPerPage='.$size)[1], true);
            self::assertSame([\count($entries), 3, 1, 0], $this->page(['--page-size' => $size]), $size);
        }
    }

    public function testWithoutPages(): void
    {
        $this->boot(TestKernel::UNPAGED_ENVIRONMENT, 31);
        self::assertSame([31, 31, null, null], $this->page(['--page' => '2']));
        self::assertStringEndsWith("\n31 in total.\n", $this->command('collections:collections')[1]);
    }

    public function testTable(): void
    {
        $this->boot('test', 0);
        self::assertSame("Page 1 with up to 30 entries, 0 in total.\n", $this->command('collections:collections')[1]);
        self::assertSame([0, '{"entries":[],"total":0,"page":1,"pageSize":30}'."\n", ''], $this->command('collections:collections', ['--format' => 'json']));

        $this->collection('news', published: 1, draft: true);
        self::assertSame(<<<TABLE
            +---------+-----------+----------------------------------------+
            | version | status    | draftToken                             |
            +---------+-----------+----------------------------------------+
            | 1       | published |                                        |
            | 2       | draft     | {$this->draftToken('news')} |
            +---------+-----------+----------------------------------------+
            Page 1 with up to 30 entries, 2 in total.

            TABLE, $this->command('collections:schema-versions', ['slug' => 'news'])[1]);
        self::assertSame(<<<'TABLE'
            +---------+-----------+
            | Field   | Value     |
            +---------+-----------+
            | version | 1         |
            | status  | published |
            +---------+-----------+

            schema:
            {
                "type": "object",
                "title": "Version 1"
            }

            TABLE, $this->command('collections:schema-versions', ['slug' => 'news', 'version' => '1'])[1]);
        self::assertSame([0, "The collection is deleted.\n", ''], $this->command('collections:collections:delete', ['slug' => $this->collection('gone')->getSlug()]));
    }

    /** Data can neither style nor move nor forge the output, and JSON keeps it as it is. */
    public function testHostileData(): void
    {
        $this->boot('test', 0);
        $name = "<error>x</error> <fg=red>\e[2J\u{9b}1m\x7f\r\n| forged | \u{202e}\\";
        $this->collection('hostile', name: $name, group: '<info>');
        $shown = '<error>x</error> <fg=red>\u001b[2J\u009b1m\u007f\u000d\u000a| forged | \u202e\\';

        foreach ([[], ['slug' => 'hostile']] as $arguments) {
            foreach ([false, true] as $decorated) {
                [$exitCode, $output] = $this->command('collections:collections', $arguments, decorated: $decorated);
                self::assertSame(0, $exitCode);
                // The console itself colors the header.
                $output = (string) preg_replace('/\e\[[0-9;]*m/', '', $output);
                self::assertStringContainsString($shown, $output);
                self::assertDoesNotMatchRegularExpression('/[^\P{Cc}\n]/u', $output);
                self::assertStringNotContainsString("\n| forged", $output);
            }

            // The bytes of REST, whatever they are; only C0 is always escaped in JSON.
            [, $json] = $this->command('collections:collections', $arguments + ['--format' => 'json'], decorated: true);
            self::assertStringNotContainsString("\e", $json);
            $decoded = json_decode($json, true);
            self::assertSame($name, ($decoded['entries'][0] ?? $decoded)['name']);
        }
        self::assertSame($this->rest('GET', '/api/collections/hostile')[1]."\n", $this->command('collections:collections', ['slug' => 'hostile', '--format' => 'json'])[1]);

        $schema = '{"schema": {"type": "object", "title": "<error>\u001b[2J\u009b\nx", "<info>": 1.0}}';
        [$exitCode, $output] = $this->command('collections:schema-versions:create', ['slug' => 'hostile'], $schema, decorated: true);
        self::assertSame(0, $exitCode);
        self::assertStringContainsString('    "title": "<error>\u001b[2J\u009b\nx",'."\n".'    "<info>": 1.0', $output);
    }

    /** @return array{int, int, ?int, ?int} number of entries, total, page, page size */
    private function page(array $arguments): array
    {
        [$exitCode, $output, $errors] = $this->command('collections:collections', $arguments + ['--format' => 'json']);
        self::assertSame([0, ''], [$exitCode, $errors]);
        $list = json_decode($output, true);
        self::assertSame(['entries', 'total', 'page', 'pageSize'], array_keys($list));

        return [\count($list['entries']), $list['total'], $list['page'], $list['pageSize']];
    }

    private function boot(string $environment, int $collections): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient(['environment' => $environment]);
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        for ($number = 1; $number <= $collections; ++$number) {
            $this->collection(\sprintf('c%02d', $number), flush: false);
        }
        $this->entityManager()->flush();
    }
}
