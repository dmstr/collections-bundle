<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:33:39 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\VaultProvider;
use Dmstr\Collections\Tests\Kernel\VaultVoter;

/**
 * Test-only resource of the host, no entity, with a `security` for reading it
 * and for one of its fields. {@see VaultVoter} refuses with a reason. Only
 * the vault `1` exists, so an answer tells whether it was read before the
 * check. In a directory of its own, because API Platform includes every file
 * next to a resource.
 */
#[ApiResource(
    shortName: 'Vault',
    operations: [
        new Get(uriTemplate: '/vaults/{id}', security: "is_granted('".VaultVoter::OPEN."')", name: 'vault_get'),
        // Reads first, because the expression needs the object.
        new Get(uriTemplate: '/vaults/{id}/inspected', security: "is_granted('".VaultVoter::OPEN."', object)", name: 'vault_inspected'),
        new Get(uriTemplate: '/vaults/{id}/outside', security: "is_granted('".CollectionsPermissions::ITEM_READ."')", name: 'vault_outside'),
    ],
    openapi: false,
    provider: VaultProvider::class,
)]
final class Vault
{
    #[ApiProperty(identifier: true)]
    public string $id = '1';

    public string $label = 'Vault';

    /** The same expression as at the fields of the bundle. */
    #[ApiProperty(security: "is_granted('".CollectionsPermissions::ITEM_READ."')")]
    public string $content = 'gold';

    #[ApiProperty(security: "is_granted('".VaultVoter::OPEN."')")]
    public string $combination = '1234';
}
