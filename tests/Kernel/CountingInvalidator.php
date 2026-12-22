<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:18:21 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;

/** Counts its calls instead of dropping documents. */
final class CountingInvalidator implements OpenApiDocumentInvalidatorInterface
{
    public int $calls = 0;

    public function invalidate(): void
    {
        ++$this->calls;
    }
}
