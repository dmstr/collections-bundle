<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:02:57 UTC

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Doctrine\Orm\Paginator;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Filter\InvalidListParameterException;
use Dmstr\Collections\Filter\ListCriteriaQuery;
use Dmstr\Collections\Filter\ListCriteriaReader;
use Dmstr\Collections\Item\AmbiguousItemIdException;
use Dmstr\Collections\Item\ItemIdPrefix;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Reads items below the slug of their collection. A collection the caller
 * may not see ({@see VisibleCollections}: one without a published version,
 * or one whose read permission the caller lacks, `collections:schema_write`
 * or not) is the same as an unknown slug on every path. References to items
 * are resolved through this provider too, so an item the caller may not read
 * is no valid target.
 *
 * - Item (`GET /collections/{slug}/items/{id}`): loads the item by slug and
 *   id together in one query, so an id under a foreign slug, an unknown slug
 *   or a text that is no id finds nothing (null, i.e. 404 over HTTP and
 *   `ItemNotFoundException` in the IRI converter). A request may shorten the
 *   id ({@see ItemIdPrefix}); when several items start with it, the answer is
 *   409. The query includes what the caller may see, so a hidden collection
 *   never answers 409. Without a request (the IRI converter, and so every
 *   reference) only the complete UUID with hyphens counts: an IRI names one
 *   item for good, a shortened id may name another one tomorrow.
 * - Collection (`GET /collections/{slug}/items`): the items of that
 *   collection, filtered and sorted by the fields of its newest published
 *   schema ({@see ListCriteriaReader}), otherwise oldest first, paginated as
 *   API Platform's pagination options say. An unknown slug is 404 rather
 *   than an empty list, so a client tells a missing collection from an empty
 *   one. A filter that cannot be applied is 400, but only once the collection
 *   is known to be visible, so it never tells of a hidden one.
 * - Collection without a slug (`GET /collection-items`): the items of every
 *   collection that refer to the IRI in `refersTo`, which is required (400),
 *   oldest first. Items of hidden collections are neither listed nor counted.
 * - Every other method: API Platform reads before it writes when the URI has
 *   variables, so this returns the collection of the slug (404 when unknown
 *   or hidden) for {@see ItemCreateProcessor} and {@see ItemChangeProcessor}.
 *   When the caller may see it but lacks its write permission, it is 403 with
 *   the same answer as without `collections:item_write`. Both are told before
 *   the id is looked up and the body is read.
 *
 * @implements ProviderInterface<Item|ContentCollection>
 */
final class ItemProvider implements ProviderInterface
{
    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly VisibleCollections $collections,
        private readonly PaginatedQuery $paginatedQuery,
        private readonly ItemStatusLoader $statusLoader,
        private readonly ListCriteriaReader $criteriaReader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $slug = $uriVariables['slug'] ?? null;

        // Whatever is not GET writes: a method added later must not get past the write permission.
        if ($operation instanceof HttpOperation && HttpOperation::METHOD_GET !== $operation->getMethod()) {
            return $this->collections->findForItemWrite($slug) ?? throw HttpRefusal::notFound();
        }

        if ($operation instanceof CollectionOperationInterface) {
            $collection = Item::OPERATION_REFERENCE_LIST === $operation->getName()
                ? null
                : $this->collections->findForItems($slug) ?? throw HttpRefusal::notFound();
            $page = $this->list($collection, $operation, $context);
            $this->statusLoader->load($page);

            return $page;
        }

        $id = (string) ($uriVariables['id'] ?? '');
        if (!($context['request'] ?? null) instanceof Request) {
            // Only the complete spelling with hyphens has this length.
            return 36 === \strlen($id) ? $this->item($slug, $id) : null;
        }

        $item = ItemRefusal::translate(fn (): ?Item => $this->item($slug, $id));
        if (null !== $item) {
            $this->statusLoader->load([$item]);
        }

        return $item;
    }

    /** @throws AmbiguousItemIdException when several visible items of the collection start with $id */
    private function item(mixed $slug, string $id): ?Item
    {
        $prefix = ItemIdPrefix::tryParse($id);
        if (null === $prefix || !VisibleCollections::isSlug($slug)) {
            return null;
        }

        $queryBuilder = $this->entityManager()->createQueryBuilder()
            ->select('i', 'c', 'v')
            ->from(Item::class, 'i')
            ->join('i.collection', 'c')
            ->join('i.schemaVersion', 'v')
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

    /**
     * @param ContentCollection|null $collection null for the items of all collections that refer to an IRI
     * @param array<string, mixed>   $context
     *
     * @return Paginator<Item>|list<Item>
     */
    private function list(?ContentCollection $collection, Operation $operation, array $context): Paginator|array
    {
        try {
            $parameters = $context['filters'] ?? [];
            $criteria = null === $collection
                ? $this->criteriaReader->readAcrossCollections($parameters)
                : $this->criteriaReader->read($collection, $parameters);
        } catch (InvalidListParameterException $e) {
            throw new BadRequestHttpException($e->getMessage());
        }

        $queryBuilder = $this->entityManager()->createQueryBuilder()
            ->select('i', 'v')
            ->from(Item::class, 'i')
            ->join('i.collection', 'c')
            ->join('i.schemaVersion', 'v');
        if (null === $collection) {
            // The IRI of an item needs the slug, which would cost a query per collection.
            $queryBuilder->addSelect('c');
        } else {
            $queryBuilder->where('i.collection = :collection')->setParameter('collection', $collection);
        }
        ListCriteriaQuery::apply($queryBuilder, $criteria, 'i');
        // UUID v7 ids sort by creation time; last, they make every order unique.
        $queryBuilder->addOrderBy('i.id', 'ASC');

        return $this->paginatedQuery->run($this->collections->restrictForItems($queryBuilder, 'c'), $operation, $context);
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(Item::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('No Doctrine ORM entity manager manages '.Item::class.'.');
        }

        return $entityManager;
    }
}
