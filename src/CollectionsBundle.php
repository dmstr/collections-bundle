<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:16:26 UTC

declare(strict_types=1);

namespace Dmstr\Collections;

use Dmstr\ApiPlatformUtils\OpenApi\Filter\OpenApiDocumentFilter;
use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;
use Dmstr\Collections\Command\CollectionCreateCommand;
use Dmstr\Collections\Command\CollectionDeleteCommand;
use Dmstr\Collections\Command\CollectionItemsCommand;
use Dmstr\Collections\Command\CollectionsCommand;
use Dmstr\Collections\Command\CollectionUpdateCommand;
use Dmstr\Collections\Command\CommandRunner;
use Dmstr\Collections\Command\ItemCreateCommand;
use Dmstr\Collections\Command\ItemDeleteCommand;
use Dmstr\Collections\Command\ItemReplaceCommand;
use Dmstr\Collections\Command\ItemsCommand;
use Dmstr\Collections\Command\SchemaVersionCreateCommand;
use Dmstr\Collections\Command\SchemaVersionDiscardCommand;
use Dmstr\Collections\Command\SchemaVersionPublishCommand;
use Dmstr\Collections\Command\SchemaVersionReplaceCommand;
use Dmstr\Collections\Command\SchemaVersionsCommand;
use Dmstr\Collections\Doctrine\JsonBooleanFunction;
use Dmstr\Collections\Doctrine\JsonDateFunction;
use Dmstr\Collections\Doctrine\JsonDateTimeFunction;
use Dmstr\Collections\Doctrine\JsonNumberFunction;
use Dmstr\Collections\Doctrine\JsonTextFunction;
use Dmstr\Collections\Doctrine\PublishedSchemaVersionGuard;
use Dmstr\Collections\Doctrine\SchemaJsonType;
use Dmstr\Collections\Doctrine\SchemaVersionDeletionGuard;
use Dmstr\Collections\Doctrine\SchemaVersionLogEntryListener;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Filter\CollectionFilterFields;
use Dmstr\Collections\Filter\FilterFieldReader;
use Dmstr\Collections\Filter\ListCriteriaReader;
use Dmstr\Collections\Filter\ReservedParameterNames;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Lifecycle\CollectionLifecycle;
use Dmstr\Collections\Lifecycle\DraftPublication;
use Dmstr\Collections\Lifecycle\LifecycleTransaction;
use Dmstr\Collections\Lifecycle\StoredVersions;
use Dmstr\Collections\OpenApi\CollectionItemsOpenApiFactory;
use Dmstr\Collections\OpenApi\CollectionVisibilityOpenApiFactory;
use Dmstr\Collections\OpenApi\NumberedNamesOpenApiNormalizer;
use Dmstr\Collections\Operation\CollectionOperations;
use Dmstr\Collections\Operation\ItemOperations;
use Dmstr\Collections\Operation\SchemaVersionOperations;
use Dmstr\Collections\Publish\SchemaVersionPublisher;
use Dmstr\Collections\Reference\BlockerFinder;
use Dmstr\Collections\Reference\CollectionReferenceGuard;
use Dmstr\Collections\Reference\DeletionExecutor;
use Dmstr\Collections\Reference\DeletionPlanner;
use Dmstr\Collections\Reference\ReferenceChecker;
use Dmstr\Collections\Reference\ReferenceIndex;
use Dmstr\Collections\Reference\ReferenceResolver;
use Dmstr\Collections\Reference\ReferenceSchemaWalker;
use Dmstr\Collections\Reference\ReferenceValueExtractor;
use Dmstr\Collections\Reference\TargetLocks;
use Dmstr\Collections\Schema\PublishedSchemaVersions;
use Dmstr\Collections\Schema\SchemaChecker;
use Dmstr\Collections\Security\CollectionAccess;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Security\CollectionVoter;
use Dmstr\Collections\Security\RegisteredPermissions;
use Dmstr\Collections\Security\RegisteredPermissionsPass;
use Dmstr\Collections\Security\TrustedResourceAccessChecker;
use Dmstr\Collections\Security\TrustedRun;
use Dmstr\Collections\Serializer\SchemaVersionNormalizer;
use Dmstr\Collections\State\ContentCollectionProcessor;
use Dmstr\Collections\State\ContentCollectionProvider;
use Dmstr\Collections\State\ItemChangeProcessor;
use Dmstr\Collections\State\ItemCreateProcessor;
use Dmstr\Collections\State\ItemIdUriVariableTransformer;
use Dmstr\Collections\State\ItemProvider;
use Dmstr\Collections\State\ItemStatusLoader;
use Dmstr\Collections\State\PaginatedQuery;
use Dmstr\Collections\State\SchemaVersionProcessor;
use Dmstr\Collections\State\SchemaVersionProvider;
use Dmstr\Collections\State\VisibleCollections;
use Dmstr\Collections\Validation\ItemDataValidator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Structured content: a {@see Entity\ContentCollection} owns versioned JSON
 * schemas ({@see Entity\SchemaVersion}, draft or published) and items
 * ({@see Entity\Item}) whose data belongs to one schema version.
 *
 * The bundle provides
 *  - the Doctrine ORM mapping of its entities (attributes in `src/Entity`);
 *  - the Doctrine type {@see SchemaJsonType} of the schema column;
 *  - the DQL functions `COLLECTIONS_*`, which read a field of item data
 *    ({@see Doctrine\JsonFieldFunction});
 *  - the migrations of its tables (namespace `Dmstr\Collections\Migrations`);
 *  - the abstract permissions of {@see CollectionsPermissions}, announced at
 *    the container tag {@see self::PERMISSION_TAG}; the host application
 *    decides which roles hold them;
 *  - the {@see CollectionVoter}, which decides whether the caller may read or
 *    write the items of a collection that names permissions of the host; the
 *    rule is in {@see CollectionAccess}, and {@see RegisteredPermissionsPass}
 *    collects the permissions the host knows;
 *  - the {@see TrustedRun}, in which nothing of this is checked, for the
 *    bundle's own commands only, and the {@see TrustedResourceAccessChecker},
 *    which shows the fields of the bundle's resources there;
 *  - the API resource `Item` below `/collections/{slug}/items` with its
 *    provider and processors, the query {@see PublishedSchemaVersions}, the
 *    {@see ItemDataValidator} and the {@see ItemWriter}, the one save
 *    path of items, which checks reference fields ({@see ReferenceChecker})
 *    and keeps the reference index ({@see ReferenceIndex});
 *  - the {@see CollectionReferenceGuard}, with which a host that deletes an
 *    entity treats the items that refer to it;
 *  - the API resource `ContentCollection` below `/collections` with its
 *    provider and processor; what a caller sees of collections, schema
 *    versions and items is decided by {@see VisibleCollections};
 *  - the API resource `SchemaVersion` below
 *    `/collections/{slug}/schema-versions` with its provider, processor and
 *    normalizer;
 *  - {@see CollectionOperations}, {@see SchemaVersionOperations} and
 *    {@see ItemOperations}, which the providers and processors of the three
 *    resources call and which need no request;
 *  - the console commands `collections:…`, one per operation of these
 *    resources, run by the {@see CommandRunner}; a host gives one a further
 *    name with a child definition and its own tag `console.command`;
 *  - the {@see SchemaChecker}, the complete check of a schema;
 *  - the {@see CollectionLifecycle}, the one way to create, change and
 *    delete collections and to take their schemas from draft to published
 *    version;
 *  - the {@see SchemaVersionPublisher}, which publishes a draft held as
 *    object, the guards that keep published versions immutable
 *    ({@see PublishedSchemaVersionGuard}, {@see SchemaVersionDeletionGuard})
 *    and the concrete item paths per published collection in the OpenAPI document
 *    ({@see CollectionItemsOpenApiFactory}), which only callers see who may
 *    use them ({@see CollectionVisibilityOpenApiFactory});
 *  - the audit of schema versions through Gedmo Loggable, when the host has
 *    an audit log ({@see SchemaVersionLogEntryListener}).
 */
