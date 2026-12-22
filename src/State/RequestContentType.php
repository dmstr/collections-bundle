<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:30:59 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Metadata\HttpOperation;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

/** The check of the content type for operations that read their body themselves. */
final class RequestContentType
{
    private function __construct()
    {
    }

    /**
     * API Platform checks the content type only of bodies it deserializes
     * itself. One that is missing or not among the `inputFormats` of
     * $operation is 415.
     */
    public static function assertAccepted(Request $request, HttpOperation $operation): void
    {
        $accepted = array_merge(...array_values($operation->getInputFormats() ?? []));
        $contentType = strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'), 2)[0]));
        if (!\in_array($contentType, $accepted, true)) {
            throw new UnsupportedMediaTypeHttpException(\sprintf('The content type is not supported. Supported are "%s".', implode('", "', $accepted)));
        }
    }
}
