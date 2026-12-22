<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:58:24 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Security;

use Dmstr\Collections\Entity\ContentCollection;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Decides whether the caller may read or write the items of a
 * {@see ContentCollection}, by the rule of {@see CollectionAccess}. It knows
 * permissions only, no roles; those are mapped by the host application.
 *
 *     $authorizationChecker->isGranted(CollectionVoter::COLLECTION_READ, $collection)
 *
 * The attributes are no permissions: they are not announced at the container
 * tag, cannot be mapped to a role and cannot be named by a collection. The
 * voter asks for the caller the authorization checker works for; the token
 * passed to it is not looked at.
 *
 * @extends Voter<self::COLLECTION_*, ContentCollection>
 */
final class CollectionVoter extends Voter
{
    /** Read the items of the collection. */
    public const string COLLECTION_READ = 'COLLECTION_READ';

    /** Create, update and delete the items of the collection. */
    public const string COLLECTION_WRITE = 'COLLECTION_WRITE';

    public function __construct(private readonly CollectionAccess $access)
    {
    }

    public function supportsAttribute(string $attribute): bool
    {
        return \in_array($attribute, [self::COLLECTION_READ, self::COLLECTION_WRITE], true);
    }

    public function supportsType(string $subjectType): bool
    {
        return is_a($subjectType, ContentCollection::class, true);
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $this->supportsAttribute($attribute) && $subject instanceof ContentCollection;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return match ($attribute) {
            self::COLLECTION_READ => $this->access->canRead($subject->getReadPermission()),
            self::COLLECTION_WRITE => $this->access->canWrite($subject->getReadPermission(), $subject->getWritePermission()),
            default => false,
        };
    }
}
