<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:19:47 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Filter;

use ApiPlatform\State\Pagination\Pagination;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Filter\CollectionFilterFields;
use Dmstr\Collections\Filter\FilterFieldReader;
use Dmstr\Collections\Filter\InvalidListParameterException;
use Dmstr\Collections\Filter\ListCriteriaReader;
use Dmstr\Collections\Filter\ReservedParameterNames;
use Dmstr\Collections\Schema\PublishedSchemaVersions;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;

/** What the parameters mean is tested over HTTP in {@see \Dmstr\Collections\Tests\Integration\JsonbFilterTest} and {@see \Dmstr\Collections\Tests\Integration\RefersToApiTest}. */
final class ListCriteriaReaderTest extends TestCase
{
    public function testPagingAndReferencesDoNotReadTheSchema(): void
    {
        $reader = $this->readerWithoutSchema('1');

        foreach ([[], [1 => '2', 'itemsPerPage' => '5', 'pagination' => 'true', 'partial' => ['x']]] as $parameters) {
            $criteria = $reader->read(new ContentCollection('articles', 'Articles'), $parameters);
            self::assertSame([[], [], null], [$criteria->filters, $criteria->orders, $criteria->refersTo]);
        }

        $criteria = $reader->read(new ContentCollection('articles', 'Articles'), [1 => '2', 'refersTo' => '/api/widgets/1']);
        self::assertSame([[], [], '/api/widgets/1'], [$criteria->filters, $criteria->orders, $criteria->refersTo]);
    }

    public function testListOverAllCollectionsHasNoFields(): void
    {
        $criteria = $this->readerWithoutSchema('page')->readAcrossCollections(['title' => 'x', 'order' => ['title' => 'up'], 'refersTo' => '/api/widgets/1']);

        self::assertSame([[], [], '/api/widgets/1'], [$criteria->filters, $criteria->orders, $criteria->refersTo]);
    }

    /** The host named a parameter of its pagination like that, so it means paging. */
    public function testPagingWinsTheName(): void
    {
        $reader = $this->readerWithoutSchema('refersTo');

        self::assertNull($reader->read(new ContentCollection('articles', 'Articles'), ['refersTo' => '2'])->refersTo);
        $this->expectExceptionObject(new InvalidListParameterException('The parameter "refersTo" is required.'));
        $reader->readAcrossCollections(['refersTo' => '/api/widgets/1']);
    }

    /** A reader that fails when it reads a schema. */
    private function readerWithoutSchema(string $pageParameter): ListCriteriaReader
    {
        $registry = $this->createMock(ManagerRegistry::class);
        $registry->expects(self::never())->method('getManagerForClass');
        $names = new ReservedParameterNames(new Pagination(['page_parameter_name' => $pageParameter]));

        return new ListCriteriaReader(
            new CollectionFilterFields(new PublishedSchemaVersions($registry), new FilterFieldReader($names)),
            $names,
        );
    }
}
