<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:31:53 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Security;

use ApiPlatform\Metadata\ResourceAccessCheckerInterface;
use ApiPlatform\Symfony\Security\AccessDecisionAwareResourceAccessCheckerInterface;
use ApiPlatform\Symfony\Security\ObjectVariableCheckerInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Symfony\Component\Security\Core\Authorization\AccessDecision;

/**
 * Grants the `security` of the resources of this bundle while a
 * {@see TrustedRun} is active, otherwise the serializer would leave out nearly
 * every field. Everything else is decided by the checker it decorates.
 *
 * It serves every resource of the host, so it must not take a capability
 * away. API Platform looks at the interfaces of the checker: with
 * {@see ObjectVariableCheckerInterface} it can deny before it reads (403, not
 * 404), with {@see AccessDecisionAwareResourceAccessCheckerInterface} the
 * refusal names the reasons of the voters. The checker of API Platform has
 * both, one with which the host decorates it may not. For that one the two
 * methods answer what API Platform assumes without the interface.
 *
 * @internal
 */
final readonly class TrustedResourceAccessChecker implements ResourceAccessCheckerInterface, ObjectVariableCheckerInterface, AccessDecisionAwareResourceAccessCheckerInterface
{
    /** Exactly these: a class of the host that extends one of them has rules of its own. */
    private const array RESOURCES = [ContentCollection::class, SchemaVersion::class, Item::class];

    public function __construct(
        private ResourceAccessCheckerInterface $decorated,
        private TrustedRun $trustedRun,
    ) {
    }

    public function isGranted(string $resourceClass, string $expression, array $extraVariables = []): bool
    {
        return $this->isTrusted($resourceClass) || $this->decorated->isGranted($resourceClass, $expression, $extraVariables);
    }

    public function decide(string $resourceClass, string $expression, array $extraVariables = []): AccessDecision
    {
        $trusted = $this->isTrusted($resourceClass);
        if (!$trusted && $this->decorated instanceof AccessDecisionAwareResourceAccessCheckerInterface) {
            return $this->decorated->decide($resourceClass, $expression, $extraVariables);
        }

        // Without votes the message is the general "Access Denied.", as API Platform has it for a mere false.
        $decision = new AccessDecision();
        $decision->isGranted = $trusted || $this->decorated->isGranted($resourceClass, $expression, $extraVariables);

        return $decision;
    }

    /** Only about the expression, so it is the same during a trusted run. */
    public function usesObjectVariable(string $expression, array $variables = []): bool
    {
        // When nobody can tell, API Platform reads the object first.
        return !$this->decorated instanceof ObjectVariableCheckerInterface
            || $this->decorated->usesObjectVariable($expression, $variables);
    }

    private function isTrusted(string $resourceClass): bool
    {
        return \in_array($resourceClass, self::RESOURCES, true) && $this->trustedRun->isActive();
    }
}
