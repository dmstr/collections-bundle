<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:33:39 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** A voter of the host that never grants, and says why. */
final class VaultVoter extends Voter
{
    public const string OPEN = 'VAULT_OPEN';
    public const string REASON = 'The vault is closed.';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::OPEN === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $vote?->addReason(self::REASON);

        return false;
    }
}
