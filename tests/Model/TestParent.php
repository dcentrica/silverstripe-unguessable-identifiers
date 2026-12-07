<?php

declare(strict_types=1);

namespace Dcentrica\UnguessableIdentifiers\Test\Model;

use LeKoala\Uuid\UuidExtension;
use SilverStripe\Dev\TestOnly;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\HasManyList;

/**
 * A record with a UUID, and child records listed by a nested GridField.
 *
 * @property string $Title
 * @method HasManyList<TestChild> Children()
 */
class TestParent extends DataObject implements TestOnly
{
    private static string $table_name = 'UnguessableIdentifiersTestParent';

    private static array $db = [
        'Title' => 'Varchar',
    ];

    private static array $has_many = [
        'Children' => TestChild::class,
    ];

    private static array $extensions = [
        UuidExtension::class,
    ];
}
