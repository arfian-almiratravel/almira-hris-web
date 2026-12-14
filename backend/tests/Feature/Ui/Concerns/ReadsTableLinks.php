<?php

namespace Tests\Feature\Ui\Concerns;

use DOMDocument;
use DOMXPath;

/**
 * Parses DataTable sort/pagination anchors out of a rendered HTML response so
 * query-string preservation can be asserted structurally instead of by
 * brittle substring matching against escaped ampersands.
 */
trait ReadsTableLinks
{
    /**
     * @return list<array<string, string>>
     */
    protected function tableLinkQueries(string $html, string $class): array
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML('<div>'.$html.'</div>');
        libxml_clear_errors();

        $xpath = new DOMXPath($document);
        $expression = sprintf(
            '//a[contains(concat(" ", normalize-space(@class), " "), " %s ")]',
            $class,
        );

        $links = [];

        foreach ($xpath->query($expression) as $node) {
            $query = [];
            parse_str((string) parse_url($node->getAttribute('href'), PHP_URL_QUERY), $query);
            $links[] = array_map(static fn (mixed $value): string => (string) $value, $query);
        }

        return $links;
    }

    /**
     * @param  list<array<string, string>>  $links
     * @param  array<string, string>  $match
     * @return array<string, string>|null
     */
    protected function firstLinkMatching(array $links, array $match): ?array
    {
        foreach ($links as $link) {
            $matches = true;

            foreach ($match as $key => $value) {
                if (($link[$key] ?? null) !== $value) {
                    $matches = false;
                    break;
                }
            }

            if ($matches) {
                return $link;
            }
        }

        return null;
    }
}
