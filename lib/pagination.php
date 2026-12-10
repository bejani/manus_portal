<?php
declare(strict_types=1);

/**
 * Normalize pagination input and calculate bounded LIMIT/OFFSET values.
 * The caller must use the returned integer limit and offset in its query.
 *
 * @return array{page:int,page_size:int,total_rows:int,total_pages:int,offset:int,from:int,to:int}
 */
function pagination_state(
    int $requestedPage,
    int $requestedPageSize,
    int $totalRows,
    array $allowedPageSizes = [10, 20, 50],
    int $defaultPageSize = 20
): array {
    $allowed = array_values(array_unique(array_filter(
        array_map('intval', $allowedPageSizes),
        static fn (int $size): bool => $size > 0 && $size <= 200
    )));
    if ($allowed === []) {
        throw new InvalidArgumentException('At least one valid page size is required.');
    }

    if (!in_array($defaultPageSize, $allowed, true)) {
        $defaultPageSize = $allowed[0];
    }
    $pageSize = in_array($requestedPageSize, $allowed, true) ? $requestedPageSize : $defaultPageSize;
    $totalRows = max(0, $totalRows);
    $totalPages = max(1, (int) ceil($totalRows / $pageSize));
    $page = min(max(1, $requestedPage), $totalPages);
    $offset = ($page - 1) * $pageSize;

    return [
        'page' => $page,
        'page_size' => $pageSize,
        'total_rows' => $totalRows,
        'total_pages' => $totalPages,
        'offset' => $offset,
        'from' => $totalRows === 0 ? 0 : $offset + 1,
        'to' => min($offset + $pageSize, $totalRows),
    ];
}
