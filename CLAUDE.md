<!-- file generated with AI assistance: Claude Code - 2026-12-21 11:20:04 UTC -->

# CLAUDE.md

This is a public open-source package maintained under github.com/dmstr.

Symfony bundle for structured content: collections (`ContentCollection`) with versioned JSON schemas (`SchemaVersion`, draft or published) and items (`Item`) whose data belongs to one schema version and is stored as PostgreSQL JSONB. Version 0.1.0 holds the data model, its migration and the permissions; there is no API yet. See `README.md` for the concepts.

## Language and publicity

**Everything in this repository is in English**: commit messages, code, comments, documentation, test names and test data, and all communication about it (pull requests, reviews, issues). The package is public and generic: do not reference private projects, customers, internal trackers or company internals, neither in code nor in examples nor in commit messages.

## Layout

- `src/CollectionsBundle.php`: the bundle (`AbstractBundle`); prepends the ORM mapping `Collections` and the migrations path, registers the permission tags.
- `src/Entity/`: `ContentCollection`, `SchemaVersion`, `SchemaVersionStatus`, `Item`, `TimestampsTrait` (ORM attributes).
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

## Tests

The tests run in Docker, against a PostgreSQL container and a PHP 8.5 container with `pdo_pgsql`; nothing needs to be installed on the host. `DATABASE_URL` selects the server (default in `phpunit.dist.xml`; the database name must end in `_test`). Run `vendor/bin/phpunit --testsuite unit`, then `vendor/bin/phpunit --testsuite integration`; the integration tests run the bundle migration (up, down to the first version, up again) and compare the ORM mapping with the migrated schema. Before claiming that a change works on both majors, run the integration suite against PostgreSQL 16 and 17.

## CI

The workflow `Tests` runs on pushes to `main`, on pull requests and by hand (no push trigger for feature branches, which would run every pull request commit twice). Its matrix runs PHP 8.5 against the service images `postgres:16` and `postgres:17`; before the tests, `.github/scripts/check-postgres-major.php` fails the job when the server's major version or the `serverVersion` of `DATABASE_URL` differs from the job's `POSTGRES_MAJOR`.

## Packaging and releases

- No `composer.lock` in the repository: the host application resolves the versions; CI runs `composer update`.
- Commit messages follow Conventional Commits (`feat:`, `fix:`, `docs:`, `test:`, `ci:`, `chore:`, with `BREAKING CHANGE` where it applies).
- Versions come from Git tags, plain SemVer without a `v` prefix (`0.1.0`); a pushed tag is never moved or deleted. `CHANGELOG.md` follows Keep a Changelog, one section per released version.
