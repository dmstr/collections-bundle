<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 13:11:10 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

/**
 * What the tests of the item commands share: the kernel, collections with a
 * schema as text, items saved by the command itself, and the comparison of a
 * successful call with REST. For tests with {@see ApiRequests},
 * {@see ConsoleRuns} and {@see StoredCollections}.
 */
trait ItemCommandRuns
{
    protected function setUp(): void
    {
        $this->boot('test');
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    private function boot(string $environment): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient(['environment' => $environment]);
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
    }

    /** A collection whose published versions have these schemas, as text, so that `{}` and names of digits stay as written. */
    private function published(string $slug, string ...$schemas): void
    {
        $this->collection($slug, published: \count($schemas));
        foreach ($schemas as $index => $schema) {
            $this->schema($slug, $index + 1, $schema);
        }
    }

    /** Publishes $schema as the next version $number of a collection that has items already. */
    private function publishNext(string $slug, int $number, string $schema): void
    {
        self::assertSame(0, $this->command('collections:schema-versions:create', ['slug' => $slug], '{"schema": '.$schema.'}')[0]);
        [$exitCode, , $errors] = $this->command('collections:schema-versions:publish', ['slug' => $slug, 'version' => (string) $number], (string) json_encode(['draftToken' => $this->draftToken($slug)]));
        self::assertSame([0, ''], [$exitCode, $errors]);
    }

    private function schema(string $slug, int $number, string $schema): void
    {
        self::assertSame(1, TestDatabase::connection($this->client->getKernel())->executeStatement(
            'UPDATE collections_schema_version SET schema = CAST(? AS json) WHERE version = ? AND collection_id = (SELECT id FROM collections_collection WHERE slug = ?)',
            [$schema, $number, $slug],
        ));
        $this->entityManager()->clear();
    }

    /** Creates an item with the command and returns its IRI. */
    private function item(string $slug, string $data = '{}'): string
    {
        [$exitCode, $output, $errors] = $this->command('collections:items:create', ['slug' => $slug, '--format' => 'json'], '{"data": '.$data.'}');
        self::assertSame([0, ''], [$exitCode, $errors]);
        // Otherwise a request would get the object as it was saved, not as it is stored.
        $this->entityManager()->clear();

        return '/api/collections/'.$slug.'/items/'.json_decode($output, true)['id'];
    }

    /**
     * Sends the request and runs the command from the same stored rows: the
     * same bytes and the same rows afterwards. Then the same as table. The
     * rows are back as before at the end.
     *
     * @param array{string, string, 2?: ?string} $request
     * @param array<array-key, mixed>            $arguments
     */
    private function assertSameAnswer(int $status, array $request, string $command, array $arguments, string $message = ''): void
    {
        $stored = $this->rows();
        [$restStatus, $answer] = $this->rest(...$request);
        self::assertSame($status, $restStatus, $message.$answer);
        $expected = '' === $answer ? '' : $answer."\n";
        $changed = $this->rows();

        $this->restore($stored);
        [$exitCode, $output, $errors] = $this->command($command, $arguments + ['--format' => 'json']);
        self::assertSame([0, ''], [$exitCode, $errors], $message);
        self::assertSame(self::withoutNew($expected, $stored), self::withoutNew($output, $stored), $message);
        self::assertSame(self::comparable($changed, $stored), self::comparable($this->rows(), $stored), $message);

        $this->restore($stored);
        [$exitCode, $output, $errors] = $this->command($command, $arguments);
        self::assertSame([0, ''], [$exitCode, $errors], $message);
        self::assertNotSame('', trim($output), $message);
        self::assertSame(self::comparable($changed, $stored), self::comparable($this->rows(), $stored), $message);
        $this->restore($stored);
    }

    /**
     * @param array<string, list<array<string, mixed>>> $rows
     * @param array<string, list<array<string, mixed>>> $stored
     *
     * @return array<string, list<string>>
     */
    private static function comparable(array $rows, array $stored): array
    {
        return array_map(static function (array $tableRows) use ($stored): array {
            $texts = array_map(static fn (array $row): string => self::withoutNew(json_encode($row, \JSON_THROW_ON_ERROR), $stored), $tableRows);
            sort($texts);

            return $texts;
        }, $rows);
    }

    /** $text without the ids that are not in $stored and every time but the one of {@see StoredCollections::insertItem()}, which differ with every call. */
    private static function withoutNew(string $text, array $stored): string
    {
        $known = json_encode($stored, \JSON_THROW_ON_ERROR);

        return (string) preg_replace_callback(
            '/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}|(?!2026-01-01)\d{4}-\d\d-\d\d \d\d:\d\d:\d\d(?:\.\d+)?\+\d\d/',
            static fn (array $match): string => 36 === \strlen($match[0]) && str_contains($known, $match[0]) ? $match[0] : '<new>',
            $text,
        );
    }
}
