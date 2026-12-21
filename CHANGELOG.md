<!-- file generated with AI assistance: Claude Code - 2026-12-21 11:20:04 UTC -->

# Changelog

All notable changes to this bundle. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow [SemVer](https://semver.org/) and come from the Git tags.

## [0.1.0] - 2026-12-21

First release: the data model of structured content and its migration. There is no API yet.

### Added

- `Dmstr\Collections\CollectionsBundle`, which prepends the Doctrine ORM mapping `Collections` and the migrations path of `Dmstr\Collections\Migrations`.
- The entities `ContentCollection` (table `collections_collection`, unique slug), `SchemaVersion` (table `collections_schema_version`, numbered per collection, status `draft` or `published`, schema as JSONB) and `Item` (table `collections_item`, data as JSONB, belongs to one schema version), each with `created_at` and `updated_at`.
- The migration `Version20261221120000`, written with the Doctrine Schema API, which creates the three tables.
- The abstract permissions `collections:schema_write`, `collections:schema_publish`, `collections:item_read` and `collections:item_write`, announced at the container tag `za7_core.permission`; the bundle grants no roles.
- The workflow `Tests`, which runs the unit and integration suites on PostgreSQL 16 and 17 and checks the server's major version of each job first.

[0.1.0]: https://github.com/dmstr/collections-bundle/releases/tag/0.1.0
