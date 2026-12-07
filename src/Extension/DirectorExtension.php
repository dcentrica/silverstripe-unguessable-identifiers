<?php

declare(strict_types=1);

namespace Dcentrica\UnguessableIdentifiers\Extension;

use Dcentrica\UnguessableIdentifiers\Helper\IdentifierHelper;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Core\Extension;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;

/**
 * Swaps UUIDs in the incoming request's URL for record IDs, before the request is routed.
 *
 * Runs on Director::updateRules(), the last point before routing at which the request URL can be changed.
 */
class DirectorExtension extends Extension
{
    use Injectable;

    /**
     * Rewrites UUIDs in "item" URL segments and identifier query-string parameters to record IDs.
     * A numeric or unknown identifier for a record that uses UUIDs empties the routing rules,
     * so the request ends with Director's 404 and record IDs cannot be guessed or enumerated.
     *
     * @param array<string, mixed> $rules
     */
    protected function updateRules(array &$rules): void
    {
        $request = Injector::inst()->get(HTTPRequest::class);
        $helper = IdentifierHelper::singleton();
        $segments = explode('/', $request->getURL());
        $changed = false;

        foreach ($helper->itemClasses($segments) as $index => $class) {
            if ($segments[$index] === 'new' || !$helper->usesUuid($class)) {
                continue;
            }

            if (!$id = $helper->recordId($segments[$index], $class)) {
                $rules = [];
                return;
            }

            $segments[$index] = (string) $id;
            $changed = true;
        }

        if ($changed) {
            $request->setUrl(implode('/', $segments));
        }

        if (!$helper->uuidClasses()) {
            return;
        }

        foreach (IdentifierHelper::config()->get('id_parameters') as $param) {
            $value = (string) $request->getVar($param);

            if (!ctype_digit($value) && !$helper->isUuid($value) || $value === '0') {
                continue;
            }

            if (ctype_digit($value) || !$id = $helper->recordId($value)) {
                $rules = [];
                return;
            }

            $request->offsetSet($param, (string) $id);
        }
    }
}
