<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:31:44 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\State;

use ApiPlatform\Metadata\Put;
use Dmstr\Collections\State\RequestContentType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

final class RequestContentTypeTest extends TestCase
{
    /** @return iterable<string, array{string|null, bool}> */
    public static function contentTypes(): iterable
    {
        yield 'first format' => ['application/ld+json', true];
        yield 'second format, with parameter and other case' => ['Application/JSON; charset=utf-8', true];
        yield 'other type' => ['text/plain', false];
        yield 'patch format' => ['application/merge-patch+json', false];
        yield 'empty' => ['', false];
        yield 'missing' => [null, false];
    }

    #[DataProvider('contentTypes')]
    public function testOnlyTheFormatsOfTheOperationAreAccepted(?string $contentType, bool $accepted): void
    {
        $request = Request::create('/', 'PUT');
        $request->headers->remove('Content-Type');
        if (null !== $contentType) {
            $request->headers->set('Content-Type', $contentType);
        }
        if (!$accepted) {
            $this->expectException(UnsupportedMediaTypeHttpException::class);
            $this->expectExceptionMessage('Supported are "application/ld+json", "application/json".');
        } else {
            $this->expectNotToPerformAssertions();
        }

        RequestContentType::assertAccepted($request, new Put(inputFormats: ['jsonld' => ['application/ld+json'], 'json' => ['application/json']]));
    }
}
