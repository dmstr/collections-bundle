<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:02:57 UTC

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Doctrine\Orm\Paginator;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\ProviderInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator as DoctrinePaginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * Reads items below the slug of their collection.
 *
 * - Item (`GET /collections/{slug}/items/{id}`): loads the item by slug and
 *   id together in one query, so an id under a foreign slug, an unknown
 *   slug or an id that is not a complete UUID finds nothing (null, i.e. 404
 *   over HTTP and `ItemNotFoundException` in the IRI converter); there is no
 *   partial UUID matching.
 * - Collection (`GET /collections/{slug}/items`): the items of that
 *   collection, oldest first, paginated as API Platform's pagination
 *   options say. An unknown slug is 404 rather than an empty list, so a
 *   client tells a missing collection from an empty one.
 * - POST (`/collections/{slug}/items`): API Platform reads before it writes
 *   when the URI has variables, so this returns the collection of the slug
 *   (404 when unknown) for {@see ItemCreateProcessor}.
 *
 * @implements ProviderInterface<Item|ContentCollection>
 */
final class ItemProvider implements ProviderInterface
{
    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly Pagination $pagination,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $slug = $uriVariables['slug'] ?? null;
        if (!\is_string($slug)) {
            return null;
        }

        if ($operation instanceof Post) {
            return $this->collection($slug) ?? throw new NotFoundHttpException('Not Found');
        }

        if ($operation instanceof CollectionOperationInterface) {
            $collection = $this->collection($slug) ?? throw new NotFoundHttpException('Not Found');

            return $this->list($collection, $operation, $context);
        }

        $id = self::uuid($uriVariables['id'] ?? null);
        if (null === $id) {
            return null;
        }

        $item = $this->entityManager()->createQueryBuilder()
            ->select('i', 'c', 'v')
            ->from(Item::class, 'i')
            ->join('i.collection', 'c')
            ->join('i.schemaVersion', 'v')
            ->where('i.id = :id')
            ->andWhere('c.slug = :slug')
            ->setParameter('id', $id, UuidType::NAME)
            ->setParameter('slug', $slug)
            ->getQuery()
            ->getOneOrNullResult();

        return $item instanceof Item ? $item : null;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function list(ContentCollection $collection, Operation $operation, array $context): Paginator|array
    {
        $queryBuilder = $this->entityManager()->createQueryBuilder()
            ->select('i', 'v')
            ->from(Item::class, 'i')
            ->join('i.schemaVersion', 'v')
            ->where('i.collection = :collection')
            // UUID v7 ids sort by creation time.
            ->orderBy('i.id', 'ASC')
            ->setParameter('collection', $collection);

        if (!$this->pagination->isEnabled($operation, $context)) {
            $items = $queryBuilder->getQuery()->getResult();

            return \is_array($items) ? $items : [];
        }

        $queryBuilder
            ->setFirstResult($this->pagination->getOffset($operation, $context))
            ->setMaxResults($this->pagination->getLimit($operation, $context));

        // No to-many join, so the paginator needs no DISTINCT sub-query.
        return new Paginator(new DoctrinePaginator($queryBuilder->getQuery(), false));
    }

    private function collection(string $slug): ?ContentCollection
    {
        $collection = $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => $slug]);

        return $collection instanceof ContentCollection ? $collection : null;
    }

    /** The id as UUID, or null unless it is a complete UUID in RFC 4122 form. */
    private static function uuid(mixed $id): ?Uuid
    {
        if ($id instanceof Uuid) {
            return $id;
        }
        if (!\is_string($id) || !Uuid::isValid($id)) {
            return null;
        }

        return Uuid::fromString($id);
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
