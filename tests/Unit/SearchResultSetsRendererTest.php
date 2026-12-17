<?php

declare(strict_types=1);

namespace WonderWp\Component\Search\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\Search\Renderer\SearchResultSetsRenderer;
use WonderWp\Component\Search\Result\SearchResult;
use WonderWp\Component\Search\ResultSet\SearchResultSet;
use WonderWp\Component\Search\Tests\Fixtures\TestableSearchResultSetsRenderer;

final class SearchResultSetsRendererTest extends TestCase
{
    private SearchResultSetsRenderer $renderer;

    protected function setUp(): void
    {
        $this->renderer = new SearchResultSetsRenderer();
    }

    public function testHeaderMarkupEscapesViewAndClassOptions(): void
    {
        $set = (new SearchResultSet())->setName('news')->setLabel('News');

        $markup = $this->renderer->getHeaderSingleResultMarkup($set, 1, [
            'view'  => 'list" data-x="1',
            'class' => 'a" data-y="1',
        ]);

        $this->assertStringNotContainsString('data-x="1"', $markup);
        $this->assertStringNotContainsString('data-y="1"', $markup);
    }

    public function testListViewAlwaysGivesTheListClass(): void
    {
        $set = (new SearchResultSet())->setName('news')->setLabel('News');

        $markup = $this->renderer->getHeaderSingleResultMarkup($set, 1, ['view' => 'list']);

        $this->assertStringContainsString('search-result-set-list', $markup);
    }

    public function testSingleResultMarkupEscapesLinkAndStripsTitleMarkup(): void
    {
        $res = (new SearchResult())
            ->setLink('https://e.test/" data-z="1')
            ->setTitle('<b>T</b>');

        $markup = $this->renderer->getSingleResultMarkup($res, 'T');

        $this->assertStringNotContainsString('data-z="1"', $markup);
        $this->assertStringNotContainsString('<b>', $markup);
    }

    public function testListViewDefaultPaginationIsTheSeeAllResultsLink(): void
    {
        // The package has no pagination widget of its own and must not depend on one from a
        // theme (review on PR #11): the default 'list' view pagination is the same link used
        // by the 'extract' view, not a theme-specific component looked up in the container.
        $set = (new SearchResultSet())
            ->setName('news')
            ->setLabel('News')
            ->setTotalCount(20)
            ->setCollection([(new SearchResult())->setTitle('T')->setLink('https://e.test/')]);

        $markup = $this->renderer->getSetMarkup($set, 'T', ['view' => 'list', 'limit' => 10, 'page' => 1, 'search_service' => 'news']);

        $this->assertStringContainsString('search-all-res-in-cat', $markup);
        $this->assertStringContainsString('search-go-back', $markup);
    }

    public function testListViewPaginationIsFilterable(): void
    {
        \add_test_filter('wwp.search.render.pagination', static fn () => '<nav class="custom-pagination"></nav>');

        $set = (new SearchResultSet())
            ->setName('news')
            ->setLabel('News')
            ->setTotalCount(20)
            ->setCollection([(new SearchResult())->setTitle('T')->setLink('https://e.test/')]);

        try {
            $markup = $this->renderer->getSetMarkup($set, 'T', ['view' => 'list', 'limit' => 10, 'page' => 1, 'search_service' => 'news']);
        } finally {
            \clear_test_filters();
        }

        $this->assertStringContainsString('custom-pagination', $markup);
        $this->assertStringNotContainsString('search-all-res-in-cat', $markup);
    }

    public function testHighlightIsLiteral(): void
    {
        $renderer = new TestableSearchResultSetsRenderer();
        set_error_handler(static function ($errno, $errstr) {
            throw new \RuntimeException($errstr);
        }, E_WARNING);

        try {
            $this->assertStringContainsString(
                '<span class="match">prix (TTC</span>',
                $renderer->exposeHighlightSearchTerm('prix (TTC)', 'prix (TTC')
            );
            $this->assertStringContainsString(
                '<span class="match">a#b</span>',
                $renderer->exposeHighlightSearchTerm('a#b', 'a#b')
            );
            $this->assertSame(
                'c et <span class="match">c++</span>',
                $renderer->exposeHighlightSearchTerm('c et c++', 'c++')
            );
            $this->assertSame('l eau', $renderer->exposeHighlightSearchTerm('l eau', 'l.eau'));
        } finally {
            restore_error_handler();
        }
    }
}
