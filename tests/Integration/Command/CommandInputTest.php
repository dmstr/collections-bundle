<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:53:23 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration\Command;

use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ConsoleRuns;
use Dmstr\Collections\Tests\Kernel\SplitOutput;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\Input\ArgvInput;

/** Where the body comes from, wrong arguments, the names of the commands and their help. */
#[Group('database')]
final class CommandInputTest extends WebTestCase
{
    use ApiRequests;
    use ConsoleRuns;
    use StoredCollections;

    private const string CREATE = 'collections:collections:create';
    private const string BODY = '{"slug": "new", "name": "New"}';

    /** Every command with its arguments. */
    private const array COMMANDS = [
        'collections:collections' => [],
        'collections:collections:create' => [],
        'collections:collections:update' => ['slug'],
        'collections:collections:delete' => ['slug'],
        'collections:schema-versions' => ['slug'],
        'collections:schema-versions:create' => ['slug'],
        'collections:schema-versions:replace' => ['slug', 'version'],
        'collections:schema-versions:discard' => ['slug', 'version'],
        'collections:schema-versions:publish' => ['slug', 'version'],
        'collections:items' => ['slug'],
        'collections:items:create' => ['slug'],
        'collections:items:replace' => ['slug', 'id'],
        'collections:items:delete' => ['slug', 'id'],
        'collections:collection-items' => ['iri'],
    ];

