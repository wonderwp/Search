<?php

namespace WonderWp\Component\Search\Service;

use WonderWp\Component\DependencyInjection\Container;
use WonderWp\Component\Media\Medias;
use WonderWp\Component\PluginSkeleton\AbstractManager;
use WonderWp\Component\Search\Result\SearchResultInterface;

abstract class AbstractPostSearchService extends AbstractSetSearchService
{
    const POST_TYPE       = 'post';
    const SEARCH_MODIFIER = 'IN BOOLEAN MODE';

    /**
     * @var \wpdb
     */
    protected $wpdb;

    /**
     * @inheritDoc
     */
    public function __construct(?AbstractManager $manager = null)
    {
        parent::__construct($manager);

        global $wpdb;
        $this->wpdb = $wpdb;
    }

    /** @inheritDoc */
    protected function giveSetName()
    {
        return static::POST_TYPE . '-set';
    }

    /** @inheritdoc */
    protected function giveSetTotalCount($query, array $opts = [])
    {

        $queryStr = $this->getQuerySql($query, [static::POST_TYPE], 'COUNT');
        $res      = $this->wpdb->get_results($queryStr);

        return !empty($res) && !empty($res[0]) && !empty($res[0]->cpt) ? $res[0]->cpt : 0;
    }

    /** @inheritdoc */
    protected function giveSetResults($query, array $opts = [])
    {

        $resCollection = [];
        $queryStr      = $this->getQuerySql($query, [static::POST_TYPE], 'SELECT');
        $limit         = max(1, (int) ($opts['limit'] ?? 10));
        $offset        = max(0, (int) ($opts['offset'] ?? 0));
        $queryStr      .= $this->wpdb->prepare(' LIMIT %d OFFSET %d', $limit, $offset);
        $dbCollection  = $this->wpdb->get_results($queryStr);
        if (!empty($dbCollection)) {
            foreach ($dbCollection as $dbRow) {
                $resCollection[] = $this->mapToRes($dbRow);
            }
        }

        return $resCollection;
    }

    /**
     * Build sql query looking for a text in posts, for a given type and action.
     *
     * @param string $searchText
     * @param array  $postTypes
     * @param string $action
     *
     * @return string
     */
    protected function getQuerySql($searchText, $postTypes = [], $action = "SELECT")
    {
        $queryBuilder = $this->getQueryBuilder($searchText, $postTypes, $action);

        return $this->computeQueryFromBuilder($queryBuilder);
    }

    /**
     * @param string $searchText
     * @param array  $postTypes
     * @param string $action
     *
     * @return array fragments of SQL, already escaped/prepared. A filter on `AbstractPostSearchService.query`
     *               that adds a condition built from an input must itself go through `$wpdb->prepare()`.
     */
    protected function getQueryBuilder($searchText, $postTypes = [], $action = "SELECT")
    {
        global $wpdb;
        $query = [
            'select'  => [],
            'from'    => [],
            'where'   => [1],
            'orderby' => [],
        ];

        if (!$searchText) {
            return apply_filters('AbstractPostSearchService.query', $query, $searchText, $postTypes, $action);
        }

        // Search for longer sentences
        $searchText = '*' . trim((string) $searchText, '*') . '*';
        $match      = $this->buildMatchClause($searchText);

        if ($action == 'COUNT') {
            $query['select'][] = "COUNT(*) as cpt";
        } else {
            $query['select'][] = "$wpdb->posts.*";
            $query['select'][] = $match . ' as score';
        }

        $query['from'][] = "$wpdb->posts";

        $query['where'][] = $this->buildPostStatusClause($postTypes, $action);
        $query['where'][] = $this->buildPasswordExclusionClause();

        $attachmentVisibility = $this->buildAttachmentParentVisibilityClause($postTypes);
        if ($attachmentVisibility !== '') {
            $query['where'][] = $attachmentVisibility;
        }

        $postTypeClause = $this->buildPostTypeClause($postTypes);
        if ($postTypeClause !== '') {
            $query['where'][] = $postTypeClause;
        }

        $query['where'][] = 'AND ' . $match;

        if ($action == 'SELECT') {
            $query['orderby'][] = "score DESC";
        }

        return apply_filters('AbstractPostSearchService.query', $query, $searchText, $postTypes, $action);
    }

    /**
     * The `MATCH (…) AGAINST (%s …)` fragment, with the search text already prepared.
     *
     * @param string $searchText the `*…*`-wrapped search text
     *
     * @return string
     */
    protected function buildMatchClause($searchText)
    {
        global $wpdb;

        // The search text comes from the visitor: it is only ever sent to MySQL as a prepared value.
        return 'MATCH (' . implode(',', $this->getIndexedFields()) . ') '
            . $wpdb->prepare('AGAINST (%s ' . self::SEARCH_MODIFIER . ')', $searchText);
    }

