<!-- file generated with AI assistance: Claude Code - 2026-12-21 11:20:04 UTC -->

# dmstr/collections-bundle

Symfony bundle for structured content. A collection is a named set of content addressed by a unique slug. Its structure is described by versioned JSON schemas: a new schema version starts as draft and may still change, publishing fixes it. Items are the entries of a collection; the data of each item belongs to one schema version of that collection and is stored as PostgreSQL JSONB.

- [Status](#status)
- [Requirements](#requirements)
- [Installation](#installation)
- [Tables](#tables)
- [Permissions](#permissions)
- [Development and tests](#development-and-tests)
- [License](#license)

## Status

Version 0.1.0 contains the data model and its migration only: the entities `ContentCollection`, `SchemaVersion` and `Item`, the migration of their tables and the permissions. There is no API, no console command and no validation of item data against a schema yet; those follow in later releases.

## Requirements

- PHP 8.5
- Symfony 7.4
- Doctrine ORM 3, DBAL 3, DoctrineBundle and DoctrineMigrationsBundle
- PostgreSQL 16 or 17 (the bundle stores JSONB and is tested on both majors)

## Installation

```bash
composer require dmstr/collections-bundle
```

Register the bundle in `config/bundles.php`:

```php
return [
    // ...
    Dmstr\Collections\CollectionsBundle::class => ['all' => true],
];
```

The bundle prepends its configuration, so there is nothing to add by hand: the Doctrine ORM mapping `Collections` (attributes in `src/Entity`, prefix `Dmstr\Collections\Entity`) and the migrations path of the namespace `Dmstr\Collections\Migrations`. Create the tables with the application's migrations:

```bash
bin/console doctrine:migrations:migrate
```

## Tables

All tables carry the prefix `collections_` and a UUID primary key `id`, plus `created_at` and `updated_at` (`timestamptz`).

| Table | Entity | Content |
|---|---|---|
| `collections_collection` | `ContentCollection` | `slug` (unique) and `name` |
| `collections_schema_version` | `SchemaVersion` | `collection_id`, `version` (unique per collection), `status` (`draft` or `published`), `schema` (JSONB) |
| `collections_item` | `Item` | `collection_id`, `schema_version_id`, `data` (JSONB) |

The entity is called `ContentCollection` rather than `Collection` to avoid confusion with Doctrine's `Collection` interface.

## Permissions

The bundle checks four permissions, defined in `Dmstr\Collections\Security\CollectionsPermissions`:

| Permission | Allows |
|---|---|
| `collections:schema_write` | create collections and change the draft schema of a collection |
| `collections:schema_publish` | publish a draft schema version |
| `collections:item_read` | read the items of a collection |
| `collections:item_write` | create, update and delete the items of a collection |

The permissions are abstract: the bundle grants none of them to any role. Each one is announced at the container tag `za7_core.permission` with the attribute `permission`, so the host application can collect them, map them to its roles and decide them with its own voter.

## Development and tests

The integration tests need a PostgreSQL server (16 or 17) with an empty database whose name ends in `_test`. Start one, for example with Docker:

```bash
docker run --rm -d --name collections-test-db -p 5432:5432 \
    -e POSTGRES_USER=app -e POSTGRES_PASSWORD=app \
    -e POSTGRES_DB=collections_test postgres:17
```

Then install the dependencies and run the tests:

```bash
composer install
vendor/bin/phpunit --testsuite unit
vendor/bin/phpunit --testsuite integration
```

The suite `unit` needs no database. The suite `integration` boots a test kernel, runs the bundle migration (up, down to the first version, up again) and compares the ORM mapping with the migrated schema. It reads the server from `DATABASE_URL`; override it for another server or major version:

```bash
DATABASE_URL='postgresql://app:app@127.0.0.1:5432/collections_test?serverVersion=16&charset=utf8' \
    vendor/bin/phpunit
```

The package ships no `composer.lock`, so `composer install` resolves the highest versions the constraints allow. The workflow `Tests` runs both suites on PostgreSQL 16 and 17 and first checks that each job really talks to the major version it names (`.github/scripts/check-postgres-major.php`, runnable locally with `DATABASE_URL` and `POSTGRES_MAJOR` set).

## License

MIT, see [LICENSE](LICENSE).
