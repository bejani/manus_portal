<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PaginationStateTest extends TestCase
{
    public function testUsesDefaultPageSizeForUnapprovedInput(): void
    {
        self::assertSame(20, pagination_state(1, 9999, 83)['page_size']);
    }

    public function testEmptyResultsStillHaveOnePageAndZeroRange(): void
    {
        self::assertSame([
            'page' => 1,
            'page_size' => 20,
            'total_rows' => 0,
            'total_pages' => 1,
            'offset' => 0,
            'from' => 0,
            'to' => 0,
        ], pagination_state(7, 20, 0));
    }

    public function testClampsRequestedPageToLastPageAndComputesRange(): void
    {
        self::assertSame([
            'page' => 5,
            'page_size' => 10,
            'total_rows' => 43,
            'total_pages' => 5,
            'offset' => 40,
            'from' => 41,
            'to' => 43,
        ], pagination_state(50, 10, 43));
    }

    public function testNegativePageAndRowCountsAreClamped(): void
    {
        self::assertSame(1, pagination_state(-4, 10, -10)['page']);
        self::assertSame(0, pagination_state(-4, 10, -10)['total_rows']);
    }

    public function testRejectsEmptyAllowedPageSizes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        pagination_state(1, 10, 1, []);
    }
}
