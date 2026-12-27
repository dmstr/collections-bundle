<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:50:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\PaginatorInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Serializer\Encoder\EncoderInterface;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Writes the result of one run of a command, as table or as JSON. Both show
 * the fields REST answers with, because they come from the same serializer
 * with the context of the operation; the JSON of an object has the same bytes
 * as the answer in `application/json`.
 *
 * That includes characters JSON does not have to escape: DEL and C1 control
 * characters are left in the JSON as REST has them. Tables show them
 * ({@see TerminalText}).
 *
 * @internal
 */
final readonly class ResourcePrinter
{
    private const string FORMAT = 'format';
    private const string TABLE = 'table';
    private const string JSON = 'json';
    private const string PAGE = 'page';
    private const string PAGE_SIZE = 'page-size';

    /** Longest object or array in a cell of a list; tables of one object show it completely. */
    private const int MAX_CELL_WIDTH = 100;

    private const int READABLE_JSON = \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE;

    private bool $json;

    /** @throws InvalidInputException when the format is unknown */
    public function __construct(
        private NormalizerInterface&EncoderInterface $serializer,
        private ResourceMetadataCollectionFactoryInterface $metadata,
        private Pagination $pagination,
        private InputInterface $input,
        private OutputInterface $output,
    ) {
        $this->json = match ($input->getOption(self::FORMAT)) {
            self::TABLE => false,
            self::JSON => true,
            default => throw new InvalidInputException('The format must be "table" or "json".'),
        };
    }

    public static function configureFormat(Command $command): void
    {
        $command->addOption(self::FORMAT, null, InputOption::VALUE_REQUIRED, 'Output format: table or json', self::TABLE, [self::TABLE, self::JSON]);
    }

    public static function isJson(InputInterface $input): bool
    {
        return self::JSON === $input->getOption(self::FORMAT);
    }

    /** For a command that calls {@see self::list()}. */
    public static function configurePaging(Command $command): void
    {
        $command
            ->addOption(self::PAGE, null, InputOption::VALUE_REQUIRED, 'Page of the list, starting at 1')
            ->addOption(self::PAGE_SIZE, null, InputOption::VALUE_REQUIRED, 'Entries per page of the list, if the application allows to choose it')
            ->setHelp($command->getHelp().<<<'HELP'


                As JSON, a list is an object with <info>entries</info>, <info>total</info> (of all pages), <info>page</info> and <info>pageSize</info>, the actual one. Both are null when the application does not divide lists into pages.
                HELP);
    }

    /**
     * @param class-string         $class        the resource, which $object may be a proxy of
     * @param array<string, mixed> $uriVariables
     */
    public function object(string $class, string $operationName, object $object, array $uriVariables = []): void
    {
        $context = $this->context($class, $this->operation($class, $operationName), $uriVariables);
        $fields = $this->normalize($object, $context);
        if ($this->json) {
            $this->writeJson($fields, $context);

            return;
        }

        $rows = [];
        $blocks = [];
        foreach ($fields as $name => $value) {
            if (null === $value || \is_scalar($value)) {
                $rows[] = [TerminalText::line((string) $name), self::cell($value)];
            } else {
                $blocks[$name] = json_encode($value, self::READABLE_JSON | \JSON_PRETTY_PRINT);
            }
        }
        (new Table($this->output))->setHeaders(['Field', 'Value'])->setRows($rows)->render();
        foreach ($blocks as $name => $json) {
            $this->output->writeln(['', TerminalText::line($name.':'), ...array_map(TerminalText::line(...), explode("\n", $json))]);
        }
    }

    /**
     * Reads and writes one page of a list. The options of the paging get the
     * parameter names the host has given them, and count more than
     * $parameters.
     *
     * @template T of object
     *
     * @param class-string<T>                                                $class
     * @param \Closure(Operation, array<string, mixed>): iterable<T>         $read         gets the operation and the context, whose key `filters` holds the parameters
     * @param array<array-key, mixed>                                        $parameters   further ones of the list, named as in the query of REST
     * @param array<string, mixed>                                           $uriVariables
     * @param (\Closure(T): array<string, string>)|null                      $extra        fields an entry gets in front of its own
     */
    public function list(string $class, string $operationName, \Closure $read, array $parameters = [], array $uriVariables = [], ?\Closure $extra = null): void
    {
        $names = $this->pagination->getOptions();
        foreach ([self::PAGE => 'page_parameter_name', self::PAGE_SIZE => 'items_per_page_parameter_name'] as $option => $name) {
            if (null !== $value = $this->input->getOption($option)) {
                $parameters[$names[$name]] = $value;
            }
        }

        $operation = $this->operation($class, $operationName);
        try {
            $page = $read($operation, ['filters' => $parameters]);
        } catch (InvalidArgumentException $e) {
            // API Platform's refusal of a page or page size, a 400 over REST.
            throw new BadRequestHttpException($e->getMessage(), $e);
        }

        $context = $this->context($class, $operation, $uriVariables);
        $entries = [];
        foreach ($page as $object) {
            $entries[] = (null !== $extra ? $extra($object) : []) + $this->normalize($object, $context);
        }
        $paged = $page instanceof PaginatorInterface;
        $total = $paged ? (int) $page->getTotalItems() : \count($entries);
        $number = $paged ? (int) $page->getCurrentPage() : null;
        $size = $paged ? (int) $page->getItemsPerPage() : null;

        if ($this->json) {
            $this->writeJson(['entries' => $entries, 'total' => $total, 'page' => $number, 'pageSize' => $size], $context);

            return;
        }

        if ([] !== $entries) {
            $this->writeTable($entries);
        }
        $this->output->writeln($paged ? \sprintf('Page %d with up to %d entries, %d in total.', $number, $size, $total) : \sprintf('%d in total.', $total));
    }

    /** For an operation without an answer: $message in a table's place, nothing as JSON. */
    public function done(string $message): void
    {
        if (!$this->json) {
            $this->output->writeln(TerminalText::line($message));
        }
    }

    /** @param class-string $class */
    private function operation(string $class, string $name): Operation
    {
        return $this->metadata->create($class)->getOperation($name);
    }

    /**
     * What REST gives the serializer, as far as it does not come from a request.
     *
     * @param class-string         $class
     * @param array<string, mixed> $uriVariables
     *
     * @return array<string, mixed>
     */
    private function context(string $class, Operation $operation, array $uriVariables): array
    {
        return [
            'operation' => $operation,
            'operation_name' => $operation->getName(),
            'resource_class' => $class,
            'uri_variables' => $uriVariables,
            AbstractObjectNormalizer::EXCLUDE_FROM_CACHE_KEY => ['operation'],
        ] + ($operation->getNormalizationContext() ?? []) + ['skip_null_values' => true];
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<array-key, mixed>
     */
    private function normalize(object $object, array $context): array
    {
        $fields = $this->serializer->normalize($object, self::JSON, $context);

        return \is_array($fields) ? $fields : throw new \LogicException('A resource must be normalized to an array.');
    }

    /**
     * @param array<array-key, mixed> $value
     * @param array<string, mixed>    $context
     */
    private function writeJson(array $value, array $context): void
    {
        // Raw, otherwise the console would take `<info>` in the data for a tag.
        $this->output->writeln($this->serializer->encode($value, self::JSON, $context), OutputInterface::OUTPUT_RAW);
    }

    /** @param non-empty-list<array<array-key, mixed>> $entries which may lack fields others have */
    private function writeTable(array $entries): void
    {
        $names = array_keys(array_replace(...$entries));
        $table = (new Table($this->output))->setHeaders(array_map(static fn (int|string $name): string => TerminalText::line((string) $name), $names));
        foreach ($entries as $entry) {
            $table->addRow(array_map(static fn (int|string $name): string => self::cell($entry[$name] ?? null), $names));
        }
        $table->render();
    }

    private static function cell(mixed $value): string
    {
        return TerminalText::line(match (true) {
            null === $value => '',
            \is_string($value) => $value,
            default => mb_strimwidth(json_encode($value, self::READABLE_JSON), 0, self::MAX_CELL_WIDTH, '…', 'UTF-8'),
        });
    }
}
