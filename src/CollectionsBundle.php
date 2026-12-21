<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:16:26 UTC

declare(strict_types=1);

namespace Dmstr\Collections;

use Dmstr\Collections\Security\CollectionsPermissions;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Structured content: a {@see Entity\ContentCollection} owns versioned JSON
 * schemas ({@see Entity\SchemaVersion}, draft or published) and items
 * ({@see Entity\Item}) whose data belongs to one schema version.
 *
 * The bundle provides
 *  - the Doctrine ORM mapping of its entities (attributes in `src/Entity`);
 *  - the migrations of its tables (namespace `Dmstr\Collections\Migrations`);
 *  - the abstract permissions of {@see CollectionsPermissions}, announced at
 *    the container tag {@see self::PERMISSION_TAG}; the host application
 *    decides which roles hold them.
 */
final class CollectionsBundle extends AbstractBundle
{
    /** Container tag that announces a permission to the host's permission voter. */
    public const string PERMISSION_TAG = 'za7_core.permission';

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $permissions = $container->services()
            ->set(CollectionsPermissions::class)
            ->private();

        foreach (CollectionsPermissions::ALL as $permission) {
            $permissions->tag(self::PERMISSION_TAG, ['permission' => $permission]);
        }
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $builder->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'Collections' => [
                            'type' => 'attribute',
                            'is_bundle' => false,
                            'dir' => __DIR__.'/Entity',
                            'prefix' => 'Dmstr\\Collections\\Entity',
                            'alias' => 'Collections',
                        ],
                    ],
                ],
            ]);
        }

        if ($builder->hasExtension('doctrine_migrations')) {
            $builder->prependExtensionConfig('doctrine_migrations', [
                'migrations_paths' => [
                    'Dmstr\\Collections\\Migrations' => __DIR__.'/../migrations',
                ],
            ]);
        }
    }
}