    protected function setUp(): void
    {
        $this->boot('test');
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    public function testSources(): void
    {
        $file = $this->file(self::BODY);
        foreach (['data' => [['--data' => self::BODY], 'unused'], 'file' => [['--file' => $file], 'unused'], 'stdin' => [[], self::BODY]] as $source => [$arguments, $stdin]) {
            self::assertSame(0, $this->command(self::CREATE, $arguments, $stdin)[0], $source);
            self::assertSame(0, $this->command('collections:collections:delete', ['slug' => 'new'])[0], $source);
        }

        // Relative to the working directory.
        $directory = (string) getcwd();
        try {
            chdir(\dirname($file));
            self::assertSame(0, $this->command(self::CREATE, ['--file' => basename($file)])[0]);
        } finally {
            chdir($directory);
            unlink($file);
        }
    }

    public function testUnusableSources(): void
    {
        $file = $this->file(self::BODY);
        $cases = [
            'two' => [['--data' => self::BODY, '--file' => $file], 'only come from one source'],
            'two, one empty' => [['--data' => '', '--file' => $file], 'only come from one source'],
            'missing' => [['--file' => $file.'.missing'], 'does not exist'],
            'directory' => [['--file' => \dirname($file)], 'cannot be read'],
            'no name' => [['--file' => ''], 'cannot be read'],
        ];
        foreach (['http://localhost/body', 'php://stdin', 'data:,'.self::BODY, 'data://text/plain,'.self::BODY, 'DATA:,{}', 'file://'.$file, 'phar://'.$file, 'compress.zlib://'.$file, 'glob:///tmp/*'] as $wrapper) {
            $cases[$wrapper] = [['--file' => $wrapper], 'does not exist'];
        }
        chmod($file, 0);
        if (!is_readable($file)) {
            $cases['unreadable'] = [['--file' => $file], 'cannot be read'];
        }

        foreach ($cases as $name => [$arguments, $message]) {
            [$exitCode, $output, $errors] = $this->command(self::CREATE, $arguments, self::BODY);
            self::assertSame([2, ''], [$exitCode, $output], $name);
            self::assertStringContainsString($message, $errors, $name);

            [$exitCode, $output, $errors] = $this->command(self::CREATE, $arguments + ['--format' => 'json'], self::BODY);
            self::assertSame([2, '', ['detail']], [$exitCode, $output, array_keys(json_decode($errors, true))], $name);
        }
        unlink($file);
        self::assertSame([], $this->rows()['collections_collection']);
    }

    public function testTerminalAsStandardInputIsNotWaitedFor(): void
    {
        $terminal = @fopen('/dev/ptmx', 'r+');
        if (false === $terminal || !stream_isatty($terminal)) {
            self::markTestSkipped('This system offers no pseudo terminal.');
        }

        [$exitCode, $output, $errors] = $this->command(self::CREATE, [], $terminal);
        self::assertSame([2, ''], [$exitCode, $output]);
        self::assertStringContainsString('The body is missing', $errors);
        // Before the collection is looked for.
        self::assertSame(2, $this->command('collections:collections:update', ['slug' => 'unknown'], $terminal)[0]);
        self::assertSame(1, $this->command('collections:collections:update', ['slug' => 'unknown', '--data' => ''], $terminal)[0]);
    }

    /** A mistake in the call comes first, a file only when it is its turn. */
    public function testOrderOfSourceAndSlug(): void
    {
        self::assertSame(2, $this->command('collections:collections:update', ['slug' => 'unknown', '--data' => '{}', '--file' => 'missing.json'])[0]);
        self::assertSame(1, $this->command('collections:collections:update', ['slug' => 'unknown', '--file' => 'missing.json'])[0]);
        self::assertSame(1, $this->command('collections:schema-versions:create', ['slug' => 'unknown', '--file' => 'missing.json'])[0]);
    }

    public function testWrongArgumentsAreExitCode2(): void
    {
        foreach (self::COMMANDS as $name => $required) {
            $arguments = array_fill_keys($required, '1');
            $calls = [
                'unknown option' => $arguments + ['--unknown' => '1'],
                'unknown argument' => $arguments + ['unknown' => '1'],
                'option without a value' => $arguments + ['--format' => null],
                'unknown format' => $arguments + ['--format' => 'xml'],
            ];
            if ([] !== $required) {
                $calls['missing argument'] = \array_slice($arguments, 0, -1);
            }
            foreach ($calls as $case => $call) {
                [$exitCode, $output, $errors] = $this->application(['command' => $name] + $call);
                self::assertSame([2, ''], [$exitCode, $output], $name.': '.$case);
                self::assertNotSame('', $errors, $name.': '.$case);
            }
        }

        [, , $errors] = $this->application(['command' => 'collections:collections:delete']);
        self::assertSame("Not enough arguments (missing: \"slug\").\nUsage: collections:collections:delete [--format FORMAT] [--] <slug>\n", $errors);
    }

    public function testSurplusArgumentOfARealCommandLine(): void
    {
        $output = new SplitOutput();
        $input = new ArgvInput(['bin/console', 'news', 'surplus']);
        self::assertSame(2, $this->registered('collections:collections')->run($input, $output));
        self::assertStringContainsString('Too many arguments', $output->fetchErrors());
        self::assertSame('', $output->fetch());
    }

    public function testListsAndHelp(): void
    {
        [$exitCode, $list] = $this->application(['command' => 'list', 'namespace' => 'collections', '--raw' => true]);
        self::assertSame(0, $exitCode);
        foreach (array_keys(self::COMMANDS) as $name) {
            self::assertMatchesRegularExpression('/^'.$name.' +\S.*structured content/m', $list);

            [$exitCode, $help] = $this->application(['command' => $name, '--help' => true]);
            self::assertSame(0, $exitCode, $name);
            self::assertStringContainsString('Exit codes:', $help, $name);
            foreach (['%command', '<info>', '</info>'] as $leftover) {
                self::assertStringNotContainsString($leftover, $help, $name);
            }
        }
    }

    /** Listing the commands does not build them. */
    public function testCommandsAreLazy(): void
    {
        foreach (array_keys(self::COMMANDS) as $name) {
            self::assertInstanceOf(LazyCommand::class, $this->registered($name), $name);
        }
    }

    public function testFurtherNameByTheHost(): void
    {
        $this->boot(TestKernel::CONSOLE_ENVIRONMENT);
        $this->collection('news', published: 1, draft: true);

        foreach ([[], ['slug' => 'news'], ['slug' => 'news', '--format' => 'json'], ['slug' => 'unknown'], ['--page' => '0']] as $arguments) {
            $own = $this->application(['command' => 'collections:collections'] + $arguments);
            self::assertSame($own, $this->application(['command' => 'host:collections'] + $arguments));
            self::assertNotSame('', $own[1].$own[2]);
        }
        self::assertSame(0, $this->application(['command' => 'host:collections'])[0]);
        self::assertSame(1, $this->application(['command' => 'host:collections', 'slug' => 'unknown'])[0]);
        self::assertSame(2, $this->application(['command' => 'host:collections', '--unknown' => '1'])[0]);

        [, $help] = $this->application(['command' => 'host:collections', '--help' => true]);
        self::assertStringContainsString('host:collections', $help);
        self::assertStringNotContainsString('collections:collections', $help);

        self::assertSame(0, $this->application(['command' => 'host:drafts:drop', 'slug' => 'news', 'version' => '2', '--draft-token' => $this->draftToken('news')])[0]);
        self::assertCount(1, $this->rows()['collections_schema_version']);

        $this->insertItem('news', '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5');
        foreach ([['slug' => 'news'], ['slug' => 'news', 'id' => '019b4a7c'], ['slug' => 'news', '--filter' => ['page=0']], []] as $arguments) {
            [$exitCode, $output, $errors] = $this->application(['command' => 'collections:items'] + $arguments);
            // The usage in the message about a missing argument has the name.
            $errors = str_replace('collections:items', 'host:content', $errors);
            self::assertSame([$exitCode, $output, $errors], $this->application(['command' => 'host:content'] + $arguments));
            self::assertNotSame('', $output.$errors);
        }
        [, $help] = $this->application(['command' => 'host:content', '--help' => true]);
        self::assertStringContainsString('host:content products --filter=', $help);
        self::assertStringNotContainsString('collections:items', $help);
    }

    private function boot(string $environment): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient(['environment' => $environment]);
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
    }

    private function file(string $content): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'collections-body');
        file_put_contents($file, $content);

        return $file;
    }
}
