<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 15:05:12 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\OpenApi;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Info;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\Paths;
use ApiPlatform\OpenApi\OpenApi;
use Dmstr\ApiPlatformUtils\OpenApi\Filter\OpenApiDocumentFilter;
use Dmstr\ApiPlatformUtils\OpenApi\SecurityFilteredOpenApiFactory;
use Dmstr\Collections\OpenApi\CollectionMarker;
use Dmstr\Collections\OpenApi\CollectionVisibilityOpenApiFactory;
use Dmstr\Collections\Security\CollectionAccess;
use Dmstr\Collections\Security\RegisteredPermissions;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/** The cases that must not ask the database; the others are in {@see \Dmstr\Collections\Tests\Integration\CollectionOpenApiVisibilityTest}. */
final class CollectionVisibilityOpenApiFactoryTest extends TestCase
{
    public function testSitsOutsideTheDocumentCache(): void
    {
        self::assertLessThan(SecurityFilteredOpenApiFactory::DECORATION_PRIORITY, CollectionVisibilityOpenApiFactory::DECORATION_PRIORITY);
    }

    public function testDocumentWithoutConcreteOperationsIsPassedOn(): void
    {
        $document = $this->document(new Operation(operationId: 'generic'));

        self::assertSame($document, $this->deliver($document, new Request()));
    }

    public function testWithoutARequestOnlyTheMarkerIsRemoved(): void
    {
        $operation = new Operation(operationId: 'concrete');
        $document = $this->document(CollectionMarker::mark($operation, 'products'));
        $before = serialize($document);

        self::assertEquals($this->document($operation), $this->deliver($document, null));
        self::assertSame($before, serialize($document));
    }

    private function document(Operation $operation): OpenApi
    {
        $paths = new Paths();
        $paths->addPath('/items', new PathItem(get: $operation, additionalOperations: ['COPY' => $operation]));

        return new OpenApi(new Info('Test', '1'), [], $paths, tags: ['unused']);
    }

    private function deliver(OpenApi $document, ?Request $request): OpenApi
    {
        $decorated = $this->createStub(OpenApiFactoryInterface::class);
        $decorated->method('__invoke')->willReturn($document);
        $registry = $this->createMock(ManagerRegistry::class);
        $registry->expects(self::never())->method(self::anything());
        $requests = new RequestStack();
        if (null !== $request) {
            $requests->push($request);
        }
        $access = new CollectionAccess(new RegisteredPermissions(), $this->createStub(AuthorizationCheckerInterface::class));

        return (new CollectionVisibilityOpenApiFactory($decorated, $registry, $access, new OpenApiDocumentFilter(), $requests))();
    }
}
