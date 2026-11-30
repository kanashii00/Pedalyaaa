<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class AdminPaginationTest extends TestCase
{
    public function test_admin_pagination_uses_a_bounded_window_and_preserves_query_parameters(): void
    {
        $paginator = new LengthAwarePaginator(
            range(981, 1000),
            2000,
            20,
            50,
            [
                'path' => '/admin/riders',
                'query' => ['search' => 'Ada', 'status' => 'active'],
            ]
        );

        $html = view('admin.partials.pagination', [
            'paginator' => $paginator,
            'label' => 'Customer list pages',
        ])->render();

        $this->assertSame(1, substr_count($html, '<nav '));
        $this->assertStringContainsString('aria-label="Customer list pages"', $html);
        $this->assertStringContainsString('aria-current="page">50</span>', $html);
        $this->assertStringContainsString('search=Ada', $html);
        $this->assertStringContainsString('status=active', $html);
        $this->assertStringContainsString('page=49', $html);
        $this->assertStringContainsString('page=51', $html);
        $this->assertStringNotContainsString('page=25', $html);
        $this->assertLessThan(10, substr_count($html, 'aria-label="Go to page '));
    }

    public function test_admin_pagination_disables_navigation_at_both_boundaries(): void
    {
        $firstPage = new LengthAwarePaginator(range(1, 20), 200, 20, 1, ['path' => '/admin/riders']);
        $lastPage = new LengthAwarePaginator(range(181, 200), 200, 20, 10, ['path' => '/admin/riders']);

        $firstPageHtml = view('admin.partials.pagination', [
            'paginator' => $firstPage,
            'label' => 'Customer list pages',
        ])->render();
        $lastPageHtml = view('admin.partials.pagination', [
            'paginator' => $lastPage,
            'label' => 'Customer list pages',
        ])->render();

        $this->assertStringContainsString('aria-disabled="true" aria-label="Previous page"', $firstPageHtml);
        $this->assertStringContainsString('rel="next"', $firstPageHtml);
        $this->assertStringContainsString('rel="prev"', $lastPageHtml);
        $this->assertStringContainsString('aria-disabled="true" aria-label="Next page"', $lastPageHtml);
    }
}
