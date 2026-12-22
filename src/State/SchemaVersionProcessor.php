<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:13:45 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Put;
use ApiPlatform\State\ProcessorInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Lifecycle\CollectionLifecycle;
use Dmstr\Collections\Lifecycle\InvalidLifecycleInputException;
use Dmstr\Collections\Lifecycle\LifecycleConflictException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Creates, changes, discards and publishes drafts, only through the
 * {@see CollectionLifecycle}. The body is read by {@see LifecycleBody}, not
 * deserialized into the entity.
 *
 * The service knows the draft of a collection by its token only, not by the
 * number in the URI, so the number is checked here, in this order: no valid
 * number is 404; a published version is 409, whatever else was sent; an
 * unreadable body, a missing token or schema is 4xx; a number without a
 * draft is 409 like an outdated token, because the draft may just have been
 * discarded. The last two answers are the same, so they do not tell a caller
 * who sees no drafts whether there is one.
 *
 * @implements ProcessorInterface<mixed, SchemaVersion|null>
 */
final class SchemaVersionProcessor implements ProcessorInterface
{
    private const string SCHEMA = InvalidLifecycleInputException::FIELD_SCHEMA;
    private const string TOKEN = SchemaVersion::DRAFT_TOKEN;

    public function __construct(
        private readonly CollectionLifecycle $lifecycle,
        private readonly VisibleCollections $collections,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?SchemaVersion
    {
        $request = $context['request'] ?? null;
        if (!$request instanceof Request || !$operation instanceof HttpOperation) {
            throw new \LogicException('Changing a schema version needs the HTTP request.');
        }

        // The provider has resolved the slug already (404 when unknown).
        if (!$data instanceof ContentCollection) {
            throw HttpRefusal::notFound();
        }

        if (SchemaVersion::OPERATION_CREATE === $operation->getName()) {
            return $this->create($data->getSlug(), LifecycleBody::read($request, $operation, [self::SCHEMA]));
        }

        $number = VisibleCollections::versionNumber($uriVariables, $context) ?? throw HttpRefusal::notFound();

        return HttpRefusal::translate(fn () => $this->change($data, $number, $request, $operation));
    }

    private function create(string $slug, LifecycleBody $body): SchemaVersion
    {
        // To the service, null means: copy the current version.
        $schema = $body->has(self::SCHEMA) ? $body->object(self::SCHEMA) : null;

        return $this->withToken(HttpRefusal::translate(fn () => $this->lifecycle->createDraft($slug, $schema)));
    }

    private function change(ContentCollection $collection, int $number, Request $request, HttpOperation $operation): ?SchemaVersion
    {
        $status = $this->collections->storedStatus($collection, $number);
        if (SchemaVersionStatus::Published === $status) {
            throw LifecycleConflictException::versionPublished();
        }

        $replaces = $operation instanceof Put;
        $input = $operation instanceof Delete
            ? LifecycleBody::query($request)
            : LifecycleBody::read($request, $operation, $replaces ? [self::TOKEN, self::SCHEMA] : [self::TOKEN]);
        $token = $input->token(self::TOKEN);
        $schema = $replaces ? $input->object(self::SCHEMA) : null;

        if (null === $status) {
            throw LifecycleConflictException::outdatedDraft();
        }

        $slug = $collection->getSlug();
        if (null !== $schema) {
            return $this->withToken($this->lifecycle->replaceDraftSchema($slug, $token, $schema));
        }
        if ($operation instanceof Delete) {
            $this->lifecycle->discardDraft($slug, $token);

            return null;
        }

        return $this->lifecycle->publishDraft($slug, $token);
    }

    private function withToken(SchemaVersion $draft): SchemaVersion
    {
        $draft->setDraftToken($this->lifecycle->draftToken($draft));

        return $draft;
    }
}
