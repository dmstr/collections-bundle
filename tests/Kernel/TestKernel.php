<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:20:18 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use ApiPlatform\Symfony\Bundle\ApiPlatformBundle;
use Dmstr\ApiPlatformUtils\ApiPlatformUtilsBundle;
use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;
use Dmstr\Collections\CollectionsBundle;
use Dmstr\Collections\Command\CollectionsCommand;
use Dmstr\Collections\Command\ItemsCommand;
use Dmstr\Collections\Command\SchemaVersionDiscardCommand;
use Dmstr\Collections\Security\TrustedResourceAccessChecker;
use Dmstr\DoctrineAuditLog\DoctrineAuditLogBundle;
use Dmstr\DoctrineAuditLog\Entity\LogEntry;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Gedmo\Loggable\Entity\MappedSuperclass\AbstractLogEntry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * The smallest host of the bundle: FrameworkBundle, SecurityBundle,
 * DoctrineBundle, DoctrineMigrationsBundle, ApiPlatformBundle,
 * ApiPlatformUtilsBundle and CollectionsBundle, nothing else. In particular
 * no platform package that would collect the permission tags or map
 * permissions to roles, so the tests prove the bundle stands on its own.
 *
 * - Doctrine: the connection comes from `DATABASE_URL`; `auto_mapping` is
 *   off and the kernel maps only the test fixtures, the bundle prepends its
 *   own mapping and its migrations path.
 * - API Platform below {@see self::API_PREFIX}: `api_platform.mapping.paths`
 *   holds only the test fixtures ({@see self::FIXTURE_ENTITY_DIR}), and the
 *   project directory ({@see self::getProjectDir()}) holds none of API
 *   Platform's default resource directories, so a resource of the bundle is
 *   found only when the bundle registers it itself.
 * - Test fixtures: `Widget`, `Gadget`, `Pairing`, `Vehicle` and `Car` in
 *   {@see self::FIXTURE_ENTITY_DIR}, mapped for Doctrine and API Platform
 *   here only (tables `fixture…`, created by {@see TestDatabase}), as
 *   reference targets of other resources. Some can be deleted, the way a
 *   host does it with the guard ({@see GuardedDeleteProcessor}).
 * - dmstr/api-platform-utils-bundle with the insecure test key
 *   {@see self::INSECURE_TEST_KEY}; its discovery filter and the OpenAPI
 *   document cache keep their defaults (on, lifetime above 0), so the
 *   invalidator really drops cached documents. Tests reach it through the
 *   public alias {@see OpenApiDocumentInvalidatorInterface}
 *   ({@see self::process()}).
 * - Security: one stateless firewall on {@see self::API_PREFIX} with
 *   {@see TestHeaderAuthenticator} (header `X-Test-User`; without it the
 *   request is anonymous) and {@see TestPermissionVoter}, which grants the
 *   permissions listed in the header `X-Test-Permissions`, those of the
 *   bundle and {@see self::HOST_PERMISSIONS}. No
 *   roles, no `access_control`: the operations check their permissions
 *   themselves. The access decision manager is affirmative and denies when
 *   every voter abstains (fail-closed).
 * - Permissions: the host announces {@see self::HOST_PERMISSIONS} at one
 *   service of its own ({@see self::HOST_PERMISSIONS_SERVICE}).
 *   {@see self::process()} collects the `permission` attribute of every
 *   other {@see CollectionsBundle::PERMISSION_TAG} tag, i.e. what the bundle
 *   announces, into the sorted parameter
 *   {@see self::PERMISSIONS_REGISTERED_PARAMETER}, as a host's permission
 *   registry would. The tagged services are private and unused,
 *   so the compiled container drops them and their tags; the parameter
 *   stays.
 * - Project, cache, log and config directories below the system's temp
 *   directory ({@see self::tmpDir()}), one per environment.
 * - The environment {@see self::AUDIT_ENVIRONMENT} is a host with an audit
 *   log: the same, plus DoctrineAuditLogBundle and what that bundle leaves
 *   to its host ({@see self::configureAuditLog()}). It is an environment of
 *   its own, so that every other test proves the bundle works without one.
 * - The environment {@see self::LIST_PARAMETERS_ENVIRONMENT} is a host with
 *   other settings for the query parameters of lists.
 * - {@see self::CONSOLE_ENVIRONMENT} is a host with further names for
 *   commands of the bundle and a largest page size,
 *   {@see self::UNPAGED_ENVIRONMENT} one without pages.
 * - The resource `Vault` in {@see self::HOST_RESOURCE_DIR} is one of the host
 *   that is no entity, with {@see VaultVoter}. The environment
 *   {@see self::UNDECORATED_ENVIRONMENT} lacks the bundle's
 *   {@see TrustedResourceAccessChecker}, to compare the answers.
 */
