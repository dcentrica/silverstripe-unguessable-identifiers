<?php

declare(strict_types=1);

namespace Dcentrica\UnguessableIdentifiers\Test\Model;

use SilverStripe\Admin\ModelAdmin;
use SilverStripe\Dev\TestOnly;

/**
 * Manages {@link TestParent} records under a tab whose name is not a class name.
 */
class TestAdmin extends ModelAdmin implements TestOnly
{
    private static string $url_segment = 'unguessable-admin';

    private static array $managed_models = [
        'Parents' => [
            'title' => 'Parents',
            'dataClass' => TestParent::class,
        ],
    ];
}
