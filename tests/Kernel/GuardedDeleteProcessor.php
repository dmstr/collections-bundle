<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:41:50 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Dmstr\Collections\Reference\CollectionReferenceGuard;
use Doctrine\ORM\EntityManagerInterface;

/**
 * How a host deletes one of its entities: it asks the guard inside its
 * transaction and answers with the 409 of the bundle.
 *
 * @implements ProcessorInterface<object, null>
 */
final class GuardedDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CollectionReferenceGuard $guard,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $blockers = $this->guard->check($data);
            if (!$blockers->isBlocked()) {
                $this->entityManager->remove($data);
                $this->entityManager->flush();
                $connection->commit();

                return null;
            }
            $connection->rollBack();
        } catch (\Throwable $e) {
            $this->entityManager->close();
            $connection->rollBack();

            throw $e;
        }

        throw $blockers->toHttpException();
    }
}
