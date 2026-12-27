<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:17:55 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Operation;

use ApiPlatform\Doctrine\Orm\Paginator;
use ApiPlatform\Metadata\Operation;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Filter\InvalidListParameterException;
use Dmstr\Collections\Filter\ListCriteria;
use Dmstr\Collections\Filter\ListCriteriaQuery;
use Dmstr\Collections\Filter\ListCriteriaReader;
use Dmstr\Collections\Item\AmbiguousItemIdException;
use Dmstr\Collections\Item\ItemIdPrefix;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\State\HttpRefusal;
use Dmstr\Collections\State\ItemBody;
use Dmstr\Collections\State\ItemRefusal;
use Dmstr\Collections\State\ItemStatusLoader;
use Dmstr\Collections\State\PaginatedQuery;
use Dmstr\Collections\State\VisibleCollections;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * What can be done with items, the same for every caller, with or without a
 * request. Changes go only through the {@see ItemWriter}. Refusals are the
 * exceptions of {@see HttpRefusal} and {@see ItemRefusal}. Every item that is
 * returned knows its status, except from {@see self::findReferenced()}.
 *
 * A collection the caller may not see ({@see VisibleCollections}: one without
 * a published version, or one whose read permission the caller lacks,
 * `collections:schema_write` or not) is the same as an unknown slug
 * everywhere. The collection to write to is taken from
 * {@see self::collectionForWrite()}. The permission to read or write items at
 * all is up to the caller.
 *
 * @internal
 */
