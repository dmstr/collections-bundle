<!-- file generated with AI assistance: Claude Code - 2026-12-21 11:20:04 UTC -->

# CLAUDE.md

This is a public open-source package maintained under github.com/dmstr.

Symfony bundle for structured content: collections (`ContentCollection`) with versioned JSON schemas (`SchemaVersion`, draft or published) and items (`Item`) whose data belongs to one schema version and is stored as PostgreSQL JSONB. Version 0.1.0 holds the data model, its migration and the permissions. The unreleased branch adds the API Platform resource `Item` (read, list, create below `/collections/{slug}/items`), validation of item data with `opis/json-schema`, the service `SchemaVersionPublisher`, the guard that keeps published versions immutable and concrete OpenAPI paths per collection, and references from item data to entities and items (checked at save time, kept in the index table `collections_item_reference`). See `./README.md` for the concepts and the API.

## Language and publicity

**Everything in this repository is in English**: commit messages, code, comments, documentation, test names and test data, and all communication about it (pull requests, reviews, issues). The package is public and generic: do not reference private projects, customers, internal trackers or company internals, neither in code nor in examples nor in commit messages.

## Layout

- `src/CollectionsBundle.php`: the bundle (`AbstractBundle`); `prependExtension()` adds the ORM mapping `Collections` and the migrations path, `loadExtension()` registers the permission tags and every service of the bundle (no autowiring, no service discovery: each service is set with explicit arguments).
- `src/Entity/`: `ContentCollection`, `SchemaVersion`, `SchemaVersionStatus`, `Item`, `ItemReference` (the reference index, immutable rows), `TimestampsTrait` (ORM attributes); `Item` also carries the `#[ApiResource]` with its three operations.
- `src/State/`: `ItemProvider` (slug and id together, pagination, the collection for POST) and `ItemCreateProcessor` (reads and limits the body, hands the data to `ItemWriter`, maps its refusal to 422).
- `src/Item/`: `ItemWriter`, the one save path of items (`create()`, `update()`): validates against the newest published version, checks references, writes the item and its reference index in one transaction; `ItemWriteRefusedException`. Do not persist items with data past it.
- `src/Reference/`: `ReferenceSchemaWalker` (the one place that knows where reference fields may stand; used by publishing and saving), `ReferenceField`, `ReferenceSchemaScan`, `ReferenceValueExtractor` (values along the field segments), `ReferenceResolver` (IRI converter, canonical comparison, type, single identifier), `ReferenceChecker` (limits, form, `collections:item_read` for item targets before resolving, one message for every unresolvable value), `ReferenceIndex` (sync of `collections_item_reference`), and the value classes `ReferenceValue`, `ReferenceTarget`, `ReferenceEntry`, `ReferenceCheck`.
- `src/Schema/`: `PublishedSchemaVersions`, the one query for the newest published version; item creation, publishing and the OpenAPI decorator must agree on it, so do not query the current version elsewhere.
- `src/Validation/`: `ItemDataValidator` (opis/json-schema, no external loading, no opis extensions), `ItemDataViolation` (JSON pointer below `data`), `SchemaNotApplicableException`.
- `src/Publish/`: `SchemaVersionPublisher`, `PublishableSchemaRules` (size, depth, internal `$ref` only, refused keywords, malformed or misplaced reference fields through `ReferenceSchemaWalker`; shared with the OpenAPI decorator), `PublishRefusedException`.
- `src/OpenApi/`: `CollectionItemsOpenApiFactory`, the decorator of `api_platform.openapi.factory` that adds the concrete paths per published collection.
- `src/Doctrine/`: `PublishedSchemaVersionGuard` (`preUpdate` entity listener, registered through the tag `doctrine.orm.entity_listener`) and its exception.
- `src/Security/CollectionsPermissions.php`: the permission names and the list `ALL`.
- `migrations/`: namespace `Dmstr\Collections\Migrations`, one class per schema change.
- `tests/Unit` (suite `unit`, no database) and `tests/Integration` (suite `integration`, test kernel and PostgreSQL; database tests in the group `database`), configured in `phpunit.dist.xml`.
- `.github/workflows/tests.yml` and `.github/scripts/check-postgres-major.php`: CI.

## Database rules

The bundle supports PostgreSQL 16 and 17 only, and must run on both.

