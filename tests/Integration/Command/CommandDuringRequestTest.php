<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-27 11:27:39 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration\Command;

use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ConsoleRuns;
use Dmstr\Collections\Tests\Kernel\ItemCommandRuns;
use Dmstr\Collections\Tests\Kernel\SplitOutput;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/** A command checks no permission, so none runs while a request is handled, as when a controller starts it. */
#[Group('database')]
final class CommandDuringRequestTest extends WebTestCase
{
    use ApiRequests;
    use ConsoleRuns;
    use ItemCommandRuns;
    use StoredCollections;

    private const string ID = '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5';

    /** Every command with a call that succeeds: arguments and standard input. `<token>` stands for the stored token of `news`. */
    private const array CALLS = [
        'collections:collections' => [[], ''],
        'collections:collections:create' => [[], '{"slug": "new", "name": "New"}'],
        'collections:collections:update' => [['slug' => 'news'], '{"name": "Other"}'],
        'collections:collections:delete' => [['slug' => 'empty'], ''],
        'collections:schema-versions' => [['slug' => 'news'], ''],
        'collections:schema-versions:create' => [['slug' => 'empty'], '{"schema": {"type": "object"}}'],
        'collections:schema-versions:replace' => [['slug' => 'news', 'version' => '2'], '{"draftToken": "<token>", "schema": {"type": "object"}}'],
        'collections:schema-versions:discard' => [['slug' => 'news', 'version' => '2', '--draft-token' => '<token>'], ''],
        'collections:schema-versions:publish' => [['slug' => 'news', 'version' => '2'], '{"draftToken": "<token>"}'],
        'collections:items' => [['slug' => 'news'], ''],
        'collections:items:create' => [['slug' => 'news'], '{"data": {}}'],
        'collections:items:replace' => [['slug' => 'news', 'id' => self::ID], '{"data": {"title": "New"}}'],
        'collections:items:delete' => [['slug' => 'news', 'id' => self::ID], ''],
        'collections:collection-items' => [['iri' => '/api/widgets/1'], ''],
    ];

    public function testNoCommandRunsWhileARequestIsHandled(): void
    {
        $this->collection('news', published: 1, draft: true);
        $this->collection('empty');
        $this->insertItem('news', self::ID);
        $token = $this->draftToken('news');
        $stored = $this->rows();
        $requests = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requests);

        foreach ($this->names() as $name) {
            [$arguments, $body] = self::CALLS[$name];
            [$arguments, $body] = [str_replace('<token>', $token, $arguments), str_replace('<token>', $token, $body)];

            $requests->push(new Request());
            foreach (['anonymous' => null, 'with every permission' => explode(',', self::EVERYTHING)] as $user => $permissions) {
                foreach (['table', 'json', 'unknown'] as $format) {
                    $this->assertDoesNotRun($name, $arguments + ['--format' => $format], $body, $permissions, $name.' '.$user.' '.$format);
                }
            }
            self::assertSame($stored, $this->rows(), $name);

            $requests->pop();
            [$exitCode, $output, $errors] = $this->command($name, $arguments, $body);
            self::assertSame([0, ''], [$exitCode, $errors], $name);
            self::assertNotSame('', $output, $name);
            $this->restore($stored);
        }
    }

    /** @param ?list<string> $permissions null without a login */
    private function assertDoesNotRun(string $name, array $arguments, string $body, ?array $permissions, string $message): void
    {
        $kernel = $this->client->getKernel();
        null === $permissions ? TestSecurity::logout($kernel) : TestSecurity::grant($kernel, ...$permissions);
        $input = self::input($arguments, '' === $body ? '{}' : $body);
        $output = new SplitOutput();
        try {
            $this->registered($name)->run($input, $output);
            self::fail($message);
        } catch (\LogicException $e) {
            // Not an exception of the console or of PHPUnit.
            self::assertSame(\LogicException::class, $e::class, $message);
            self::assertStringContainsString('while a request is handled', $e->getMessage(), $message);
        }
        self::assertSame(['', ''], [$output->fetch(), $output->fetchErrors()], $message);
        $stdin = $input->getStream();
        self::assertIsResource($stdin, $message);
        self::assertSame(0, ftell($stdin), $message.': the body was read');
    }

    /** @return non-empty-list<string> the registered commands of the bundle */
    private function names(): array
    {
        $loader = $this->client->getKernel()->getContainer()->get('console.command_loader');
        self::assertInstanceOf(CommandLoaderInterface::class, $loader);
        $names = array_values(array_filter($loader->getNames(), static fn (string $name): bool => str_starts_with($name, 'collections:')));
        self::assertEqualsCanonicalizing(array_keys(self::CALLS), $names, 'A new command needs a call here.');

        return $names;
    }
}
