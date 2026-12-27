<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 13:07:59 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Util\RequestParser;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Operation\ItemOperations;
use Dmstr\Collections\State\HttpRefusal;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/** @internal */
#[AsCommand('collections:items', 'Lists the items of a collection of structured content, or shows one')]
final class ItemsCommand extends OperationCommand
{
    private const string FILTER = 'filter';

    public function __construct(CommandRunner $runner, private readonly ItemOperations $operations)
    {
        parent::__construct($runner);
    }

    protected function configure(): void
    {
        $this
            ->addArgument('slug', InputArgument::REQUIRED, 'The collection')
            ->addArgument('id', InputArgument::OPTIONAL, 'Id of the item to show, or its first 8 or more hexadecimal digits')
            ->addOption(self::FILTER, null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Parameter of the list as in the URL of REST: a filter, order[<field>] or refersTo')
            ->setHelp(<<<'HELP'
                Without an id, <info>%command.name%</info> lists the items, the oldest first. With one, the options of the list have no effect.

                <info>--filter</info> takes one query parameter of the REST operation, not URL-encoded, and can be repeated. The name ends at the first <info>=</info>, the rest is the value:

                  <info>%command.full_name% products --filter='title[contains]=chair' --filter='price[lte]=50'</info>
                  <info>%command.full_name% products --filter='size[]=s' --filter='size[]=m' --filter='order[price]=desc'</info>
                  <info>%command.full_name% products --filter='refersTo=/api/widgets/7'</info>

                As over REST, a parameter that names no field to filter or sort by is ignored, and of the same name given twice the last one counts. <info>--page</info> and <info>--page-size</info> count more than a paging parameter given as filter.
                HELP);
        ResourcePrinter::configurePaging($this);
        parent::configure();
    }

    protected function perform(InputInterface $input, ResourcePrinter $printer): void
    {
        ['slug' => $slug, 'id' => $id] = $input->getArguments();
        if (null === $id) {
            $printer->list(
                Item::class,
                Item::OPERATION_LIST,
                fn (Operation $operation, array $context) => $this->operations->list($slug, $operation, $context),
                self::parameters($input->getOption(self::FILTER)),
                ['slug' => $slug],
            );

            return;
        }

        $item = $this->operations->find($slug, $id) ?? throw HttpRefusal::notFound();
        $printer->object(Item::class, Item::OPERATION_GET, $item, ['slug' => $slug, 'id' => $id]);
    }

    /**
     * Read by the parser REST uses, from a query string in the form REST
     * gives it, so that every name and every repetition means the same.
     *
     * @param list<string> $filters
     *
     * @return array<array-key, mixed>
     *
     * @throws InvalidInputException when one has no value
     */
    private static function parameters(array $filters): array
    {
        return RequestParser::parseRequestParams(implode('&', array_map(static function (string $filter): string {
            [$name, $value] = explode('=', $filter, 2) + [1 => null];
            if (null === $value) {
                throw new InvalidInputException(\sprintf('The filter "%s" has no value, which follows the name after "=".', $filter));
            }

            return rawurlencode($name).'='.rawurlencode($value);
        }, $filters)));
    }
}
