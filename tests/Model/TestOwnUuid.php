<?php

declare(strict_types=1);

namespace Dcentrica\UnguessableIdentifiers\Test\Model;

use SilverStripe\Dev\TestOnly;
use SilverStripe\ORM\DataObject;

/**
 * A record which holds its own UUID as a string, without lekoala's extension.
 *
 * @property string $Title
 * @property string $UUID
 */
class TestOwnUuid extends DataObject implements TestOnly
{
    private static string $table_name = 'UnguessableIdentifiersTestOwnUuid';

    private static array $db = [
        'Title' => 'Varchar',
        'UUID' => 'Varchar(36)',
    ];
}
