<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:08:49 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** Requests to the test API and what tests compare of the answers. The using test holds the {@see KernelBrowser} in `$client`. */
trait ApiRequests
{
    private KernelBrowser $client;

    /**
     * Sends a JSON-LD request; $permissions null sends no `X-Test-*` header
     * (anonymous), a string authenticates as `alice` with those permissions.
     *
     * @return array<mixed>
     */
    private function json(string $method, string $uri, ?string $permissions, ?string $content = null, string $contentType = 'application/ld+json'): array
    {
        $server = ['HTTP_ACCEPT' => 'application/ld+json', 'CONTENT_TYPE' => $contentType];
        if (null !== $permissions) {
            $server['HTTP_X_TEST_USER'] = 'alice';
            $server['HTTP_X_TEST_PERMISSIONS'] = $permissions;
        }
        $this->client->request($method, $uri, [], [], $server, $content);

        $decoded = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($decoded) ? $decoded : [];
    }

    /**
     * The last response body without the key `trace`, which the test kernel
     * adds because it runs in debug mode and production never sends.
     */
    private function bodyWithoutTrace(): string
    {
        $raw = (string) $this->client->getResponse()->getContent();
        $decoded = json_decode($raw, true);
        if (!\is_array($decoded)) {
            return $raw;
        }
        unset($decoded['trace']);

        return (string) json_encode($decoded);
    }

    /**
     * Everything a client can tell two answers apart by, with $slug masked
     * and without the number a validation error gets from the PHP process.
     *
     * @return array{int, string, array<string, mixed>}
     */
    private function fingerprint(string $slug): array
    {
        $response = $this->client->getResponse();
        $headers = $response->headers->all();
        unset($headers['date']);
        $mask = static fn (string $text): string => (string) preg_replace('#(validation_errors\\\\?/)[0-9a-f]{32}#', '$1<id>', str_replace($slug, '<slug>', $text));

        return [
            $response->getStatusCode(),
            $mask($this->bodyWithoutTrace()),
            array_map(static fn (array $values): array => array_map(static fn (?string $value): string => $mask((string) $value), $values), $headers),
        ];
    }

    private function assertNoInternalsInBody(): void
    {
        $body = $this->bodyWithoutTrace();
        foreach (['Dmstr\\', 'Doctrine', 'Opis', 'SQL', '/repo', '.php'] as $needle) {
            self::assertStringNotContainsString($needle, $body);
        }
    }
}