final class CollectionsBundle extends AbstractBundle
{
    /** Container tag that announces a permission to the host's permission voter. */
    public const string PERMISSION_TAG = 'za7_core.permission';

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new RegisteredPermissionsPass());
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $permissions = $container->services()
            ->set(CollectionsPermissions::class)
            ->private();

        foreach (CollectionsPermissions::ALL as $permission) {
            $permissions->tag(self::PERMISSION_TAG, ['permission' => $permission]);
        }

        $services = $container->services();

        // Who may read and write the items of a collection.
        $services->set(RegisteredPermissions::class)
            // The permissions, set by RegisteredPermissionsPass.
            ->args([[]]);
        $services->set(TrustedRun::class)
            ->args([service('request_stack')]);
        $services->set(CollectionAccess::class)
            ->args([service(RegisteredPermissions::class), service('security.authorization_checker'), service(TrustedRun::class)]);
        $services->set(CollectionVoter::class)
            ->args([service(CollectionAccess::class)])
            ->tag('security.voter');
        $services->set(TrustedResourceAccessChecker::class)
            ->decorate('api_platform.security.resource_access_checker')
            ->args([service('.inner'), service(TrustedRun::class)]);

        // Schemas and validation.
        $services->set(PublishedSchemaVersions::class)
            ->args([service('doctrine')]);
        $services->set(SchemaChecker::class);
        $services->set(ItemDataValidator::class);
        $services->set(ReferenceSchemaWalker::class);

        // The fields by which items can be filtered and sorted, derived from the schema.
        $services->set(ReservedParameterNames::class)
            ->args([service('api_platform.pagination')]);
        $services->set(FilterFieldReader::class)
            ->args([service(ReservedParameterNames::class)]);
        $services->set(CollectionFilterFields::class)
            ->args([service(PublishedSchemaVersions::class), service(FilterFieldReader::class)]);
        $services->set(ListCriteriaReader::class)
            ->args([service(CollectionFilterFields::class), service(ReservedParameterNames::class)]);

        // References in item data: extraction, resolution, the checks at save time and the index.
        $services->set(ReferenceValueExtractor::class);
        $services->set(ReferenceResolver::class)
            ->args([
                service('api_platform.iri_converter'),
                service('api_platform.metadata.resource.name_collection_factory'),
                service('api_platform.metadata.resource.metadata_collection_factory'),
                service('api_platform.resource_class_resolver'),
                service('doctrine'),
            ]);
        $services->set(ReferenceChecker::class)
            ->args([
                service(ReferenceSchemaWalker::class),
                service(ReferenceValueExtractor::class),
                service(ReferenceResolver::class),
                service('security.authorization_checker'),
                service(TrustedRun::class),
            ]);
        $services->set(ReferenceIndex::class);
        $services->set(TargetLocks::class)
            ->args([service('doctrine')]);
        // What a deletion does to the items that refer to what is deleted, for items and for the host.
        $services->set(BlockerFinder::class)
            ->args([service(VisibleCollections::class), service(CollectionAccess::class), service('api_platform.iri_converter')]);
        $services->set(DeletionPlanner::class)
            ->args([service(BlockerFinder::class), service(ReferenceSchemaWalker::class)]);
        $services->set(DeletionExecutor::class)
            ->args([service(ItemDataValidator::class), service(ReferenceSchemaWalker::class)]);
        $services->set(CollectionReferenceGuard::class)
            ->args([service('doctrine'), service(ReferenceResolver::class), service(BlockerFinder::class), service(DeletionPlanner::class), service(DeletionExecutor::class)]);

        // The one save path of items.
        $services->set(ItemWriter::class)
            ->args([
                service('doctrine'),
                service(PublishedSchemaVersions::class),
                service(ItemDataValidator::class),
                service(ReferenceChecker::class),
                service(ReferenceIndex::class),
                service(TargetLocks::class),
                service(DeletionPlanner::class),
                service(DeletionExecutor::class),
            ]);

        // What the API shows of collections, the same for every resource.
        $services->set(VisibleCollections::class)
            ->args([service('doctrine'), service(CollectionAccess::class)]);
        $services->set(PaginatedQuery::class)
            ->args([service('api_platform.pagination')]);

        // What can be done with collections, schema versions and items, with or without a request.
        $services->set(CollectionOperations::class)
            ->args([
                service(VisibleCollections::class),
                service(PublishedSchemaVersions::class),
                service(PaginatedQuery::class),
                service(CollectionLifecycle::class),
            ]);
        $services->set(SchemaVersionOperations::class)
            ->args([service(VisibleCollections::class), service(PaginatedQuery::class), service(CollectionLifecycle::class)]);
        $services->set(ItemStatusLoader::class)
            ->args([service(PublishedSchemaVersions::class)]);
        $services->set(ItemOperations::class)
            ->args([
                service('doctrine'),
                service(VisibleCollections::class),
                service(PaginatedQuery::class),
                service(ItemStatusLoader::class),
                service(ListCriteriaReader::class),
                service(ItemWriter::class),
            ]);

        // API Platform state of the resource Item.
        $services->set(ItemIdUriVariableTransformer::class)
            // Before API Platform's own transformer of UUIDs (0).
            ->tag('api_platform.uri_variables.transformer', ['priority' => 100]);
        $services->set(ItemProvider::class)
            ->args([service(ItemOperations::class)])
            ->tag('api_platform.state_provider');
        $services->set(ItemCreateProcessor::class)
            ->args([service(ItemOperations::class)])
            ->tag('api_platform.state_processor');
        $services->set(ItemChangeProcessor::class)
            ->args([service(ItemOperations::class)])
            ->tag('api_platform.state_processor');

        // The same operations as console commands; name and description come from the attribute of the class.
        $services->set(CommandRunner::class)
            ->args([
                service(TrustedRun::class),
                service('api_platform.serializer'),
                service('api_platform.metadata.resource.metadata_collection_factory'),
                service('api_platform.pagination'),
            ]);
        foreach ([
            CollectionOperations::class => [
                CollectionsCommand::class,
                CollectionCreateCommand::class,
                CollectionUpdateCommand::class,
                CollectionDeleteCommand::class,
            ],
            SchemaVersionOperations::class => [
                SchemaVersionsCommand::class,
                SchemaVersionCreateCommand::class,
                SchemaVersionReplaceCommand::class,
                SchemaVersionDiscardCommand::class,
                SchemaVersionPublishCommand::class,
            ],
            ItemOperations::class => [
                ItemsCommand::class,
                ItemCreateCommand::class,
                ItemReplaceCommand::class,
                ItemDeleteCommand::class,
            ],
        ] as $operations => $commands) {
            foreach ($commands as $command) {
                $services->set($command)
                    ->args([service(CommandRunner::class), service($operations)])
                    ->tag('console.command');
            }
        }
        $services->set(CollectionItemsCommand::class)
            ->args([service(CommandRunner::class), service(ItemOperations::class), service('api_platform.iri_converter')])
            ->tag('console.command');

        // The lifecycle of collections and their schemas.
        $services->set(LifecycleTransaction::class)
            ->args([service('doctrine'), service(OpenApiDocumentInvalidatorInterface::class)]);
        $services->set(StoredVersions::class)
            ->args([service(PublishedSchemaVersions::class)]);
        $services->set(DraftPublication::class)
            ->args([service(LifecycleTransaction::class), service(SchemaChecker::class), service(StoredVersions::class)]);
        $services->set(CollectionLifecycle::class)
            ->args([
                service(LifecycleTransaction::class),
                service(StoredVersions::class),
                service(DraftPublication::class),
                service(SchemaChecker::class),
                service(RegisteredPermissions::class),
            ]);

        // API Platform state of the resource ContentCollection.
        $services->set(ContentCollectionProvider::class)
            ->args([service(CollectionOperations::class)])
            ->tag('api_platform.state_provider');
        $services->set(ContentCollectionProcessor::class)
            ->args([service(CollectionOperations::class)])
            ->tag('api_platform.state_processor');

        // API Platform state of the resource SchemaVersion, and its schema in the answers.
        $services->set(SchemaVersionProvider::class)
            ->args([service(SchemaVersionOperations::class)])
            ->tag('api_platform.state_provider');
        $services->set(SchemaVersionProcessor::class)
            ->args([service(SchemaVersionOperations::class)])
            ->tag('api_platform.state_processor');
        $services->set(SchemaVersionNormalizer::class)
            // Before the item normalizers of every format, which it calls.
            ->tag('serializer.normalizer', ['priority' => 0]);

        // Publishing, immutability of published versions and the API documentation per collection.
        $services->set(SchemaVersionPublisher::class)
            ->args([service(LifecycleTransaction::class), service(DraftPublication::class)]);
        $services->set(PublishedSchemaVersionGuard::class)
            ->tag('doctrine.orm.entity_listener', ['event' => 'preUpdate', 'entity' => SchemaVersion::class, 'method' => 'preUpdate']);
        $services->set(SchemaVersionDeletionGuard::class)
            // Late, so that deletions other listeners add are seen as well.
            ->tag('doctrine.event_listener', ['event' => 'onFlush', 'priority' => -1000]);
        $services->set(SchemaVersionLogEntryListener::class)
            // After Gedmo's listener (0), which creates the entries, and before the guard above.
            ->tag('doctrine.event_listener', ['event' => 'onFlush', 'priority' => -500]);
        $services->set(CollectionItemsOpenApiFactory::class)
            ->decorate('api_platform.openapi.factory', null, CollectionItemsOpenApiFactory::DECORATION_PRIORITY)
            ->args([service('.inner'), service(PublishedSchemaVersions::class), service(FilterFieldReader::class)]);
        $services->set(CollectionVisibilityOpenApiFactory::class)
            ->decorate('api_platform.openapi.factory', null, CollectionVisibilityOpenApiFactory::DECORATION_PRIORITY)
            ->args([
                service('.inner'),
                service('doctrine'),
                service(CollectionAccess::class),
                // Its own, because the utils-bundle registers the filter only while its discovery filter is on.
                inline_service(OpenApiDocumentFilter::class),
                service('request_stack'),
            ]);
        $services->set(NumberedNamesOpenApiNormalizer::class)
            ->decorate('api_platform.openapi.normalizer')
            ->args([service('.inner')]);
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $builder->prependExtensionConfig('doctrine', [
                'dbal' => [
                    // Named by a released migration: never remove or rename it.
                    'types' => [SchemaJsonType::NAME => SchemaJsonType::class],
                ],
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
                    // Prefixed, because hosts register JSON functions of their own.
                    'dql' => [
                        'string_functions' => [
                            JsonTextFunction::NAME => JsonTextFunction::class,
                            JsonBooleanFunction::NAME => JsonBooleanFunction::class,
                            JsonNumberFunction::NAME => JsonNumberFunction::class,
                            JsonDateFunction::NAME => JsonDateFunction::class,
                            JsonDateTimeFunction::NAME => JsonDateTimeFunction::class,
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
