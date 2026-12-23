<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:41:50 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Dmstr\Collections\Reference\CollectionReferenceGuard;
use Dmstr\Collections\Reference\ReferenceConflictException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * How a host deletes one of its entities: it lets the guard treat the items
 * that refer to it inside its transaction, and answers with the 409 of the
 * bundle. Of a conflict it makes a 409 of its own.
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
            $result = $this->guard->apply($data);
            if (!$result->isRefused()) {
                $this->entityManager->remove($data);
                $this->entityManager->flush();
                $connection->commit();

                return null;
            }
            $connection->rollBack();
        } catch (ReferenceConflictException) {
            $connection->rollBack();

            throw new ConflictHttpException('Try again.');
        } catch (\Throwable $e) {
            $this->entityManager->close();
            $connection->rollBack();

            throw $e;
        }

        throw $result->toHttpException();
    }
}
