<?php

declare(strict_types=1);

namespace Dcentrica\UnguessableIdentifiers\Helper;

use InvalidArgumentException;
use LeKoala\Uuid\UuidExtension;
use ReflectionClass;
use SilverStripe\Admin\ModelAdmin;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Core\ClassInfo;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\DataObject;

/**
 * Maps record IDs in URLs to UUIDs and back, for records whose class has {@link UuidExtension}.
 *
 * @method static IdentifierHelper singleton()
 */
class IdentifierHelper
{
    use Configurable;
    use Injectable;

    /**
     * GridField names mapped to the class of the records they list. Only needed for a
     * GridField whose name is neither a relation on its parent record, a ModelAdmin tab,
     * nor a sanitised class name.
     *
     * @var    array<string, class-string<DataObject>>
     * @config
     */
    private static array $field_classes = [];

    /**
     * Query-string parameters whose values are record identifiers.
     *
     * @var    string[]
     * @config
     */
    private static array $id_parameters = ['ID'];

    /**
     * Classes mapped to an existing field which holds each record's UUID as a string. These
     * classes use that field in URLs instead of the "Uuid" field of {@link UuidExtension}.
     *
     * @var    array<class-string<DataObject>, string>
     * @config
     */
    private static array $uuid_fields = [];

    /**
     * ModelAdmin URL segments mapped to each tab's GridField name and record class.
     *
     * @var array<string, array<string, string>>|null
     */
    private ?array $adminTabs = null;

    /**
     * Classes that use UUIDs, whose parent class does not, and whose table exists.
     *
     * @var string[]|null
     */
    private ?array $uuidClasses = null;

    /**
     * Returns the record class of each "item" segment in a URL path, keyed by the segment's index.
     *
     * @param  string[] $segments
     * @return array<int, string>
     */
    public function itemClasses(array $segments): array
    {
        $classes = [];
        $listClass = null;
        $recordClass = null;

        foreach ($segments as $index => $segment) {
            if (!isset($segments[$index + 1])) {
                break;
            }

            if ($segment === 'field') {
                $listClass = $this->fieldClass($segments[$index + 1], $recordClass, array_slice($segments, 0, $index));
            } elseif ($segment === 'item' && $listClass) {
                $classes[$index + 1] = $recordClass = $listClass;
                $listClass = null;
            }
        }

        return $classes;
    }

    /**
     * Returns the class and ID of the last record addressed by a request's URL, if any.
     *
     * @return array{0: string, 1: int}|null
     */
    public function requestRecord(HTTPRequest $request): ?array
    {
        $segments = explode('/', $request->getURL());

        if (!$classes = $this->itemClasses($segments)) {
            return null;
        }

        $index = array_key_last($classes);

        return ctype_digit($segments[$index]) ? [$classes[$index], (int) $segments[$index]] : null;
    }

    /**
     * Whether records of the given class use UUIDs in URLs.
     */
    public function usesUuid(?string $class): bool
    {
        return $class
            && is_subclass_of($class, DataObject::class)
            && ($this->uuidField($class) || $class::has_extension(UuidExtension::class));
    }

    /**
     * Whether a value has the shape of a UUID, in any format {@link UuidExtension} accepts.
     */
    public function isUuid(string $value): bool
    {
        try {
            UuidExtension::getUuidFormat($value);
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }

    /**
     * Returns the ID of the record with the given UUID, looking in every class that uses UUIDs
     * when no class is given.
     */
    public function recordId(string $uuid, ?string $class = null): ?int
    {
        foreach ($class ? [$class] : $this->uuidClasses() as $candidate) {
            if (
                $record = ($field = $this->uuidField($candidate)) ?
                    DataObject::get($candidate)->filter($field, $uuid)->first() :
                    // @phpstan-ignore argument.templateType
                    UuidExtension::getByUuid($candidate, $uuid)
            ) {
                return (int) $record->ID;
            }
        }

        return null;
    }

    /**
     * Returns the URL-ready UUIDs of the given records.
     *
     * @param  array<string, int[]> $ids Record IDs keyed by class
     * @return array<string, array<int, string>> UUIDs keyed by class, then record ID
     */
    public function uuids(array $ids): array
    {
        $uuids = [];

        foreach ($ids as $class => $classIds) {
            $field = $this->uuidField($class);

            foreach (DataObject::get($class)->byIDs(array_unique($classIds)) as $record) {
                $uuids[$class][(int) $record->ID] = $field ?
                    (string) $record->getField($field) :
                    // @phpstan-ignore method.notFound
                    $record->UuidSegment();
            }
        }

        return $uuids;
    }

    /**
     * Returns the record class listed by the GridField with the given name.
     *
     * @param string[] $before The URL segments before the GridField's "field" segment
     */
    private function fieldClass(string $name, ?string $parentClass, array $before): ?string
    {
        if ($class = self::config()->get('field_classes')[$name] ?? null) {
            return $class;
        }

        if ($parentClass) {
            return DataObject::singleton($parentClass)->getRelationClass($name);
        }

        if (is_subclass_of($class = str_replace('-', '\\', $name), DataObject::class)) {
            return $class;
        }

        foreach ($before as $segment) {
            if ($class = $this->adminTabs()[$segment][$name] ?? null) {
                return $class;
            }
        }

        return null;
    }

    /**
     * Returns every concrete ModelAdmin's URL segment, mapped to its tabs' GridField names and record classes.
     *
     * @return array<string, array<string, string>>
     */
    private function adminTabs(): array
    {
        if ($this->adminTabs !== null) {
            return $this->adminTabs;
        }

        $this->adminTabs = [];

        if (!class_exists(ModelAdmin::class)) {
            return $this->adminTabs;
        }

        foreach (ClassInfo::subclassesFor(ModelAdmin::class, false) as $adminClass) {
            if (
                (new ReflectionClass($adminClass))->isAbstract()
                || !Config::inst()->get($adminClass, 'managed_models')
            ) {
                continue;
            }

            $segment = Config::inst()->get($adminClass, 'url_segment');

            foreach ($adminClass::singleton()->getManagedModels() as $tab => $model) {
                $this->adminTabs[$segment][str_replace('\\', '-', $tab)] = $model['dataClass'];
            }
        }

        return $this->adminTabs;
    }

    /**
     * Returns each class that uses UUIDs, whose parent class does not, and whose table exists.
     *
     * @return string[]
     */
    public function uuidClasses(): array
    {
        return $this->uuidClasses ??= array_filter(
            ClassInfo::subclassesFor(DataObject::class, false),
            fn(string $class): bool => $this->usesUuid($class)
                && !$this->usesUuid(get_parent_class($class) ?: null)
                && ClassInfo::hasTable(DataObject::getSchema()->tableName($class))
        );
    }

    /**
     * Returns the configured field holding the UUIDs of the given class, if any.
     */
    private function uuidField(string $class): ?string
    {
        return self::config()->get('uuid_fields')[$class] ?? null;
    }
}
