<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:53:23 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Dmstr\Collections\Command\TerminalText;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\ArrayInput;

/**
 * Commands of the bundle without any login, and the same call over REST to
 * compare. For tests with {@see ApiRequests} and {@see StoredCollections}.
 */
trait ConsoleRuns
{
    /** Every permission a client can hold. */
    private const string EVERYTHING = 'collections:schema_write,collections:schema_publish,collections:item_read,collections:item_write,host:staff:read,host:staff:write';

    /**
     * Runs the command as registered, without the application.
     *
     * @param array<array-key, mixed> $arguments
     * @param string|resource         $stdin
     *
     * @return array{int, string, string} exit code, standard output, standard error
     */
    private function command(string $name, array $arguments = [], mixed $stdin = '', bool $decorated = false): array
    {
        TestSecurity::logout($this->client->getKernel());
        $output = new SplitOutput($decorated);
        $exitCode = $this->registered($name)->run(self::input($arguments, $stdin), $output);

        return [$exitCode, $output->fetch(), $output->fetchErrors()];
    }

    /**
     * Runs a whole command line through the application, which phpunit.dist.xml makes silent otherwise.
     *
     * @param array<array-key, mixed> $arguments
     *
     * @return array{int, string, string}
     */
    private function application(array $arguments): array
    {
        TestSecurity::logout($this->client->getKernel());
        $application = new Application($this->client->getKernel());
        $application->setAutoExit(false);
        $output = new SplitOutput();
        $before = [getenv('SHELL_VERBOSITY'), $_ENV['SHELL_VERBOSITY'] ?? null, $_SERVER['SHELL_VERBOSITY'] ?? null];
        $_SERVER['SHELL_VERBOSITY'] = $_ENV['SHELL_VERBOSITY'] = '0';
        putenv('SHELL_VERBOSITY=0');
        try {
            $exitCode = $application->run(self::input($arguments, ''), $output);
        } finally {
            putenv(false === $before[0] ? 'SHELL_VERBOSITY' : 'SHELL_VERBOSITY='.$before[0]);
            $_ENV['SHELL_VERBOSITY'] = $before[1];
            $_SERVER['SHELL_VERBOSITY'] = $before[2];
            if (null === $before[1]) {
                unset($_ENV['SHELL_VERBOSITY']);
            }
        }

        return [$exitCode, $output->fetch(), $output->fetchErrors()];
    }

    private function registered(string $name): Command
    {
        $loader = $this->client->getKernel()->getContainer()->get('console.command_loader');
        \assert($loader instanceof CommandLoaderInterface);

        return $loader->get($name);
    }

    /**
     * A request for plain JSON by a client who may do everything.
     *
     * @return array{int, string}
     */
    private function rest(string $method, string $uri, ?string $body = null): array
    {
        $this->client->request($method, $uri, [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'PATCH' === $method ? 'application/merge-patch+json' : 'application/json',
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => self::EVERYTHING,
        ], $body);
        $response = $this->client->getResponse();

        return [$response->getStatusCode(), (string) $response->getContent()];
    }

    /**
     * Refuses the request and the command, and compares: the text, the
     * violations with their paths, the exit code; and that nothing changed.
     *
     * @param array{string, string, 2?: ?string} $request   method, URI and body
     * @param array<array-key, mixed>            $arguments
     */
    private function assertSameRefusal(int $status, array $request, string $command, array $arguments, string $message = ''): void
    {
        $before = $this->rows();
        [$restStatus, $answer] = $this->rest(...$request);
        self::assertSame($status, $restStatus, $message);
        $expected = json_decode($answer, true);
        self::assertIsArray($expected, $message);

        [$exitCode, $output, $errors] = $this->command($command, $arguments + ['--format' => 'json']);
        self::assertSame([\in_array($status, [400, 413], true) ? 2 : 1, ''], [$exitCode, $output], $message.$errors);
        self::assertStringEndsWith("}\n", $errors, $message);
        $refusal = json_decode($errors, true);
        self::assertIsArray($refusal, $message);
        self::assertSame([$status, $expected['detail']], [$refusal['status'], $refusal['detail']], $message);
        self::assertSame(self::violations($expected), self::violations($refusal), $message);
        $more = array_flip(['blockers', 'totalBlockers', 'limit']);
        self::assertSame(array_intersect_key($expected, $more), array_intersect_key($refusal, $more), $message);
        self::assertSame($before, $this->rows(), $message);

        [$tableExitCode, $output, $errors] = $this->command($command, $arguments);
        self::assertSame([$exitCode, ''], [$tableExitCode, $output], $message);
        foreach ([] === self::violations($refusal) ? [$expected['detail']] : array_merge(...self::violations($refusal)) as $text) {
            self::assertStringContainsString((new OutputFormatter())->format(TerminalText::line($text)), $errors, $message);
        }
    }

    /** Puts the stored rows back, to do the same again in another way. */
    private function restore(array $rows): void
    {
        $connection = TestDatabase::connection($this->client->getKernel());
        TestDatabase::purge($connection);
        foreach (array_reverse($rows) as $table => $tableRows) {
            foreach ($tableRows as $row) {
                $connection->insert($table, $row);
            }
        }
        $this->entityManager()->clear();
    }

    /** @return list<array{string, string}> path and message */
    private static function violations(array $answer): array
    {
        return array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $answer['violations'] ?? []);
    }

    /** @param string|resource $stdin */
    private static function input(array $arguments, mixed $stdin): ArrayInput
    {
        if (\is_string($stdin)) {
            $stream = fopen('php://memory', 'r+');
            self::assertIsResource($stream);
            fwrite($stream, $stdin);
            rewind($stream);
            $stdin = $stream;
        }
        $input = new ArrayInput($arguments);
        $input->setInteractive(false);
        $input->setStream($stdin);

        return $input;
    }
}
