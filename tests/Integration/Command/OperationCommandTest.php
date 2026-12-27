<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:54:15 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration\Command;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\State\Pagination\Pagination;
use Dmstr\Collections\Command\CommandRunner;
use Dmstr\Collections\Command\OperationCommand;
use Dmstr\Collections\Command\ResourcePrinter;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Security\TrustedRun;
use Dmstr\Collections\Tests\Kernel\SplitOutput;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Serializer\Serializer;

/** What the base offers to every command, without a database. */
final class OperationCommandTest extends KernelTestCase
{
    /** Further parameters reach the operation as filters, the paging counts more, and an entry can get fields in front. */
    public function testListWithParametersAndExtraFields(): void
    {
        $received = null;
        $command = $this->perform(static function (InputInterface $input, ResourcePrinter $printer) use (&$received): void {
            $printer->list(
                ContentCollection::class,
                ContentCollection::OPERATION_LIST,
                static function (Operation $operation, array $context) use (&$received): array {
                    $received = [$operation->getName(), $context];

                    return [new ContentCollection('news', 'News')];
                },
                ['title' => 'a', '0' => 'b', 'page' => '7', 'order' => ['title' => 'desc']],
                extra: static fn (ContentCollection $collection): array => ['iri' => '/c/'.$collection->getSlug()],
            );
        });

        self::assertSame(0, $command->run(new ArrayInput(['--page' => '2', '--format' => 'json']), $output = new SplitOutput()));
        self::assertSame([ContentCollection::OPERATION_LIST, ['filters' => ['title' => 'a', 0 => 'b', 'page' => '2', 'order' => ['title' => 'desc']]]], $received);
        // The serializer knows another trusted run than this command, so it leaves out the fields with a permission.
        self::assertSame('{"entries":[{"iri":"\/c\/news","slug":"news"}],"total":1,"page":null,"pageSize":null}'."\n", $output->fetch());

        self::assertSame(0, $command->run(new ArrayInput([]), $output = new SplitOutput()));
        self::assertMatchesRegularExpression('#^\| iri +\| slug .*\n.*\n\| /c/news +\| news #m', $output->fetch());
    }

    /** An exception of the console while the command works says nothing about its arguments. */
    public function testExceptionOfTheConsoleWhileWorkingPassesThrough(): void
    {
        $command = $this->perform(static fn () => throw new RuntimeException('failed'));
        // The first run must not decide about the second.
        self::assertSame(2, $command->run(new ArrayInput(['--unknown' => '1']), new SplitOutput()));

        $this->expectExceptionObject(new RuntimeException('failed'));
        $command->run(new ArrayInput([]), new SplitOutput());
    }

    private function perform(\Closure $perform): OperationCommand
    {
        self::bootKernel();
        $serializer = self::getContainer()->get('serializer');
        $metadata = self::getContainer()->get('api_platform.metadata.resource.metadata_collection_factory');
        $pagination = self::getContainer()->get('api_platform.pagination');
        \assert($serializer instanceof Serializer && $metadata instanceof ResourceMetadataCollectionFactoryInterface && $pagination instanceof Pagination);

        return new class(new CommandRunner(new TrustedRun(new RequestStack()), $serializer, $metadata, $pagination), $perform) extends OperationCommand {
            public function __construct(CommandRunner $runner, private readonly \Closure $perform)
            {
                parent::__construct($runner);
            }

            protected function configure(): void
            {
                $this->setName('test');
                ResourcePrinter::configurePaging($this);
                parent::configure();
            }

            protected function perform(InputInterface $input, ResourcePrinter $printer): void
            {
                ($this->perform)($input, $printer);
            }
        };
    }
}
