<!-- file generated with AI assistance: Claude Code - 2026-12-21 11:20:04 UTC -->

# Changelog

All notable changes to this bundle. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow [SemVer](https://semver.org/) and come from the Git tags.

## [Unreleased]

The lifecycle of collections and their schemas as a service, a complete check of every schema, and a storage that keeps schemas as written. Run the migrations after updating.

### Added

- `CollectionLifecycle`, the service that creates, changes and deletes collections, creates, replaces and discards their drafts and publishes them. Changing, discarding and publishing a draft take the token of the state the caller saw (`draftToken()`); an outdated token is refused. Refusals are `CollectionNotFoundException`, `LifecycleConflictException` and `InvalidLifecycleInputException` (meant for 404, 409 and 422), all of them `LifecycleRefusedException`; they write nothing and keep the entity manager open. The service refuses to run inside an open transaction or with pending changes in the entity manager. It checks no permission, and there is no REST operation yet.
- `SchemaChecker`, the complete check of a schema: the size, depth, reference and keyword rules of 0.2.0, draft 2020-12 as the only dialect, `$ref` only to places where a schema stands, no reference cycle that never reaches a property or an array item, the official meta-schema (shipped in `./resources/json-schema/draft-2020-12`, nothing is fetched), and the compilation of every subschema.
- `SchemaVersion::getSchemaObject()` and `getSchemaJson()`, which return the schema without loss; the constructor and `setSchema()` accept `\stdClass` besides arrays. `SchemaJson` is the one place that encodes and decodes schemas.
- `ContentCollection` has an optional group (`getGroupName()`, `setGroupName()`) and a priority (`getPriority()`, `setPriority()`).
- `SchemaVersionDeletionGuard`, an `onFlush` listener that refuses to delete a published version through the ORM.
- The migration `Version20261222120000`: `schema` becomes `json`, a partial unique index allows one draft per collection, `collections_schema_version` gets `revision`, `collections_collection` gets `group_name` and `priority`. Migrating down loses the key order of the schemas and the values of the new columns, and fails on a schema that contains `\u0000`.

### Changed

- **BREAKING** A collection has at most one draft. The migration stops with a message naming the slugs when a collection has more, before it changes anything: publish or delete the surplus drafts, then migrate again.
- **BREAKING** The column `collections_schema_version.schema` is `json` instead of `jsonb`, with the bundle's own DBAL type `collections_schema_json`. SQL and DQL of the host can no longer use `=`, `DISTINCT` or `GROUP BY` on it, nor operators only `jsonb` has; cast it to `jsonb` there. Key order that `jsonb` has lost, and `{}` that 0.2.0 stored as `[]`, are not restored.
- **BREAKING** Publishing runs the complete check, so schemas 0.2.0 accepted can be refused: errors below the root, another `$schema` than draft 2020-12, a `$ref` to something that is no schema, pure reference cycles. A PHP array `'properties' => []` is a JSON list and is refused at any depth, while 0.2.0 refused it in the root schema only; write `'properties' => new \stdClass()`. Versions that are published already stay as they are.
- **BREAKING** Publishing refuses a schema equal to the one of the current version, key order included. A host that republished unchanged schemas has to skip them.
- **BREAKING** The constructor of `SchemaVersionPublisher` has changed. Get the service from the container instead of creating it.
- **BREAKING** Deleting a `SchemaVersion` through the ORM needs an open transaction around the flush, drafts included, and a published version cannot be deleted that way at all. Use `CollectionLifecycle::discardDraft()` and `deleteCollection()`, or wrap the flush in a transaction.
- **BREAKING** `SchemaVersion` has a revision for Doctrine's optimistic locking: a flush that changes a version another process has written since it was loaded fails with an `OptimisticLockException`. Reload the version and try again.
- `SchemaVersionPublisher` shares its logic with `CollectionLifecycle::publishDraft()`: it locks the collection before the version, and an exception other than a refusal closes the entity manager.
- `PublishedSchemaVersionGuard` refuses changes of the number and the collection of a published version as well.
- The order of keys counts when schemas are compared: saving a schema with another key order writes the row.
- The OpenAPI document shows the schema of a collection with its stored key order, empty objects and empty arrays.
- `ReferenceSchemaWalker` reports at most 20 problems per schema.

### Removed

- **BREAKING** `ContentCollection::setSlug()`: item IRIs and references contain the slug, so it is fixed. Create a new collection instead.
- **BREAKING** `PublishRefusedException::notCompilable()`; the refusal of the complete check, with the JSON pointer of the refused part, takes its place.

### Fixed

- An item saved against a schema with a pure reference cycle no longer ends the PHP process at its memory limit; the answer is 422, because the schema cannot be applied.
- `PublishedSchemaVersionGuard` decides by the stored status, so a version loaded as draft and published by another process meanwhile can no longer be changed.
- Properties named `0`, `1`, … reach the OpenAPI document as an object instead of a list, and a `$ref` below a property that is named like a data keyword, such as `default`, is rewritten to its place in the document.

## [0.2.0] - 2026-12-21

The items API: read, list and create items below the slug of their collection, validated against the newest published schema version, plus publishing of schema versions and concrete OpenAPI paths per collection.

### Added

- The API Platform resource `Item` with `GET /collections/{slug}/items/{id}` (`collections_item_get`, the operation the item IRI is built from), `GET /collections/{slug}/items` (`collections_item_list`) and `POST /collections/{slug}/items` (`collections_item_create`, body `{"data": {...}}`, 201), below the host's route prefix. The envelope has `id`, `schemaVersion` (the version number) and `data`. Reading needs `collections:item_read`, creating `collections:item_write`.
- `ItemProvider`, which loads an item by slug and id together: a foreign or unknown slug, an id that is not a complete UUID and a partial UUID answer 404; the list of an unknown slug is 404.
- `ItemCreateProcessor`, which reads the body itself (at most 64 KiB, else 413; at most 32 nesting levels and exactly the key `data` with an object, else 400), validates `data` against the newest published schema version and stores the item on it; no published version is 422, mismatching data 422 with one violation per mismatch and `propertyPath` as JSON pointer below `data` (`data/title`).
- `ItemDataValidator`, based on `opis/json-schema`, without loading anything from outside and without the opis extensions; `validateItem()` validates a stored item against its own schema version.
- `PublishedSchemaVersions`, the one query for the newest published version of a collection or of every collection.
- `SchemaVersionPublisher::publish()`, which publishes a stored draft version. It refuses published versions, schemas over 64 KiB or 32 levels, `$ref` values other than `#` and `#/<JSON pointer>` resolving inside the schema, the keywords `$id`, `$anchor`, `$dynamicAnchor`, `$dynamicRef`, `$recursiveRef` and `$recursiveAnchor`, schemas whose root cannot be compiled, and versions changed meanwhile (row lock). After the commit it invalidates the cached OpenAPI documents of `dmstr/api-platform-utils-bundle`. Service only, no REST operation yet; it checks no permission, so `collections:schema_publish` is not enforced in this release.
- `PublishedSchemaVersionGuard`, a `preUpdate` entity listener that refuses every flush changing the schema or status of a published version; DQL and SQL bypass it.
- References in item data: a string field with `format: iri-reference` and `x-resource` (API Platform short name of an entity) or `x-collection` (slug of a collection of this bundle) holds the IRI of its target. `ReferenceSchemaWalker` finds these fields along `properties` and `items`; publishing refuses malformed or misplaced reference fields and `x-resource: Item`.
- `ItemWriter`, the one save path of items, with `create()` and `update()`; both validate against the newest published schema version, and a valid update lifts the item to it. An unchanged update writes nothing.
- Reference checks at save time (`ReferenceChecker`, `ReferenceResolver`): at most 100 reference values per item (every non-null value counts, duplicates included) and 1024 bytes per value, a local path that resolves through API Platform's IRI converter and rebuilds to exactly the same string, the type named by the field, a single identifier, and `collections:item_read` for item targets (checked before the lookup). Refusals are 422 violations at the value's path below `data` with one message for every kind of unresolvable value.
- The reference index `collections_item_reference` (`ItemReference`, migration `Version20261221130000`): one entry per item, field path and target IRI with target type, identifier and, for item targets, the target collection; synced in the transaction of the item write, unchanged entries are kept, entries are deleted with their item (`ON DELETE CASCADE`).
- `CollectionItemsOpenApiFactory`, which adds for every collection with a published version the paths `/collections/<slug>/items` and `/collections/<slug>/items/{id}` with the operationIds `collections_<name>_item_list`, `collections_<name>_item_create` and `collections_<name>_item_get` and the component `CollectionsItemData.<name>`, next to the generic paths. It sits inside the document cache of the utils-bundle. The concrete paths are visible to every caller who may read the documentation; calling them still needs the item permissions.

### Changed

- New requirements: `api-platform/core` `^4.4.8`, `dmstr/api-platform-utils-bundle` `^0.11.1 || ^0.12.0` (0.12.0 brings the OpenAPI document invalidation; the `0.11.1` alternative only serves a development branch installed under that alias and will be dropped), `opis/json-schema` `^2.6`, `ext-sodium`, `symfony/cache-contracts` `^3` and the Symfony packages `security-bundle`, `security-core`, `serializer`, `validator`, `property-access` and `expression-language` (without it, operations with `security` vanish from the OpenAPI document).
- The test kernel maps the test resources `Widget`, `Gadget` and `Pairing` as reference targets.
- The test kernel boots API Platform and the utils-bundle below `/api`, with a header authenticator (`X-Test-User`), a fail-closed permission voter (`X-Test-Permissions`) and its project directory in the system's temp directory.

## [0.1.0] - 2026-12-21

First release: the data model of structured content and its migration. There is no API yet.

### Added

- `Dmstr\Collections\CollectionsBundle`, which prepends the Doctrine ORM mapping `Collections` and the migrations path of `Dmstr\Collections\Migrations`.
- The entities `ContentCollection` (table `collections_collection`, unique slug), `SchemaVersion` (table `collections_schema_version`, numbered per collection, status `draft` or `published`, schema as JSONB) and `Item` (table `collections_item`, data as JSONB, belongs to one schema version), each with `created_at` and `updated_at`.
- The migration `Version20261221120000`, written with the Doctrine Schema API, which creates the three tables.
- The abstract permissions `collections:schema_write`, `collections:schema_publish`, `collections:item_read` and `collections:item_write`, announced at the container tag `za7_core.permission`; the bundle grants no roles.
- The workflow `Tests`, which runs the unit and integration suites on PostgreSQL 16 and 17 and checks the server's major version of each job first.

[Unreleased]: https://github.com/dmstr/collections-bundle/compare/0.2.0...HEAD
[0.2.0]: https://github.com/dmstr/collections-bundle/compare/0.1.0...0.2.0
[0.1.0]: https://github.com/dmstr/collections-bundle/releases/tag/0.1.0