final class TestKernel extends Kernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    public const string PERMISSIONS_REGISTERED_PARAMETER = 'test.permissions.registered';

    /** Id of the service that announces {@see self::HOST_PERMISSIONS}, one tag each. */
    public const string HOST_PERMISSIONS_SERVICE = 'test.host_permissions';

    public const string HOST_RECIPES_READ = 'host:recipes:read';
    public const string HOST_RECIPES_WRITE = 'host:recipes:write';
    public const string HOST_STAFF_READ = 'host:staff:read';
    public const string HOST_STAFF_WRITE = 'host:staff:write';

    /** @var list<string> permissions of the host, which a collection may name */
    public const array HOST_PERMISSIONS = [
        self::HOST_RECIPES_READ,
        self::HOST_RECIPES_WRITE,
        self::HOST_STAFF_READ,
        self::HOST_STAFF_WRITE,
    ];

    public const string API_PREFIX = '/api';

    /** `bootKernel(['environment' => TestKernel::AUDIT_ENVIRONMENT])` boots the host with an audit log. */
    public const string AUDIT_ENVIRONMENT = 'audit';

    /**
     * A host that refuses undeclared query parameters, names those of the
     * pagination itself and lets the caller choose the page size.
     */
    public const string LIST_PARAMETERS_ENVIRONMENT = 'list_parameters';

    /** A host that names commands of the bundle itself and lets the caller choose a page size up to {@see self::MAX_PAGE_SIZE}. */
    public const string CONSOLE_ENVIRONMENT = 'console';
    public const int MAX_PAGE_SIZE = 2;

    /** The names, each for one command of the bundle. */
    public const array COMMAND_ALIASES = [
        'host:collections' => CollectionsCommand::class,
        'host:drafts:drop' => SchemaVersionDiscardCommand::class,
        'host:content' => ItemsCommand::class,
    ];

    /** A host that does not divide lists into pages. */
    public const string UNPAGED_ENVIRONMENT = 'unpaged';

    /** The same host with the access checker of API Platform as it is, without the decorator of the bundle. */
    public const string UNDECORATED_ENVIRONMENT = 'undecorated';

    /** Test-only resource of the host, not mapped for Doctrine. */
    public const string HOST_RESOURCE_DIR = __DIR__.'/Resource';

    /** Test-only resources and entities ({@see \Dmstr\Collections\Tests\Fixtures\Entity}), tables `fixture_*`. */
    public const string FIXTURE_ENTITY_DIR = __DIR__.'/../Fixtures/Entity';

    public const string FIXTURE_ENTITY_NAMESPACE = 'Dmstr\\Collections\\Tests\\Fixtures\\Entity';

    /**
     * Publicly known, insecure credential key (32 raw bytes, as a host
     * passes `%env(base64:CREDENTIALS_ENCRYPTION_KEY)%`), required by
     * dmstr/api-platform-utils-bundle; for the tests only.
     */
    public const string INSECURE_TEST_KEY = 'collections-insecure-test-key-32';

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
        yield new DoctrineBundle();
        yield new DoctrineMigrationsBundle();
        yield new ApiPlatformBundle();
        yield new ApiPlatformUtilsBundle();
        yield new CollectionsBundle();
        if (self::AUDIT_ENVIRONMENT === $this->environment) {
            yield new DoctrineAuditLogBundle();
        }
    }

    /**
     * A host project directory outside the bundle, without `src/Entity`,
     * `src/ApiResource` or `config/api_platform`. Were it the repository
     * root, API Platform's default `<project_dir>/src/Entity` would be the
     * bundle's entity directory, and the API tests would pass even if the
     * bundle did not register its resources itself.
     */
    public function getProjectDir(): string
    {
        return self::tmpDir().'/'.$this->environment;
    }

    public function getCacheDir(): string
    {
        return self::tmpDir().'/'.$this->environment.'/cache';
    }

    public function getLogDir(): string
    {
        return self::tmpDir().'/'.$this->environment.'/log';
    }

    public function process(ContainerBuilder $container): void
    {
        $registered = [];
        foreach ($container->findTaggedServiceIds(CollectionsBundle::PERMISSION_TAG) as $id => $tags) {
            if (self::HOST_PERMISSIONS_SERVICE === $id) {
                continue;
            }
            foreach ($tags as $attributes) {
                if (\is_string($attributes['permission'] ?? null)) {
                    $registered[$attributes['permission']] = true;
                }
            }
        }
        $registered = array_keys($registered);
        sort($registered);
        $container->setParameter(self::PERMISSIONS_REGISTERED_PARAMETER, $registered);

        // Private in the utils bundle and unused until the bundle calls it;
        // public, so that tests get the real service and it is not removed.
        $container->getAlias(OpenApiDocumentInvalidatorInterface::class)->setPublic(true);

        if (self::UNDECORATED_ENVIRONMENT === $this->environment) {
            $container->removeDefinition(TrustedResourceAccessChecker::class);
        }
    }

    private static function tmpDir(): string
    {
        return sys_get_temp_dir().'/dmstr-collections-bundle-tests';
    }

    /**
     * Not the repository root's `config/`: in debug mode FrameworkBundle
     * dumps `reference.php` into an existing config directory. This one does
     * not exist, so nothing is written.
     */
    private function getConfigDir(): string
    {
        return self::tmpDir().'/'.$this->environment.'/config';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test' => true,
            'secret' => 'test-secret',
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['default_uri' => 'http://localhost'],
            'property_info' => ['with_constructor_extractor' => true],
        ]);

        $container->extension('security', [
            'providers' => [
                // The authenticator builds its users itself.
                'test_users' => ['memory' => ['users' => []]],
            ],
            'access_decision_manager' => [
                'strategy' => 'affirmative',
                'allow_if_all_abstain' => false,
            ],
            'firewalls' => [
                'api' => [
                    'pattern' => '^'.self::API_PREFIX,
                    'stateless' => true,
                    'provider' => 'test_users',
                    'custom_authenticators' => [TestHeaderAuthenticator::class],
                    'entry_point' => TestHeaderAuthenticator::class,
                ],
            ],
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
                // Test-only reference targets, never the bundle's src/Entity.
                'mappings' => [
                    'CollectionsTestFixtures' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => self::FIXTURE_ENTITY_DIR,
                        'prefix' => self::FIXTURE_ENTITY_NAMESPACE,
                    ],
                ],
            ],
        ]);

        $container->extension('doctrine_migrations', [
            'storage' => [
                'table_storage' => ['table_name' => 'doctrine_migration_versions'],
            ],
        ]);

        $container->extension('api_platform', [
            'title' => 'collections-bundle tests',
            // JSON-LD is the default; hosts often offer plain JSON as well.
            'formats' => [
                'jsonld' => ['application/ld+json'],
                'json' => ['application/json'],
            ],
            'docs_formats' => [
                'jsonld' => ['application/ld+json'],
                'jsonopenapi' => ['application/vnd.openapi+json'],
            ],
            'defaults' => [
                'stateless' => true,
            ],
            'serializer' => ['hydra_prefix' => true],
            'enable_swagger_ui' => false,
            'enable_re_doc' => false,
            // Only the test fixtures; the bundle registers `Item` itself.
            'mapping' => ['paths' => [self::FIXTURE_ENTITY_DIR, self::HOST_RESOURCE_DIR]],
        ]);

        $container->extension('dmstr_api_platform_utils', [
            'credential_encryption' => [
                'key' => self::INSECURE_TEST_KEY,
            ],
        ]);

        if (self::AUDIT_ENVIRONMENT === $this->environment) {
            self::configureAuditLog($container);
        }
        if (self::LIST_PARAMETERS_ENVIRONMENT === $this->environment) {
            $container->extension('api_platform', [
                'defaults' => [
                    'strict_query_parameter_validation' => true,
                    'pagination_client_items_per_page' => true,
                ],
                'collection' => ['pagination' => ['page_parameter_name' => 'p', 'items_per_page_parameter_name' => 'size']],
            ]);
        }

        if (self::CONSOLE_ENVIRONMENT === $this->environment) {
            $container->extension('api_platform', ['defaults' => ['pagination_client_items_per_page' => true, 'pagination_maximum_items_per_page' => self::MAX_PAGE_SIZE]]);
            $aliases = $container->services();
            foreach (self::COMMAND_ALIASES as $name => $class) {
                $aliases->set('test.command.'.$name)->parent($class)->tag('console.command', ['command' => $name]);
            }
        }
        if (self::UNPAGED_ENVIRONMENT === $this->environment) {
            $container->extension('api_platform', ['defaults' => ['pagination_enabled' => false]]);
        }

        $services = $container->services()
            ->defaults()
            ->autowire()
            ->autoconfigure();

        $services->set(TestHeaderAuthenticator::class);
        // Autoconfiguration adds the `security.voter` tag.
        $services->set(TestPermissionVoter::class);
        // Autoconfiguration adds the `api_platform.state_processor` tag.
        $services->set(GuardedDeleteProcessor::class);
        // Both are tagged by autoconfiguration as well.
        $services->set(VaultProvider::class);
        $services->set(VaultVoter::class);

        $hostPermissions = $services->set(self::HOST_PERMISSIONS_SERVICE, \stdClass::class);
        foreach (self::HOST_PERMISSIONS as $permission) {
            $hostPermissions->tag(CollectionsBundle::PERMISSION_TAG, ['permission' => $permission]);
        }
    }

    /** DoctrineAuditLogBundle maps neither its entity nor the superclass of it, and ids are identity columns in its migration. */
    private static function configureAuditLog(ContainerConfigurator $container): void
    {
        $mappings = [];
        foreach (['AuditLog' => LogEntry::class, 'GedmoLoggable' => AbstractLogEntry::class] as $name => $class) {
            $reflection = new \ReflectionClass($class);
            $mappings[$name] = [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => \dirname((string) $reflection->getFileName()),
                'prefix' => $reflection->getNamespaceName(),
            ];
        }

        $container->extension('doctrine', [
            'orm' => [
                'identity_generation_preferences' => [PostgreSQLPlatform::class => 'identity'],
                'mappings' => $mappings,
            ],
        ]);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('.', 'api_platform')->prefix(self::API_PREFIX);
    }
}
