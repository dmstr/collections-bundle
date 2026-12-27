<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:17:55 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Operation;

use ApiPlatform\Doctrine\Orm\Paginator;
use ApiPlatform\Metadata\Operation;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Lifecycle\CollectionLifecycle;
use Dmstr\Collections\Lifecycle\InvalidLifecycleInputException;
use Dmstr\Collections\Lifecycle\LifecycleConflictException;
use Dmstr\Collections\State\HttpRefusal;
use Dmstr\Collections\State\LifecycleBody;
use Dmstr\Collections\State\PaginatedQuery;
use Dmstr\Collections\State\VisibleCollections;

/**
 * What can be done with the schema versions of a collection, the same for
 * every caller, with or without a request. Drafts are changed only through
 * the {@see CollectionLifecycle}. Refusals are the exceptions of
 * {@see HttpRefusal}.
 *
 * The collection is taken from {@see self::collection()}, so that an unknown
 * or hidden one is 404 before anything else. A version is named by its number
 * as it was sent ({@see VisibleCollections::parseVersionNumber()}).
 *
 * The lifecycle knows the draft of a collection by its token only, not by its
 * number, so {@see self::replace()}, {@see self::discard()} and
 * {@see self::publish()} check the number, in this order: no valid number is
 * 404; a published version is 409, whatever else was sent; an unreadable
 * body, a missing token or schema is 4xx; a number without a draft is 409
 * like an outdated token, because the draft may just have been discarded. The
 * last two answers are the same, so they do not tell a caller who sees no
 * drafts whether there is one. Therefore a `$body` is opened only when it is
 * its turn to be read ({@see LifecycleBody::fromStream()}).
 *
 * The permission to read, write or publish at all is up to the caller.
 *
 * @internal
 */
final class SchemaVersionOperations
{
    private const string SCHEMA = InvalidLifecycleInputException::FIELD_SCHEMA;
    private const string TOKEN = SchemaVersion::DRAFT_TOKEN;

    public function __construct(
        private readonly VisibleCollections $collections,
        private readonly PaginatedQuery $paginatedQuery,
        private readonly CollectionLifecycle $lifecycle,
    ) {
    }

    /** The collection whose versions are read or changed; 404 when it is unknown or hidden. */
    public function collection(mixed $slug): ContentCollection
    {
        return $this->collections->find($slug) ?? throw HttpRefusal::notFound();
    }

    /**
     * The visible versions by number, a draft with its token.
     *
     * @param array<string, mixed> $context the key `filters` holds the paging parameters
     *
     * @return Paginator<SchemaVersion>|list<SchemaVersion>
     */
    public function list(ContentCollection $collection, Operation $operation, array $context = []): Paginator|array
    {
        $page = $this->paginatedQuery->run(
            $this->collections->versionsQuery($collection)->orderBy('v.version', 'ASC'),
            $operation,
            $context,
        );
        foreach ($page as $version) {
            \assert($version instanceof SchemaVersion);
            $this->loadToken($version);
        }

        return $page;
    }

    /** The version, a draft with its token, or null (a 404) when it is unknown or a hidden draft. */
    public function find(ContentCollection $collection, int|string|null $number): ?SchemaVersion
    {
        $number = VisibleCollections::parseVersionNumber($number);
        $version = null === $number ? null : $this->collections->findVersion($collection, $number);
        if (null !== $version) {
            $this->loadToken($version);
        }

        return $version;
    }

    /**
     * Creates the draft, without a schema in the body as a copy of the
     * current version. The answer has the token of the draft.
     *
     * @param \Closure(): resource $body
     */
    public function create(ContentCollection $collection, \Closure $body): SchemaVersion
    {
        $input = LifecycleBody::fromStream($body(), [self::SCHEMA]);
        // To the service, null means: copy the current version.
        $schema = $input->has(self::SCHEMA) ? $input->object(self::SCHEMA) : null;
        $slug = $collection->getSlug();

        return $this->loadToken(HttpRefusal::translate(fn () => $this->lifecycle->createDraft($slug, $schema)));
    }

    /**
     * Replaces the schema of the draft. The answer has its new token.
     *
     * @param \Closure(): resource $body
     */
    public function replace(ContentCollection $collection, int|string|null $number, \Closure $body): SchemaVersion
    {
        return HttpRefusal::translate(function () use ($collection, $number, $body): SchemaVersion {
            $status = $this->unpublishedStatus($collection, $number);
            $input = LifecycleBody::fromStream($body(), [self::TOKEN, self::SCHEMA]);
            $token = $input->token(self::TOKEN);
            $schema = $input->object(self::SCHEMA);
            self::assertDraft($status);

            return $this->loadToken($this->lifecycle->replaceDraftSchema($collection->getSlug(), $token, $schema));
        });
    }

    /** @param LifecycleBody $parameters where the token is read from, as there is no body ({@see LifecycleBody::fromValues()}) */
    public function discard(ContentCollection $collection, int|string|null $number, LifecycleBody $parameters): void
    {
        HttpRefusal::translate(function () use ($collection, $number, $parameters): void {
            $status = $this->unpublishedStatus($collection, $number);
            $token = $parameters->token(self::TOKEN);
            self::assertDraft($status);

            $this->lifecycle->discardDraft($collection->getSlug(), $token);
        });
    }

    /** @param \Closure(): resource $body */
    public function publish(ContentCollection $collection, int|string|null $number, \Closure $body): SchemaVersion
    {
        return HttpRefusal::translate(function () use ($collection, $number, $body): SchemaVersion {
            $status = $this->unpublishedStatus($collection, $number);
            $token = LifecycleBody::fromStream($body(), [self::TOKEN])->token(self::TOKEN);
            self::assertDraft($status);

            return $this->lifecycle->publishDraft($collection->getSlug(), $token);
        });
    }

    /** The stored status of a version that is to be changed, null when there is none. */
    private function unpublishedStatus(ContentCollection $collection, int|string|null $number): ?SchemaVersionStatus
    {
        $status = $this->collections->storedStatus($collection, VisibleCollections::parseVersionNumber($number) ?? throw HttpRefusal::notFound());

        return SchemaVersionStatus::Published !== $status ? $status : throw LifecycleConflictException::versionPublished();
    }

    private static function assertDraft(?SchemaVersionStatus $status): void
    {
        if (null === $status) {
            throw LifecycleConflictException::outdatedDraft();
        }
    }

    private function loadToken(SchemaVersion $version): SchemaVersion
    {
        $version->setDraftToken(SchemaVersionStatus::Draft === $version->getStatus() ? $this->lifecycle->draftToken($version) : null);

        return $version;
    }
}
