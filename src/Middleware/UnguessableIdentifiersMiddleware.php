<?php

declare(strict_types=1);

namespace Dcentrica\UnguessableIdentifiers\Middleware;

use Dcentrica\UnguessableIdentifiers\Helper\IdentifierHelper;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\Middleware\HTTPMiddleware;
use SilverStripe\Core\Injector\Injectable;

/**
 * Swaps record IDs for UUIDs in outgoing responses: in URLs, in GridField row "data-id" attributes,
 * and in identifier query-string parameters.
 */
class UnguessableIdentifiersMiddleware implements HTTPMiddleware
{
    use Injectable;

    /**
     * Response headers which carry a URL.
     *
     * @var string[]
     */
    private const array URL_HEADERS = ['Location', 'X-ControllerURL'];

    /**
     * Matches an HTML start tag carrying a numeric "data-id" attribute.
     */
    private const string DATA_ID_PATTERN = '#<[^>]*\sdata-id="\d+"[^>]*>#';

    /**
     * The record addressed by the current request, as [class, ID].
     *
     * @var array{0: string, 1: int}|null
     */
    private ?array $requestRecord = null;

    public function process(HTTPRequest $request, callable $delegate): HTTPResponse
    {
        /*
         * @var HTTPResponse $response
         */
        $response = $delegate($request);
        $helper = IdentifierHelper::singleton();
        $this->requestRecord = $helper->requestRecord($request);
        $subjects = array_filter(array_map(
            fn(string $header): string => (string) $response->getHeader($header),
            array_combine(self::URL_HEADERS, self::URL_HEADERS)
        ));

        if ($this->isText($response)) {
            $subjects['body'] = (string) $response->getBody();
        }

        // First pass collects the record IDs, so each class's UUIDs are fetched in one query.
        $ids = [];
        $collect = function (string $class, int $id) use (&$ids): string {
            $ids[$class][] = $id;
            return (string) $id;
        };

        foreach ($subjects as $subject) {
            $this->rewrite($subject, $collect);
        }

        if (!$ids) {
            return $response;
        }

        $uuids = $helper->uuids($ids);
        $swap = fn(string $class, int $id): string => $uuids[$class][$id] ?? (string) $id;

        foreach ($subjects as $name => $subject) {
            if ($name === 'body') {
                $response->setBody($this->rewrite($subject, $swap));
            } else {
                $response->addHeader($name, $this->rewrite($subject, $swap));
            }
        }

        return $response;
    }

    /**
     * Whether the response body is text that may contain URLs.
     */
    private function isText(HTTPResponse $response): bool
    {
        $type = (string) $response->getHeader('Content-Type');

        return $type === '' || (bool) preg_match('#^(text/|application/(json|javascript|xml|xhtml))#', $type);
    }

    /**
     * Passes each record ID found in the text to $swap, and replaces it with what $swap returns.
     *
     * @param callable(string, int): string $swap
     */
    private function rewrite(string $text, callable $swap): string
    {
        $helper = IdentifierHelper::singleton();

        $text = (string) preg_replace_callback(
            self::DATA_ID_PATTERN,
            function (array $tag) use ($helper, $swap): string {
                if (!preg_match('#\sdata-class="([^"]+)"#', $tag[0], $class) || !$helper->usesUuid($class[1])) {
                    return $tag[0];
                }

                return (string) preg_replace_callback(
                    '#(\sdata-id=")(\d+)"#',
                    fn(array $id): string => sprintf('%s%s"', $id[1], $swap($class[1], (int) $id[2])),
                    $tag[0]
                );
            },
            $text
        );

        return (string) preg_replace_callback(
            $this->urlPattern(),
            fn(array $url): string => $this->rewriteUrl($url[0], $swap),
            $text
        );
    }

    /**
     * Swaps the record IDs in a single URL.
     *
     * @param callable(string, int): string $swap
     */
    private function rewriteUrl(string $url, callable $swap): string
    {
        $helper = IdentifierHelper::singleton();
        $escaped = str_contains($url, '\/');
        preg_match('#^([^?\#]*)(.*)$#s', $escaped ? str_replace('\/', '/', $url) : $url, $parts);
        $segments = explode('/', $parts[1]);

        foreach ($helper->itemClasses($segments) as $index => $class) {
            if (ctype_digit($segments[$index]) && $helper->usesUuid($class)) {
                $segments[$index] = $swap($class, (int) $segments[$index]);
            }
        }

        $rewritten = sprintf('%s%s', implode('/', $segments), $this->rewriteQuery($parts[2], $swap));

        return $escaped ? str_replace('/', '\/', $rewritten) : $rewritten;
    }

    /**
     * Swaps identifier query-string parameters that name the record addressed by the current request.
     *
     * @param callable(string, int): string $swap
     */
    private function rewriteQuery(string $query, callable $swap): string
    {
        if (!$this->requestRecord || !IdentifierHelper::singleton()->usesUuid($this->requestRecord[0])) {
            return $query;
        }

        [$class, $recordId] = $this->requestRecord;

        return (string) preg_replace_callback(
            sprintf('#([?&;](?:%s)=)(\d+)\b#', $this->paramPattern()),
            fn(array $param): string => (int) $param[2] === $recordId ?
                sprintf('%s%s', $param[1], $swap($class, $recordId)) :
                $param[0],
            $query
        );
    }

    /**
     * Matches a URL containing an "item" segment or an identifier query-string parameter with a numeric value.
     */
    private function urlPattern(): string
    {
        return sprintf('#[^\s"\'<>()]*?(?:item\\\\?/\d+|[?&;](?:%s)=\d+)[^\s"\'<>()]*#', $this->paramPattern());
    }

    /**
     * Returns the identifier query-string parameter names as a regular expression alternation.
     */
    private function paramPattern(): string
    {
        if (!$params = IdentifierHelper::config()->get('id_parameters')) {
            return '(?!)';
        }

        return implode('|', array_map(fn(string $param): string => preg_quote($param, '#'), $params));
    }
}