    /**
     * The `post_status IN (…)` WHERE fragment: the visitor's readable statuses (SEARCH-002),
     * as widened or narrowed by `wwp-search.post_search.searchable_post_status`.
     *
     * @param array  $postTypes
     * @param string $action
     *
     * @return string
     */
    protected function buildPostStatusClause(array $postTypes, $action)
    {
        global $wpdb;

        $searchablePostStatus = $this->getReadablePostStatuses($postTypes);
        $searchablePostStatus = apply_filters('wwp-search.post_search.searchable_post_status', $searchablePostStatus, $postTypes, $action);
        $searchablePostStatus = array_values(array_filter((array) $searchablePostStatus, 'is_string'));
        if (empty($searchablePostStatus)) {
            $searchablePostStatus = ['publish'];
        }

        return $wpdb->prepare(
            "AND $wpdb->posts.post_status IN (" . implode(',', array_fill(0, count($searchablePostStatus), '%s')) . ')',
            ...$searchablePostStatus
        );
    }

    /**
     * The WHERE fragment excluding password-protected content (SEARCH-002): WordPress shows
     * a password form for it instead of the content, so search must not reveal it either.
     *
     * @return string
     */
    protected function buildPasswordExclusionClause()
    {
        global $wpdb;

        return "AND $wpdb->posts.post_password = ''";
    }

    /**
     * The WHERE fragment restricting attachments to one whose parent is itself publicly
     * readable (SEARCH-002); empty when `attachment` is not among the searched post types.
     *
     * @param array $postTypes
     *
     * @return string
     */
    protected function buildAttachmentParentVisibilityClause(array $postTypes)
    {
        if (!in_array('attachment', $postTypes, true)) {
            return '';
        }

        global $wpdb;

        return "AND ($wpdb->posts.post_type <> 'attachment' OR $wpdb->posts.post_parent = 0"
            . " OR EXISTS (SELECT 1 FROM $wpdb->posts AS wwp_parent WHERE wwp_parent.ID = $wpdb->posts.post_parent"
            . " AND wwp_parent.post_status = 'publish' AND wwp_parent.post_password = ''))";
    }

    /**
     * The `post_type IN (…)` WHERE fragment (SEARCH-005); empty when `$postTypes` is empty.
     *
     * @param array $postTypes
     *
     * @return string
     */
    protected function buildPostTypeClause(array $postTypes)
    {
        if (empty($postTypes)) {
            return '';
        }

        global $wpdb;
        $postTypes = array_values(array_map('strval', $postTypes));

        return $wpdb->prepare(
            "AND $wpdb->posts.post_type IN (" . implode(',', array_fill(0, count($postTypes), '%s')) . ')',
            ...$postTypes
        );
    }

    /**
     * Statuses the current visitor may read, mirroring WP_Query:
     * public statuses for everyone, private ones only when the visitor can read private posts
     * for every searched post type.
     *
     * @param array $postTypes
     *
     * @return string[]
     */
    protected function getReadablePostStatuses(array $postTypes)
    {
        $statuses = array_values(get_post_stati(['public' => true]));

        $canReadPrivate = !empty($postTypes) && is_user_logged_in();
        foreach ($postTypes as $postType) {
            $object = get_post_type_object($postType);
            if (!$object || !current_user_can($object->cap->read_private_posts)) {
                $canReadPrivate = false;
            }
        }
        if ($canReadPrivate) {
            $statuses = array_merge($statuses, array_values(get_post_stati(['private' => true])));
        }
        if (in_array('attachment', $postTypes, true)) {
            $statuses[] = 'inherit';
        }

        return array_values(array_unique($statuses));
    }

    /**
     * Turn Query array into the actual SQL query
     *
     * @param array $query
     *
     * @return string
     */
    protected function computeQueryFromBuilder(array $query)
    {
        $queryStr =
            'SELECT ' . implode(',', $query['select']) .
            ' FROM ' . implode(' ', $query['from']);
        if (!empty($query['where'])) {
            $queryStr .= ' WHERE ' . implode(' ', $query['where']);
        }
        if (!empty($query['orderby'])) {
            $queryStr .= ' ORDER BY ' . implode(',', $query['orderby']);
        }

        return $queryStr;
    }

    /**
     * @return []
     */
    protected function getIndexedFields()
    {
        return [
            'post_title',
            'post_content',
            'post_excerpt',
            'post_name',
        ];
    }

    /**
     * Turn a post into a search result.
     *
     * @param \WP_Post $post
     *
     * @return SearchResultInterface
     */
    protected function mapToRes($post)
    {
        /** @var SearchResultInterface $res */
        $res = Container::getInstance()->offsetGet('wwp.search.result');

        $res->setTitle($post->post_title);
        $res->setThumb(Medias::getFeaturedImage($post));
        $res->setContent($post->post_excerpt . '' . apply_filters('the_content', $post->post_content));
        $post->filter = 'sample';
        $res->setLink(get_permalink($post));

        return $res;
    }
}
