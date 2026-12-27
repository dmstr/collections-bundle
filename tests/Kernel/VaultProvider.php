<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:33:39 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Dmstr\Collections\Tests\Kernel\Resource\Vault;

/** @implements ProviderInterface<Vault> */
final class VaultProvider implements ProviderInterface
{
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?Vault
    {
        return '1' === $uriVariables['id'] ? new Vault() : null;
    }
}
