<!-- file generated with AI assistance: Claude Code - 2026-12-21 11:20:04 UTC -->

# dmstr/collections-bundle

Symfony bundle for structured content. A collection is a named set of content addressed by a unique slug. Its structure is described by versioned JSON schemas: a new schema version starts as draft and may still change, publishing fixes it for good. Items are the entries of a collection; the data of each item belongs to one schema version of that collection.

- [Status](#status)
- [Requirements](#requirements)
- [Installation](#installation)
- [Tables](#tables)
- [Collections and schema versions](#collections-and-schema-versions)
- [Schema rules](#schema-rules)
- [How schemas are stored](#how-schemas-are-stored)
- [Audit log of schema versions](#audit-log-of-schema-versions)
- [Permissions](#permissions)
- [Permissions per collection](#permissions-per-collection)
- [Collections and schemas API](#collections-and-schemas-api)
- [Items API](#items-api)
- [Console commands](#console-commands)
- [References](#references)
- [Errors](#errors)
- [OpenAPI document](#openapi-document)
- [Limits and known limitations](#limits-and-known-limitations)
- [Development and tests](#development-and-tests)
- [License](#license)

## Status

Version 0.1.0 introduced the data model and its migration: the entities `ContentCollection`, `SchemaVersion` and `Item`, the migration of their tables and the permissions.

Version 0.2.0 added the API Platform resource `Item` (read one item, list and create, with validation of the item data against the newest published schema version), the service `SchemaVersionPublisher` that publishes a draft schema version, a guard that keeps published versions immutable, concrete OpenAPI paths per collection, and references from item data to entities and to items of other collections, checked at save time and kept in a reference index.

Version 0.3.0 added the management of collections and their schemas, over REST with the resources `ContentCollection` and `SchemaVersion` and from PHP with the service `CollectionLifecycle`, a complete check of every schema against JSON Schema draft 2020-12, and a storage that keeps schemas as written.

Version 0.4.0 completes the items API: items can be replaced and deleted, tell whether a newer schema version is published than the one they follow, and are found by the first digits of their id. A collection can name permissions of the host application that are needed to read and to write its items (see [Permissions per collection](#permissions-per-collection)), the OpenAPI document shows the concrete paths of a collection only to callers who may use them, and a host with an audit log records the changes of schema versions. It has breaking changes; the [changelog](./CHANGELOG.md) names what changes for a host application and its clients.

Version 0.5.0 lets clients filter and sort the items of a collection by the fields of its schema (see [Filtering and sorting the list](#filtering-and-sorting-the-list)); the OpenAPI document names the parameters of every collection.

Version 0.6.0 protects references: an item that other items refer to can no longer be deleted (see [Deleting an item](#deleting-an-item)), a host application can ask the same for its own entities before it deletes them (see [Protecting entities of the host](#protecting-entities-of-the-host)), and the parameter `refersTo` finds the items that refer to something (see [Finding what refers to an IRI](#finding-what-refers-to-an-iri)). It has breaking changes and a migration; the [changelog](./CHANGELOG.md) names them.

Version 0.7.0 lets a schema say what happens to an item when something it refers to is deleted: the deletion is refused, the reference is removed, or the item is deleted as well (see [`x-on-delete`](#x-on-delete)). The rules apply to items and, through the guard, to entities of the host. An item that no longer matches its schema without a removed reference is `outdated`, and `statusCause` tells why (see [Status of an item](#status-of-an-item)). It has breaking changes and a migration; the [changelog](./CHANGELOG.md) names them.

Version 0.8.0 adds a console command for every REST operation, for operators with access to the shell (see [Console commands](#console-commands)). The commands check no permission, but every rule about the data. The REST API stays the same, and there is no migration.

## Requirements

- PHP 8.5 with the extension `sodium` (required by `dmstr/api-platform-utils-bundle` for its credential encryption)
- Symfony 7.4 with SecurityBundle; the components `console`, `serializer`, `validator`, `property-access` and `expression-language` are required. `expression-language` is not optional: API Platform evaluates the `security` expressions of the operations with it, and without it those operations vanish from the OpenAPI document.
- API Platform `^4.4.8`
- `dmstr/api-platform-utils-bundle` `^0.11.1 || ^0.12.0`: the bundle uses its OpenAPI document invalidation, which is released in 0.12.0. There is no release 0.11.1; the alternative only keeps the constraint resolvable in a project that installs a development branch of the utils-bundle under the alias `0.11.1`. It will be narrowed to `^0.12.0`.
- `opis/json-schema` `^2.6` for the check of schemas and the validation of item data
- Doctrine ORM 3, DBAL 3, DoctrineBundle and DoctrineMigrationsBundle
- `gedmo/doctrine-extensions` `^3.20`, whose attributes mark what an audit log records; without an audit log in the host it does nothing
- optional: `dmstr/doctrine-audit-log-bundle` `^0.4` (see [Audit log of schema versions](#audit-log-of-schema-versions))
- PostgreSQL 16 or 17 (the bundle uses `jsonb`, `json` and a partial unique index and is tested on both majors)

## Installation

```bash
composer require dmstr/collections-bundle
```

Register the bundle in `config/bundles.php`, together with API Platform and the utils-bundle if the application does not have them yet:

```php
return [
    // ...
    ApiPlatform\Symfony\Bundle\ApiPlatformBundle::class => ['all' => true],
    Dmstr\ApiPlatformUtils\ApiPlatformUtilsBundle::class => ['all' => true],
    Dmstr\Collections\CollectionsBundle::class => ['all' => true],
];
```

The utils-bundle needs a credential encryption key (`dmstr_api_platform_utils.credential_encryption.key`, 32 raw bytes); see its README.

The bundle prepends its Doctrine configuration, so there is nothing to add by hand: the ORM mapping `Collections` (attributes in `./src/Entity`, prefix `Dmstr\Collections\Entity`), the DBAL type `collections_schema_json` of the schema column, the DQL functions of the item filters, whose names start with `COLLECTIONS_`, and the migrations path of the namespace `Dmstr\Collections\Migrations`. Create the tables with the application's migrations:

```bash
bin/console doctrine:migrations:migrate
```

The resources `ContentCollection`, `SchemaVersion` and `Item` are registered by the bundle itself; the application only has to import the API Platform routes as usual. The examples below assume the common prefix `/api`:

```php
// config/routes.php
$routes->import('.', 'api_platform')->prefix('/api');
```

The host application also has to provide a firewall in front of the API and a voter that decides the bundle's permissions (see [Permissions](#permissions)), and those of its own that collections name.

Run the migrations before the application serves requests with a new version of the bundle. This includes the OpenAPI document: as soon as a collection has a published version, every request for it reads the database, also when the document is cached.

## Tables

All tables carry the prefix `collections_` and a UUID primary key `id`, plus `created_at` and `updated_at` (`timestamptz`).

| Table | Entity | Content |
|---|---|---|
| `collections_collection` | `ContentCollection` | `slug` (unique, fixed), `name`, `group_name` (optional free text that groups collections in lists), `priority` (integer, position in lists, ascending, default 0), `read_permission` and `write_permission` (the permissions the collection names, at most 255 characters, null for none; see [Permissions per collection](#permissions-per-collection)) |
| `collections_schema_version` | `SchemaVersion` | `collection_id`, `version` (unique per collection), `status` (`draft` or `published`; at most one draft per collection, a partial unique index), `schema` (`json`, see [How schemas are stored](#how-schemas-are-stored)), `revision` (counts the writes of the row; Doctrine refuses to write a version that was read at an older one) |
| `collections_item` | `Item` | `collection_id`, `schema_version_id`, `data` (JSONB), `status_reason` (text, null for none) and `status_cause` (`reference_removed`, null for none; see [Status of an item](#status-of-an-item)) |
| `collections_item_reference` | `ItemReference` | the reference index: `item_id` (foreign key, `ON DELETE CASCADE`), `field_path`, `target_iri`, `target_type`, `target_identifier`, `target_collection_id` (no foreign key); unique per `item_id`, `field_path`, `target_iri`; no timestamps (see [References](#references)) |

The migration `Version20261222130000` adds `read_permission` and `write_permission`; existing collections name no permission and stay as accessible as before. Migrating down drops both columns with their values, so afterwards only the permissions of the bundle guard the items.

The migration `Version20261222140000` adds `status_reason`, null for existing items. Migrating down drops the column with its values; whether an item is outdated does not depend on it.

The migration `Version20261223090000` adds two indexes to `collections_item_reference`, one on `target_type` and `target_identifier`, which every deletion uses to find the referring items, and one on `target_iri` for the parameter `refersTo`. No row changes, but saving items waits while the indexes are built. Migrating down drops them.

The migration `Version20261223100000` adds `status_cause`, null for existing items. Migrating down drops the column with its values: an item on the current schema version that no longer matches it, because a deletion removed a reference, then looks `valid` again, and migrating up does not bring the cause back.

The entity is called `ContentCollection` rather than `Collection` to avoid confusion with Doctrine's `Collection` interface.

## Collections and schema versions

The service `Dmstr\Collections\Lifecycle\CollectionLifecycle` is the way to manage collections and their schemas from PHP; the REST operations use it as well (see [Collections and schemas API](#collections-and-schemas-api)). A collection is addressed by its slug and has at most one draft, whose number is one above the highest published version; discarded drafts leave no gap. The published version with the highest number is the current one: whenever an item is saved, it is validated against that version and stored on it.

Inject the service by its class name; it is private in the container, like every service of the bundle.

```php
use Dmstr\Collections\Lifecycle\CollectionNotFoundException;
use Dmstr\Collections\Lifecycle\InvalidLifecycleInputException;
use Dmstr\Collections\Lifecycle\LifecycleConflictException;

// $lifecycle is the CollectionLifecycle from the container.
try {
    $lifecycle->createCollection('products', 'Products', group: 'Shop', priority: 10);

    $draft = $lifecycle->createDraft('products', json_decode(
        '{"type": "object", "properties": {"title": {"type": "string"}}}',
        flags: \JSON_THROW_ON_ERROR,
    ));
    $token = $lifecycle->draftToken($draft); // give it to the client along with the draft

    // Later, with the token the client sends back:
    $draft = $lifecycle->replaceDraftSchema('products', $token, json_decode(
        '{"type": "object", "properties": {"title": {"type": "string"}, "price": {"type": "number"}}, "required": ["title"]}',
        flags: \JSON_THROW_ON_ERROR,
    ));
    $token = $lifecycle->draftToken($draft); // the draft has changed, and so has its token

    $version = $lifecycle->publishDraft('products', $token);
    echo $version->getVersion(); // 1
} catch (CollectionNotFoundException $e) {
    $status = 404;
} catch (LifecycleConflictException $e) {
    $status = 409;
} catch (InvalidLifecycleInputException $e) {
    $status = 422; // $e->getField() and, for a schema, $e->getPointer() name the place
}
```

| Method | What it does |
|---|---|
| `createCollection($slug, $name, $group = null, $priority = 0)` | The slug consists of lower-case letters, digits and inner hyphens and has at most 190 characters. Name (at most 255 characters) and group (at most 190) must not be blank. |
| `updateCollection($slug, $name = null, $group = false, $priority = null, $readPermission = false, $writePermission = false)` | Changes only the values given: `null` leaves name and priority as they are; for the group and the two permissions `false` leaves the value and `null` removes it. A permission must be registered (see [Permissions per collection](#permissions-per-collection)). The slug cannot be changed, because item IRIs and references contain it. |
| `deleteCollection($slug)` | Deletes a collection without published versions and items, together with its draft. It takes no token. |
| `createDraft($slug, $schema = null)` | Creates the draft. Without a schema it starts as a copy of the current version. |
| `replaceDraftSchema($slug, $token, $schema)` | Replaces the whole schema. Saving the same schema again writes nothing, and the token stays valid. |
| `discardDraft($slug, $token)` | Deletes the draft. |
| `publishDraft($slug, $token)` | Makes the draft the current version, for good. |
| `draftToken($draft)` | The token of the state in which `$draft` was loaded or saved. |

### Refusals

A refusal is a `Dmstr\Collections\Lifecycle\LifecycleRefusedException`. Nothing was written, the entity manager stays open, and the service can be used on. The message may be shown to a client: it contains no class, no SQL and no refused or stored value. The type tells the reason and is meant for one HTTP status each:

| Exception | Status | Cause |
|---|---|---|
| `CollectionNotFoundException` | 404 | there is no collection with this slug |
| `LifecycleConflictException` | 409 | the slug is taken; the collection to delete has a published version or items; there is a draft already; the token is outdated; a new version was published while the current one was being copied; the schema to publish equals the current version (key order counts) |
| `InvalidLifecycleInputException` | 422 | a value or the schema is not valid; `getField()` is `slug`, `name`, `group`, `priority`, `readPermission`, `writePermission` or `schema`, `getPointer()` the JSON pointer of the refused part of a schema (`''` is its root), or null when the field as a whole is refused |

### The draft token

`replaceDraftSchema()`, `discardDraft()` and `publishDraft()` take the token of the state the caller saw, so nobody overwrites or publishes a change they have not seen. When the draft was changed, published or discarded meanwhile, the token is outdated and the call is a 409, before anything is said about the schema. A discarded and newly created draft has another token, even with the same number. The content of the token has no meaning for the caller.

The service has no method to read a draft. Load it with Doctrine (`SchemaVersion` and `SchemaVersionStatus` are in `Dmstr\Collections\Entity`) and take the token from that object:

```php
$draft = $entityManager->getRepository(SchemaVersion::class)->findOneBy([
    'collection' => $collection,
    'status' => SchemaVersionStatus::Draft,
]);
$token = $lifecycle->draftToken($draft);
```

### What the caller takes care of

- **Permissions.** The service checks none, only the REST operations do; whoever calls it decides who may write and publish schemas (see [Permissions](#permissions)).
- **No open transaction.** Every writing method has a transaction of its own and throws a `\LogicException` inside another one: its commit would only be a savepoint, and the API documentation would be refreshed before the change is visible.
- **No pending changes in the entity manager.** They would be committed along with the change, so the service throws a `\LogicException` and leaves them pending. Flush or clear them first.
- **Any other exception** closes the entity manager, as a failed flush does. The one exception is a failed refresh of the API documentation (see [Cache and invalidation](#cache-and-invalidation)): the change is committed by then.

Every write locks the collection, then the draft, and decides by what the database holds at that moment. While a write is running, creating items of the same collection waits; the check of the schema, which can take a while, runs before the locks.

### SchemaVersionPublisher

`Dmstr\Collections\Publish\SchemaVersionPublisher::publish(SchemaVersion $version)` publishes a draft that the caller holds as object, with the same logic; prefer `CollectionLifecycle::publishDraft()` in new code. The differences:

- Every refusal is a `PublishRefusedException`, whose `getPointer()` names the refused part of the schema. It also refuses a version that is not stored yet, is published already, or was changed, published or discarded by another process since it was loaded.
- It does not refuse pending changes of the entity manager: they are flushed along with the status, a schema changed in memory included.
- It does not refuse an open transaction. Call it outside one all the same, for the reason above.

### Published versions are immutable

Items were validated against a published version and the documentation describes it, so it is never changed or deleted; a new structure is a new version. Two listeners guard this for every write through the entity manager. Both lock the row and decide by the stored status, so an object loaded before another process published the version does not get past them:

- `Dmstr\Collections\Doctrine\PublishedSchemaVersionGuard` refuses a flush that changes the schema, the status, the number or the collection of a published version.
- `Dmstr\Collections\Doctrine\SchemaVersionDeletionGuard` refuses to delete a published version. Deleting any `SchemaVersion` through the ORM, a draft included, needs an open transaction around the flush; without one it is a `\LogicException`, because the draft could be published between the check and the deletion. After a refusal the deletion stays scheduled, so every later flush is refused as well until the entity manager is cleared.

Both throw a `PublishedSchemaVersionChangedException`. DQL and direct SQL bypass the protection of published versions.

## Schema rules

`Dmstr\Collections\Schema\SchemaChecker` checks a schema completely each time a draft is saved and again when it is published. A schema that passes can be applied to items. A refusal names the JSON pointer of the refused part and the broken rule, never the refused value.

- **Dialect:** JSON Schema draft 2020-12 only. `$schema` may be left out; if present, it stands at the root and is `https://json-schema.org/draft/2020-12/schema`, with or without a trailing `#`.
- **Form:** the root is an object, and the schema is valid against the official meta-schema of the draft at any depth. The meta-schema is part of the bundle (`./resources/json-schema/draft-2020-12`); nothing is ever fetched. In addition `opis/json-schema` compiles every subschema, which refuses a few values the meta-schema allows, such as `"minLength": 1.0` and `"enum": []`.
- **Size:** at most 64 KiB (65536 bytes) in the encoding it is stored in, and at most 32 nested objects and arrays, the root included.
- **References:** `$ref` is `#` or `#/<JSON pointer>` and points to a place of the same schema where a schema stands, for example below `$defs` or `properties`. URLs, files, relative URIs, anchors (`#name`) and references to other parts such as `#/const` are refused. Recursion through properties or array items is fine; a cycle that never reaches one is refused.
- **Refused keywords:** `$id`, `$anchor`, `$dynamicAnchor`, `$dynamicRef`, `$recursiveRef` and `$recursiveAnchor`, because they can change where a reference resolves. This check and the one of the form of `$ref` do not know where a key stands, so a property with one of these names, `$ref` included, is refused as well.
- **Reference fields** are well-formed, in a supported place (see [Where reference fields may stand](#where-reference-fields-may-stand)) and do not name `ContentCollection` or `SchemaVersion` as their resource.
- **`x-on-delete`** stands on a reference field only and is `restrict`, `nullify` or `cascade` (see [`x-on-delete`](#x-on-delete)).

Other unknown keywords (`x-…`) and unknown formats are allowed. What stands in `const`, `default`, `enum` and `examples` is data and is not checked against the meta-schema; size, depth, `$ref`, the refused keywords and the markers of reference fields are checked there as well.

Schemas that were published before these rules existed stay published and are not checked again. A draft created as a copy of such a version is checked and may be refused; pass a corrected schema then.

## How schemas are stored

The column `schema` has the PostgreSQL type `json` and holds the text the bundle has encoded, so key order, `{}` against `[]` and `1.0` against `1` survive. The API description shows key order, `{}` and `[]` that way too, but writes `1.0` as `1`, which is the same number in JSON Schema. `json` has no equality operator: `=`, `DISTINCT` and `GROUP BY` on the column fail, and so do the operators only `jsonb` has. Cast to `jsonb` in a query that needs them.

- Give schemas decoded with objects, `json_decode($json)`. PHP arrays are accepted but lossy: an empty array is `{}` at the root and `[]` everywhere else, so `'properties' => []` is refused; write `'properties' => new \stdClass()`. An array with the keys 0, 1, … is a list.
- Read a schema with `SchemaVersion::getSchemaObject()` or `getSchemaJson()`. `getSchema()` returns PHP arrays, in which `{}` and `[]` are the same; do not save its result again.
- Numbers beyond int64 or double are normalized by PHP.

The migration `Version20261222120000` converts the column from `jsonb` and adds `revision`, `group_name`, `priority` and the unique index for drafts. When a collection has more than one draft, it stops before changing anything and names the slugs; publish or delete the surplus drafts and migrate again. Schemas saved with 0.2.0 keep their content, but what was lost when they were saved cannot be restored: the original key order, and `{}` that was stored as `[]`. The API description shows such a `[]` as `{}` where only an object can stand; validation and the schema rules take it as the array it is.

Migrating down converts the column to `jsonb` again, which loses the key order for good, drops `revision`, `group_name` and `priority` with their values, and fails on a schema that contains the escaped null character `\u0000`.

## Audit log of schema versions

A host with an audit log based on Gedmo Loggable gets the history of every schema version. The bundle is made for [`dmstr/doctrine-audit-log-bundle`](https://github.com/dmstr/doctrine-audit-log-bundle) `^0.4`; without an audit log nothing is recorded and nothing has to be configured.

### Setting it up

Install and register that bundle as its README says, including the permission to read the log:

```bash
composer require 'dmstr/doctrine-audit-log-bundle:^0.4'
```

It leaves the mapping of its entity to the host. Map the entity and the superclass it extends, and let the database generate its ids, as its migrations set the table up:

```yaml
# config/packages/doctrine.yaml
doctrine:
    orm:
        identity_generation_preferences:
            Doctrine\DBAL\Platforms\PostgreSQLPlatform: identity
        mappings:
            AuditLog:
                type: attribute
                is_bundle: false
                dir: '%kernel.project_dir%/vendor/dmstr/doctrine-audit-log-bundle/src/Entity'
                prefix: Dmstr\DoctrineAuditLog\Entity
            GedmoLoggable:
                type: attribute
                is_bundle: false
                dir: '%kernel.project_dir%/vendor/gedmo/doctrine-extensions/src/Loggable/Entity/MappedSuperclass'
                prefix: Gedmo\Loggable\Entity\MappedSuperclass
```

`identity_generation_preferences` applies to every entity of the application whose ids use the generation strategy `AUTO`, so check your own entities before setting it. Then run the migrations; that bundle registers the path of its own ones itself:

```bash
bin/console doctrine:migrations:migrate
```

### What is recorded

| Change | Data of the entry |
|---|---|
| a draft is created | `version`, `status`, `schema` and `collection` with `id` and `slug` |
| a draft is changed or published | only the changed fields, so `schema` or `status` |
| a draft is discarded, also along with its collection | `version` and `collection` |

Every entry carries the UUID of the schema version as object id, which connects the entries of one version. `schema` is the JSON text as stored.

Not recorded are items, collections and the permissions they name, changes made with DQL or SQL, saving the same schema again, and refused changes.

Changes made with the [console commands](#console-commands) are recorded like those over REST, but without a user name, because nobody is logged in on the console.

### What to keep in mind

- The log does not know the permissions of a collection: whoever may read it sees the schemas of hidden collections and of drafts as well.
- Each save that changes a draft stores the whole schema, up to 64 KiB. Neither bundle prunes the log.
- Versions created before the audit log was in use have no entry of their creation; only later changes are recorded.

## Permissions

The bundle defines four permissions in `Dmstr\Collections\Security\CollectionsPermissions`. Every REST operation checks exactly one of them, before anything is read. A collection can name further permissions for its items, see [Permissions per collection](#permissions-per-collection).

| Permission | Allows | Checked by |
|---|---|---|
| `collections:schema_write` | create, change and delete collections, name the permissions of a collection, create, change and discard drafts, and see what is not published | `POST /api/collections`, `PATCH` and `DELETE /api/collections/{slug}`, `POST /api/collections/{slug}/schema-versions`, `PUT` and `DELETE /api/collections/{slug}/schema-versions/{version}`; also decides on every path whether unpublished collections and drafts are visible, and shows collections and schema versions, but not items, without the read permission of the collection |
| `collections:schema_publish` | publish a draft schema version | `POST /api/collections/{slug}/schema-versions/{version}/publish` |
| `collections:item_read` | read collections, their schema versions and their items | `GET /api/collections`, `GET /api/collections/{slug}`, `GET /api/collections/{slug}/schema-versions`, `GET /api/collections/{slug}/schema-versions/{version}`, `GET /api/collections/{slug}/items`, `GET /api/collections/{slug}/items/{id}` and `GET /api/collection-items`; also when an item is saved with a reference to an item (`x-collection`, see [References](#references)), and for the list of items that keep something from being deleted (see [Deleting an item](#deleting-an-item)) |
| `collections:item_write` | create, update and delete the items of a collection; a deletion can also delete or change items the caller may not write (see [`x-on-delete`](#x-on-delete)) | `POST /api/collections/{slug}/items`, `PUT` and `DELETE /api/collections/{slug}/items/{id}` |

The permissions are abstract: the bundle grants none of them to any role and ships no voter that decides them. Each one is announced at the container tag `za7_core.permission` with the attribute `permission`, so the host application can collect them, map them to its roles and decide them with its own voter. The operations check them with `is_granted('collections:…')`; a voter that abstains means access denied unless the application's access decision strategy says otherwise. An anonymous request gets the firewall's answer (usually 401), an authenticated one without the permission 403. Both are decided before the slug is looked up, so they do not tell whether a collection exists.

The permissions work together: writing over REST needs `collections:item_read` as well in practice, and publishing needs `collections:schema_write` and `collections:item_read`; [What a caller sees](#what-a-caller-sees) explains why. The services `CollectionLifecycle` and `SchemaVersionPublisher` check no permission, and neither do the [console commands](#console-commands) of the bundle.

## Permissions per collection

A collection can name one permission of the host application for reading its items (`readPermission`) and one for writing them (`writePermission`). They are needed in addition to the permissions of the bundle and never replace them. A collection that names none is guarded by the permissions of the bundle alone.

| To | The caller needs |
|---|---|
| read items | `collections:item_read`, and the read permission if the collection names one |
| write items | `collections:item_write`, and the read permission and the write permission, each if the collection names it |

Writing needs the read permission of the collection, because the answers would otherwise reveal a collection the caller must not discover. It does not need `collections:item_read`.

### Announcing the permissions

A collection can name only a permission that is registered, that is, announced at the container tag `za7_core.permission`. The host announces its own there as the bundle does, one tag per permission on any service:

```yaml
# config/services.yaml
services:
    app.collection_permissions:
        class: stdClass
        tags:
            - { name: za7_core.permission, permission: 'shop:products:read' }
            - { name: za7_core.permission, permission: 'shop:products:write' }
```

The names are up to the host; upper and lower case differ. The four permissions of the bundle are registered as well. Names that start with `ROLE_` or `IS_AUTHENTICATED` are left out even when they are announced. The host maps the permissions to its roles and decides them with its own voter, like those of the bundle; the bundle only asks whether the caller holds them.

### Setting, changing and removing them

Only `PATCH /api/collections/{slug}` sets the two fields, with `collections:schema_write`. `POST /api/collections` refuses them as unknown keys (422); nobody but callers with `collections:schema_write` sees a new collection before its first version is published, so there is time to set them.

```http
PATCH /api/collections/products
Content-Type: application/merge-patch+json
Accept: application/ld+json

{"readPermission": "shop:products:read", "writePermission": "shop:products:write"}
```

Another name replaces the stored one, `null` removes it, and a key that is not sent leaves it as it is:

```http
PATCH /api/collections/products
Content-Type: application/merge-patch+json
Accept: application/ld+json

{"writePermission": null}
```

A change takes effect with the next request, in the API and in the OpenAPI document. A name that is not registered is 422 with the field as `propertyPath`; the message names neither the value nor the registered permissions. From PHP, `CollectionLifecycle::updateCollection()` does the same with the same check.

Both fields are part of an answer only for callers with `collections:schema_write`, also without `collections:item_read`. Other callers do not learn which permissions a collection names.

### 404 and 403

- Without the read permission a collection is hidden: it is in no list and no total, and every path below its slug answers 404, exactly like an unknown slug.
- A caller who may see the collection but lacks its write permission gets 403 when creating, replacing or deleting an item, with the same answer as without `collections:item_write`. This is decided before the id is looked up and the body is read, so it says nothing about whether an item exists.
- `collections:schema_write` is the exception for maintenance: its holder sees and changes a collection, its schema versions and its two permissions without the read permission, and can thus correct a wrong one. The items stay closed: every item path below the slug answers 404, `/api/collection-items` leaves them out, and the concrete paths of the collection are not in the caller's OpenAPI document.

### A permission nobody holds or that is no longer registered

- When no role of the host holds the permission a collection names, everybody is locked out: nobody can read or write its items when it is the read permission, nobody can write them when it is the write permission. A caller with `collections:schema_write` can correct that.
- When the host no longer registers a stored permission, it grants nothing, whatever the voters say, until it is corrected. The other fields can still be changed, but sending the same name again is 422; send another one or `null`.

### Checking access in your own code

Code of the host application asks the voter `Dmstr\Collections\Security\CollectionVoter`, which applies the rule of the table above to a `ContentCollection`:

```php
use Dmstr\Collections\Security\CollectionVoter;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

// $authorizationChecker is Symfony's AuthorizationCheckerInterface.
if (!$authorizationChecker->isGranted(CollectionVoter::COLLECTION_WRITE, $collection)) {
    throw new AccessDeniedException();
}
$itemWriter->create($collection, $data);
```

`COLLECTION_READ` and `COLLECTION_WRITE` are attributes of the voter, not permissions: they cannot be mapped to a role or named by a collection. The voter does not look at whether the collection has a published version, and it always answers for the current login, not for another user given to `isGrantedForUser()`.

`ItemWriter` does not check whether the caller may write the collection, so ask the voter before calling any of its methods (see [Writing items from PHP](#writing-items-from-php)). It does check the references in the data for the current caller (see [References](#references)).

Without a login, in a command of the host or in a worker, the voters of the host decide as for an anonymous caller. Normally everything is denied then. A host whose voters grant permissions to anonymous callers, or that sets `allow_if_all_abstain: true` while no voter decides them, grants registered permissions there as well. The [console commands](#console-commands) of the bundle are the exception: they ask no voter.

## Collections and schemas API

Collections and their schema versions are managed over REST by the resources `ContentCollection` and `SchemaVersion`. The rules are those of the service `CollectionLifecycle` (see [Collections and schema versions](#collections-and-schema-versions)).

| Method and path | Operation name | Permission | Answer |
|---|---|---|---|
| `GET /api/collections` | `collections_collection_list` | `collections:item_read` | 200 with the collections by `priority`, `name` and `slug`, paginated |
| `GET /api/collections/{slug}` | `collections_collection_get` | `collections:item_read` | 200 with the collection |
| `POST /api/collections` | `collections_collection_create` | `collections:schema_write` | 201 with the new collection |
| `PATCH /api/collections/{slug}` | `collections_collection_update` | `collections:schema_write` | 200 with the changed collection |
| `DELETE /api/collections/{slug}` | `collections_collection_delete` | `collections:schema_write` | 204 |
| `GET /api/collections/{slug}/schema-versions` | `collections_schema_version_list` | `collections:item_read` | 200 with the versions by number, without their schemas, paginated |
| `GET /api/collections/{slug}/schema-versions/{version}` | `collections_schema_version_get` | `collections:item_read` | 200 with the version and its schema |
| `POST /api/collections/{slug}/schema-versions` | `collections_schema_version_create` | `collections:schema_write` | 201 with the new draft |
| `PUT /api/collections/{slug}/schema-versions/{version}` | `collections_schema_version_replace` | `collections:schema_write` | 200 with the changed draft |
| `DELETE /api/collections/{slug}/schema-versions/{version}` | `collections_schema_version_discard` | `collections:schema_write` | 204 |
| `POST /api/collections/{slug}/schema-versions/{version}/publish` | `collections_schema_version_publish` | `collections:schema_publish` | 200 with the published version |

`{version}` is the number of the version within its collection, not a UUID. The UUIDs of collections and versions are not part of any answer.

Request bodies are JSON objects. `POST` and `PUT` take the content type `application/ld+json` or `application/json`, `PATCH` takes `application/merge-patch+json` only; any other or a missing content type is 415. An unknown key is 422.

### Fields

A collection has these fields besides the JSON-LD keys:

- `slug`: the identifier, set when the collection is created and fixed from then on;
- `name`: a string that is not blank, at most 255 characters;
- `group`: free text that groups collections in lists, not blank, at most 190 characters, or `null`;
- `priority`: the position in lists, ascending, an integer (32 bits), 0 by default;
- `readPermission`, `writePermission`: the permissions needed to read and to write the items in addition to those of the bundle, `null` for none; only in answers to callers with `collections:schema_write`, and only `PATCH` accepts them (see [Permissions per collection](#permissions-per-collection));
- `currentVersion`: the number of the newest published schema version, `null` when none is published; read-only.

A schema version has these:

- `version`: the number;
- `status`: `draft` or `published`;
- `draftToken`: names the state of a draft (see [Draft token over REST](#draft-token-over-rest)); absent for a published version;
- `schema`: the JSON schema; absent in the list, part of every other answer.

### From a new collection to a published schema

Create the collection. `slug` and `name` are required, `group` and `priority` are optional:

```http
POST /api/collections
Content-Type: application/ld+json
Accept: application/ld+json

{"slug": "products", "name": "Products", "group": "Shop", "priority": 10}
```

```json
{
    "@context": "/api/contexts/ContentCollection",
    "@id": "/api/collections/products",
    "@type": "ContentCollection",
    "slug": "products",
    "name": "Products",
    "group": "Shop",
    "priority": 10,
    "readPermission": null,
    "writePermission": null,
    "currentVersion": null
}
```

Create the draft of its first schema version:

```http
POST /api/collections/products/schema-versions
Content-Type: application/ld+json
Accept: application/ld+json

{"schema": {"type": "object", "properties": {"title": {"type": "string"}}}}
```

```json
{
    "@context": "/api/contexts/SchemaVersion",
    "@id": "/api/collections/products/schema-versions/1",
    "@type": "SchemaVersion",
    "version": 1,
    "status": "draft",
    "schema": {"type": "object", "properties": {"title": {"type": "string"}}},
    "draftToken": "0193f0a8-6a10-7d3b-8f52-4b1c9e7a2d60.1"
}
```

Replace the schema, with the token of the last answer. The schema is replaced as a whole, and the answer contains a new token:

```http
PUT /api/collections/products/schema-versions/1
Content-Type: application/ld+json
Accept: application/ld+json

{"draftToken": "0193f0a8-6a10-7d3b-8f52-4b1c9e7a2d60.1", "schema": {"type": "object", "properties": {"title": {"type": "string"}, "price": {"type": "number"}}, "required": ["title"]}}
```

Publish the draft, again with the token of the last answer. From then on the collection takes items:

```http
POST /api/collections/products/schema-versions/1/publish
Content-Type: application/ld+json
Accept: application/ld+json

{"draftToken": "0193f0a8-6a10-7d3b-8f52-4b1c9e7a2d60.2"}
```

The next version starts as a copy of the current one when the body has no `schema`. The body itself is required, so send `{}`:

```http
POST /api/collections/products/schema-versions
Content-Type: application/ld+json
Accept: application/ld+json

{}
```

Discard that draft, with its token in the query string. The next draft gets the number 2 again:

```http
DELETE /api/collections/products/schema-versions/2?draftToken=0193f0b1-22c4-7e08-9a3d-5d6f0c8b1e74.1
```

### Changing and deleting a collection

`PATCH` changes only the keys that are sent. `"group": null` removes the group, and `null` removes `readPermission` and `writePermission` in the same way (see [Permissions per collection](#permissions-per-collection)); `null` for `name` or `priority` is 422. The slug cannot be changed, so `slug` in the body is 422, even with the current value.

```http
PATCH /api/collections/products
Content-Type: application/merge-patch+json
Accept: application/ld+json

{"name": "Goods", "group": null}
```

`DELETE` deletes a collection that has neither a published version nor items; otherwise the answer is 409. A draft is deleted along with its collection, and no token is asked for.

### Draft token over REST

`PUT` and `publish` take the token as `draftToken` in the body, `DELETE` takes it as query parameter `draftToken`. It must be the one from the last answer that showed the draft; its content has no meaning for the client.

- A missing or empty token, or one that is not a string, is 422.
- An outdated token is 409, and so is a number that has no draft, because the draft may just have been discarded. Load the current state and try again. The token is checked before anything is said about the validity of the schema.
- The number of a published version is always 409, whatever else is sent.
- Saving the same schema again changes nothing, and the token stays valid.

### Schemas in answers

A schema comes back with the content and the key order it was sent with: `{}` and `[]` stay apart, properties named `0`, `1`, … stay properties, and `1.0` does not become `1`. White space and the way characters are escaped are not kept, and numbers are written as PHP writes them, so `1e2` comes back as `100.0`; numbers beyond int64 or double lose precision. When a key occurs twice in an object, the last value counts.

This holds for the JSON text of the answer. A client that decodes it into a structure without a difference between `{}` and `[]`, as PHP arrays are, must not send the result back.

### What a caller sees

- A collection without a published version is visible only with `collections:schema_write`. For everybody else it is in no list and answers 404 on every path, the item paths included, exactly like an unknown slug.
- A collection that names a read permission is visible only to callers who hold it, or `collections:schema_write`. For everybody else it is hidden in the same way.
- The items of such a collection need the read permission always, also with `collections:schema_write`; without it every item path below the slug is 404, and `/api/collection-items` neither lists nor counts them.
- A draft is visible only with `collections:schema_write` as well. For everybody else it is not in the list, and its number is 404.
- `readPermission` and `writePermission` need `collections:schema_write`. Every other field except `slug` and `version` needs `collections:item_read`. Without it the answer to a change contains only `@id`, `@type` and `version`, or for a collection `slug`, `readPermission` and `writePermission`, and thus no `draftToken`. Writing over REST therefore needs `collections:item_read` as well in practice.
- With `collections:schema_publish` alone a caller sees neither the draft nor its token, and a collection that was never published is 404. Publishing therefore needs `collections:item_read`, `collections:schema_write` and `collections:schema_publish` in practice. The one exception is a caller who is handed number and token of a draft by somebody else: for a collection with a published version `collections:schema_publish` is enough then, together with the read permission if the collection names one; without that, publishing is 404.

## Items API

An item lives below the slug of its collection. All six operations are served by the resource `Item`; five of them lie below the slug, the sixth searches all collections. The permission in the table is always needed; a collection can name further ones (see [Permissions per collection](#permissions-per-collection)).

| Method and path | Operation name | Permission | Answer |
|---|---|---|---|
| `GET /api/collections/{slug}/items/{id}` | `collections_item_get` | `collections:item_read` | 200 with the item |
| `GET /api/collections/{slug}/items` | `collections_item_list` | `collections:item_read` | 200 with the items of the collection, filtered and sorted by the query (see [Filtering and sorting the list](#filtering-and-sorting-the-list)), otherwise oldest first, paginated by API Platform's pagination settings |
| `POST /api/collections/{slug}/items` | `collections_item_create` | `collections:item_write` | 201 with the new item |
| `PUT /api/collections/{slug}/items/{id}` | `collections_item_replace` | `collections:item_write` | 200 with the changed item |
| `DELETE /api/collections/{slug}/items/{id}` | `collections_item_delete` | `collections:item_write` | 204 |
| `GET /api/collection-items` | `collections_reference_list` | `collections:item_read` | 200 with the items of all collections that refer to the IRI in `refersTo` (see [Finding what refers to an IRI](#finding-what-refers-to-an-iri)), oldest first, paginated |

The name `collections_item_get` is stable: API Platform builds the IRI of an item (`/api/collections/{slug}/items/{id}`) from this operation, so references to items depend on it.

The slug and the id are looked up together: an id that belongs to another collection, an unknown slug and a text that is no id all answer 404. An item can therefore never be reached through the slug of a collection it does not belong to. The list of an unknown slug is 404 too, not an empty list, so a client can tell a missing collection from an empty one.

A collection without a published schema version is 404 for the five operations below the slug as well, unless the caller holds `collections:schema_write`. A collection whose read permission the caller lacks is always 404 on them, also with `collections:schema_write` (see [What a caller sees](#what-a-caller-sees)).

### Short ids

`GET`, `PUT` and `DELETE` of an item accept the beginning of its id instead of the complete UUID, in upper or lower case:

- the usual spelling with hyphens, cut off anywhere after the first 8 digits: `0193f0a8`, `0193f0a8-5c2e-7`; a hyphen anywhere else than at its usual place is refused;
- 8 to 32 hexadecimal digits without hyphens: `0193f0a85c2e7`.

Everything else is no id and answers 404, other spellings of a UUID such as Base58 and Base32 included. Only the items of the collection in the path are searched. When several of them start with the digits, the answer is 409, which names none of them, and nothing is read or changed; send more digits then. The ids are UUIDs of version 7, which start with the time of creation: items created within about a minute share their first 8 digits.

Answers always contain the complete UUID, in `@id` as well as in `id`. A short id is only a way to address an item in a request: IRIs, and so the references in item data, need the complete UUID with hyphens. Store that one, because a short id that is unique today may be ambiguous tomorrow.

### Envelope

An item is returned as an envelope of six fields besides the JSON-LD keys, all of them always present:

- `id`: the UUID of the item;
- `schemaVersion`: the number of the schema version the data belongs to (an integer within the collection, not the UUID of the version);
- `data`: the content, as stored;
- `status`: `valid` or `outdated` (see [Status of an item](#status-of-an-item));
- `statusCause`: why the item is outdated, for programs: `newer_schema_version` or `reference_removed`, `null` when it is valid;
- `statusReason`: the same as text for people, `null` when it is valid.

```http
GET /api/collections/products/items/0193f0a8-5c2e-7c41-9d6e-2f1b8a4c7e10
Accept: application/ld+json
```

```json
{
    "@context": "/api/contexts/Item",
    "@id": "/api/collections/products/items/0193f0a8-5c2e-7c41-9d6e-2f1b8a4c7e10",
    "@type": "Item",
    "id": "0193f0a8-5c2e-7c41-9d6e-2f1b8a4c7e10",
    "schemaVersion": 1,
    "data": {
        "title": "Chair",
        "price": 12.5
    },
    "status": "valid",
    "statusCause": null,
    "statusReason": null
}
```

### Status of an item

An item is `outdated` for one of two reasons, which `statusCause` tells apart:

- `newer_schema_version`: a newer schema version is published than the one the item follows. Existing items are not migrated: they keep their data and their `schemaVersion`, which tells a client which schema the data follows. `statusReason` is `A newer schema version is published.`, or the text in the column `status_reason` when there is one; the bundle itself writes none for this cause. A draft changes nothing.
- `reference_removed`: a deletion removed a reference from the data (see [`x-on-delete`](#x-on-delete)), and the data no longer matches the schema version the item follows, for example because the field is required. This also happens to an item on the current version. `statusReason` names the fields as paths of the [reference index](#reference-index), never what they referred to: `A deletion removed a reference at /owner, and the data no longer matches its schema version.`

When both apply, `statusCause` is `reference_removed`, because the data does not even match its own version. An item that still matches its version without the reference keeps the status it had.

An outdated item can be read and deleted like any other. It becomes `valid` with the next accepted change: a `PUT` whose data is valid against the newest published version lifts it to that version and clears the stored cause and reason, even when the data stays the same. A `PUT` whose data is not valid there is 422 with the violations against the newest version, and the item stays as it is.

How a deletion decides whether an item becomes `outdated`:

- The data is checked against the item's own schema version with and without the reference, and only violations that are new count. An item whose data did not match before, or only seems not to because an empty object is stored as `[]`, does not become outdated by that alone.
- Violations are compared by path and message. When an array element is removed, the elements after it move up, so an old violation at one of them has another path and counts as new. At most 20 violations are looked at: beyond that a new one can go unnoticed, and an old one can appear as new. So only an item whose data already had violations can wrongly become outdated or wrongly stay as it is.
- When the schema version cannot be applied at all, the reference is removed all the same and the item becomes outdated; `statusReason` then ends with `and the data cannot be checked against its schema version.`
- When a later deletion removes another reference from an item that has the cause `reference_removed` already, cause and text stay as they are.

### Filtering and sorting the list

`GET /api/collections/{slug}/items` filters and sorts by the fields of the item data. Nobody configures this: the fields and their filters follow from the newest published schema version of the collection, and publishing a new version changes them with the next request. The [OpenAPI document](#openapi-document) names the parameters of every collection.

```http
GET /api/collections/products/items?title[contains]=chair&price[lte]=50&order[price]=desc
Accept: application/ld+json
```

| Field in the schema | Filters | Syntax | Sortable |
|---|---|---|---|
| `string` | equal, contains | `title=chair`, `title[contains]=chair` | yes |
| `string` with `format` `date` or `date-time` | from, to | `day[after]=2026-01-01`, `day[before]=2026-01-31` | yes |
| `enum` of strings | one value, one of several | `size=s`, `size[]=s&size[]=m` | yes, alphabetically |
| `number`, `integer` | equal, from, to | `price=5`, `price[gte]=5`, `price[lte]=10` | yes |
| `boolean` | equal | `active=true`, `active=false` | no |
| `array`, `object` | none | | no |

Which fields count:

- Only the fields directly below `properties` of the root, not those of nested objects. A schema with `$ref` or `allOf` at its root has none, and neither has a collection without a published version.
- A type together with `null` counts as that type, an `enum` of strings (and `null`) without `type` as enum, and a `$ref` at the field as the schema it points to, unless `type`, `enum`, `const` or `format` stands next to it. An `enum` of strings goes before `format`; any other `format` than `date` and `date-time` is plain text.
- Not filterable and not sortable are [reference fields](#references), fields with several types besides `null`, and fields with `allOf`, `anyOf` or `oneOf`.

How filters compare:

- Several filters must all hold; of several values of an enum one is enough.
- Plain text is compared whatever the case, enum values exactly. `%` and `_` are ordinary characters.
- `after`, `before`, `gte` and `lte` include the given value. Numbers are compared by value, so `5`, `5.0` and `5e0` are the same.
- A `date` field takes a date (`YYYY-MM-DD`) only. A `date-time` field is compared as a point in time, whatever the offsets; its filter takes a date and time or a bare date, which means the whole day in UTC: `at[after]=2026-01-10` starts with its first instant, `at[before]=2026-01-10` ends with its last. A time without an offset is read as UTC, in items as well as in filters. Write the plus sign of an offset as `%2B` (`2026-01-10T12:00:00%2B02:00`).
- An item in which the field is missing, `null` or of another type than in the newest version matches no filter on that field. This mostly concerns outdated items.
- An empty value is a value: `title=` finds the items whose text is empty, `title[contains]=` all that have a text. For an enum it is accepted only when the enum contains the empty string, for every other field it is 400.

`order[<field>]` sorts, with `asc` or `desc` in lower case. Several count in the order of the request, and items that are equal in all of them follow oldest first, so pages fit together. Items without a usable value come last in both directions; sorting never removes an item. An enum value the newest version no longer lists still sorts as text. Without `order` the list is oldest first.

A parameter that names no field to filter or sort by is ignored. One that does and cannot be applied is 400, with the parameter and the reason in `detail`: a value of the wrong form, an enum value the newest version does not list, a filter the field does not have, another direction than `asc` and `desc`. `order` without a field in brackets is always 400. The checks come in this order: 401 without a login, 403 without `collections:item_read`, 404 when the collection is unknown or hidden from the caller, and only then 400, so a filter never tells of a hidden collection.

Some names do not work as filter:

- **Reserved names.** `order`, `refersTo` (see [Finding what refers to an IRI](#finding-what-refers-to-an-iri)) and the paging parameters, by default `page`, `itemsPerPage`, `pagination` and `partial` or the names the host gave them (`api_platform.collection.pagination`), keep their meaning, also while the host has the paging option turned off. A field with such a name cannot be filtered, but it can be sorted by: `order[page]=asc`.
- **Names that cannot be written in a query.** A field whose name contains `[`, `]` or a null byte, is empty or consists of white space only can be neither filtered nor sorted by.

The schema rules allow both, and items can have such fields. Every other name works; encode it as usual in a URL.

### Finding what refers to an IRI

The parameter `refersTo` finds the items whose data holds a [reference](#references) to an IRI, whether it names an entity or an item. In the list of a collection it goes together with filters, `order` and paging:

```http
GET /api/collections/products/items?refersTo=/api/widgets/7&order[title]=asc
Accept: application/ld+json
```

`GET /api/collection-items` searches all collections. Its answer has the form of every list of items, and the `@id` of each item names its collection:

```http
GET /api/collection-items?refersTo=/api/widgets/7
Accept: application/ld+json
```

- Both need `collections:item_read`. `/api/collection-items` lists only items the caller may read, and the total counts only those, also for a caller with `collections:schema_write`.
- The IRI is compared with the references as they are stored and is never resolved. Another spelling, a short id in it, or an IRI nothing refers to gives an empty list. References whose target no longer exists are found like any other. Encode the IRI as usual in a URL.
- An item that refers to the IRI in several fields is listed once.
- `/api/collection-items` requires the parameter; without it the answer is 400. There are no filters by field and no sorting there: such parameters are ignored, and the list is oldest first. Only `order` without a field in brackets is 400, as in every list.
- A value that cannot be a reference is 400 on both paths: an empty one, a list (`refersTo[]=…`), one that does not start with a single `/`, such as a complete URL, one with a null character or invalid UTF-8, or one of more than 1024 bytes. In the list of a collection this is decided after 401, 403 and 404, like every filter.
- `refersTo` is a reserved name: a field called `refersTo` cannot be filtered, but it can be sorted by (`order[refersTo]=asc`).
- When the host has given one of its paging parameters the name `refersTo`, paging wins. The list of a collection cannot be searched for references then, and `/api/collection-items` always answers 400.

### Creating an item

The request body is an object with the single key `data`, whose value is an object:

```http
POST /api/collections/products/items
Content-Type: application/ld+json
Accept: application/ld+json

{"data": {"title": "Table", "price": 49}}
```

The bundle validates `data` against the newest published schema version of the collection and stores the item on that version; the answer is 201 with the envelope. Drafts never count. When the collection has no published version, a caller with `collections:schema_write` gets 422, because there is nothing to validate against, and everybody else 404. When the caller may see the collection but lacks the write permission it names, the answer is 403, before the body is read. The content type of the request is not checked. When the request collides with a simultaneous one, the answer is 409 (see [Collisions](#collisions)).

### Replacing an item

`PUT` takes the same body as `POST` and replaces the whole content: a property that is not sent is gone afterwards. There is no `PATCH`.

```http
PUT /api/collections/products/items/0193f0a8-5c2e-7c41-9d6e-2f1b8a4c7e10
Content-Type: application/ld+json
Accept: application/ld+json

{"data": {"title": "Chair", "price": 15}}
```

- The data is checked like that of a new item, against the newest published schema version, whichever version the item is on. The answer is 200 with the envelope.
- `PUT` never creates an item; an unknown id is 404.
- The content type is `application/ld+json` or `application/json`; any other or a missing one is 415.
- Sending the content a `valid` item already has, in whatever key order, is 200 and writes nothing.
- The last writer wins. Changes of the same item are carried out one after the other, and there is no token or version by which a client could notice that somebody else has changed the item since it was read.
- When a target of a reference is deleted while the item is being saved, the answer is 422 as for every missing target (see [Locks](#locks)).
- When the request collides with a simultaneous one, the answer is 409 (see [Collisions](#collisions)).
- When a schema version is published while a change is running, the item may end up on the version before it and be `outdated`.

### Deleting an item

`DELETE` removes the item and its entries in the reference index for good and answers 204. When other items refer to it, the schemas of these items decide what happens to them (see [`x-on-delete`](#x-on-delete)): the reference is removed, the referring item is deleted as well, or the deletion is refused. The answer 204 does not tell whether other items were deleted or changed.

```http
DELETE /api/collections/products/items/0193f0a8-5c2e-7c41-9d6e-2f1b8a4c7e10
```

The deletion is refused when an item with the rule `restrict` would keep a reference to something that is deleted: the answer is 409, and nothing changes. For an item of the collection `people` that three items refer to with this rule, one of them in a collection the caller may not read:

```http
DELETE /api/collections/people/items/0193f0a2-1b7d-7a90-8c35-6e4d2f0b9a18
Accept: application/json
```

```json
{
    "type": "/errors/409",
    "title": "An error occurred",
    "status": 409,
    "detail": "It cannot be deleted, because items refer to it.",
    "blockers": [
        {
            "item": "/api/collections/products/items/0193f0a8-5c2e-7c41-9d6e-2f1b8a4c7e10",
            "collection": "products",
            "fields": ["/contacts/*/person", "/owner"]
        },
        {
            "item": "/api/collections/products/items/0193f0a9-02d4-7b16-a1f8-93c5e07d4b62",
            "collection": "products",
            "fields": ["/owner"]
        }
    ],
    "totalBlockers": 3
}
```

- `blockers` lists the items that refuse the deletion, by id and at most 20: the IRI of the item, the slug of its collection, and the fields, as paths of the [reference index](#reference-index) with `*` for array elements. Only the fields with a blocking reference are named, not others of the item that refer to the same target with another rule. The list names only items the caller may read, and is empty for a caller without `collections:item_read`.
- `totalBlockers` is the number of all these items, of the whole chain and also those the caller may not read. An item with several references counts once.
- A blocker need not refer to the item in the request: it may refer to another one that would be deleted with it.
- A reference of the item to itself does not count.
- To delete the item, remove the blocking references first, by changing or deleting the items that hold them. Of two items that refer to each other with `restrict`, one has to give up its reference before the other can be deleted. When the schema requires the field, it has to refer to something else instead; where there is nothing else, neither item can be deleted before a new schema version makes the field optional or gives it another rule and the item is lifted to it.

One deletion deletes or changes at most 1000 other items. The item in the request does not count, and every other item counts once, however many of its fields are concerned. With more than that the answer is 409 as well, and nothing changes:

```json
{
    "type": "/errors/409",
    "title": "An error occurred",
    "status": 409,
    "detail": "It cannot be deleted, because more than 1000 other items would be deleted or changed.",
    "limit": 1000
}
```

An answer never has both `blockers` and `limit`. When more than 1000 items would be deleted along, it is the limit, because it is not known then which items would survive and block. Otherwise blockers come first, also when more than 1000 items would lose a reference.

The 409 answers of this operation all have the `type` `/errors/409`; tell them apart by their fields:

| Field | JSON-LD `@type` | Meaning |
|---|---|---|
| `blockers` and `totalBlockers` | `DeletionBlocked` | items refuse the deletion |
| `limit` | `DeletionLimitExceeded` | too many other items would be deleted or changed |
| neither | that of other errors | a short id is ambiguous, or the request collided with a simultaneous one (see [Collisions](#collisions)); `detail` tells which |

With API Platform's option `hydra_prefix`, `title` and `description` have no prefix in the first two, while other errors have `hydra:title` and `hydra:description`.

### Collisions

Requests that save or delete items wait for each other when they concern the same ones (see [Locks](#locks)). Two of them can wait for each other in a circle, for example a deletion that has to change an item and a `PUT` of that item that refers to what is being deleted. PostgreSQL then ends one of the two, which is answered with 409 for `POST`, `PUT` and `DELETE`:

```json
{
    "type": "/errors/409",
    "title": "An error occurred",
    "status": 409,
    "detail": "The request collided with a simultaneous one. Nothing was changed, and it can be repeated."
}
```

Nothing was changed, and the same request can be sent again. The bundle does not repeat it by itself.

### Order of the checks

`PUT` and `DELETE` are decided in this order, and the first refusal is the answer:

1. 401 without a login, 403 without `collections:item_write`;
2. 404 when the collection is unknown or hidden from the caller;
3. 403 when the caller lacks the write permission the collection names;
4. 404 when the collection has no such item or the id is none, 409 when a short id is ambiguous;
5. for `PUT`: 415 for the content type, 413 for a body that is too large, 400 for one that is not `{"data": {...}}` or nested too deep, 422 for the data;
6. for `DELETE`: 409 when items refuse the deletion or too many would be deleted or changed (see [Deleting an item](#deleting-an-item)).

A hidden collection therefore answers exactly like an unknown slug, whatever id or body is sent. An item that another caller deletes in the meantime is 404. The 409 for a [collision](#collisions) can take the place of the answers that are decided under a lock: of a deletion, and of a `PUT` whose data was accepted.

### Writing items from PHP

The service `Dmstr\Collections\Item\ItemWriter` is the way to write items from PHP; the REST operations use it as well.

| Method | What it does |
|---|---|
| `create($collection, $data)` | Creates an item and returns it. |
| `replace($collection, $id, $data)` | Replaces the content of the item with this id, complete or short, and returns the item. |
| `update($item, $data)` | The same for an item the caller holds as object. |
| `delete($collection, $id)` | Deletes the item with this id, complete or short, and does to the items that refer to it what their schemas say (see [`x-on-delete`](#x-on-delete)). |
| `resolve($collection, $id)` | Returns the complete id as `Uuid`, for a caller that has to know whether the item exists before it reads the data. |

`$collection` is a `ContentCollection`, `$data` the content decoded with objects (`json_decode($json)`). The refusals are in `Dmstr\Collections\Item`: `ItemNotFoundException`, `AmbiguousItemIdException`, `ItemWriteRefusedException`, whose `violations` name the refused parts of the data, `ItemReferencedException`, whose `blockers` tell which items refuse the deletion, in the form the [guard](#protecting-entities-of-the-host) returns, and `ItemDeletionLimitException`, when more than 1000 other items would be deleted or changed. Nothing was written then, and the entity manager stays open.

`create()`, `replace()`, `update()` and `delete()` throw an `ItemWriteConflictException` when the database ended the transaction because of another one (see [Collisions](#collisions)). Nothing was written, and the call may be repeated; the service does not do so. The entity manager stays open, except in the rare case that it happens after all locks are held, while the changes are written, so check `isOpen()` before you repeat the call. The previous exception is that of the database, whose message contains SQL: do not show it to clients. Any other exception during the write rolls back and closes the entity manager.

- **Permissions.** The service does not check whether the caller may write the collection; ask the [voter](#checking-access-in-your-own-code) before. It does check the references in the data for the current caller.
- **No open transaction and no pending changes.** `replace()`, `update()` and `delete()` lock the item and read it again, and every save locks the targets of the references until its transaction ends (see [Locks](#locks)). So call the methods outside a transaction and flush pending changes first. Unlike `CollectionLifecycle` the service does not refuse otherwise: pending changes of the item are lost, and those of other entities are written along.
- **Other items.** What `delete()` does to the other items is written with a few SQL statements: Doctrine calls no events for them, and `updated_at` is set. Items that are loaded are read again when they were changed, and detached when they were deleted, so flush pending changes of any item first.
- **Status.** `Item::getStatus()`, `getStatusCause()` and `getStatusReason()` depend on the current version of the collection, which is loaded only for the answers of the API. Set it with `Item::setCurrentVersion()` before; without it only the cause `reference_removed`, which is stored, makes an item `outdated`.

## Console commands

Every REST operation of the bundle has a console command that does the same, with the same rules, results and refusals. The commands are registered with the bundle; `--help` explains each one.

| Command | REST operation |
|---|---|
| `collections:collections` | `GET /api/collections` |
| `collections:collections <slug>` | `GET /api/collections/{slug}` |
| `collections:collections:create` | `POST /api/collections` |
| `collections:collections:update <slug>` | `PATCH /api/collections/{slug}` |
| `collections:collections:delete <slug>` | `DELETE /api/collections/{slug}` |
| `collections:schema-versions <slug>` | `GET /api/collections/{slug}/schema-versions` |
| `collections:schema-versions <slug> <version>` | `GET /api/collections/{slug}/schema-versions/{version}` |
| `collections:schema-versions:create <slug>` | `POST /api/collections/{slug}/schema-versions` |
| `collections:schema-versions:replace <slug> <version>` | `PUT /api/collections/{slug}/schema-versions/{version}` |
| `collections:schema-versions:discard <slug> <version>` | `DELETE /api/collections/{slug}/schema-versions/{version}` |
| `collections:schema-versions:publish <slug> <version>` | `POST /api/collections/{slug}/schema-versions/{version}/publish` |
| `collections:items <slug>` | `GET /api/collections/{slug}/items` |
| `collections:items <slug> <id>` | `GET /api/collections/{slug}/items/{id}` |
| `collections:items:create <slug>` | `POST /api/collections/{slug}/items` |
| `collections:items:replace <slug> <id>` | `PUT /api/collections/{slug}/items/{id}` |
| `collections:items:delete <slug> <id>` | `DELETE /api/collections/{slug}/items/{id}` |
| `collections:collection-items <iri>` | `GET /api/collection-items?refersTo=<iri>` |

From a new collection to its first item:

```bash
bin/console collections:collections:create --data='{"slug": "products", "name": "Products"}'
bin/console collections:schema-versions:create products --file=schema-version.json
bin/console collections:schema-versions:publish products 1 --data='{"draftToken": "0193f0a8-6a10-7d3b-8f52-4b1c9e7a2d60.1"}'
bin/console collections:items:create products --data='{"data": {"title": "Chair"}}'
```

The file `schema-version.json` holds `{"schema": {…}}`, and the `draftToken` is part of the answer of the command before. An `<id>` can be [shortened](#short-ids) as over REST. The commands work at once: they never ask a question, not even before a deletion, and put nothing into a queue.

### Who may use them

The commands check no permission. Whoever runs one is a trusted operator, who sees and changes every collection, draft, item and field, whatever permissions a collection names, also one that is no longer registered. What protects the commands is the access to the shell, which allows changing the database anyway.

Every rule about the data stays in force: the validation of schemas and items, the check that the target of a reference exists, published versions that never change, the [draft token](#draft-token-over-rest), [`x-on-delete`](#x-on-delete) with its limit of 1000 other items, and every 409.

Only these commands are trusted. Commands and workers of the host that use the services of the bundle, `ItemWriter` and `CollectionReferenceGuard` included, are treated as before (see [Checking access in your own code](#checking-access-in-your-own-code)).

**Never start these commands on behalf of a user**, for example from a controller. The permission of an operation, such as `collections:schema_write` for changing a collection, is checked only by the REST operation, and not by the command. While a request is handled a command therefore refuses to run: it throws a `\LogicException` before it reads or writes anything, whatever the user may do. Use the REST API instead, or the services `CollectionLifecycle` and `ItemWriter` after a permission check of your own. In a listener for `kernel.terminate` the request is already over, so the command cannot notice it: started there, it runs and is fully trusted.

### Body

The commands that create, replace, update or publish take the same JSON body as the REST operation, from exactly one source:

- `--data='{…}'`: the body itself;
- `--file=<path>`: a local file, absolute or relative to the working directory, no URL;
- without both, standard input: `bin/console collections:items:create products < item.json`.

The [limits](#limits-and-known-limitations) are those of REST, and there is no content type. The checks come in the order of REST: an unknown slug is told before anything about the body, and also before a file that does not exist. Two sources at once, or none while standard input is a terminal, are wrong use of the command and refused before that.

An empty body is refused as over REST (400). To create a draft as a copy of the current version, send `{}`:

```bash
bin/console collections:schema-versions:create products --data='{}'
```

`collections:schema-versions:discard` has no body and takes the token as option, `--draft-token=<token>`.

### Output

Every command has the option `--format` with `table` (the default) or `json`.

- **One object as JSON** has exactly the bytes REST answers with in `application/json`, followed by a line break.
- **A list as JSON** is an object: `{"entries": […], "total": 31, "page": 1, "pageSize": 30}`. The entries are those of REST, `total` counts all pages, and `page` and `pageSize` are `null` when the host has turned paging off.
- **`collections:collection-items`** puts the IRI of each item in front as `iri`, because an entry would not tell its collection otherwise.
- **Deleting and discarding** write one line as table and nothing as JSON.

Tables are for people. In lists they cut objects and arrays off after 100 characters, and they show control characters from the data in a visible form such as `\u001b`, so stored data cannot manipulate the terminal. JSON is meant for programs and keeps the bytes of REST: characters below U+0020 are always escaped there, but DEL and the control characters U+0080 to U+009F may appear as they are.

The four commands that list take `--page` and `--page-size`. `--page-size` has an effect only when the host lets clients choose the page size (`pagination_client_items_per_page` of API Platform), and is limited by its largest one (`pagination_maximum_items_per_page`); otherwise it is ignored, as over REST. `pageSize` in the JSON is the size that was used.

### Filters

`collections:items <slug>` takes the parameters described under [Filtering and sorting the list](#filtering-and-sorting-the-list), and `refersTo`, with the option `--filter`, which can be repeated:

```bash
bin/console collections:items products \
    --filter='title[contains]=chair' --filter='price[lte]=50' --filter='order[price]=desc'
bin/console collections:items products --filter='size[]=s' --filter='size[]=m'
```

- Names and notation are those of the URL, but nothing is URL-encoded: `--filter='at[after]=2026-01-10T12:00:00+02:00'`.
- The name ends at the first `=`, so a field whose name contains `=` can be neither filtered nor sorted by here.
- A filter without `=` is refused. A name that is no field to filter or sort by is ignored, as over REST.
- `--page` and `--page-size` go before a paging parameter given as filter.

### Refusals and exit codes

| Exit code | Meaning |
|---|---|
| 0 | done |
| 1 | refused, where REST answers 404, 409 or 422 |
| 2 | the input cannot be used: where REST answers 400 or 413, and for wrong arguments, options or sources of the body |

A refusal is written to standard error, and nothing to standard output. As table it is the text of REST, for a 422 with violations one line each, such as `data/title: The data (integer) must match the type: string`. With `--format=json` it is one line of JSON:

```json
{"status":422,"detail":"data/title: The data (integer) must match the type: string","violations":[{"propertyPath":"data/title","message":"The data (integer) must match the type: string"}]}
```

`status` is that of REST and absent for a reason only the console knows, for example a file that does not exist. `violations`, `blockers`, `totalBlockers` and `limit` are there when REST has them. Wrong arguments and options are always reported as text.

Everything else is a failure and no refusal, for example a database that cannot be reached, or a command started [while a request is handled](#who-may-use-them). Symfony's console reports it as text, also with `--format=json`, and chooses the exit code, normally 1, so a program that has to tell the two apart looks for the JSON on standard error. One failure needs attention: when publishing a draft or renaming a collection is stored, but the invalidation of the OpenAPI document fails, the command reports an error although the change is made (see [Limits and known limitations](#limits-and-known-limitations)).

### Base URL and references

The console knows no request, so Symfony builds IRIs there from the setting `default_uri`. A host whose API is served below a sub-directory has to name the same one there:

```yaml
# config/packages/routing.yaml
framework:
    router:
        default_uri: 'https://example.com/shop'
```

Otherwise the commands refuse valid references as not canonical and print IRIs without the sub-directory. For a host at the root of its domain the setting makes no difference to the bundle.

References to entities of the host (`x-resource`) are resolved through the host's own provider. One that needs a user or a request may find nothing on the console, and the reference is refused then.

### Other names for the commands

A host can give a command a further name with a service definition that inherits from the command and has a tag of its own:

```yaml
# config/services.yaml
services:
    host.command.collections:
        parent: Dmstr\Collections\Command\CollectionsCommand
        tags:
            - { name: console.command, command: 'host:collections' }
```

`bin/console host:collections` then does the same as `collections:collections`, which stays available, and its help shows the new name. The definition also works below `_defaults` with `autowire` and `autoconfigure`. Do not add `class`: with `autoconfigure` the command would be tagged with its original name as well. The classes are in `Dmstr\Collections\Command`; they are internal apart from this use, so do not extend or call them.

## References

A string property of the item data can reference another resource by its IRI. The schema marks such a field with `format: iri-reference` and exactly one target:

- `x-resource`: the API Platform short name of an entity resource (`"Widget"`); the value must be the IRI of an object of that resource. The resources of this bundle, `Item`, `ContentCollection` and `SchemaVersion`, are not allowed here.
- `x-collection`: the slug of a collection of this bundle (`"people"`); the value must be the IRI of an item of that collection, `/api/collections/people/items/<uuid>`.

`x-collection` here means a collection **slug**. In the JSON schema output of `dmstr/api-platform-utils-bundle`, `x-collection` is an endpoint path and the class name is in `x-resource-class`; the two vocabularies are not interchangeable.

```json
{
    "type": "object",
    "properties": {
        "owner": {"type": "string", "format": "iri-reference", "x-collection": "people"},
        "related": {"type": "array", "items": {"type": "string", "format": "iri-reference", "x-resource": "Widget"}},
        "address": {"type": "object", "properties": {"widget": {"type": ["string", "null"], "format": "iri-reference", "x-resource": "Widget"}}}
    }
}
```

### Where reference fields may stand

A reference field stands at the root or below chains of `properties` and `items` (a single schema object, not the tuple form) to any depth; its `type` is `"string"` or `["string", "null"]`. The check of a schema (see [Schema rules](#schema-rules), here through `Dmstr\Collections\Reference\ReferenceSchemaWalker`) refuses a schema with a reference marker (`format: iri-reference`, `x-resource` or `x-collection`) anywhere else (below `$ref`, `$defs`, `oneOf`, `anyOf`, `allOf`, `not`, `if`/`then`/`else`, `additionalProperties`, `patternProperties`, `prefixItems`, tuple `items` and similar keywords, or inside values such as `default`), a field without a target or with both, an empty or non-string target, `x-resource: Item`, a missing `format: iri-reference`, another `type`, a property named `*` on the path and a field path longer than 255 bytes. Whether the named resource or collection exists is checked when an item is saved, not when the schema is saved or published.

`x-resource: ContentCollection` and `x-resource: SchemaVersion` are refused as well, when a draft is saved and when it is published: entity targets are not permission-checked, so a reference would tell whether an unpublished collection or a draft exists. A version published with such a field before 0.3.0 stays published and stays in the OpenAPI document, but the field accepts no value any more: every value is refused with the message for invalid references below, whether the target exists or not. A draft copied from such a version is refused; send a corrected schema.

### `x-on-delete`

The keyword `x-on-delete` on a reference field says what happens to the item when somebody deletes the target:

```json
{"type": "string", "format": "iri-reference", "x-resource": "Widget", "x-on-delete": "nullify"}
```

| Value | When the target is deleted |
|---|---|
| `restrict` | The deletion is refused. A field without the keyword behaves the same. |
| `nullify` | The reference is removed from the data. A single field loses its key, it is not set to `null`. An array loses every element that refers to the target, duplicates included; an emptied array stays as `[]`. The item may become `outdated` by that (see [Status of an item](#status-of-an-item)). |
| `cascade` | The item is deleted as well. |

The rules apply when an item is deleted, over REST or with `ItemWriter`, and to an entity whose host calls the [guard](#protecting-entities-of-the-host) with `apply()`.

**They act like a foreign key, whatever the caller may read or write.** Who may delete an item also deletes and changes the items that refer to it with `cascade` and `nullify`, in collections the caller cannot write and in collections hidden from the caller. The answer 204 does not tell of it. Whoever writes the schema of a collection decides this for its items.

Which rule applies:

- **The schema version the referring item follows decides**, not the newest one. A new version with another rule concerns an item only once it has been lifted to that version by a change.
- **Several fields.** The rule belongs to the field. When an item refers to what is deleted by several fields, `cascade` wins: the item is deleted, and its other rules do not matter. An item that survives refuses the deletion as soon as one of these fields has `restrict`, also when another has `nullify`.
- **A published version with a missing or unknown value** behaves like `restrict`.

Chains:

- An item that is deleted by `cascade` is itself a target: the items that refer to it are treated by their rules in turn, over any number of levels.
- All of it happens or nothing. One `restrict` anywhere in the chain refuses the whole deletion.
- A `restrict` counts only when its item would survive. On an item that is deleted with the rest, or that refers only to itself, it refuses nothing.
- Cycles end: items that refer to each other with `cascade` are all deleted.
- Only items are deleted along. An entity of the host is only ever the start of a chain, never a part further down, because the bundle does not delete entities.
- At most 1000 other items are deleted or changed by one deletion (see [Deleting an item](#deleting-an-item)).

No other item is written. Doctrine calls no events for the items that are deleted or changed along, and no audit log has an entry for them.

What a schema may contain:

- Any other value, and the keyword anywhere but on a reference field (at an object, at the array around the reference fields, next to `$ref`, in `$defs`), is refused with the JSON pointer of the keyword, when a draft is saved and when it is published. A property that is called `x-on-delete` is fine, and so is the text inside values such as `default`.
- This also concerns a draft that is created as a copy of a published version with an unknown value, and a draft with one that was saved before 0.6.0. Send a corrected schema.
- A version that is published already is not checked again. Its reference fields, their index entries and its paths in the OpenAPI document stay, whatever its `x-on-delete` says.
- **Versions published with 0.2.0 to 0.5.0** may contain `nullify` or `cascade`, because the keyword was unknown and allowed then. They had no effect before 0.6.0 and behaved like `restrict` in 0.6.0; since 0.7.0 they are carried out. The [changelog](./CHANGELOG.md) has a query that finds them.

### Checks when an item is saved

Every save goes through `Dmstr\Collections\Item\ItemWriter` (`create()`, used by `POST`, `replace()`, used by `PUT`, and `update()` for services). After the data matched the schema of the newest published version, the values at reference fields are checked in this order:

1. **Limits**, before anything is resolved: at most 100 reference values per item, counted over all reference fields; every non-null value counts, duplicates and values of the wrong type included (a missing property, `null` and an empty array count nothing). A value longer than 1024 bytes is refused.
2. **Form**: a non-empty string that starts with `/` but not with `//`.
3. **Permission** for `x-collection` fields: the caller must hold `collections:item_read`, checked before the target is looked up, so the answer is the same whether the item exists or not. Entity targets (`x-resource`) are not permission-checked.
4. **Resolution** with API Platform's IRI converter; items are looked up by slug and id together, and only where the caller may read them: an item of a collection whose read permission the caller lacks is refused like one that does not exist. Pointing at an item does not need the write permission of its collection.
5. **Canonical form**: the IRI rebuilt from the resolved object must equal the value exactly. No scheme or host, query, fragment, format suffix (`.jsonld`), trailing slash, percent-encoding, dot segments or double slashes, uppercase UUIDs or leading zeros.
6. **Type**: for `x-resource` the object belongs to the one resource class with that short name (a short name used by several classes is refused, and so are collections and schema versions of this bundle); for `x-collection` it is an item of the collection with that slug.
7. **Identifier**: the target class has exactly one identifier; composite keys are refused.

A refused value is 422 in the form described under [Errors](#errors), with `propertyPath` at the value, the array index included (`data/owner`, `data/related/2`, `data/contacts/1/person`). Steps 2 to 7 all give the one message `The value is not a valid reference for this field.`, so the answer does not tell a missing target from an unreadable or wrong one. The limits have their own messages: `The data holds more than 100 references.` (at `data`) and `The reference is longer than 1024 bytes.` (at the value). Nothing is written when a save is refused.

When all values are accepted, the save locks their targets before it writes (see [Locks](#locks)). A target that has been deleted since it was checked is refused with the same message at the same path.

A change is validated against the newest published version as well, never against the item's own version: valid data lifts the item to that version, invalid data is refused and the item keeps its version, data and index entries. A change whose data (compared without key order) and version are the stored ones does not rewrite the item row, so `updated_at` stays, unless it clears the stored cause or reason of an outdated item.

Every save checks all references of the item again for the current caller, not only the changed ones. A change therefore refuses an unchanged reference once its target has been deleted or the caller can no longer read it, for example because the target's collection now names a read permission the caller lacks.

### Reference index

Each save writes the references of the item into `collections_item_reference`, in the same transaction as the item: one entry per field path and IRI (the same target twice in one array field gives one entry). `field_path` is the schema location with `*` for array elements (`/owner`, `/related/*`, `/contacts/*/person`), `target_type` the short name (`Item` for items), `target_identifier` the single identifier as text (a UUID in lowercase RFC 4122 form, an integer in decimal), `target_collection_id` the collection of a target item and null for entities. Entries no longer present are deleted, new ones inserted, unchanged ones are left untouched. When a deletion removes references from the data (`nullify`), it deletes their entries as well. The entries disappear with their item, also when the item is deleted with SQL.

### Protecting entities of the host

Items can refer to entities of the host application, and only the host deletes those. With the service `Dmstr\Collections\Reference\CollectionReferenceGuard` it applies the rules of [`x-on-delete`](#x-on-delete) to the items that refer to an entity. Inject it by its class name and call `apply()` inside the transaction that deletes the entity, here in the processor of a `Delete` operation:

```php
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Dmstr\Collections\Reference\CollectionReferenceGuard;
use Dmstr\Collections\Reference\ReferenceConflictException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

// #[ApiResource(operations: [new Get(), new Delete(processor: WidgetDeleteProcessor::class)])] class Widget
final class WidgetDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CollectionReferenceGuard $guard,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $result = $this->guard->apply($data);
            if (!$result->isRefused()) {
                $this->entityManager->remove($data);
                $this->entityManager->flush();
                $connection->commit();

                return null;
            }
            $connection->rollBack();
        } catch (ReferenceConflictException) {
            $connection->rollBack();

            throw new ConflictHttpException('Try again.');
        } catch (\Throwable $e) {
            $this->entityManager->close();
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $e;
        }

        throw $result->toHttpException();
    }
}
```

`apply()` locks the row of the entity until the transaction ends, removes the references, deletes the items with `cascade` and everything that follows from it, and returns a `DeletionResult`:

- `isRefused()` tells whether the entity must not be deleted. Then nothing was changed, and both numbers are 0.
- `$blockers` is a `ReferenceBlockers` with the items that refuse the deletion.
- `$limitExceeded` is true when more than 1000 items (`DeletionResult::MAX_ITEMS`) would have been deleted or changed; there are no blockers then. The entity does not count.
- `$deletedItems` and `$changedItems` are the numbers of items that were deleted and that lost a reference.
- `toHttpException()` returns the exception for one of the two 409 answers described under [Deleting an item](#deleting-an-item). It throws a `\LogicException` when nothing is refused.

A `ReferenceBlockers` has the list `$blockers` of the items the current caller may read, at most 20, each with `item`, `collection` and `fields`, the number `$totalBlockers` of all of them, `isBlocked()`, and a `toHttpException()` of its own. Without a login, in a command of the host or in a worker, the list is normally empty, and the total is complete all the same.

What the host takes care of:

- **It deletes the entity.** The guard never does. Whoever commits after `apply()` without deleting the entity keeps it, but the references are removed and the items deleted all the same.
- **It rolls back before it throws**, as above. Doctrine's `wrapInTransaction()` closes the entity manager on every exception.
- **Conflicts.** `apply()` throws a `ReferenceConflictException` when the database ended the transaction because it and another one waited for each other. The host has to roll back its transaction completely, also what it did before the call; then nothing is changed. Whether it tries again is up to the host. The previous exception is that of the database, whose message contains SQL. An exception of the host's own statements, before or after the call, is not translated.
- **Loaded items.** The items are written past the entity manager, without Doctrine events; loaded ones are read again, deleted ones detached. So flush pending changes of items before the call, or they are lost or fail. When the transaction is rolled back after something was changed, call `clear()` on the entity manager before using it again, because loaded items show what is no longer stored.
- **Traces.** Neither the bundle nor an audit log of the host records which items were deleted or changed. The two numbers are all there is, so log them when it matters.

`check()` only asks: it takes the same lock, changes nothing and returns the `ReferenceBlockers`. It is strict: every item that refers to the entity blocks, whatever its `x-on-delete` says, and `fields` names all its fields that do. Use it where an entity must not be deleted while anything refers to it. It does not translate a conflict; the exception of the database passes through.

Something no item can refer to is never refused: an object that is no API resource or no Doctrine entity, or an entity with a composite key. Wrong use is a `\LogicException`, in both methods:

- no transaction is open on the database connection of the bundle, whatever the object;
- the entity is an `Item`, a `ContentCollection` or a `SchemaVersion`: they are deleted with `ItemWriter` and `CollectionLifecycle`, which take care of references themselves;
- the entity is stored on another database connection than the items, where the lock could not protect it;
- the entity has no identifier, because it is not stored yet or was removed and flushed before the call. Ask before you delete.

### Locks

Saving a reference and deleting its target exclude each other. Whoever comes second waits for the first: a deletion then finds the new reference and treats it by its rule, a save finds the target gone and is refused (422). For this, every save locks the rows of all targets of the item, the unchanged ones included, until its transaction ends, also the rows of entities of the host. A deletion locks the row of what is deleted and those of all items it deletes or changes along, and reads them again after it has waited, so a change that was saved meanwhile is not lost.

- **What the host notices.** On a row that an item being saved refers to, `DELETE`, `SELECT … FOR UPDATE` and an `UPDATE` that changes a column of a unique index wait until the save has ended, and a save waits for them. Ordinary updates of the row do not wait, and neither do reads or other saves that refer to the same row. Two items that refer to each other can be saved at the same time.
- **Duration.** A deletion holds its locks until up to 1000 items are written, and every item that loses a reference is checked against its schema meanwhile, some of them twice. With large schemas and many items this can take many seconds, during which changes of these items wait. A long chain is slow as well, because every level is searched and locked on its own.
- **Deadlocks.** A save and a deletion, or two deletions, can wait for each other. PostgreSQL ends one of them; the bundle reports it as described under [Collisions](#collisions) and in the guard as `ReferenceConflictException`.
- **Isolation level.** The protection holds under `READ COMMITTED`, the default of PostgreSQL. Under a stricter level the check may not see a reference that was saved while it waited.
- **One database connection.** An entity that Doctrine manages on another connection than the items can be referenced, but is not locked and cannot be protected.
- **Database privilege.** The database user of the application needs the privilege `UPDATE` on the tables of the entities that items refer to, because PostgreSQL asks for it when a row is locked. Without it, saving such an item fails.
- **Views.** An entity that is mapped to a view with `GROUP BY` or another aggregation cannot be locked, so an item that refers to it cannot be saved.
- **Several entities in one transaction.** A host that asks the guard for more than one entity in a transaction does so in a fixed order, best by table name and identifier, as saving does. Otherwise two transactions can wait for each other more often, and PostgreSQL ends one of them; the bundle does not try again.

## Errors

| Status | Cause |
|---|---|
| 400 | the body is empty, not valid JSON, nested too deep or not a JSON object; for an item also when it does not have exactly the key `data` whose value is an object. For the list of items: a filter or `order` cannot be applied (see [Filtering and sorting the list](#filtering-and-sorting-the-list)); `detail` names the parameter and the reason, never the value. The same for a value of `refersTo` that cannot be a reference, and for `/api/collection-items` without it |
| 401 / 403 | not logged in / logged in without the permission of the operation; decided before 404, whether the collection exists or not. Creating, replacing and deleting an item is also 403 without the write permission the collection names, for a caller who may see the collection |
| 404 | unknown slug, or a collection or draft the caller may not see; on the item paths also a collection whose read permission the caller lacks; unknown or foreign item id, or a text that is no id; unknown version number when reading; a `{version}` that is not written as a positive integer up to 2147483647 (`01`, `1abc`) |
| 409 | the slug is taken; the collection to delete has a published version or items; there is a draft already; the version is published; the draft token is outdated or the number has no draft; the schema to publish equals the current version; a new version was published while the current one was being copied; several items of the collection start with the short id; items refuse the deletion of an item (with `blockers` and `totalBlockers`), or it would delete or change more than 1000 others (with `limit`), see [Deleting an item](#deleting-an-item); saving or deleting an item collided with a simultaneous request, nothing was changed, and it can be repeated (see [Collisions](#collisions)) |
| 413 | the body is larger than 64 KiB (items) or 256 KiB (collections and schema versions) |
| 415 | the content type is missing or not accepted (collections and schema versions, see [Collections and schemas API](#collections-and-schemas-api), and `PUT` of an item; not checked when an item is created) |
| 422 | collections and schema versions: a value is missing or not valid, a permission is not registered, a key is unknown, the draft token is missing or not a string, or the schema breaks the [schema rules](#schema-rules); items: the collection has no published schema version, its schema cannot be applied, `data` does not match the schema, or a reference is refused (see [References](#references)) |

### Refused collections and schemas

A 422 of a collection or schema version is an API Platform validation error. `propertyPath` is the refused key (`slug`, `name`, `group`, `priority`, `readPermission`, `writePermission`, `draftToken`, `schema` or the unknown key). For a part of a schema the JSON pointer inside the schema follows, such as `schema/properties/title`; the root is `schema`. A refused schema gives one violation; unknown keys are reported together, one violation each. For example, `{"schema": {"properties": {"title": {"type": "text"}}}}` gives (abridged):

```json
{
    "@type": "ConstraintViolation",
    "status": 422,
    "violations": [
        {
            "propertyPath": "schema/properties/title/type",
            "message": "The part at \"/properties/title/type\" is not valid in JSON Schema draft 2020-12: it has none of the allowed forms.",
            "code": null
        }
    ]
}
```

A 409 is a plain error whose `detail` names the reason. A refused request changes nothing.

### Refused items

When `data` does not match, the answer is an API Platform validation error with one violation per mismatch (at most 20). `propertyPath` is a JSON pointer into the request body starting at `data`: `data` is the data itself, `data/title` its property `title`, `data/tags/0` the first element of `tags`; `~` and `/` inside a key are escaped as `~0` and `~1` (RFC 6901). A pointer instead of the dotted path Symfony uses for objects is chosen because the data is free JSON, whose keys may contain dots. For a schema that requires `title` as string and `price` as number, `{"data": {"title": 5, "price": "cheap"}}` gives (abridged):

```json
{
    "@type": "ConstraintViolation",
    "status": 422,
    "violations": [
        {
            "propertyPath": "data/price",
            "message": "The data (string) must match the type: number",
            "code": null
        },
        {
            "propertyPath": "data/title",
            "message": "The data (integer) must match the type: string",
            "code": null
        }
    ]
}
```

The messages describe the data only; error answers never name classes, queries or files. The other 422 cases of items (no published version, schema not applicable) are plain errors without `violations`. The 409 answers and how to tell them apart are described under [Deleting an item](#deleting-an-item).

## OpenAPI document

The operations of `ContentCollection` and `SchemaVersion` appear in the OpenAPI document with their request bodies, each only for callers with its permission. The resource `Item` appears with generic paths, `/api/collections/{slug}/items`, `/api/collections/{slug}/items/{id}` and `/api/collection-items`, whose `data` is free JSON. The decorator `Dmstr\Collections\OpenApi\CollectionItemsOpenApiFactory` adds, for every collection with a published version, concrete paths with the collection's schema:

| Path | Method | operationId |
|---|---|---|
| `/api/collections/<slug>/items` | `GET` | `collections_<name>_item_list` |
| `/api/collections/<slug>/items` | `POST` | `collections_<name>_item_create` |
| `/api/collections/<slug>/items/{id}` | `GET` | `collections_<name>_item_get` |
| `/api/collections/<slug>/items/{id}` | `PUT` | `collections_<name>_item_replace` |
| `/api/collections/<slug>/items/{id}` | `DELETE` | `collections_<name>_item_delete` |

`<name>` is the slug with every character outside `A-Z a-z 0-9 _` replaced by `_`; when two slugs give the same name, the later one gets `_` and eight hex digits of its SHA-256 appended, so operationIds never collide. The newest published schema of the collection is the component `CollectionsItemData.<name>`, and the envelope schemas of the concrete operations refer to it for `data`. The schema is taken over as stored, with its key order and empty objects (OpenAPI 3.1 schema objects are JSON Schema 2020-12), except that `1.0` is written as `1` and that internal references are rewritten to the component's position (`#/$defs/a` becomes `#/components/schemas/CollectionsItemData.<name>/$defs/a`), so they resolve inside the document without inlining anything; a `$ref` inside `const`, `default`, `enum`, `examples` or `example` is data and stays.

The concrete list operation also names the query parameters by which the items of that collection can be [filtered and sorted](#filtering-and-sorting-the-list), derived from the same schema version: one per filter of a field, with its type and for an enum the allowed values (`size` and `size[]`), and `order[<field>]` per sortable field. A field with a reserved name appears only there, as `order[page]`. The generic list operation names none of them, because they differ per collection. The parameter `refersTo` is the same for all, so both list operations name it, and `/api/collection-items` names it as required. The parameters are part of the cached document and change with the next published version; a draft changes nothing.

Both kinds of path exist side by side for different readers. The generic paths are the real API Platform operations, valid for every collection, also one created after the document was built. The concrete paths give a client or code generator a typed operation per collection. The routing is the same: a concrete path is served by the generic route. A collection is left out when its slug is not a plain path segment (`A-Z a-z 0-9 . _ ~ -`), when its published schema breaks the rules on size, depth, `$ref`, refused keywords or reference fields (written past the services), or when the concrete path already exists in the document.

### What a caller finds in the document

The utils-bundle filters the document by the caller's rights: an operation of the API is shown only to callers with its permission. The concrete paths map to no API Platform operation, so the second decorator `Dmstr\Collections\OpenApi\CollectionVisibilityOpenApiFactory` decides them by the rule in [Permissions per collection](#permissions-per-collection): `GET` is shown to callers who may read the items of the collection, `POST`, `PUT` and `DELETE` to those who may write them. A caller with only `collections:item_write` finds these three without `GET`, an anonymous caller normally none of them. `GET /api/collection-items` belongs to no collection and is shown to every caller with `collections:item_read`. The filter and sort parameters belong to `GET`, so only callers who may read the items see them. The schemas of hidden operations are removed with them, so a hidden collection appears neither with its slug and name nor with its schema; [Limits and known limitations](#limits-and-known-limitations) names the exceptions. `collections:schema_write` makes no difference here.

A client or code generator that needs the concrete paths has to fetch the document with a login that holds these permissions. A document exported on the command line (`api:openapi:export`) has no caller and contains everything.

### Cache and invalidation

`CollectionItemsOpenApiFactory` reads the schemas from the database at every build of the document. It decorates `api_platform.openapi.factory` at priority 0, inside the document cache of the utils-bundle's `SecurityFilteredOpenApiFactory` (priority -1000), so the concrete paths of all collections are part of the cached document and the schemas are not read per request. `CollectionVisibilityOpenApiFactory` decorates at priority -2000, outside that cache: on every request it reads the permissions the collections in the document name, with one query and without the schemas. A changed permission therefore takes effect with the next request and needs no invalidation, and a collection that is no longer in the database is not shown. `CollectionLifecycle` (publishing a draft, renaming a collection) and `SchemaVersionPublisher` invalidate that cache after their commit. This needs the defaults of the utils-bundle in the consuming project:

- `dmstr_api_platform_utils.openapi.cache_lifetime` greater than 0, and
- `dmstr_api_platform_utils.discovery.filter_operations_by_security` set to `true`.

With either changed there is no document cache: `invalidate()` does nothing, and every request builds a fresh document, which is current but reads the database each time. With a configured pool that is not tag-aware, `invalidate()` throws after the change has been committed, and the old document lives until it expires; over REST the answer is 500 then (see [Limits and known limitations](#limits-and-known-limitations)). A status or name written past these services (DQL, SQL, a plain flush) leaves the cached document stale until it expires or is invalidated the next time. A document rebuilt by a concurrent request during the invalidation can be stored as an old entry; this is a documented limit of the utils-bundle.

The answer itself is `Cache-Control: no-cache, private` by default, so a client asks again each time. A host that sets a `max-age` for API Platform's answers lets clients keep the document that long, and a changed permission or schema reaches them only afterwards.

## Limits and known limitations

- Request body of an item: at most 64 KiB (413) and at most 32 nested objects and arrays, the envelope `{"data": ...}` included (400).
- Request body of a collection or schema version: at most 256 KiB (413) and at most 511 nested objects and arrays (400), so that a schema at its own limits fits in with white space and escapes.
- Schema: at most 64 KiB as JSON and 32 levels (422); only internal `$ref`; see [Schema rules](#schema-rules).
- At most 20 violations are reported per request.
- When the invalidation of the OpenAPI document fails, publishing a draft or renaming a collection answers 500, and the console command reports an error, although the change is stored. Read the current state before trying again: publishing again is 409, and sending the same name again does not repeat the invalidation, so the old document lives until it expires or is invalidated the next time.
- Validation uses standard JSON Schema only: the extensions of `opis/json-schema` (filters, mappers, templates, globals, slots, pragmas, `$data`, defaults that write into the data) are switched off, and nothing is loaded from outside.
- A schema whose references multiply (each step refers twice to the next one through `allOf`) passes the check, but validating an item against it takes exponential time. The permission to write schemas therefore belongs to trusted people only.
- A costly regular expression in a schema is cut off by PHP's `pcre.backtrack_limit`; `opis/json-schema` then counts the value as not matching.
- Empty objects in item data are still stored as before: an empty JSON object comes back as `[]`, because Doctrine decodes JSONB into PHP arrays, where `{}` and `[]` look alike. Reading an item and sending its data back unchanged with `PUT` can therefore be refused: 422 where the schema demands an object, 400 when `data` itself is empty. Send `{}` at these places. `ItemDataValidator::validateItem()`, which validates a stored item against its own schema version, treats an empty array the same way. A reference that a deletion removes does not add to this: what is `{}` in the database stays `{}`, and the status of the item is decided by new violations only.
- Filters by field and sorting use no index: every such request reads all items of the collection. Only `refersTo` has one.
- Filters: a number has at most 400 characters and an exponent between -400 and 400, a date with time at most 64 characters and an offset below 16 hours; anything beyond is 400. An item whose date and time PostgreSQL cannot hold counts as one without a value.
- Sorting: at most 100 fields per request (400).
- Integers beyond 64 bits are rounded when an item is saved, so a filter for the exact number may not find it.
- The order of text and enum values follows the collation of the database, and so may tell upper from lower case although the filters do not. Which letters besides `A-Z` count as the same in both cases is up to the database as well.
- PHP keeps only the later form when a parameter is sent both with and without brackets: `price=5&price[gte]=3` filters by `price[gte]=3` alone. The same holds for a parameter without brackets that is sent twice.
- A `+` that is not encoded arrives as a space, so `at[after]=2026-01-01T00:00:00+02:00` is 400; write `%2B02:00`.
- Sorting by a field whose name consists of digits only gets lost in the paging links: API Platform writes `order[5]` as `order[]` into `hydra:next`. Clients that sort by such a field set `page` themselves. `order[]=asc` is read as sorting by the field named `0`.
- An outdated item can hold an enum value the newest version no longer lists. Filtering by that value is 400, and there is no filter by `status`, `statusCause` or `schemaVersion`.
- Deleting an item is final: there is no trash, and the audit log does not record items. This includes the items that are deleted along with `cascade` and the references removed with `nullify`: no audit log and no event tells of them.
- One deletion deletes or changes at most 1000 other items (409). There is no background job for larger ones; delete or change some of the referring items first.
- Up to 1000 items are checked against their schemas while a deletion holds its locks, and a chain costs several queries per level. Changes of these items wait that long.
- An item whose data had violations before a deletion removed a reference from it can wrongly become `outdated` or wrongly stay as it is, because violations are compared by their path and only 20 of them are looked at (see [Status of an item](#status-of-an-item)).
- Changes of an item have no draft token or other protection against overwriting: the last writer wins.
- Who holds `collections:item_write` without `collections:item_read` can replace or delete items by a short id without ever having seen them. A 409 tells such a caller that several items start with the digits.
- `hydra:operation` in the answer of a single item lists `PUT` and `DELETE` also for callers who hold `collections:item_write` but lack the write permission of the collection, because the utils-bundle checks only the permission of the operation. The call itself is 403. The same holds for `POST` in the list. The OpenAPI document shows the concrete operations correctly.
- References: at most 100 values per item and 1024 bytes per value. Entity targets are not permission-checked; only item targets need `collections:item_read` and the read permission of their collection. Targets with composite keys cannot be referenced. A resource of the host with the short name `ContentCollection` or `SchemaVersion` cannot be referenced either; give it another `shortName`. IRIs are built and compared in the router's context, so on the console a host served below a sub-directory must use the same base URL as the API, or valid references are refused as not canonical (see [Base URL and references](#base-url-and-references)).
- The protection of targets and the rules of `x-on-delete` cover `DELETE` over REST, `ItemWriter::delete()` and entities whose host asks the guard. Every other way passes it by: SQL, DQL, cascades of the database or of Doctrine, and a host that deletes an entity without asking. Nothing cleans up afterwards: the referring items keep the dead IRI and their index entries. They can still be read, but their next change is 422 until the dead reference is removed from the data.
- References whose target was deleted with 0.2.0 to 0.5.0 stay as they are. `refersTo` finds the items when the IRI of the target is known.
- An entity the host only marks as deleted (soft delete) still exists for the bundle, because its row stays: whether it can be referenced depends only on whether API Platform still finds it.
- The guard looks for the current short names of the resource. When the host renames one, it does not find the references that were saved under the old name.
- A caller who may delete an item learns from the 409 how many items refuse it, also when they are in collections hidden from the caller, who can then neither find nor change them. The 409 with `limit` tells that there are more than 1000 others, and the number of deleted or changed items is told to nobody over REST.
- The entrypoint of the API (`/api`) names `/api/collection-items` as the list of the resource `Item`, because it is the only one without a variable. A client that follows this link without `refersTo` gets 400.
- Slugs of hidden collections can still be seen in two places: stored item data keeps the IRIs of its references, which contain the slug, and the `x-collection` of a reference field in a readable schema names its target collection. Neither is hidden or removed; do not put anything confidential into a slug.
- When two slugs give the same name in the OpenAPI document, the suffix of the later one can hint at a hidden collection with the other slug.
- A string in a readable schema that starts with `#/components/schemas/` and names the component of a hidden collection keeps that component in the document of every caller who sees the readable schema. The permission to write schemas therefore belongs to trusted people for this reason as well.
- Every request for the OpenAPI document reads the database when it has concrete paths, also with a filled cache. The migrations must have run before, otherwise the request fails.
- A permission that no role holds locks everybody out of what it guards, and one that is no longer registered grants nothing; both can be corrected with `collections:schema_write` (see [Permissions per collection](#permissions-per-collection)).
- References are checked for the current caller at every save, the unchanged ones included. Who cannot read the target of a reference can neither change the referring item while keeping the reference nor lift it to a newer schema version. This also concerns code of the host without a login, in a command or in a worker, but not the [console commands](#console-commands) of the bundle.
- The audit log of the host shows the schemas of hidden collections and drafts to whoever may read it (see [Audit log of schema versions](#audit-log-of-schema-versions)).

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

The suite `unit` needs no database. The suite `integration` boots a test kernel (`./tests/Kernel/TestKernel.php`), runs the bundle migration (up, down to the first version, up again), compares the ORM mapping with the migrated schema and runs the API, lifecycle, publishing, audit log, OpenAPI and console tests. The audit log tests boot the kernel in an environment of its own, `audit`, which adds `dmstr/doctrine-audit-log-bundle`; every other test runs without it. The race tests start a second PHP process with a database connection of its own, so `proc_open` must be available. The test kernel serves the API below `/api` and keeps its project, cache and log directories in the system's temp directory, so API Platform finds the resources only because the bundle registers them. It answers in JSON-LD, the default, and in plain JSON. Requests authenticate with plain headers: `X-Test-User` names the user (without it the request is anonymous), and `X-Test-Permissions` lists the permissions the user holds, comma-separated; a fail-closed test voter grants exactly those. Besides the bundle's permissions the kernel announces four of its own (`TestKernel::HOST_PERMISSIONS`), which the test collections name.

The kernel reads the server from `DATABASE_URL`; override it for another server or major version:

```bash
DATABASE_URL='postgresql://app:app@127.0.0.1:5432/collections_test?serverVersion=16&charset=utf8' \
    vendor/bin/phpunit
```

The package ships no `composer.lock`, so `composer install` resolves the highest versions the constraints allow, as a new installation gets; the utils-bundle is installed from Packagist. The workflow `Tests` runs both suites on PostgreSQL 16 and 17 and first checks that each job really talks to the major version it names (`./.github/scripts/check-postgres-major.php`, runnable locally with `DATABASE_URL` and `POSTGRES_MAJOR` set).

## License

MIT, see [LICENSE](./LICENSE).
