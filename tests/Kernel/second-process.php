<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:21:08 UTC]

declare(strict_types=1);

/*
 * A second caller with its own kernel and database connection, started by
 * SecondProcess. It gets one JSON argument and prints one JSON object with
 * the class of the exception (or null) and whether its entity manager is
 * still open.
 */

use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Tests\Kernel\CountingInvalidator;
use Dmstr\Collections\Tests\Kernel\LifecycleServices;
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

$error = null;
try {
    match ($call->operation) {
        'ormChange' => (static function () use ($entityManager, $loaded, $call): void {
            $loaded()->setSchema($call->arguments[0]);
            $entityManager->flush();
        })(),
        'ormRemove' => $entityManager->wrapInTransaction(static fn () => $entityManager->remove($loaded())),
        default => LifecycleServices::lifecycle($registry, $invalidator)->{$call->operation}(...$call->arguments),
    };
} catch (Throwable $e) {
    $error = $e::class;
}

echo json_encode(['error' => $error, 'open' => $entityManager->isOpen(), 'invalidations' => $invalidator->calls], \JSON_THROW_ON_ERROR);
