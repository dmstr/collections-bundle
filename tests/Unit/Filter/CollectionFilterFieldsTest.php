<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:06:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Filter;

use ApiPlatform\State\Pagination\Pagination;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Filter\CollectionFilterFields;
use Dmstr\Collections\Filter\FilterFieldReader;
use Dmstr\Collections\Filter\FilterFields;
use Dmstr\Collections\Filter\ReservedParameterNames;
use Dmstr\Collections\Schema\PublishedSchemaVersions;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;

final class CollectionFilterFieldsTest extends TestCase
{
    public function testFieldsOfThePublishedVersion(): void
    {
        $collection = new ContentCollection('articles', 'Articles');
        $version = new SchemaVersion($collection, 1, ['properties' => ['title' => ['type' => 'string']]]);

        $fields = $this->fieldsFor($collection, $version);

        self::assertCount(1, $fields);
        self::assertNotNull($fields->get('title'));
    }

    public function testNoFieldsWithoutAPublishedVersion(): void
    {
        self::assertCount(0, $this->fieldsFor(new ContentCollection('articles', 'Articles'), null));
    }

    public function testNoFieldsWhenTheStoredSchemaCannotBeRead(): void
    {
        $collection = new ContentCollection('articles', 'Articles');

        self::assertCount(0, $this->fieldsFor($collection, new SchemaVersion($collection, 1, [true])));
        // PHP objects cannot have a property whose name starts with a null byte.
        self::assertCount(0, $this->fieldsFor($collection, new SchemaVersion($collection, 1, ['properties' => ["\0a" => true]])));
    }

    /** The service on a database whose newest published version is $version. */
    private function fieldsFor(ContentCollection $collection, ?SchemaVersion $version): FilterFields
    {
        $query = $this->createStub(Query::class);
        $query->method('getOneOrNullResult')->willReturn($version);
        $queryBuilder = $this->createStub(QueryBuilder::class);
        foreach (['select', 'from', 'where', 'andWhere', 'orderBy', 'setMaxResults', 'setParameter'] as $method) {
            $queryBuilder->method($method)->willReturnSelf();
        }
        $queryBuilder->method('getQuery')->willReturn($query);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('createQueryBuilder')->willReturn($queryBuilder);
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($entityManager);

        return (new CollectionFilterFields(
            new PublishedSchemaVersions($registry),
            new FilterFieldReader(new ReservedParameterNames(new Pagination())),
        ))->for($collection);
    }
}