- **Migrations only through the Doctrine Schema API** (`$schema->createTable()`, `addColumn()`, …), no `addSql()` with hand-written DDL, so the migration produces exactly the schema the ORM mapping describes and the integration test's schema diff stays empty.
- **A released migration class is never changed.** A fix or a new column is a new migration class.
- **JSONB** is `Types::JSON` with the option `jsonb`: in the mapping `#[ORM\Column(type: Types::JSON, options: ['jsonb' => true])]`, in the migration `addColumn(..., Types::JSON, ['platformOptions' => ['jsonb' => true]])`. A plain `'jsonb' => true` column option in the migration is silently dropped by DBAL 3 and yields `json`.
- **The ORM schema diff does not see `json` versus `jsonb`**: `SchemaTool::getUpdateSchemaSql()` with DBAL 3 reports no difference between the two, so the integration tests check `information_schema.columns` for `data_type = 'jsonb'` separately. A new JSONB column needs its entry in that check.
- **Timestamps have whole seconds**: `Types::DATETIMETZ_IMMUTABLE` on PostgreSQL with DBAL 3 is `TIMESTAMP(0) WITH TIME ZONE`, so `created_at` and `updated_at` have no sub-second part. Two writes within the same second carry the same `updated_at`, and tests compare timestamps at second precision.
- **No SQL that only PostgreSQL 17 knows**: no `JSON_TABLE`, `JSON_QUERY`, `JSON_VALUE`, `JSON_EXISTS`, and no jsonpath item methods added in 17 such as `.number()`, `.string()`, `.boolean()`, `.integer()`.
- **Raw SQL uses `jsonb_exists()`** instead of the `?` operator, because PDO reads `?` as a placeholder.
- **Casts out of JSONB are guarded by `jsonb_typeof`** (e.g. cast `data->'price'` to `numeric` only where `jsonb_typeof(data->'price') = 'number'`), so one item with unexpected data cannot make a whole query fail.
- **Index and unique constraint names** are set explicitly and are equal in the mapping and the migration (`idx_collections_*`, `uniq_collections_*`). Add the indexes before the foreign keys in a migration, so DBAL adds no implicit index with a generated name. **Foreign keys stay unnamed**, so migration and ORM generate the same names.
- **Tables carry the prefix `collections_`.** The collection entity is `ContentCollection`, not `Collection`, to avoid confusion with Doctrine's `Collection`.
- Primary keys are UUIDs (`UuidType`, generated as UUID v7 in the constructor).

## Permissions

The permissions in `CollectionsPermissions` are abstract: the bundle grants no roles and ships no voter. Each permission is announced at the container tag `za7_core.permission` with the attribute `permission`; the host application maps them to its roles. A test pins exactly the four permissions `collections:schema_write`, `collections:schema_publish`, `collections:item_read` and `collections:item_write`: adding, renaming or removing one is a deliberate change of the test, the README and the changelog.

## API and schema rules

