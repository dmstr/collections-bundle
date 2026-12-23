<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:21:08 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Request;

/**
 * Runs one operation of `second-process.php` at the same time as the test,
 * to race it against a transaction the test holds open:
 *
 *     $process = new SecondProcess('publishDraft', ['products', $token]);
 *     try {
 *         $process->waitUntilBlockedBy($connection);
 *         $connection->commit();
 *         $result = $process->result();
 *     } finally {
 *         $process->stop();
 *     }
 *
 * Every wait ends with an exception after {@see self::TIMEOUT} seconds.
 */
final class SecondProcess
{
    /** The operation that sends an HTTP request; its arguments are those of {@see self::request()}. */
    public const string REQUEST = 'request';

    /** Locks and waits for the test, instead of the other way round; its arguments are two statements. */
    public const string LOCK_TWICE = 'lockTwice';

    private const float TIMEOUT = 30.0;

    /** @var resource */
    private $process;

    /** @var resource */
    private $output;

    /** @var resource */
    private $errors;

    /** @param list<mixed> $arguments */
    public function __construct(string $operation, array $arguments)
    {
        // Files instead of pipes, so that much output never blocks the process.
        $this->output = tmpfile() ?: throw new \RuntimeException('No temporary file.');
        $this->errors = tmpfile() ?: throw new \RuntimeException('No temporary file.');
        $process = proc_open(
            [\PHP_BINARY, __DIR__.'/second-process.php', json_encode(['operation' => $operation, 'arguments' => $arguments], \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION)],
            [['file', '/dev/null', 'r'], $this->output, $this->errors],
            $pipes,
        );
        $this->process = \is_resource($process) ? $process : throw new \RuntimeException('The second process did not start.');
    }

    /** A JSON-LD request to the test API as `alice` with these permissions, comma-separated. */
    public static function request(string $method, string $uri, string $permissions, ?string $content = null): Request
    {
        return Request::create($uri, $method, server: [
            'HTTP_ACCEPT' => 'application/ld+json',
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => $permissions,
        ], content: $content);
    }

    /**
     * Returns once the process waits for a lock $connection holds. Read from
     * `pg_locks`, because `pg_stat_activity` does not change inside a
     * transaction.
     */
    public function waitUntilBlockedBy(Connection $connection): void
    {
        $this->waitFor(function () use ($connection): bool {
            if (!$this->isRunning()) {
                throw new \RuntimeException('The second process ended without waiting for a lock: '.$this->everything());
            }

            return self::blocksSomeone($connection);
        }, 'wait for a lock');
    }

    /** Whether someone waits for a lock $connection holds. */
    public static function blocksSomeone(Connection $connection): bool
    {
        return 0 < (int) $connection->fetchOne('SELECT COUNT(*) FROM pg_locks WHERE NOT granted AND pg_backend_pid() = ANY(pg_blocking_pids(pid))');
    }

    /**
     * Returns once the process holds the first lock of {@see self::LOCK_TWICE}.
     * It takes the second one when the test waits for the first.
     */
    public function waitUntilItHoldsALock(Connection $connection): void
    {
        $this->waitFor(function () use ($connection): bool {
            if (!$this->isRunning()) {
                throw new \RuntimeException('The second process ended without holding a lock: '.$this->everything());
            }

            return 0 < (int) $connection->fetchOne("SELECT COUNT(*) FROM pg_locks WHERE locktype = 'advisory' AND granted AND pid <> pg_backend_pid()");
        }, 'hold a lock');
    }

    /** @return array{error: ?string, open: bool, invalidations: int, status?: int, body?: array<mixed>|null} `status` and `body` are those of the answer to a request */
    public function result(): array
    {
        $this->waitFor(fn (): bool => !$this->isRunning(), 'end');
        $result = json_decode($this->read($this->output), true);
        if (!\is_array($result)) {
            throw new \RuntimeException('The second process failed: '.$this->everything());
        }

        return $result;
    }

    /** Ends the process if it still runs; to be called in any case. */
    public function stop(): void
    {
        if (\is_resource($this->process)) {
            proc_terminate($this->process, 9);
            proc_close($this->process);
        }
    }

    private function waitFor(\Closure $condition, string $what): void
    {
        $deadline = microtime(true) + self::TIMEOUT;
        while (!$condition()) {
            if (microtime(true) > $deadline) {
                throw new \RuntimeException(\sprintf('The second process did not %s within %d seconds: %s', $what, self::TIMEOUT, $this->everything()));
            }
            usleep(10_000);
        }
    }

    private function isRunning(): bool
    {
        return proc_get_status($this->process)['running'];
    }

    private function everything(): string
    {
        return $this->read($this->output).$this->read($this->errors);
    }

    /** @param resource $file */
    private function read($file): string
    {
        // The position is shared with the process, which may still write.
        return (string) file_get_contents(stream_get_meta_data($file)['uri']);
    }
}
