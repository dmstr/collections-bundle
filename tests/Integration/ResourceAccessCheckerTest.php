<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:33:39 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Security\TrustedResourceAccessChecker;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Dmstr\Collections\Tests\Kernel\VaultVoter;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The bundle decorates the access checker of every resource of the host. The
 * answers are the same as without the decorator: what can be refused before
 * reading is, and the refusal names the reason of the voter.
 */
final class ResourceAccessCheckerTest extends WebTestCase
{
    use ApiRequests;

    private const array ADDRESSES = [
        '/api/vaults/1',
        '/api/vaults/2',
        '/api/vaults/1/inspected',
        '/api/vaults/2/inspected',
        '/api/vaults/1/outside',
        '/api/vaults/2/outside',
    ];

    public function testAnswersOfTheHostAreTheSameAsWithoutTheDecorator(): void
    {
        $answers = [];
        foreach (['test', TestKernel::UNDECORATED_ENVIRONMENT] as $environment) {
            $this->client = self::createClient(['environment' => $environment]);
            self::assertSame('test' === $environment, self::getContainer()->get('api_platform.security.resource_access_checker') instanceof TrustedResourceAccessChecker);
            foreach (self::ADDRESSES as $address) {
                foreach ([null, '', CollectionsPermissions::ITEM_READ] as $permissions) {
                    $this->json('GET', $address, $permissions);
                    $answers[$environment][$address.' '.($permissions ?? 'anonymous')] = $this->fingerprint('-');
                }
            }
            self::ensureKernelShutdown();
        }

        self::assertSame($answers[TestKernel::UNDECORATED_ENVIRONMENT], $answers['test']);
    }

    public function testRefusesBeforeReadingWithTheReason(): void
    {
        $this->client = self::createClient();
        // The vault 2 does not exist.
        foreach (['/api/vaults/1' => 403, '/api/vaults/2' => 403, '/api/vaults/1/inspected' => 403, '/api/vaults/2/inspected' => 404] as $address => $status) {
            $body = $this->json('GET', $address, CollectionsPermissions::ITEM_READ);
            self::assertResponseStatusCodeSame($status);
            self::assertSame(403 === $status, str_contains((string) json_encode($body), VaultVoter::REASON), $address);
        }
    }

    public function testFieldsOfTheHost(): void
    {
        $this->client = self::createClient();
        $vault = $this->json('GET', '/api/vaults/1/outside', CollectionsPermissions::ITEM_READ);
        self::assertResponseIsSuccessful();
        self::assertSame(['label', 'content'], array_values(array_intersect(['label', 'content', 'combination'], array_keys($vault))));
    }
}
