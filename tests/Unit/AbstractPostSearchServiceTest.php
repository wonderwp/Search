<?php

declare(strict_types=1);

namespace WonderWp\Component\Search\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\Search\Service\AbstractPostSearchService;
use WonderWp\Component\Search\Tests\Fixtures\TestablePostSearchService;

final class AbstractPostSearchServiceTest extends TestCase
{
    private TestablePostSearchService $service;

    protected function setUp(): void
    {
        $GLOBALS['wpdb'] = new \wpdb();
        $GLOBALS['wwp_test_caps'] = [];
        $GLOBALS['wwp_test_post_types'] = ['post' => true, 'attachment' => true];
        $this->service = new TestablePostSearchService();
    }

    public function testSelectQueryIncludesFulltextMatchAndPostTypeFilter(): void
    {
        $sql = $this->service->exposeQuerySql('hello', ['post'], 'SELECT');

        $this->assertStringContainsString('MATCH (post_title,post_content,post_excerpt,post_name) AGAINST', $sql);
        $this->assertStringContainsString("*hello*", $sql);
        $this->assertStringContainsString(AbstractPostSearchService::SEARCH_MODIFIER, $sql);
        $this->assertStringContainsString("post_type IN ('post')", $sql);
        $this->assertStringContainsString('ORDER BY score DESC', $sql);
    }

    public function testSearchTextIsPreparedBeforeReachingSql(): void
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        $selectSql = $this->service->exposeQuerySql("l'eau", ['post'], 'SELECT');

        $this->assertSame("*l'eau*", $wpdb->preparedCalls[0]['args'][0]);
        $this->assertStringContainsString("AGAINST ('*l\\'eau*' IN BOOLEAN MODE)", $selectSql);
        $this->assertStringNotContainsString("'*l'eau*'", $selectSql);
        // once for the score in SELECT, once for the WHERE clause
        $this->assertSame(2, substr_count($selectSql, "AGAINST ('*l\\'eau*' IN BOOLEAN MODE)"));

        $wpdb->preparedCalls = [];
        $countSql = $this->service->exposeQuerySql("l'eau", ['post'], 'COUNT');

        $this->assertStringContainsString("AGAINST ('*l\\'eau*' IN BOOLEAN MODE)", $countSql);
        $this->assertSame(1, substr_count($countSql, "AGAINST ('*l\\'eau*' IN BOOLEAN MODE)"));
    }

    public function testOnlyPublicStatusesAreSearchableForAVisitorWithoutRights(): void
    {
        $sql = $this->service->exposeQuerySql('hello', ['post'], 'SELECT');

        $this->assertStringContainsString("post_status IN ('publish')", $sql);
        $this->assertStringNotContainsString('private', $sql);
        $this->assertStringContainsString("post_password = ''", $sql);
    }

    public function testPrivateStatusIsSearchableForAUserWithReadPrivatePosts(): void
    {
        $GLOBALS['wwp_test_caps'] = ['read_private_posts'];

        $sql = $this->service->exposeQuerySql('hello', ['post'], 'SELECT');

        $this->assertStringContainsString("post_status IN ('publish','private')", $sql);
    }

    public function testAttachmentSearchIncludesInheritedStatusAndParentVisibility(): void
    {
        $GLOBALS['wwp_test_caps'] = ['read_private_posts'];

        $sql = $this->service->exposeQuerySql('hello', ['attachment'], 'SELECT');

        $this->assertStringContainsString('inherit', $sql);
        $this->assertStringContainsString("post_type <> 'attachment'", $sql);
    }

    public function testEmptyStatusFilterFallsBackToPublishOnly(): void
    {
        $GLOBALS['wwp_test_caps'] = ['read_private_posts'];
        \add_test_filter('wwp-search.post_search.searchable_post_status', static fn () => []);

        $sql = $this->service->exposeQuerySql('hello', ['post'], 'SELECT');

        $this->assertStringContainsString("post_status IN ('publish')", $sql);

        \clear_test_filters();
    }

    public function testGiveSetResultsAppendsLimitAndOffset(): void
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        $this->service->exposeGiveSetResults('news', ['limit' => 5, 'offset' => 10]);

        $this->assertCount(1, $wpdb->executedQueries);
        $this->assertStringEndsWith('LIMIT 5 OFFSET 10', $wpdb->executedQueries[0]);
    }

    public function testGiveSetResultsSanitizesNonNumericLimitAndOffset(): void
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        $this->service->exposeGiveSetResults('news', ['limit' => '5 x', 'offset' => '-3']);

        $this->assertStringEndsWith('LIMIT 5 OFFSET 0', $wpdb->executedQueries[0]);
    }

    public function testGiveSetResultsDefaultsLimitAndOffsetWhenMissing(): void
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        set_error_handler(static function ($errno, $errstr) {
            throw new \RuntimeException($errstr);
        }, E_WARNING);
        try {
            $this->service->exposeGiveSetResults('news', []);
        } finally {
            restore_error_handler();
        }

        $this->assertStringEndsWith('LIMIT 10 OFFSET 0', $wpdb->executedQueries[0]);
    }

    public function testMultiplePostTypesArePreparedAsAList(): void
    {
        $sql = $this->service->exposeQuerySql('x', ['post', 'page']);

        $this->assertStringContainsString("post_type IN ('post','page')", $sql);
    }

    public function testBuildMatchClausePreparesTheSearchText(): void
    {
        $clause = $this->service->exposeBuildMatchClause("*l'eau*");

        $this->assertStringContainsString('MATCH (post_title,post_content,post_excerpt,post_name)', $clause);
        $this->assertStringContainsString("AGAINST ('*l\\'eau*' IN BOOLEAN MODE)", $clause);
    }

    public function testBuildPostStatusClauseFallsBackToPublishWhenFilterEmptiesIt(): void
    {
        \add_test_filter('wwp-search.post_search.searchable_post_status', static fn () => []);

        $clause = $this->service->exposeBuildPostStatusClause(['post']);

        \clear_test_filters();

        $this->assertStringContainsString("post_status IN ('publish')", $clause);
    }

    public function testBuildPasswordExclusionClauseExcludesProtectedPosts(): void
    {
        $this->assertStringContainsString("post_password = ''", $this->service->exposeBuildPasswordExclusionClause());
    }

    public function testBuildAttachmentParentVisibilityClauseIsEmptyWithoutAttachments(): void
    {
        $this->assertSame('', $this->service->exposeBuildAttachmentParentVisibilityClause(['post']));
    }

    public function testBuildAttachmentParentVisibilityClauseChecksTheParentWhenAttachmentsAreSearched(): void
    {
        $clause = $this->service->exposeBuildAttachmentParentVisibilityClause(['attachment']);

        $this->assertStringContainsString("post_type <> 'attachment'", $clause);
        $this->assertStringContainsString('wwp_parent.post_status', $clause);
    }

    public function testBuildPostTypeClauseIsEmptyWithoutPostTypes(): void
    {
        $this->assertSame('', $this->service->exposeBuildPostTypeClause([]));
    }

    public function testBuildPostTypeClausePreparesEveryType(): void
    {
        $clause = $this->service->exposeBuildPostTypeClause(['post', 'page']);

        $this->assertStringContainsString("post_type IN ('post','page')", $clause);
    }
}
