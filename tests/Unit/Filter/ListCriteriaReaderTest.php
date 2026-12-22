<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:19:47 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Filter;

use ApiPlatform\State\Pagination\Pagination;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Filter\CollectionFilterFields;
use Dmstr\Collections\Filter\FilterFieldReader;
use Dmstr\Collections\Filter\ListCriteriaReader;
use Dmstr\Collections\Filter\ReservedParameterNames;
use Dmstr\Collections\Schema\PublishedSchemaVersions;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;

/** What the parameters mean is tested over HTTP in {@see \Dmstr\Collections\Tests\Integration\JsonbFilterTest}. */
final class ListCriteriaReaderTest extends TestCase
{
    public function testPagingAloneDoesNotReadTheSchema(): void
    {
        $registry = $this->createMock(ManagerRegistry::class);
        $registry->expects(self::never())->method('getManagerForClass');
        $names = new ReservedParameterNames(new Pagination(['page_parameter_name' => '1']));
        $reader = new ListCriteriaReader(
            new CollectionFilterFields(new PublishedSchemaVersions($registry), new FilterFieldReader($names)),
            $names,
        );

        foreach ([[], [1 => '2', 'itemsPerPage' => '5', 'pagination' => 'true', 'partial' => ['x']]] as $parameters) {
            $criteria = $reader->read(new ContentCollection('articles', 'Articles'), $parameters);
            self::assertSame([[], []], [$criteria->filters, $criteria->orders]);
        }
    }
}
