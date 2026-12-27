<!-- file generated with AI assistance: Claude Code - 2026-12-21 11:20:04 UTC -->

# Changelog

All notable changes to this bundle. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow [SemVer](https://semver.org/) and come from the Git tags.

## [Unreleased]

## [0.8.0] - 2026-12-27

Every REST operation has a console command that does the same. The REST API stays the same, and there is no migration. What a host has to do:

- Expect the new dependency `symfony/console` `^7.4`, which Composer installs.
- Know that the new commands check no permission: whoever can run `bin/console` sees and changes all collections, drafts and items. Never start them on behalf of a user, from a controller or a listener: while a request is handled they throw a `\LogicException` and do nothing, but in `kernel.terminate` they cannot notice the request and are fully trusted (README, "Who may use them").
- Set `framework.router.default_uri` with the sub-directory when the API is served below one, otherwise the commands refuse valid references and print wrong IRIs (README, "Base URL and references").
- To give a command a further name, define a service with the command as `parent` and a tag `console.command` of its own (README, "Other names for the commands").

### Added

- The commands `collections:collections`, `collections:schema-versions` and `collections:items`, which list or show one, `collections:collections:create`, `:update` and `:delete`, `collections:schema-versions:create`, `:replace`, `:discard` and `:publish`, `collections:items:create`, `:replace` and `:delete`, and `collections:collection-items`, which finds the items that refer to an IRI. They take the bodies, short ids, filters and pages of REST and refuse what REST refuses, with the same text.
- The output as table or, with `--format=json`, as JSON; one object has the bytes of the answer in `application/json`. Refusals go to standard error, with exit code 1 where REST answers 404, 409 or 422, and 2 where it answers 400 or 413 and for wrong arguments and options.
- A trust mode for these commands only. While one runs, the permissions of the bundle and those a collection names count as granted. A command refuses to run while a request is handled, and a request handled while a command runs is not trusted. Every rule about the data stays in force. Commands and workers of the host, its calls of `ItemWriter` and `CollectionReferenceGuard`, and all requests are treated as before.

### Changed

- New requirement: `symfony/console` `^7.4`.
- The bundle decorates API Platform's access checker, the service `api_platform.security.resource_access_checker`, so that the commands can show the protected fields of its three resources. For every other resource, and outside these commands, the decorated checker decides as before; decorators of the host keep working.
- The constructors of the providers and processors in `Dmstr\Collections\State` have changed, because reading, input checks and refusals moved into services that need no request. This concerns only a host that creates these objects itself; get them from the container instead. The new arguments of `CollectionAccess` and `ReferenceChecker` are optional.

## [0.7.0] - 2026-12-23

The schema of an item says what happens to it when something it refers to is deleted: the deletion is refused, the reference is removed, or the item is deleted as well. What a host has to do:

- Before the update, look for published schema versions that use `nullify` or `cascade`, because deleting then changes or deletes other items (see "Finding schema versions with `nullify` or `cascade`").
- Run the new migration before the new code serves requests.
- Tell clients about the field `statusCause`, the wider meaning of `outdated` and the new 409 answers of `POST`, `PUT` and `DELETE` of an item (see "Changed").
- Where the host deletes entities, replace `CollectionReferenceGuard::check()` by `apply()` if the rules of the schemas are to apply. A host that changes nothing stays protected: `check()` still refuses at every reference, whatever its rule.
- Get `ItemWriter` and `CollectionReferenceGuard` from the container if the host creates them itself.

### Finding schema versions with `nullify` or `cascade`

Versions 0.2.0 to 0.5.0 allowed any value of `x-on-delete`, and such a version may be published. This query changes nothing and runs on PostgreSQL 16 and 17:

```sql
SELECT c.slug, v.version, (SELECT COUNT(*) FROM collections_item i WHERE i.schema_version_id = v.id) AS items
FROM collections_schema_version v
JOIN collections_collection c ON c.id = v.collection_id
WHERE v.status = 'published'
  AND CAST(v.schema AS text) ~ '"x-on-delete"\s*:\s*"(nullify|cascade)"'
ORDER BY c.slug, v.version;
```

`items` is the number of items that follow the version; the rule applies to them only. The query compares text, so it may show too much, for example a version with the keyword in a `default` or on a field that is no reference field. It misses no version that was saved through the bundle; only a schema written with SQL could hide the words behind JSON escapes. To keep the old behaviour for a collection it shows, publish a version with `restrict` before the update and send the data of its items again with `PUT`, which lifts them to that version.

### Added

- The values `nullify` and `cascade` of the keyword `x-on-delete`. `nullify` removes the reference from the data: a single field loses its key, an array every element that refers to the target, and stays as `[]` when it is empty. `cascade` deletes the referring item, and the items that refer to that one are treated by their rules in turn. The schema version the referring item follows decides, not the newest one. All of it happens or nothing, and it acts like a foreign key, whatever the caller may read or write.
- `CollectionReferenceGuard::apply()`, which does the same for an entity of the host, inside the host's transaction. It returns a `DeletionResult` with the blockers, whether the limit was exceeded, the numbers of deleted and changed items, and `toHttpException()`. It throws a `ReferenceConflictException` when the database ended the transaction because of another one; the host then rolls back and decides whether to try again.
- The field `statusCause` in every answer with items: `newer_schema_version`, `reference_removed`, or null for a valid item. `Item::getStatusCause()` returns it as `ItemStatusCause`.
- A limit of 1000 other items that one deletion deletes or changes. Beyond it the answer is 409 with the field `limit` (in JSON-LD with the `@type` `DeletionLimitExceeded`), and nothing changes. `ItemWriter::delete()` throws an `ItemDeletionLimitException`.
- `ItemWriteConflictException`, thrown by `ItemWriter` when the database ended the transaction because of another one. Nothing was written, and the call may be repeated.
- The migration `Version20261223100000`: `collections_item` gets the nullable column `status_cause`. Migrating down drops it with its values: an item on the current schema version that no longer matches it, because a deletion removed a reference, then looks `valid` again.

### Changed

- **BREAKING** `nullify` and `cascade` in schema versions published with 0.2.0 to 0.5.0 are carried out from now on. They behaved like `restrict` in 0.6.0 and had no effect before. Deleting an item can therefore delete or change other items, in collections the caller may neither read nor write as well, for which no Doctrine event is called and no audit entry is written.
- **BREAKING** `outdated` has a second meaning. So far it said that a newer schema version is published; now an item is also outdated, on the current version as well, when a deletion removed a reference and the data no longer matches the item's own schema version. `statusCause` tells the two apart, and `statusReason` names the fields. The next accepted change makes the item valid again.
- **BREAKING** The envelope of an item has the additional field `statusCause`, which concerns clients that refuse unknown fields.
- **BREAKING** The constructors of `ItemWriter` and `CollectionReferenceGuard` have changed. Get the services from the container instead of creating them.
- **BREAKING** `ItemWriter` throws an `ItemWriteConflictException` where a `Doctrine\DBAL\Exception\DeadlockException` came through until now, which is its previous exception. The entity manager stays open, unless it happened while the changes were being written. `ItemWriter::delete()` can also throw the new `ItemDeletionLimitException`.
- The 409 with `blockers` names the items that refuse the deletion: those whose rule is `restrict` and that would survive. They may refer to an item that would be deleted along instead of the one in the request, `totalBlockers` counts those of the whole chain, and `fields` names only the fields with a blocking reference. For schemas without `nullify` and `cascade` nothing changes.
- A draft with `nullify` or `cascade` on a reference field is accepted, when it is saved and when it is published. Other values are still refused.
- Every accepted change of an item clears a stored `status_reason`, not only one that lifts it to a newer version.

### Fixed

- A deadlock between simultaneous requests that save or delete items is answered with 409 and a text that says that nothing was changed and the request can be repeated. Until now it was a 500 whose `detail` contained SQL.

## [0.6.0] - 2026-12-23

What items refer to is protected from being deleted, and the items that refer to something can be found. What a host has to do:

- Run the new migration before the new code serves requests.
- Tell clients that deleting an item can now answer 409, and check whether a schema has a field called `refersTo` or uses the keyword `x-on-delete` (see "Changed").
- Ask the `CollectionReferenceGuard` wherever the host deletes entities that items can refer to; without that they are as unprotected as before (README, "Protecting entities of the host").
- Check that the database user holds the privilege `UPDATE` on the tables of these entities, because saving an item now locks the rows it refers to.

### Added

- The parameter `refersTo=<IRI>` of `GET /collections/{slug}/items` finds the items that refer to an entity or an item, together with filters, `order` and paging. The IRI is compared as stored and never resolved, so another spelling or an unknown target gives an empty list. A value that cannot be a reference is 400.
- `GET /collection-items?refersTo=<IRI>` (`collections_reference_list`) does the same over all collections. It needs `collections:item_read`, lists and counts only the items the caller may read, also for callers with `collections:schema_write`, and answers 400 without the parameter. It has no filters by field and no sorting.
- `CollectionReferenceGuard`, a service that tells a host inside its transaction whether items refer to an entity it is about to delete. The result has the readable items, the number of all, and `toHttpException()` for the same 409 the bundle answers for an item. The guard locks the row of the entity and executes nothing.
- The keyword `x-on-delete` on a reference field, with `restrict` as its only value, which is also what a field without it does.
- `ItemReferencedException`, the refusal of `ItemWriter::delete()`, with the items that refer to the one to delete.
- The migration `Version20261223090000`: two indexes on `collections_item_reference`, by target type and identifier and by target IRI. Saving items waits while they are built. Migrating down drops them.

### Changed

- **BREAKING** `DELETE /collections/{slug}/items/{id}` and `ItemWriter::delete()` refuse to delete an item that other items refer to. The answer is 409 with `blockers`, at most 20 of the items the caller may read, each with its IRI, the slug of its collection and the fields, and `totalBlockers`, the number of all, also those the caller may not read. Until now the item was deleted and the references led nowhere. A client has to remove the references first. A reference of the item to itself does not count.
- **BREAKING** `refersTo` is a reserved name in the list of items: a field called that can no longer be filtered, only sorted by (`order[refersTo]`). The parameter, ignored so far when no field had that name, now filters by reference and answers 400 for a value that cannot be one.
- **BREAKING** A draft with another `x-on-delete` than `restrict`, or with the keyword anywhere but on a reference field, is refused when it is saved and when it is published. Until now it was an unknown keyword and allowed. This includes a draft created as a copy of a published version with such a keyword, and a stored draft that is to be published; send a corrected schema. Published versions stay as they are and behave like `restrict`.
- **BREAKING** The constructor of `ItemWriter` has changed. Get the service from the container instead of creating it.
- Saving an item locks the rows of everything it refers to until its transaction ends, entities of the host included. A `DELETE`, a `SELECT … FOR UPDATE` and a change of a column in a unique index of such a row wait for it; ordinary updates do not. An entity mapped to a view with `GROUP BY` cannot be locked, so an item that refers to it can no longer be saved.
- The entrypoint of the API lists `item: /api/collection-items` (with the route prefix of the host), which answers 400 without `refersTo`.

### Fixed

- A target that is deleted while an item that refers to it is being saved no longer leaves a reference that leads nowhere: the save is refused with 422, or the deletion with 409. For entities of the host this needs the guard.

## [0.5.0] - 2026-12-22

The items of a collection can be filtered and sorted by the fields of its schema, and the OpenAPI document names the parameters. There is no migration and nothing to configure. Check whether clients send query parameters to the list of items that it ignored so far (see "Changed").

### Added

- Filters for `GET /collections/{slug}/items` by the top-level fields of the newest published schema version, derived from their type: `field=` and `field[contains]=` for text (whatever the case), `field[after]=` and `field[before]=` for `date` and `date-time`, `field=` and `field[]=` for an `enum` of strings, `field=`, `field[gte]=` and `field[lte]=` for numbers, `field=true` and `field=false` for booleans. Several filters must all hold. An item without a value of the type of the field matches none. Arrays, objects, reference fields and composed types have no filters.
- Sorting of that list with `order[field]=asc` or `desc` by every such field except booleans, by several in the order of the request (at most 100). Items without a usable value come last in both directions.
- The concrete list operation of a collection in the OpenAPI document names exactly these parameters, with their types and enum values. Only callers who may read the items see them, and publishing a schema version updates them.
- The DQL functions `COLLECTIONS_TEXT`, `COLLECTIONS_NUMBER`, `COLLECTIONS_BOOLEAN`, `COLLECTIONS_DATE` and `COLLECTIONS_DATE_TIME`, which the bundle registers for these queries.

### Changed

- Query parameters the list of items ignored so far now filter or sort it when they name a field of the schema, and answer 400 with the reason in `detail` when the value, the filter or the direction is not valid; `order` without brackets is always 400. Parameters that name no field are still ignored, and the order without `order` is still oldest first. 401, 403 and 404 are decided before.
- Fields named `order` or like a paging parameter of the host (`page`, `itemsPerPage`, `pagination`, `partial`) cannot be filtered, only sorted by. Fields whose name contains square brackets can be neither.
- The list of items is exempt from API Platform's strict validation of query parameters, because its filters depend on the collection. In a host that has it turned on, unknown parameters of this list are ignored instead of refused.

## [0.4.0] - 2026-12-22

Items can be replaced and deleted, tell whether they are outdated and are found by the first digits of their id; a collection can name permissions of the host for its items; and an audit log of the host records the changes of schema versions. What a host has to do:

- Run the two new migrations before the new code serves requests.
- Expect the new dependency `gedmo/doctrine-extensions` `^3.20`, which Composer installs. To record schema versions, install and map `dmstr/doctrine-audit-log-bundle` `^0.4` (README, "Audit log of schema versions"); a host that already runs it records them from now on.
- Check who holds `collections:item_write`: it now also allows replacing and deleting items. Collections that name no permission stay as accessible as before.
- Tell clients about the new fields `status` and `statusReason`, the changed treatment of item ids and the filtered OpenAPI document (see "Changed").

### Added

- `PUT /collections/{slug}/items/{id}` (`collections_item_replace`, 200) replaces the whole content of an item with the body `{"data": {...}}`, and `DELETE /collections/{slug}/items/{id}` (`collections_item_delete`, 204) deletes an item and its entries in the reference index. Both need `collections:item_write`. `PUT` never creates an item, answers 415 for a missing or another content type than `application/ld+json` and `application/json`, checks the data like that of a new item, and writes nothing when the content is the stored one. The last writer wins. Items that refer to a deleted item are neither protected nor changed.
- The fields `status` (`valid` or `outdated`) and `statusReason` (null for a valid item) in every answer with items. An item is outdated while a newer schema version is published than the one its data belongs to; a draft changes nothing. A valid `PUT` lifts the item to the newest published version, also with unchanged data; an invalid one is 422 and changes nothing.
- Short ids: `GET`, `PUT` and `DELETE` of an item accept the first 8 or more hexadecimal digits of its id, with the hyphens at their usual places or without any, in upper or lower case. Several matching items of the collection are 409. Answers always carry the complete UUID; IRIs and references still need it.
- `ItemWriter::replace()`, `delete()` and `resolve()`, which take the collection and a complete or short id, with the refusals `ItemNotFoundException` and `AmbiguousItemIdException`. Like the other methods they do not check whether the caller may write the collection. Call them outside a transaction and without pending changes.
- The concrete paths of a collection in the OpenAPI document have the operations `collections_<name>_item_replace` and `collections_<name>_item_delete`. The document names the answers 409, 413 and 415 of the item operations.
- The audit log of schema versions: in a host with `dmstr/doctrine-audit-log-bundle` `^0.4`, creating, changing, publishing and discarding a schema version is recorded with number, status, schema and, when it is created or discarded, the collection. Items, collections and the permissions they name are not recorded. Whoever may read the log sees the schemas of hidden collections as well, and nothing is pruned. Versions from before the update have no history.
- The migration `Version20261222140000`: `collections_item` gets the nullable column `status_reason`. Migrating down drops it with its values.
- A collection can name one permission of the host application for reading and one for writing its items, needed in addition to `collections:item_read` and `collections:item_write`. Writing needs the read permission of the collection as well. A collection the caller may not read is hidden like an unknown slug, in lists, totals and on every path (404); a caller who may read but not write it gets 403 when creating, replacing or deleting an item. `collections:schema_write` still shows and changes the collection, its schema versions and its permissions, but not its items.
- The fields `readPermission` and `writePermission` of the resource `ContentCollection`, set, changed and removed (`null`) by `PATCH /collections/{slug}` and shown only to callers with `collections:schema_write`. Only permissions announced at the container tag `za7_core.permission` are accepted, roles and authentication states never; anything else is 422 with the field as `propertyPath`. A stored permission that is no longer registered grants nothing.
- `CollectionLifecycle::updateCollection()` takes `$readPermission` and `$writePermission`, with `false` for "leave as it is".
- `CollectionVoter` with the attributes `COLLECTION_READ` and `COLLECTION_WRITE`, for code of the host that has to know whether the caller may read or write the items of a `ContentCollection`.
- The migration `Version20261222130000`: `collections_collection` gets the nullable columns `read_permission` and `write_permission`. Migrating down drops them with their values, so afterwards only the permissions of the bundle guard the items.

### Changed

- **BREAKING** The OpenAPI document shows the concrete paths and schemas of a collection only to callers who may use them: `GET` to those who may read the items of the collection, `POST`, `PUT` and `DELETE` to those who may write them. Until now every caller of the documentation saw them, anonymous ones included. A client that generates code from the document has to fetch it with a login that holds `collections:item_read` and `collections:item_write`, and the permissions the collection names. A document exported on the command line (`api:openapi:export`) still contains everything. Every request of the document now reads the database, also when the document is cached, so the migrations must have run before.
- **BREAKING** The constructor of `CollectionLifecycle` has changed. Get the service from the container instead of creating it.
- A reference to an item of a collection whose read permission the caller lacks is refused like one to a missing item. `ItemWriter` checks all references at every save, so a change also refuses an unchanged reference once the caller can no longer read its target. `ItemWriter` does not check whether the caller may write the collection; ask the `CollectionVoter` before calling it.
- An item id in another spelling of a UUID, such as Base58 or Base32, is no longer accepted and answers 404.
- An item id that is not valid answers 401 and 403 before 404, like every other id. Until now 404 came first, for every caller.
- `ItemWriter::update()` locks the stored item and compares with its stored data, so changes at the same time are carried out one after the other and never take an item back to an older schema version. It throws an `ItemNotFoundException` when the item has been deleted. Pending changes of the item are lost, so call it without any and outside a transaction.
- New requirement: `gedmo/doctrine-extensions` `^3.20`, whose attributes mark what an audit log records. Without an audit log in the host it does nothing.

## [0.3.0] - 2026-12-22

The lifecycle of collections and their schemas over REST and as a service, a complete check of every schema, and a storage that keeps schemas as written. Run the migrations after updating, and map `collections:schema_write` and `collections:schema_publish` to roles.

### Added

- The API Platform resource `ContentCollection` with `GET /collections` (`collections_collection_list`), `GET /collections/{slug}` (`collections_collection_get`), `POST /collections` (`collections_collection_create`, 201), `PATCH /collections/{slug}` (`collections_collection_update`, `application/merge-patch+json`) and `DELETE /collections/{slug}` (`collections_collection_delete`, 204), below the host's route prefix. The fields are `slug`, `name`, `group`, `priority` and `currentVersion`.
- The API Platform resource `SchemaVersion` with `GET /collections/{slug}/schema-versions` (`collections_schema_version_list`, without the schemas), `GET /collections/{slug}/schema-versions/{version}` (`collections_schema_version_get`), `POST /collections/{slug}/schema-versions` (`collections_schema_version_create`, 201), `PUT /collections/{slug}/schema-versions/{version}` (`collections_schema_version_replace`), `DELETE /collections/{slug}/schema-versions/{version}` (`collections_schema_version_discard`, 204) and `POST /collections/{slug}/schema-versions/{version}/publish` (`collections_schema_version_publish`, 200). The fields are `version`, `status`, `draftToken` (drafts only) and `schema`, which keeps its key order, empty objects and empty arrays. Changing, publishing and discarding a draft need its `draftToken`; an outdated one is 409, a missing one 422.
- Request bodies of the new operations are limited to 256 KiB (413). Refusals are 409 for a conflict with the stored state, 415 for another content type and 422 with a `propertyPath` such as `schema/properties/title`.
- `CollectionLifecycle`, the service that creates, changes and deletes collections, creates, replaces and discards their drafts and publishes them. Changing, discarding and publishing a draft take the token of the state the caller saw (`draftToken()`); an outdated token is refused. Refusals are `CollectionNotFoundException`, `LifecycleConflictException` and `InvalidLifecycleInputException` (meant for 404, 409 and 422), all of them `LifecycleRefusedException`; they write nothing and keep the entity manager open. The service refuses to run inside an open transaction or with pending changes in the entity manager. It checks no permission; the REST operations do.
- `SchemaChecker`, the complete check of a schema: the size, depth, reference and keyword rules of 0.2.0, draft 2020-12 as the only dialect, `$ref` only to places where a schema stands, no reference cycle that never reaches a property or an array item, the official meta-schema (shipped in `./resources/json-schema/draft-2020-12`, nothing is fetched), and the compilation of every subschema.
- `SchemaVersion::getSchemaObject()` and `getSchemaJson()`, which return the schema without loss; the constructor and `setSchema()` accept `\stdClass` besides arrays. `SchemaJson` is the one place that encodes and decodes schemas.
- `ContentCollection` has an optional group (`getGroupName()`, `setGroupName()`) and a priority (`getPriority()`, `setPriority()`).
- `SchemaVersionDeletionGuard`, an `onFlush` listener that refuses to delete a published version through the ORM.
- The migration `Version20261222120000`: `schema` becomes `json`, a partial unique index allows one draft per collection, `collections_schema_version` gets `revision`, `collections_collection` gets `group_name` and `priority`. Migrating down loses the key order of the schemas and the values of the new columns, and fails on a schema that contains `\u0000`.

### Changed

- **BREAKING** The item paths of a collection without a published schema version answer 404, like an unknown slug, to callers without `collections:schema_write`. In 0.2.0 the list was 200, usually empty, and creating an item 422. A client that relied on those answers has to treat 404 as "not available yet", or needs `collections:schema_write`, with which the answers stay as they were.
- **BREAKING** `x-resource: ContentCollection` and `x-resource: SchemaVersion` are refused when a schema is saved or published, and at the item. In 0.2.0 the bundle had no resources with these names, so this concerns a host with a resource of its own that has one of these short names: give it another `shortName` and publish a schema version that uses the new name. Versions that are published already stay published, but these fields accept no value any more.
- `collections:schema_write` and `collections:schema_publish` are enforced by the new operations. A host has to map them to roles, otherwise nobody can use these operations. Writing also needs `collections:item_read` in practice, because without it the answers contain no `draftToken`; publishing needs all three.
- `collections:item_read` also allows reading collections with a published schema version and their published schemas. Check whether every role that holds it may do so.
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
- **BREAKING** `PublishRefusedException::notCompilable()`; the refusal of the complete check, with the JSON pointer of the refused part, takes its place. Code that called it has to be removed; `publish()` still throws a `PublishRefusedException`.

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

[Unreleased]: https://github.com/dmstr/collections-bundle/compare/0.8.0...HEAD
[0.8.0]: https://github.com/dmstr/collections-bundle/compare/0.7.0...0.8.0
[0.7.0]: https://github.com/dmstr/collections-bundle/compare/0.6.0...0.7.0
[0.6.0]: https://github.com/dmstr/collections-bundle/compare/0.5.0...0.6.0
[0.5.0]: https://github.com/dmstr/collections-bundle/compare/0.4.0...0.5.0
[0.4.0]: https://github.com/dmstr/collections-bundle/compare/0.3.0...0.4.0
[0.3.0]: https://github.com/dmstr/collections-bundle/compare/0.2.0...0.3.0
[0.2.0]: https://github.com/dmstr/collections-bundle/compare/0.1.0...0.2.0
[0.1.0]: https://github.com/dmstr/collections-bundle/releases/tag/0.1.0
