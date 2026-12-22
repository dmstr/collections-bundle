<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 14:57:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Dmstr\Collections\Security\CollectionsPermissions;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Stand-in for the permission voter a host application provides.
 *
 * - Only the permissions of the bundle ({@see CollectionsPermissions::ALL})
 *   and of the test host ({@see TestKernel::HOST_PERMISSIONS}) are
 *   supported; every other attribute (roles, `IS_AUTHENTICATED_*`, unknown
 *   strings) abstains.
 * - The subject is ignored and every subject type is supported, null
 *   included.
 * - A permission is granted when it is listed in the token attribute
 *   {@see TestHeaderAuthenticator::PERMISSIONS_ATTRIBUTE}, i.e. in the
 *   request header {@see TestHeaderAuthenticator::HEADER_PERMISSIONS}.
 * - Fail-closed: no user, no attribute or an unlisted permission deny.
 *
 * @extends Voter<string, mixed>
 */
final class TestPermissionVoter extends Voter
{
    public function supportsAttribute(string $attribute): bool
    {
        return \in_array($attribute, [...CollectionsPermissions::ALL, ...TestKernel::HOST_PERMISSIONS], true);
    }

    public function supportsType(string $subjectType): bool
    {
        return true;
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $this->supportsAttribute($attribute);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        if (null === $token->getUser() || !$token->hasAttribute(TestHeaderAuthenticator::PERMISSIONS_ATTRIBUTE)) {
            return false;
        }

        $granted = $token->getAttribute(TestHeaderAuthenticator::PERMISSIONS_ATTRIBUTE);

        return \is_array($granted) && \in_array($attribute, $granted, true);
    }
}
