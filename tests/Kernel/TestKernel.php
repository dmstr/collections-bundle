<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:20:18 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Dmstr\Collections\CollectionsBundle;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * The smallest host of the bundle: FrameworkBundle, DoctrineBundle,
 * DoctrineMigrationsBundle and CollectionsBundle, nothing else. In
 * particular no platform package that would collect the permission tags,
 * so the tests prove the bundle stands on its own.
 *
 * - Doctrine: the connection comes from `DATABASE_URL`; the ORM maps no
 *   entities itself (`auto_mapping` off), the bundle prepends its own
 *   mapping and its migrations path.
 * - Permissions: {@see self::process()} collects the `permission` attribute
 *   of every {@see CollectionsBundle::PERMISSION_TAG} tag into the sorted
 *   parameter {@see self::PERMISSIONS_REGISTERED_PARAMETER}, as a host's
 *   permission registry would. The tagged services are private and unused,
 *   so the compiled container drops them and their tags; the parameter
 *   stays.
 * - Cache and log below `var/` of the repository root.
 */
final class TestKernel extends Kernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    public const string PERMISSIONS_REGISTERED_PARAMETER = 'test.permissions.registered';

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new DoctrineMigrationsBundle();
        yield new CollectionsBundle();
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__, 2);
    }

    public function getCacheDir(): string
    {
        return $this->getProjectDir().'/var/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return $this->getProjectDir().'/var/log';
    }

    public function process(ContainerBuilder $container): void
    {
        $registered = [];
        foreach ($container->findTaggedServiceIds(CollectionsBundle::PERMISSION_TAG) as $tags) {
            foreach ($tags as $attributes) {
                if (\is_string($attributes['permission'] ?? null)) {
                    $registered[$attributes['permission']] = true;
                }
            }
        }
        $registered = array_keys($registered);
        sort($registered);
        $container->setParameter(self::PERMISSIONS_REGISTERED_PARAMETER, $registered);
    }

    /**
     * Not the repository root's `config/`: in debug mode FrameworkBundle
     * dumps `reference.php` into an existing config directory. This one does
     * not exist, so nothing is written.
     */
    private function getConfigDir(): string
    {
        return $this->getProjectDir().'/var/config';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test' => true,
            'secret' => 'test-secret',
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
        ]);

        $container->extension('doctrine', [
            'dbal' => [
                'url' => '%env(resolve:DATABASE_URL)%',
                'use_savepoints' => true,
                // DoctrineBundle registers it itself when symfony/uid is
                // installed; explicit, so the bundle's `uuid` columns never
                // depend on that detection.
                'types' => [
                    UuidType::NAME => UuidType::class,
                ],
            ],
            'orm' => [
                'auto_mapping' => false,
                'enable_native_lazy_objects' => true,
                'naming_strategy' => 'doctrine.orm.naming_strategy.underscore_number_aware',
            ],
        ]);

        $container->extension('doctrine_migrations', [
            'storage' => [
                'table_storage' => ['table_name' => 'doctrine_migration_versions'],
            ],
        ]);
    }
}
