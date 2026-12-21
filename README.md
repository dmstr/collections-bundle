<!-- file generated with AI assistance: Claude Code - 2026-12-21 11:20:04 UTC -->

# dmstr/collections-bundle

Symfony bundle for structured content. A collection is a named set of content addressed by a unique slug. Its structure is described by versioned JSON schemas: a new schema version starts as draft and may still change, publishing fixes it. Items are the entries of a collection; the data of each item belongs to one schema version of that collection and is stored as PostgreSQL JSONB.

- [Status](#status)
- [Requirements](#requirements)
- [Installation](#installation)
- [Tables](#tables)
- [Permissions](#permissions)
- [Items API](#items-api)
- [References](#references)
- [Errors](#errors)
- [Publishing a schema version](#publishing-a-schema-version)
- [OpenAPI document](#openapi-document)
- [Limits and known limitations](#limits-and-known-limitations)
- [Development and tests](#development-and-tests)
- [License](#license)

## Status

Version 0.1.0 contains the data model and its migration: the entities `ContentCollection`, `SchemaVersion` and `Item`, the migration of their tables and the permissions.

The next release adds the API Platform resource `Item` (read one item, list and create, with validation of the item data against the newest published schema version), the service `SchemaVersionPublisher` that publishes a draft schema version, a guard that keeps published versions immutable, and concrete OpenAPI paths per collection, and references from item data to entities and to items of other collections, checked at save time and kept in a reference index. Collections and schema versions are still managed in PHP only: there is no REST operation and no console command for them yet.

## Requirements

- PHP 8.5 with the extension `sodium` (required by `dmstr/api-platform-utils-bundle` for its credential encryption)
- Symfony 7.4 with SecurityBundle; the components `serializer`, `validator`, `property-access` and `expression-language` are required. `expression-language` is not optional: API Platform evaluates the `security` expressions of the item operations with it, and without it those operations vanish from the OpenAPI document.
- API Platform `^4.4.8`
- `dmstr/api-platform-utils-bundle` `^0.11.1 || ^0.12.0`: the bundle uses its OpenAPI document invalidation, which is released in 0.12.0. There is no release 0.11.1; the alternative only keeps the constraint resolvable in a project that installs a development branch of the utils-bundle under the alias `0.11.1`. It will be narrowed to `^0.12.0`.
- `opis/json-schema` `^2.6` for the validation of item data
- Doctrine ORM 3, DBAL 3, DoctrineBundle and DoctrineMigrationsBundle
- PostgreSQL 16 or 17 (the bundle stores JSONB and is tested on both majors)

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

The bundle prepends its Doctrine configuration, so there is nothing to add by hand: the ORM mapping `Collections` (attributes in `./src/Entity`, prefix `Dmstr\Collections\Entity`) and the migrations path of the namespace `Dmstr\Collections\Migrations`. Create the tables with the application's migrations:

```bash
bin/console doctrine:migrations:migrate
```

The resource `Item` is registered by the bundle itself; the application only has to import the API Platform routes as usual. The examples below assume the common prefix `/api`:

```php
// config/routes.php
$routes->import('.', 'api_platform')->prefix('/api');
```

The host application also has to provide a firewall in front of the API and a voter that decides the bundle's permissions (see [Permissions](#permissions)).

## Tables

All tables carry the prefix `collections_` and a UUID primary key `id`, plus `created_at` and `updated_at` (`timestamptz`).

| Table | Entity | Content |
|---|---|---|
| `collections_collection` | `ContentCollection` | `slug` (unique) and `name` |
| `collections_schema_version` | `SchemaVersion` | `collection_id`, `version` (unique per collection), `status` (`draft` or `published`), `schema` (JSONB) |
| `collections_item` | `Item` | `collection_id`, `schema_version_id`, `data` (JSONB) |
| `collections_item_reference` | `ItemReference` | the reference index: `item_id` (foreign key, `ON DELETE CASCADE`), `field_path`, `target_iri`, `target_type`, `target_identifier`, `target_collection_id` (no foreign key); unique per `item_id`, `field_path`, `target_iri`; no timestamps (see [References](#references)) |

The entity is called `ContentCollection` rather than `Collection` to avoid confusion with Doctrine's `Collection` interface.

## Permissions

The bundle defines four permissions in `Dmstr\Collections\Security\CollectionsPermissions`:

| Permission | Allows | Checked |
|---|---|---|
| `collections:schema_write` | create collections and change the draft schema of a collection | not yet: there is no REST operation for collections and schemas |
| `collections:schema_publish` | publish a draft schema version | not yet: `SchemaVersionPublisher` is a service without a REST operation and checks no permission; the caller is responsible |
| `collections:item_read` | read the items of a collection | `GET /api/collections/{slug}/items` and `GET /api/collections/{slug}/items/{id}`; also when an item is saved with a reference to an item (`x-collection`, see [References](#references)) |
| `collections:item_write` | create, update and delete the items of a collection | `POST /api/collections/{slug}/items` (create is the only write operation so far) |

The permissions are abstract: the bundle grants none of them to any role and ships no voter. Each one is announced at the container tag `za7_core.permission` with the attribute `permission`, so the host application can collect them, map them to its roles and decide them with its own voter. The operations check them with `is_granted('collections:item_read')` and `is_granted('collections:item_write')`; a voter that abstains means access denied unless the application's access decision strategy says otherwise. An anonymous request gets the firewall's answer (usually 401), an authenticated one without the permission 403.

## Items API

An item lives below the slug of its collection. All three operations are served by the resource `Item`:

| Method and path | Operation name | Permission | Answer |
|---|---|---|---|
| `GET /api/collections/{slug}/items/{id}` | `collections_item_get` | `collections:item_read` | 200 with the item |
| `GET /api/collections/{slug}/items` | `collections_item_list` | `collections:item_read` | 200 with the items of the collection, oldest first, paginated by API Platform's pagination settings |
| `POST /api/collections/{slug}/items` | `collections_item_create` | `collections:item_write` | 201 with the new item |

The name `collections_item_get` is stable: API Platform builds the IRI of an item (`/api/collections/{slug}/items/{id}`) from this operation, so references to items depend on it.

The slug and the id are looked up together: an id that belongs to another collection, an unknown slug, an id that is not a UUID and a partial UUID all answer 404. Only complete UUIDs are accepted, so an item can never be reached through the slug of a collection it does not belong to. The list of an unknown slug is 404 too, not an empty list, so a client can tell a missing collection from an empty one.

### Envelope

An item is returned as an envelope of three fields besides the JSON-LD keys:

- `id`: the UUID of the item;
- `schemaVersion`: the number of the schema version the data belongs to (an integer within the collection, not the UUID of the version);
- `data`: the content, as stored.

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
    }
}
```

An item keeps the schema version it was created on. When a newer version is published, existing items are not migrated; `schemaVersion` tells a client which schema the data follows.

### Creating an item

The request body is an object with the single key `data`, whose value is an object:

```http
POST /api/collections/products/items
Content-Type: application/ld+json
Accept: application/ld+json

{"data": {"title": "Table", "price": 49}}
```

The bundle validates `data` against the newest published schema version of the collection and stores the item on that version; the answer is 201 with the envelope. Drafts never count. When the collection has no published version, the answer is 422, because there is nothing to validate against.

## References

A string property of the item data can reference another resource by its IRI. The schema marks such a field with `format: iri-reference` and exactly one target:

- `x-resource`: the API Platform short name of an entity resource (`"Widget"`); the value must be the IRI of an object of that resource. `Item` is not allowed here.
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

A reference field stands at the root or below chains of `properties` and `items` (a single schema object, not the tuple form) to any depth; its `type` is `"string"` or `["string", "null"]`. Publishing (`SchemaVersionPublisher`, through `Dmstr\Collections\Reference\ReferenceSchemaWalker`) refuses a schema with a reference marker (`format: iri-reference`, `x-resource` or `x-collection`) anywhere else (below `$ref`, `$defs`, `oneOf`, `anyOf`, `allOf`, `not`, `if`/`then`/`else`, `additionalProperties`, `patternProperties`, `prefixItems`, tuple `items` and similar keywords, or inside values such as `default`), a field without a target or with both, an empty or non-string target, `x-resource: Item`, a missing `format: iri-reference`, another `type`, a property named `*` on the path and a field path longer than 255 bytes. Whether the named resource or collection exists is checked when an item is saved, not when the schema is published.

### Checks when an item is saved

Every save goes through `Dmstr\Collections\Item\ItemWriter` (`create()`, used by `POST`, and `update()` for services). After the data matched the schema of the newest published version, the values at reference fields are checked in this order:

1. **Limits**, before anything is resolved: at most 100 reference values per item, counted over all reference fields; every non-null value counts, duplicates and values of the wrong type included (a missing property, `null` and an empty array count nothing). A value longer than 1024 bytes is refused.
2. **Form**: a non-empty string that starts with `/` but not with `//`.
3. **Permission** for `x-collection` fields: the caller must hold `collections:item_read`, checked before the target is looked up, so the answer is the same whether the item exists or not. Entity targets (`x-resource`) are not permission-checked.
4. **Resolution** with API Platform's IRI converter; items are looked up by slug and id together.
5. **Canonical form**: the IRI rebuilt from the resolved object must equal the value exactly. No scheme or host, query, fragment, format suffix (`.jsonld`), trailing slash, percent-encoding, dot segments or double slashes, uppercase UUIDs or leading zeros.
6. **Type**: for `x-resource` the object belongs to the one resource class with that short name (a short name used by several classes is refused); for `x-collection` it is an item of the collection with that slug.
7. **Identifier**: the target class has exactly one identifier; composite keys are refused.

A refused value is 422 in the form described under [Errors](#errors), with `propertyPath` at the value, the array index included (`data/owner`, `data/related/2`, `data/contacts/1/person`). Steps 2 to 7 all give the one message `The value is not a valid reference for this field.`, so the answer does not tell a missing target from an unreadable or wrong one. The limits have their own messages: `The data holds more than 100 references.` (at `data`) and `The reference is longer than 1024 bytes.` (at the value). Nothing is written when a save is refused.

`update()` validates against the newest published version as well, never against the item's own version: valid data lifts the item to that version, invalid data is refused and the item keeps its version, data and index entries. An update whose data (compared without key order) and version are unchanged does not rewrite the item row, so `updated_at` stays.

### Reference index

Each save writes the references of the item into `collections_item_reference`, in the same transaction as the item: one entry per field path and IRI (the same target twice in one array field gives one entry). `field_path` is the schema location with `*` for array elements (`/owner`, `/related/*`, `/contacts/*/person`), `target_type` the short name (`Item` for items), `target_identifier` the single identifier as text (a UUID in lowercase RFC 4122 form, an integer in decimal), `target_collection_id` the collection of a target item and null for entities. Entries no longer present are deleted, new ones inserted, unchanged ones are left untouched. The entries disappear with their item, also when the item is deleted with SQL.

## Errors

| Status | Cause |
|---|---|
| 400 | the body is not valid JSON, is nested too deep, or is not an object with exactly the key `data` whose value is an object |
| 401 / 403 | not logged in / logged in without the permission |
| 404 | unknown slug, unknown or foreign id, id that is not a complete UUID |
| 413 | the body is larger than 64 KiB |
| 422 | the collection has no published schema version, its schema cannot be applied, `data` does not match the schema, or a reference is refused (see [References](#references)) |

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

The messages describe the data only; error answers never name classes, queries or files. The other 422 cases (no published version, schema not applicable) are plain errors without `violations`.

## Publishing a schema version

Collections and schema versions are created with Doctrine; publishing goes through the service `Dmstr\Collections\Publish\SchemaVersionPublisher`, because it checks the schema, locks the version and refreshes the API documentation. In this release there is no REST operation for it, and the service checks no permission: whoever calls it decides who may publish.

```php
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Publish\PublishRefusedException;
use Dmstr\Collections\Publish\SchemaVersionPublisher;

$collection = new ContentCollection('products', 'Products');
$version = new SchemaVersion($collection, 1, [
    'type' => 'object',
    'properties' => [
        'title' => ['type' => 'string'],
        'price' => ['type' => 'number'],
    ],
    'required' => ['title'],
]);
$entityManager->persist($collection);
$entityManager->persist($version);
$entityManager->flush(); // publishing needs a stored version

try {
    $publisher->publish($version); // SchemaVersionPublisher from the container
} catch (PublishRefusedException $e) {
    // Nothing was written. $e->getMessage() names the version number and,
    // for a refused part of the schema, its JSON pointer ($e->getPointer()),
    // never the refused value, so it may be shown to a client.
}
```

`publish()` refuses, before anything is written:

- a version that is not stored yet (persisted but not flushed, or new);
- a version that is published already, also when only its schema was changed in memory;
- a schema larger than 64 KiB as JSON or nested deeper than 32 objects and arrays (the root counts as one);
- a `$ref` that is not `#` or `#/<JSON pointer>`, or that points to no part of the schema itself: URLs, files, relative URIs and anchor references (`#name`) are refused, so validation never loads anything from outside;
- the keywords `$id`, `$anchor`, `$dynamicAnchor`, `$dynamicRef`, `$recursiveRef` and `$recursiveAnchor` anywhere in the schema, because they can change where a reference resolves; refusing them is simpler to get right than checking base-URI changes, and internal references work with JSON pointers alone. The check does not know where a key stands, so a property named like one of these keywords is refused as well;
- a schema whose root `opis/json-schema` cannot compile;
- a malformed or misplaced reference field (see [Where reference fields may stand](#where-reference-fields-may-stand));
- a version that another process published or whose stored schema changed since it was loaded (the row is locked with `SELECT ... FOR UPDATE` and reread).

On success the status is written in a transaction, the entity manager is flushed and the transaction committed; only then the cached OpenAPI documents are invalidated, so the next document shows the new schema (see [OpenAPI document](#openapi-document)). Two consequences for the caller:

- The flush writes every pending change the entity manager holds, not only the status.
- Call `publish()` outside a transaction of your own. Inside one, its commit is only a savepoint, and the documentation would be invalidated before the data is visible to other processes.

### Published versions are immutable

A published version is never changed, because items were validated against it and the documentation describes it. A new structure is a new version. The entity listener `Dmstr\Collections\Doctrine\PublishedSchemaVersionGuard` refuses every flush that changes the `schema` or the `status` of a published version with a `PublishedSchemaVersionChangedException`, which aborts the flush. It guards writes through the ORM only: DQL `UPDATE` statements and SQL bypass it.

## OpenAPI document

The resource `Item` appears in the OpenAPI document with generic paths, `/api/collections/{slug}/items` and `/api/collections/{slug}/items/{id}`, whose `data` is free JSON. The decorator `Dmstr\Collections\OpenApi\CollectionItemsOpenApiFactory` adds, for every collection with a published version, concrete paths with the collection's schema:

| Path | Method | operationId |
|---|---|---|
| `/api/collections/<slug>/items` | `GET` | `collections_<name>_item_list` |
| `/api/collections/<slug>/items` | `POST` | `collections_<name>_item_create` |
| `/api/collections/<slug>/items/{id}` | `GET` | `collections_<name>_item_get` |

`<name>` is the slug with every character outside `A-Z a-z 0-9 _` replaced by `_`; when two slugs give the same name, the later one gets `_` and eight hex digits of its SHA-256 appended, so operationIds never collide. The newest published schema of the collection is the component `CollectionsItemData.<name>`, and the envelope schemas of the concrete operations refer to it for `data`. The schema is taken over unchanged (OpenAPI 3.1 schema objects are JSON Schema 2020-12), except that internal references are rewritten to the component's position (`#/$defs/a` becomes `#/components/schemas/CollectionsItemData.<name>/$defs/a`), so they resolve inside the document without inlining anything.

Both kinds of path exist side by side for different readers. The generic paths are the real API Platform operations, valid for every collection, also one created after the document was built. The concrete paths give a client or code generator a typed operation per collection. The routing is the same: a concrete path is served by the generic route. A collection is left out when its slug is not a plain path segment (`A-Z a-z 0-9 . _ ~ -`), when its published schema breaks the publishing rules (written past the publisher), or when the concrete path already exists in the document.

Visibility: the utils-bundle filters the document by the caller's rights. The generic paths are shown only to callers with the permission of the operation. The concrete paths map to no API Platform operation, so the filter decides them by the firewall and `access_control` of the documentation alone: every caller who may read the documentation sees them, and with them the names and schemas of all published collections, also without `collections:item_read`. Calling them still requires the permission, because they are served by the generic operations. Rights per collection are planned for a later release.

### Cache and invalidation

The decorator reads the database at every build of the document. It decorates `api_platform.openapi.factory` at priority 0, inside the document cache of the utils-bundle's `SecurityFilteredOpenApiFactory` (priority -1000, outermost), so the concrete paths are part of the cached document and the database is not read per request. `SchemaVersionPublisher` invalidates that cache after its commit. This needs the defaults of the utils-bundle in the consuming project:

- `dmstr_api_platform_utils.openapi.cache_lifetime` greater than 0, and
- `dmstr_api_platform_utils.discovery.filter_operations_by_security` set to `true`.

With either changed there is no document cache: `invalidate()` does nothing, and every request builds a fresh document, which is current but reads the database each time. With a configured pool that is not tag-aware, `invalidate()` throws after the status has been committed, and the old document lives until it expires. A status written past the publisher (DQL, SQL, a plain flush) leaves the cached document stale until it expires or the next publish. A document rebuilt by a concurrent request during the invalidation can be stored as an old entry; this is a documented limit of the utils-bundle.

## Limits and known limitations

- Request body of `POST`: at most 64 KiB (413) and at most 32 nested objects and arrays, the envelope `{"data": ...}` included (400).
- Schema of a published version: at most 64 KiB as JSON and 32 levels; only internal `$ref`; see [Publishing](#publishing-a-schema-version).
- At most 20 violations are reported per request.
- Validation uses standard JSON Schema only: the extensions of `opis/json-schema` (filters, mappers, templates, globals, slots, pragmas, `$data`, defaults that write into the data) are switched off, and nothing is loaded from outside.
- `opis/json-schema` compiles subschemas lazily, when validation first reaches them. Publishing compiles only the root, so a malformed subschema deeper down passes publishing and shows up as 422 when an item reaches it.
- An empty JSON object in stored data comes back as `[]`: Doctrine decodes JSONB into PHP arrays, where `{}` and `[]` look alike. `ItemDataValidator::validateItem()`, which validates a stored item against its own schema version, treats an empty array the same way. The OpenAPI document keeps `{}` in schemas.
- Only create is a write operation; there is no update or delete of items over REST yet, and `collections:schema_write` and `collections:schema_publish` are not checked anywhere in this release.
- The guard of published versions does not see DQL `UPDATE` or SQL.
- References: at most 100 values per item and 1024 bytes per value. Entity targets are not permission-checked; only item targets need `collections:item_read`. Nothing protects a target from being deleted: its index entries stay behind as orphans. Targets with composite keys cannot be referenced. IRIs are built and compared in the router's context, so a console command or a host served below a sub-directory must use the same base URL as the API, or valid references are refused as not canonical. There is no reverse lookup ("which items reference this target") in the API yet.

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

The suite `unit` needs no database. The suite `integration` boots a test kernel (`./tests/Kernel/TestKernel.php`), runs the bundle migration (up, down to the first version, up again), compares the ORM mapping with the migrated schema and runs the API, publishing and OpenAPI tests. The test kernel serves the API below `/api` and keeps its project, cache and log directories in the system's temp directory, so API Platform finds the resource only because the bundle registers it. Requests authenticate with plain headers: `X-Test-User` names the user (without it the request is anonymous), and `X-Test-Permissions` lists the bundle permissions the user holds, comma-separated; a fail-closed test voter grants exactly those.

The kernel reads the server from `DATABASE_URL`; override it for another server or major version:

```bash
DATABASE_URL='postgresql://app:app@127.0.0.1:5432/collections_test?serverVersion=16&charset=utf8' \
    vendor/bin/phpunit
```

The package ships no `composer.lock`, so `composer install` resolves the highest versions the constraints allow, as a new installation gets; the utils-bundle is installed from Packagist. The workflow `Tests` runs both suites on PostgreSQL 16 and 17 and first checks that each job really talks to the major version it names (`./.github/scripts/check-postgres-major.php`, runnable locally with `DATABASE_URL` and `POSTGRES_MAJOR` set).

## License

MIT, see [LICENSE](./LICENSE).
