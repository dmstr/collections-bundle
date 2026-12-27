<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:33:39 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Security;

use ApiPlatform\Metadata\Exception\AccessDeniedException as MetadataAccessDeniedException;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\ResourceAccessCheckerInterface;
use ApiPlatform\State\ProviderInterface;
use ApiPlatform\Symfony\Security\AccessDecisionAwareResourceAccessCheckerInterface;
use ApiPlatform\Symfony\Security\Exception\AccessDeniedException;
use ApiPlatform\Symfony\Security\ObjectVariableCheckerInterface;
use ApiPlatform\Symfony\Security\State\AccessCheckerProvider;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Security\TrustedResourceAccessChecker;
use Dmstr\Collections\Security\TrustedRun;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AccessDecision;

/** With the real checker of API Platform it is tested in {@see \Dmstr\Collections\Tests\Integration\ResourceAccessCheckerTest}. */
final class TrustedResourceAccessCheckerTest extends TestCase
{
    private RequestStack $requests;
    private TrustedRun $trusted;

    protected function setUp(): void
    {
        $this->requests = new RequestStack();
        $this->trusted = new TrustedRun($this->requests);
    }

    public function testPassesEveryCallOn(): void
    {
        $inner = self::capable();
        $checker = new TrustedResourceAccessChecker($inner, $this->trusted);
        $variables = ['object' => new \stdClass(), 'id' => 1];

        foreach ([true, false] as $answer) {
            $inner->answer = $answer;
            $inner->calls = [];
            self::assertSame($answer, $checker->isGranted(Item::class, 'one', $variables));
            self::assertSame($inner->decision, $checker->decide(\stdClass::class, 'two', $variables));
            self::assertSame($answer, $checker->usesObjectVariable('three', $variables));
            self::assertSame([
                ['isGranted', Item::class, 'one', $variables],
                ['decide', \stdClass::class, 'two', $variables],
                ['usesObjectVariable', 'three', $variables],
            ], $inner->calls);
        }
    }

    public function testGrantsOnlyTheResourcesOfTheBundleInARun(): void
    {
        $inner = self::capable();
        $checker = new TrustedResourceAccessChecker($inner, $this->trusted);
        $extended = (new class('a', 'A') extends ContentCollection {})::class;

        $this->trusted->run(function () use ($checker, $inner, $extended): void {
            foreach ([ContentCollection::class, SchemaVersion::class, Item::class] as $class) {
                self::assertTrue($checker->isGranted($class, 'false'));
                self::assertTrue($checker->decide($class, 'false')->isGranted);
            }
            self::assertSame([], $inner->calls);

            // API Platform's MCP listing passes '' for an operation without a class.
            foreach ([\stdClass::class, $extended, ''] as $class) {
                self::assertFalse($checker->isGranted($class, 'false', ['object' => new ContentCollection('a', 'A')]));
                self::assertSame($inner->decision, $checker->decide($class, 'false'));
            }

            $this->requests->push(new Request());
            self::assertFalse($checker->isGranted(Item::class, 'false'));
            self::assertSame($inner->decision, $checker->decide(Item::class, 'false'));
        });
    }

    public function testObjectVariableIsAskedInARunToo(): void
    {
        $inner = self::capable();
        $checker = new TrustedResourceAccessChecker($inner, $this->trusted);
        foreach ([true, false] as $answer) {
            $inner->answer = $answer;
            self::assertSame($answer, $this->trusted->run(static fn (): bool => $checker->usesObjectVariable('object')));
        }
    }

    /** @return iterable<string, array{bool}> */
    public static function answers(): iterable
    {
        yield 'granted' => [true];
        yield 'denied' => [false];
    }

    /** A checker of the host with neither interface: API Platform behaves as with that one alone. */
    #[DataProvider('answers')]
    public function testCheckerWithoutTheInterfaces(bool $answer): void
    {
        $inner = new class($answer) implements ResourceAccessCheckerInterface {
            public function __construct(private readonly bool $answer)
            {
            }

            public function isGranted(string $resourceClass, string $expression, array $extraVariables = []): bool
            {
                return $this->answer;
            }
        };
        $decorated = new TrustedResourceAccessChecker($inner, $this->trusted);

        foreach ([null, 'Not for you.'] as $message) {
            foreach (['pre_read', null] as $event) {
                $plain = self::provide($inner, $event, $message);
                self::assertSame($plain, self::provide($decorated, $event, $message));
                // Before reading nobody can tell, so it is read and left to the later check.
                self::assertSame('pre_read' === $event || $answer ? null : [$message ?? 'Access Denied.', $message], $plain['refusal']);
                self::assertSame(1, $plain['reads']);
            }
        }
    }

    /** @return array{reads: int, refusal: ?array{string, ?string}} how often API Platform reads, and message and detail of a refusal */
    private static function provide(ResourceAccessCheckerInterface $checker, ?string $event, ?string $message): array
    {
        $reads = new \ArrayObject();
        $provider = new class($reads) implements ProviderInterface {
            /** @param \ArrayObject<int, true> $reads */
            public function __construct(private readonly \ArrayObject $reads)
            {
            }

            public function provide(\ApiPlatform\Metadata\Operation $operation, array $uriVariables = [], array $context = []): object
            {
                $this->reads->append(true);

                return new \stdClass();
            }
        };
        $refusal = null;
        try {
            (new AccessCheckerProvider($provider, $checker, $event))->provide(new Get(class: \stdClass::class, security: 'x', securityMessage: $message));
        } catch (AccessDeniedException $e) {
            $problem = $e->getPrevious();
            self::assertInstanceOf(MetadataAccessDeniedException::class, $problem);
            $refusal = [$e->getMessage(), $problem->getDetail()];
        }

        return ['reads' => \count($reads), 'refusal' => $refusal];
    }

    /** A checker with every interface of API Platform's own, which notes its calls. */
    private static function capable(): object
    {
        return new class implements ResourceAccessCheckerInterface, ObjectVariableCheckerInterface, AccessDecisionAwareResourceAccessCheckerInterface {
            public bool $answer = false;
            public AccessDecision $decision;

            /** @var list<list<mixed>> */
            public array $calls = [];

            public function __construct()
            {
                $this->decision = new AccessDecision();
                $this->decision->isGranted = false;
            }

            public function isGranted(string $resourceClass, string $expression, array $extraVariables = []): bool
            {
                $this->calls[] = ['isGranted', $resourceClass, $expression, $extraVariables];

                return $this->answer;
            }

            public function decide(string $resourceClass, string $expression, array $extraVariables = []): AccessDecision
            {
                $this->calls[] = ['decide', $resourceClass, $expression, $extraVariables];

                return $this->decision;
            }

            public function usesObjectVariable(string $expression, array $variables = []): bool
            {
                $this->calls[] = ['usesObjectVariable', $expression, $variables];

                return $this->answer;
            }
        };
    }
}
