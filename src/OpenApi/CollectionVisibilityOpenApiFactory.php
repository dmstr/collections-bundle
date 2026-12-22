<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 15:03:48 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\OpenApi;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\Paths;
use ApiPlatform\OpenApi\OpenApi;
use Dmstr\ApiPlatformUtils\OpenApi\Filter\GrantSet;
use Dmstr\ApiPlatformUtils\OpenApi\Filter\OpenApiDocumentFilter;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Security\CollectionAccess;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Decorates `api_platform.openapi.factory`: of the concrete operations that
 * {@see CollectionItemsOpenApiFactory} adds per collection, callers see
 * those they may use, `GET` when they may read the items of the collection
 * and every other method when they may write them ({@see CollectionAccess}).
 * Schemas only hidden operations lead to are removed with them. Everything
 * else in the document stays as it is.
 *
 * Priority {@see self::DECORATION_PRIORITY} puts this decorator outside the
 * document cache of dmstr/api-platform-utils-bundle, whose
 * SecurityFilteredOpenApiFactory decorates at -1000. That cache tells callers
 * apart by the permissions of the operations, not by those a collection
 * names. Here the permissions are read on every request, with one query, so
 * a changed one takes effect at once and needs no invalidation. A collection
 * the cached document still shows but the database no longer holds is hidden.
 *
 * Without a main request (console, `api:openapi:export`) there is no caller
 * to filter for, and the document stays complete.
 *
 * The document may be the cached object itself, so it is never changed, only
 * copied.
 */
final class CollectionVisibilityOpenApiFactory implements OpenApiFactoryInterface
{
    /** Must stay below the -1000 of SecurityFilteredOpenApiFactory (see class docblock). */
    public const int DECORATION_PRIORITY = -2000;

    public function __construct(
        private readonly OpenApiFactoryInterface $decorated,
        private readonly ManagerRegistry $registry,
        private readonly CollectionAccess $access,
        private readonly OpenApiDocumentFilter $documentFilter,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function __invoke(array $context = []): OpenApi
    {
        $document = ($this->decorated)($context);

        $slugs = self::slugs($document);
        if ([] === $slugs) {
            return $document;
        }
        if (null !== $this->requestStack->getMainRequest()) {
            $document = $this->documentFilter->filter($document, $this->grantSet($document, $slugs));
        }

        return self::withoutMarkers($document);
    }

    /**
     * The slugs of the collections with concrete operations in $document.
     *
     * @return list<string>
     */
    private static function slugs(OpenApi $document): array
    {
        $slugs = [];
        foreach ($document->getPaths()->getPaths() as $pathItem) {
            foreach (self::operations($pathItem) as $operation) {
                $slugs[] = CollectionMarker::slugOf($operation);
            }
        }

        return array_values(array_unique(array_filter($slugs, \is_string(...))));
    }

    /**
     * The decisions for every operation of $document, because the filter
     * removes an operation it finds none for. Those that belong to no
     * collection need no decision and stay.
     *
     * @param list<string> $slugs
     */
    private function grantSet(OpenApi $document, array $slugs): GrantSet
    {
        $decisions = [];
        $permissions = $this->permissions($slugs);
        foreach ($slugs as $slug) {
            $row = $permissions[$slug] ?? null;
            $decisions['read '.$slug] = null !== $row && $this->access->canRead($row['readPermission']);
            $decisions['write '.$slug] = null !== $row && $this->access->canWrite($row['readPermission'], $row['writePermission']);
        }

        $pathKeys = [];
        foreach ($document->getPaths()->getPaths() as $path => $pathItem) {
            foreach (self::operations($pathItem) as $method => $operation) {
                $slug = CollectionMarker::slugOf($operation);
                $pathKeys[$path][$method] = null === $slug ? [] : [('GET' === $method ? 'read ' : 'write ').$slug];
            }
        }

        return new GrantSet($decisions, $pathKeys);
    }

    /**
     * The permissions the stored collections name, by slug.
     *
     * @param list<string> $slugs
     *
     * @return array<array-key, array{slug: string, readPermission: ?string, writePermission: ?string}>
     */
    private function permissions(array $slugs): array
    {
        $entityManager = $this->registry->getManagerForClass(ContentCollection::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('No Doctrine ORM entity manager manages '.ContentCollection::class.'.');
        }

        $rows = $entityManager->createQuery(
            'SELECT c.slug, c.readPermission, c.writePermission FROM '.ContentCollection::class.' c WHERE c.slug IN (:slugs)',
        )
            ->setParameter('slugs', $slugs, ArrayParameterType::STRING)
            ->getArrayResult();

        return array_column($rows, null, 'slug');
    }

    private static function withoutMarkers(OpenApi $document): OpenApi
    {
        $paths = new Paths();
        foreach ($document->getPaths()->getPaths() as $path => $pathItem) {
            $additional = $pathItem->getAdditionalOperations() ?? [];
            foreach (self::operations($pathItem) as $method => $operation) {
                if (null === CollectionMarker::slugOf($operation)) {
                    continue;
                }
                $operation = CollectionMarker::remove($operation);
                if (\in_array($method, PathItem::$methods, true)) {
                    $pathItem = $pathItem->{'with'.ucfirst(strtolower($method))}($operation);
                    continue;
                }
                foreach (array_keys($additional) as $key) {
                    if (strtoupper((string) $key) === $method) {
                        $additional[$key] = $operation;
                    }
                }
                $pathItem = $pathItem->withAdditionalOperations($additional);
            }
            $paths->addPath((string) $path, $pathItem);
        }

        return $document->withPaths($paths);
    }

    /** @return array<string, Operation> by upper-case method, the same ones {@see OpenApiDocumentFilter} decides about */
    private static function operations(PathItem $pathItem): array
    {
        $operations = [];
        foreach (PathItem::$methods as $method) {
            $operations[$method] = $pathItem->{'get'.ucfirst(strtolower($method))}();
        }
        foreach ($pathItem->getAdditionalOperations() ?? [] as $method => $operation) {
            $operations[strtoupper((string) $method)] ??= $operation;
        }

        return array_filter($operations, static fn (mixed $operation): bool => $operation instanceof Operation);
    }
}
