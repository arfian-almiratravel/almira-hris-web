<?php

namespace App\Http\Requests;

use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Server-side allowlist parser for list pagination/sort query parameters.
 *
 * Domain lists (directory, attendance, leave, reports) must never trust raw
 * client sort/column/direction/per_page input. This helper:
 *  - restricts sorting to an explicit allowlist supplied by the caller;
 *  - restricts direction to asc/desc;
 *  - restricts per_page to the contract allowlist (25/50/100, default 25,
 *    never above 100).
 *
 * Invalid input aborts with 422 so the standard HTML 422 error page is shown
 * without any data. It never builds SQL: the caller maps the returned sort key
 * to an explicit, parameterized column expression.
 */
final class ListQuery
{
    public const DEFAULT_PER_PAGE = 25;

    public const MAX_PER_PAGE = 100;

    /** @var list<int> */
    public const ALLOWED_PER_PAGE = [25, 50, 100];

    /** @var list<string> */
    public const DIRECTIONS = ['asc', 'desc'];

    /**
     * @param  list<string>  $allowedSorts
     * @return array{sort: string, direction: string, per_page: int}
     */
    public static function parse(Request $request, array $allowedSorts, string $defaultSort): array
    {
        // A default sort outside the allowlist is a programming error, not
        // untrusted input: fail loudly instead of silently sorting by an
        // unvalidated column.
        if (! in_array($defaultSort, $allowedSorts, true)) {
            throw new InvalidArgumentException('Default sort must be one of the allowed sort keys.');
        }

        $sort = $request->query('sort', $defaultSort);

        if (! is_string($sort) || ! in_array($sort, $allowedSorts, true)) {
            abort(422, 'Parameter sort tidak valid.');
        }

        $direction = $request->query('direction', 'asc');

        if (! is_string($direction)) {
            abort(422, 'Parameter direction tidak valid.');
        }

        $direction = strtolower($direction);

        if (! in_array($direction, self::DIRECTIONS, true)) {
            abort(422, 'Parameter direction tidak valid.');
        }

        $rawPerPage = $request->query('per_page', self::DEFAULT_PER_PAGE);

        if (is_int($rawPerPage)) {
            $perPage = $rawPerPage;
        } elseif (is_string($rawPerPage) && ctype_digit($rawPerPage)) {
            $perPage = (int) $rawPerPage;
        } else {
            abort(422, 'Parameter per_page tidak valid.');
        }

        if ($perPage < 1 || $perPage > self::MAX_PER_PAGE) {
            abort(422, 'Parameter per_page tidak valid.');
        }

        if (! in_array($perPage, self::ALLOWED_PER_PAGE, true)) {
            abort(422, 'Parameter per_page tidak valid.');
        }

        return [
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $perPage,
        ];
    }
}
