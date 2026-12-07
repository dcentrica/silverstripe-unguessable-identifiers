# Silverstripe Unguessable Identifiers

Shows UUIDs in place of record IDs in Silverstripe URLs, and resolves them back to records, so record IDs can't be guessed or enumerated.

```
/admin/teams/Teams/EditForm/field/Teams/item/42/edit
/admin/teams/Teams/EditForm/field/Teams/item/6a630O1jrtMjCrQDyG3D3O/edit
```

UUIDs are added to records and managed by [lekoala/silverstripe-uuid](https://github.com/lekoala/silverstripe-uuid). This module does not require `silverstripe/cms`.

## Requirements

* PHP ^8.3
* silverstripe/framework ^6
* lekoala/silverstripe-uuid ^2

## Installation

```
composer require dcentrica/silverstripe-unguessable-identifiers
```

Add lekoala's extension to every class whose IDs should not appear in URLs:

```yml
App\Model\Team:
  extensions:
    - LeKoala\Uuid\UuidExtension
```

Existing records need a UUID. Add `LeKoala\Uuid\PrepopulateUuidExtension` to the same classes and run `db:build --flush`.

> [!WARNING]
> **Installing this module is a one-way change.** Once record URLs use UUIDs, every URL with a record ID gets a 404, and every link already sent out, in emails, reports, bookmarks or other systems, carries a UUID. Removing the module afterwards breaks all of those links. Decide before installing it in production.

## How it works

Nothing changes inside your application: controllers, GridFields and permission checks still see record IDs.

* **Outgoing responses.** Middleware swaps record IDs for UUIDs in HTML, JSON, JavaScript, XML and plain-text bodies, and in the `Location` and `X-ControllerURL` headers. It rewrites:
  * the record in each `item/<ID>` URL segment, such as GridField edit and view links;
  * the `data-id` attribute of GridField rows;
  * `ID` query-string parameters naming the record that the current request addresses.
* **Incoming requests.** A `Director::updateRules()` extension swaps UUIDs back to IDs before the request is routed. A numeric ID, or an unknown UUID, for a record that uses UUIDs gets a 404.

Records of classes without `UuidExtension`, and not listed in `uuid_fields`, keep their IDs.

## Configuration

Each scenario below can leave a record ID in a URL, or cause a 404 for a URL that worked before.

* **A class already has its own UUID field.** Don't add lekoala's extension to it: the extension adds a `Uuid` field, and MySQL column names are case-insensitive, so a class with a `UUID` or `uuid` field fails `db:build` with a duplicate column. Map the class to its own field instead. Its URLs then show that field's value, which must be set on every record:

  ```yml
  Dcentrica\UnguessableIdentifiers\Helper\IdentifierHelper:
    uuid_fields:
      App\Model\Team: UUID
  ```

* **A table name is a reserved SQL word.** lekoala's extension checks new UUIDs are unique with a query that doesn't quote the table name, so a class whose table is named after a reserved word, such as `Group`, fails on its first write. Leave such classes without the extension.

* **The module is optional in your application.** To keep code working with and without this module, put its configuration in a YAML block with `Only: moduleexists: dcentrica/silverstripe-unguessable-identifiers`, and check `SilverStripe\Core\ClassInfo::exists(Dcentrica\UnguessableIdentifiers\Helper\IdentifierHelper::class)` in PHP.

* **A GridField's name is not a relation.** The module works out the record class of an `item/<ID>` segment from the `field/<Name>` segment before it: from a relation of that name on the parent record, a ModelAdmin tab, or a sanitised class name (`App-Model-Team`). Any other GridField name keeps IDs in its URLs. Map the name to its class:

  ```yml
  Dcentrica\UnguessableIdentifiers\Helper\IdentifierHelper:
    field_classes:
      MyCustomGridField: App\Model\Team
  ```

* **Links built in PHP with a record ID.** A URL built by hand, such as `sprintf('admin/teams/Teams/EditForm/field/Teams/item/%d', $team->ID)`, is rewritten only when it appears in an HTTP response. In an email, a notification, a PDF or other non-text response, an API payload or a stored value, it's sent as-is and gets a 404 when followed. Build these links with the record's UUID instead:

  ```php
  sprintf('admin/teams/Teams/EditForm/field/Teams/item/%s', $team->UuidSegment());
  ```

* **Looking records up by ID from request input.** Code that reads an ID from the URL or query string and calls `byID()` keeps working for URLs this module rewrites. A controller with its own route, such as `team/$ID`, receives the UUID unchanged. Look the record up by UUID:

  ```php
  $team = Team::byUuid($request->param('ID')); // with the LeKoala\Uuid\HasUuid trait
  ```

  Code that compares the URL value with a record ID, such as `(int) $request->param('ID') === $team->ID`, must compare the record it looked up instead: a UUID cast to an integer never matches.

* **`ID` query-string parameters.** An `ID` parameter is rewritten in a response only when it names the record addressed by the request, such as a link on a record's edit form. Incoming, once any class uses UUIDs, any numeric `ID` parameter gets a 404, whatever its class. To change which parameters are treated as record identifiers, or to turn this off:

  ```yml
  Dcentrica\UnguessableIdentifiers\Helper\IdentifierHelper:
    id_parameters: []
  ```

* **JavaScript that reads record IDs.** Rewritten values reach the browser as UUIDs, so code reading `data-id`, or an `ID` query-string parameter from a rewritten link, gets a UUID. Selectable GridFields post their selected rows' `data-id` values in the request body, which this module does not rewrite. Resolve those values with `LeKoala\Uuid\UuidExtension::getByUuid()`.

* **Form fields carrying a record ID.** A form's hidden `ID` field, and other posted values, are not rewritten. JavaScript that copies one into a URL sends a numeric ID, which gets a 404. Put the ID in the link the server renders, as an `ID` query-string parameter of the record's own edit form, so the middleware rewrites it, or render the UUID into the form yourself.

* **Edit forms not reached through a GridField.** A controller that edits a record without an `item/<ID>` segment, such as `admin/myprofile`, gives the module no record to name. Its `ID` query-string parameters keep their numeric values.

## Tests

```
vendor/bin/phpunit -c vendor/dcentrica/silverstripe-unguessable-identifiers/phpunit.xml.dist
```

## Licence

BSD-3-Clause. See [LICENSE](LICENSE).
