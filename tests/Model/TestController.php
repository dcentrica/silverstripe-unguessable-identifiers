<?php

declare(strict_types=1);

namespace Dcentrica\UnguessableIdentifiers\Test\Model;

use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Dev\TestOnly;

/**
 * Serves URLs with "item" segments and "ID" query-string parameters outside of a GridField.
 */
class TestController extends Controller implements TestOnly
{
    private static string $url_segment = 'unguessable-test';

    private static array $allowed_actions = [
        'item',
        'show',
    ];

    private static array $url_handlers = [
        'field/$Field!/item/$Item!' => 'item',
    ];

    /**
     * Returns links to the addressed record, by path and by query string.
     */
    public function item(HTTPRequest $request): string
    {
        return sprintf(
            '<a href="/unguessable-test/show?ID=%1$d">show</a><a href="/unguessable-test/field/Parents/item/%1$d">self</a>',
            (int) $request->param('Item')
        );
    }

    /**
     * Returns the received "ID" query-string parameter.
     */
    public function show(HTTPRequest $request): string
    {
        return (string) $request->getVar('ID');
    }
}
