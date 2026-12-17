<?php

declare(strict_types=1);

namespace WonderWp\Component\Search\Tests\Fixtures;

use WonderWp\Component\Search\Renderer\SearchResultSetsRenderer;
use WonderWp\Component\Search\Service\AbstractPostSearchService;

final class TestablePostSearchService extends AbstractPostSearchService
{
    protected function giveSetLabel()
    {
        return 'Posts';
    }

    public function exposeQuerySql(string $searchText, array $postTypes = [], string $action = 'SELECT'): string
    {
        return $this->getQuerySql($searchText, $postTypes, $action);
    }

    public function exposeGiveSetResults(string $query, array $opts = []): array
    {
        return $this->giveSetResults($query, $opts);
    }

    public function exposeBuildMatchClause(string $searchText): string
    {
        return $this->buildMatchClause($searchText);
    }

    public function exposeBuildPostStatusClause(array $postTypes, string $action = 'SELECT'): string
    {
        return $this->buildPostStatusClause($postTypes, $action);
    }

    public function exposeBuildPasswordExclusionClause(): string
    {
        return $this->buildPasswordExclusionClause();
    }

    public function exposeBuildAttachmentParentVisibilityClause(array $postTypes): string
    {
        return $this->buildAttachmentParentVisibilityClause($postTypes);
    }

    public function exposeBuildPostTypeClause(array $postTypes): string
    {
        return $this->buildPostTypeClause($postTypes);
    }
}

final class TestableSearchResultSetsRenderer extends SearchResultSetsRenderer
{
    public function exposeHighlightSearchTerm($text, $search)
    {
        return $this->highlightSearchTerm($text, $search);
    }
}
