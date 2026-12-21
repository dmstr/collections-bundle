<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 14:57:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Authenticates test requests from plain headers, no credentials involved.
 *
 * - `X-Test-User: alice` authenticates the request as `alice`. Without the
 *   header (or with an empty value) the request stays anonymous.
 * - `X-Test-Permissions: collections:item_read, collections:item_write`
 *   lists the permissions the user holds (comma-separated, trimmed, empty
 *   entries ignored). They are stored on the token as the attribute
 *   {@see self::PERMISSIONS_ATTRIBUTE}, which {@see TestPermissionVoter}
 *   reads; the user gets no roles, because the bundle checks permissions
 *   only.
 *
 * As entry point it answers 401 with `WWW-Authenticate: Bearer` for
 * requests that need a login.
 */
final class TestHeaderAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public const string HEADER_USER = 'X-Test-User';
    public const string HEADER_PERMISSIONS = 'X-Test-Permissions';

    /** Token attribute with the list of permissions from {@see self::HEADER_PERMISSIONS}. */
    public const string PERMISSIONS_ATTRIBUTE = 'test_permissions';

    public const string MESSAGE_UNAUTHORIZED = 'Authentication required';

    public function supports(Request $request): ?bool
    {
        return '' !== self::identifier($request);
    }

    public function authenticate(Request $request): Passport
    {
        $passport = new SelfValidatingPassport(new UserBadge(
            self::identifier($request),
            static fn (string $identifier): InMemoryUser => new InMemoryUser($identifier, null, []),
        ));
        $passport->setAttribute(self::PERMISSIONS_ATTRIBUTE, self::parseList((string) $request->headers->get(self::HEADER_PERMISSIONS, '')));

        return $passport;
    }

    public function createToken(Passport $passport, string $firewallName): TokenInterface
    {
        $token = parent::createToken($passport, $firewallName);
        $token->setAttribute(self::PERMISSIONS_ATTRIBUTE, $passport->getAttribute(self::PERMISSIONS_ATTRIBUTE, []));

        return $token;
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return self::unauthorized($exception->getMessageKey());
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return self::unauthorized(self::MESSAGE_UNAUTHORIZED);
    }

    /**
     * @return list<string>
     */
    public static function parseList(string $header): array
    {
        return array_values(array_unique(array_filter(
            array_map('trim', explode(',', $header)),
            static fn (string $entry): bool => '' !== $entry,
        )));
    }

    private static function identifier(Request $request): string
    {
        return trim((string) $request->headers->get(self::HEADER_USER, ''));
    }

    private static function unauthorized(string $message): JsonResponse
    {
        return new JsonResponse(
            ['code' => Response::HTTP_UNAUTHORIZED, 'message' => $message],
            Response::HTTP_UNAUTHORIZED,
            ['WWW-Authenticate' => 'Bearer'],
        );
    }
}