- **The operation name `collections_item_get` is fixed** (`Item::OPERATION_GET`). API Platform builds the item IRI `/collections/{slug}/items/{id}` from it, and the IRI converter, the OpenAPI decorator (which finds the generic operations by their operationId) and later code that references items rely on it. The same holds for `collections_item_list` and `collections_item_create`. Renaming one is a breaking change.
- **Slug and id are resolved together**, only complete UUIDs: an item must never be reachable through the slug of another collection. No partial UUID matching.
- **Published schema versions are immutable.** Items were validated against them and the cached documentation describes them; a new structure is a new version. Publishing goes through `SchemaVersionPublisher` only, which also invalidates the OpenAPI document after its commit; writing the status any other way leaves the cached document stale. `PublishedSchemaVersionGuard` refuses ORM flushes that change a published version; DQL and SQL bypass it, so do not write schema versions that way.
- **Nothing is loaded from outside**: `$ref` only as `#` or `#/<JSON pointer>` inside the schema, the base-URI keywords are refused (`PublishableSchemaRules::REFUSED_KEYWORDS`), and the opis loader has no resolver. Error messages never contain class names, queries, files or refused values.
- **The OpenAPI decorator stays at priority 0**, inside the document cache of the utils-bundle (`SecurityFilteredOpenApiFactory` at -1000); outside it, the database would be read on every request and the invalidation would have no effect. A test (`PublishInvalidatesOpenApiTest`) pins this.
- **References** are `format: iri-reference` with `x-resource` (an API Platform short name) or `x-collection` (a collection **slug**, unlike the utils-bundle's schema output, where `x-collection` is an endpoint path and the class is in `x-resource-class`). A value is accepted only when the IRI rebuilt from the resolved object equals it exactly (the IRI converter accepts non-canonical variants itself), and every refusal of an unresolvable value has the same message, so answers reveal no stored state. The permission for item targets is checked before resolving. Limits: 100 values per item (every non-null value, duplicates included), 1024 bytes per value. The index keeps one entry per item, field path and IRI; an unchanged save must write no row (compare before touching entities, Doctrine compares with `===`). Known gaps: no permission check for entity targets, orphaned entries when a target is deleted, no composite keys, IRIs compared in the router context, no reverse lookup.
- **`collections:schema_write` and `collections:schema_publish` are not enforced yet**: there is no REST operation for collections, schemas or publishing. A REST operation for one of them must check its permission.

## Dependencies

- `dmstr/api-platform-utils-bundle` is required as `^0.11.1 || ^0.12.0`. The bundle needs 0.12.0 (`OpenApiDocumentInvalidatorInterface`, the OpenAPI document cache); there is no release 0.11.1. The alternative only keeps the manifest resolvable in a project that installs a development branch of the utils-bundle under the alias `0.11.1`. CI injects nothing and installs 0.12.0 from Packagist. Teardown: remove the `^0.11.1` alternative and narrow the constraint to `^0.12.0` once the consuming projects have moved to 0.12, and note that in the changelog.
- `symfony/expression-language` is a hard requirement: without it API Platform cannot evaluate the `security` expressions, and the operations vanish from the OpenAPI document.
- `ext-sodium` is required by the utils-bundle (credential encryption).

## Tests

The tests run in Docker, against a PostgreSQL container and a PHP 8.5 container with `pdo_pgsql`; nothing needs to be installed on the host. `DATABASE_URL` selects the server (default in `phpunit.dist.xml`; the database name must end in `_test`). Run `vendor/bin/phpunit --testsuite unit`, then `vendor/bin/phpunit --testsuite integration`; the integration tests run the bundle migration (up, down to the first version, up again), compare the ORM mapping with the migrated schema and run the API, publishing and OpenAPI tests. Before claiming that a change works on both majors, run the integration suite against PostgreSQL 16 and 17.

The test kernel (`./tests/Kernel/TestKernel.php`) is the smallest host: FrameworkBundle, SecurityBundle, DoctrineBundle, DoctrineMigrationsBundle, ApiPlatformBundle, the utils-bundle (insecure test credential key) and this bundle. It serves the API below `/api` behind one stateless firewall, keeps the utils-bundle's document cache and discovery filter at their defaults (so the invalidation is really tested) and puts its project, cache and log directories in the system's temp directory, so API Platform finds the resource only because the bundle registers it. Requests authenticate with headers: `X-Test-User` names the user (none means anonymous, answered with 401), `X-Test-Permissions` lists the granted bundle permissions, comma-separated; `TestPermissionVoter` grants exactly those and denies everything else (fail-closed, no roles). The kernel also collects the permission tags into the parameter `test.permissions.registered`.

## CI

The workflow `Tests` runs on pushes to `main`, on pull requests and by hand (no push trigger for feature branches, which would run every pull request commit twice). Its matrix runs PHP 8.5 against the service images `postgres:16` and `postgres:17`; before the tests, `.github/scripts/check-postgres-major.php` fails the job when the server's major version or the `serverVersion` of `DATABASE_URL` differs from the job's `POSTGRES_MAJOR`.

## Packaging and releases

- No `composer.lock` in the repository: the host application resolves the versions; CI runs `composer update`.
- Commit messages follow Conventional Commits (`feat:`, `fix:`, `docs:`, `test:`, `ci:`, `chore:`, with `BREAKING CHANGE` where it applies).
- Versions come from Git tags, plain SemVer without a `v` prefix (`0.1.0`); a pushed tag is never moved or deleted. `CHANGELOG.md` follows Keep a Changelog, one section per released version.
