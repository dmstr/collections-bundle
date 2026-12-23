<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:21:08 UTC]

declare(strict_types=1);

/*
 * A second caller with its own kernel and database connection, started by
 * SecondProcess. It gets one JSON argument and prints one JSON object with
 * the class of the exception (or null), the status of the answer when it was
 * to send a request with its decoded body, and whether its entity manager is still open.
 */

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Reference\CollectionReferenceGuard;
use Dmstr\Collections\Tests\Kernel\CountingInvalidator;
use Dmstr\Collections\Tests\Kernel\LifecycleServices;
use Dmstr\Collections\Tests\Kernel\SecondProcess;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Doctrine\Bundle\DoctrineBundle\Registry;

require __DIR__.'/bootstrap.php';

$call = json_decode($argv[1], false, 512, \JSON_THROW_ON_ERROR);
$kernel = new TestKernel('test', true);
$kernel->boot();
$entityManager = TestDatabase::entityManager($kernel);
$registry = $kernel->getContainer()->get('doctrine');
assert($registry instanceof Registry);
$invalidator = new CountingInvalidator();

// Past the services, with an object loaded before the other caller commits.
$loaded = static fn (): SchemaVersion => $entityManager->getRepository(SchemaVersion::class)->findOneBy([])
    ?? throw new LogicException('There is no schema version.');

// The item service of the container, called with the slug instead of the collection.
$writer = static function () use ($kernel): ItemWriter {
    $writer = $kernel->getContainer()->get('test.service_container')->get(ItemWriter::class);
    assert($writer instanceof ItemWriter);

    return $writer;
};
$collection = static fn (string $slug): ContentCollection => $entityManager->getRepository(ContentCollection::class)->findOneBy(['slug' => $slug])
    ?? throw new LogicException('There is no such collection.');
$item = static fn (string $id): Item => $entityManager->find(Item::class, $id)
    ?? throw new LogicException('There is no such item.');

// Holds the first lock until the test waits for it, then asks for the second.
// The advisory lock tells the test that the first one is held. This process
// notices a deadlock late, so the test is the one the database gives up.
$lockTwice = static function (string $first, string $second) use ($entityManager): void {
    $connection = $entityManager->getConnection();
    $connection->executeStatement("SET deadlock_timeout = '20s'");
    $connection->beginTransaction();
    $connection->executeStatement($first);
    $connection->executeQuery('SELECT pg_advisory_xact_lock(1)');
    $deadline = microtime(true) + 30;
    while (!SecondProcess::blocksSomeone($connection)) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Nobody waited for the lock.');
        }
        usleep(10_000);
    }
    $connection->executeStatement($second);
    $connection->rollBack();
};

// Deletes an entity of the host as its own code would, with the guard. The
// exception leaves the transaction to the host, which rolls it back.
$deleteEntity = static function (string $class, int|string $id) use ($kernel, $entityManager): void {
    $guard = $kernel->getContainer()->get('test.service_container')->get(CollectionReferenceGuard::class);
    assert($guard instanceof CollectionReferenceGuard);
    $entity = $entityManager->find($class, $id) ?? throw new LogicException('There is no such entity.');
    $connection = $entityManager->getConnection();
    $connection->beginTransaction();
    try {
        $result = $guard->apply($entity);
        if ($result->isRefused()) {
            throw $result->toHttpException();
        }
        $entityManager->remove($entity);
        $entityManager->flush();
        $connection->commit();
    } catch (Throwable $e) {
        $connection->rollBack();

        throw $e;
    }
};

$error = $answer = null;
try {
    match ($call->operation) {
        'ormChange' => (static function () use ($entityManager, $loaded, $call): void {
            $loaded()->setSchema($call->arguments[0]);
            $entityManager->flush();
        })(),
        'ormRemove' => $entityManager->wrapInTransaction(static fn () => $entityManager->remove($loaded())),
        'createItem' => $writer()->create($collection($call->arguments[0]), $call->arguments[1]),
        'replaceItem' => $writer()->replace($collection($call->arguments[0]), $call->arguments[1], $call->arguments[2]),
        'updateItem' => $writer()->update($item($call->arguments[0]), $call->arguments[1]),
        'deleteItem' => $writer()->delete($collection($call->arguments[0]), $call->arguments[1]),
        'deleteEntity' => $deleteEntity(...$call->arguments),
        SecondProcess::LOCK_TWICE => $lockTwice(...$call->arguments),
        SecondProcess::REQUEST => $answer = $kernel->handle(SecondProcess::request(...$call->arguments)),
        default => LifecycleServices::lifecycle($registry, $invalidator)->{$call->operation}(...$call->arguments),
    };
} catch (Throwable $e) {
    $error = $e::class;
}

echo json_encode(['error' => $error, 'open' => $entityManager->isOpen(), 'invalidations' => $invalidator->calls] + (null === $answer ? [] : ['status' => $answer->getStatusCode(), 'body' => json_decode((string) $answer->getContent(), true)]), \JSON_THROW_ON_ERROR);