final class ItemOperations
{
    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly VisibleCollections $collections,
        private readonly PaginatedQuery $paginatedQuery,
        private readonly ItemStatusLoader $statusLoader,
        private readonly ListCriteriaReader $criteriaReader,
        private readonly ItemWriter $writer,
    ) {
    }

    /**
     * The collection in which an item is created, changed or deleted; 404
     * when it is unknown or hidden. Decided before the id is looked up and
     * the body is read.
     *
     * @throws AccessDeniedException when the caller may see the collection, but not write its items
     */
    public function collectionForWrite(mixed $slug): ContentCollection
    {
        return $this->collections->findForItemWrite($slug) ?? throw HttpRefusal::notFound();
    }

    /**
     * The items of one collection, filtered and sorted by the fields of its
     * newest published schema ({@see ListCriteriaReader}), otherwise oldest
     * first. An unknown slug is 404 rather than an empty list, so a client
     * tells a missing collection from an empty one. A filter that cannot be
     * applied is 400, but only once the collection is known to be visible, so
     * it never tells of a hidden one.
     *
     * @param array<string, mixed> $context the key `filters` holds the parameters: filters, order, `refersTo` and paging
     *
     * @return Paginator<Item>|list<Item>
     */
    public function list(mixed $slug, Operation $operation, array $context = []): Paginator|array
    {
        $collection = $this->collections->findForItems($slug) ?? throw HttpRefusal::notFound();
        $criteria = self::criteria(fn (): ListCriteria => $this->criteriaReader->read($collection, $context['filters'] ?? []));

        return $this->page(
            $this->query()->where('i.collection = :collection')->setParameter('collection', $collection),
            $criteria,
            $operation,
            $context,
        );
    }

    /**
     * The items of every collection that refer to the IRI in `refersTo`,
     * which is required (400), oldest first. Items of hidden collections are
     * neither listed nor counted.
     *
     * @param array<string, mixed> $context the key `filters` holds the parameters: `refersTo` and paging
     *
     * @return Paginator<Item>|list<Item>
     */
    public function listReferring(Operation $operation, array $context = []): Paginator|array
    {
        $criteria = self::criteria(fn (): ListCriteria => $this->criteriaReader->readAcrossCollections($context['filters'] ?? []));

        // The IRI of an item needs the slug, which would cost a query per collection.
        return $this->page($this->query()->addSelect('c'), $criteria, $operation, $context);
    }

    /**
     * The item by its complete or shortened id ({@see ItemIdPrefix}), or null
     * (a 404) when the collection is unknown or hidden or has no such item.
     * When several items start with the id, it is 409. The query includes
     * what the caller may see, so a hidden collection never answers 409.
     */
    public function find(mixed $slug, string $id): ?Item
    {
        $item = ItemRefusal::translate(fn (): ?Item => $this->item($slug, $id));
        if (null !== $item) {
            $this->statusLoader->load([$item]);
        }

        return $item;
    }

    /**
     * The item an IRI names, or null. Only the complete UUID with hyphens
     * counts: an IRI names one item for good, a shortened id may name another
     * one tomorrow. The status of the item is not loaded, a reference does
     * not depend on it.
     */
    public function findReferenced(mixed $slug, string $id): ?Item
    {
        // Only the complete spelling with hyphens has this length.
        return 36 === \strlen($id) ? $this->item($slug, $id) : null;
    }

    /**
     * Creates an item from a body `{"data": {...}}` ({@see ItemBody}).
     *
     * @param \Closure(): resource $body
     */
    public function create(ContentCollection $collection, \Closure $body): Item
    {
        $data = ItemBody::fromStream($body());
        $item = ItemRefusal::translate(fn (): Item => $this->writer->create($collection, $data));
        $this->statusLoader->load([$item]);

        return $item;
    }

    /**
     * Replaces the data of an item with that of a body `{"data": {...}}`. The
     * id decides first, complete or shortened: 404 when the collection has no
     * such item, 409 when several items match. Only then $body is opened.
     *
     * @param \Closure(): resource $body
     */
    public function replace(ContentCollection $collection, string $id, \Closure $body): Item
    {
        return ItemRefusal::translate(function () use ($collection, $id, $body): Item {
            $id = $this->writer->resolve($collection, $id)->toRfc4122();
            $item = $this->writer->replace($collection, $id, ItemBody::fromStream($body()));
            $this->statusLoader->load([$item]);

            return $item;
        });
    }

    /** Deletes the item with this complete or shortened id, refused as in {@see self::replace()}. */
    public function delete(ContentCollection $collection, string $id): void
    {
        ItemRefusal::translate(fn () => $this->writer->delete($collection, $id));
    }

    /** @throws AmbiguousItemIdException when several visible items of the collection start with $id */
    private function item(mixed $slug, string $id): ?Item
    {
        $prefix = ItemIdPrefix::tryParse($id);
        if (null === $prefix || !VisibleCollections::isSlug($slug)) {
            return null;
        }

        $queryBuilder = $this->query()
            ->addSelect('c')
            ->where('i.id BETWEEN :lower AND :upper')
            ->andWhere('c.slug = :slug')
            ->setParameter('lower', $prefix->lower, UuidType::NAME)
            ->setParameter('upper', $prefix->upper, UuidType::NAME)
            ->setParameter('slug', $slug)
            ->setMaxResults(2);
        $items = $this->collections->restrictForItems($queryBuilder, 'c')->getQuery()->getResult();
        if (\count($items) > 1) {
            throw new AmbiguousItemIdException();
        }

        return $items[0] ?? null;
    }

    /** @param \Closure(): ListCriteria $read */
    private static function criteria(\Closure $read): ListCriteria
    {
        try {
            return $read();
        } catch (InvalidListParameterException $e) {
            throw new BadRequestHttpException($e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return Paginator<Item>|list<Item>
     */
    private function page(QueryBuilder $queryBuilder, ListCriteria $criteria, Operation $operation, array $context): Paginator|array
    {
        ListCriteriaQuery::apply($queryBuilder, $criteria, 'i');
        // UUID v7 ids sort by creation time; last, they make every order unique.
        $queryBuilder->addOrderBy('i.id', 'ASC');

        $page = $this->paginatedQuery->run($this->collections->restrictForItems($queryBuilder, 'c'), $operation, $context);
        $this->statusLoader->load($page);

        return $page;
    }

    /** Items (alias `i`) with their schema version (`v`), joined with their collection (`c`). */
    private function query(): QueryBuilder
    {
        $entityManager = $this->registry->getManagerForClass(Item::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('No Doctrine ORM entity manager manages '.Item::class.'.');
        }

        return $entityManager->createQueryBuilder()
            ->select('i', 'v')
            ->from(Item::class, 'i')
            ->join('i.collection', 'c')
            ->join('i.schemaVersion', 'v');
    }
}
