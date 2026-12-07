<?php

declare(strict_types=1);

namespace Dcentrica\UnguessableIdentifiers\Test\Model;

use LeKoala\Uuid\UuidExtension;
use SilverStripe\Dev\TestOnly;
use SilverStripe\ORM\DataObject;

/**
 * A record with a UUID, belonging to a {@link TestParent}.
 *
 * @property string $Title
 * @property int $ParentID
 * @method TestParent Parent()
 */
class TestChild extends DataObject implements TestOnly
{
    private static string $table_name = 'UnguessableIdentifiersTestChild';

    private static array $db = [
        'Title' => 'Varchar',
    ];

    private static array $has_one = [
        'Parent' => TestParent::class,
    ];

    private static array $extensions = [
        UuidExtension::class,
    ];
}
