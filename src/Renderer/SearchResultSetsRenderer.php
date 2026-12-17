<?php

namespace WonderWp\Component\Search\Renderer;

use WonderWp\Component\Search\ResultSet\SearchResultSetInterface;
use WonderWp\Component\Search\Result\SearchResultInterface;

class SearchResultSetsRenderer implements SearchResultsRendererInterface
{
    /**
     * @var SearchResultSetInterface[]
     */
    protected $sets = [];

    /**
     * @return SearchResultSetInterface[]
     */
    public function getSets()
    {
        return $this->sets;
    }

    /**
     * @param SearchResultSetInterface[] $sets
     *
     * @return static
     */
    public function setSets($sets)
    {
        $this->sets = $sets;

        return $this;
    }

    /** @inheritdoc */
    public function getMarkup(array $results, $query, array $opts = [])
    {
        $this->setSets($results);

        $markup = '';
        if (!empty($this->sets)) {
            foreach ($this->sets as $set) {
                $markup .= $this->getSetMarkup($set, $query, $opts);
            }
        } else {
            $markup = $this->getNoResultMarkup($opts);
        }

        return $markup;
    }

    protected function buildBaseQuery($query, array $opts = []){
        return [
            's' => urlencode($query),
            't' => $opts['search_service'],
            'v' => 'list',
        ];
    }

    /**
     * @param SearchResultSetInterface $set
     * @param string                   $query
     * @param array                    $opts
     *
     * @return string
     */
    public function getSetMarkup(SearchResultSetInterface $set, $query, array $opts = [])
    {
        $totalCount = $set->getTotalCount();

        if ($totalCount <= 0) {
            return '';
        }

        $markup  = '';
        $results = $set->getCollection();
        if (!empty($results)) {
            $isListView = isset($opts['view']) && $opts['view'] === 'list';

            $baseQueryComponents = $this->buildBaseQuery($query, $opts);

            if ($isListView) {
                $markup .= $this->getBackButtonMarkup($baseQueryComponents['s']);
            }

            $markup .= $this->getHeaderSingleResultMarkup($set, $totalCount, $opts);

            foreach ($results as $res) {
                $markup .= "<li>" . $this->getSingleResultMarkup($res, $query) . "</li>";
            }

            $markup .= $this->getFooterSingleResultMarkup();

            if ($isListView) {
                $markup .= $this->getPaginationMarkup($totalCount, $opts, $baseQueryComponents);
                $markup .= $this->getBackButtonMarkup($baseQueryComponents['s']);
            } else {
                $markup .= $this->getSeeAllResultsMarkup($totalCount, $opts, $baseQueryComponents);
            }

            $markup .=
                '</div>';

        }

        return $markup;
    }

    /**
     * Pagination markup for the 'list' view.
     *
     * This package ships no pagination widget of its own, and must not reach into a
     * theme-specific container key to find one (that coupled the framework to a particular
     * theme's internals — see the review on PR #11). The default is the same single link used
     * by the 'extract' view (getSeeAllResultsMarkup()); a theme that wants real paginated
     * links (page numbers, prev/next) hooks the 'wwp.search.render.pagination' filter and
     * returns its own markup instead.
     *
     * @param int   $totalCount
     * @param array $opts
     * @param array $baseQueryComponents
     *
     * @return string
     */
    protected function getPaginationMarkup($totalCount, array $opts, array $baseQueryComponents)
    {
        $default = $this->getSeeAllResultsMarkup($totalCount, $opts, $baseQueryComponents);

        return apply_filters('wwp.search.render.pagination', $default, $totalCount, $opts, $baseQueryComponents);
    }

    /**
     * The "see all results" link shown once a set's results exceed $opts['limit'].
     *
     * @param int   $totalCount
     * @param array $opts
     * @param array $baseQueryComponents
     *
     * @return string
     */
    protected function getSeeAllResultsMarkup($totalCount, array $opts, array $baseQueryComponents)
    {
        if (isset($opts['limit']) && $totalCount <= $opts['limit']) {
            return '';
        }

        return '<a href="' . esc_url('/?' . http_build_query($baseQueryComponents)) . '" class="search-all-res-in-cat">' . esc_html(__('see.all.results', WWP_THEME_TEXTDOMAIN)) . '</a>';
    }

    public function getHeaderSingleResultMarkup(SearchResultSetInterface $set, $totalCount, array $opts = []){
        $markup = '';
        $class = isset($opts['class']) ? esc_attr((string) $opts['class']) : '';
        $view  = sanitize_html_class(!empty($opts['view']) ? (string) $opts['view'] : 'extrait', 'extrait');

        $markup .=
            '<div class="search-result-set search-result-set-' . $view . ' search-result-set-' . sanitize_title($set->getName()) . '">
                <div class="seat-head"> ' .
            '<span class="set-total">' . (int)$totalCount . '</span> ' .
            '<span class="set-title">' . esc_html((string) $set->getLabel()) . '</span>
                </div>
                <ul class="set-results ' . $class . '">';

        return $markup;
    }

    public function getBackButtonMarkup(string $search){
        return '<a href="' . esc_url('/?s=' . $search) . '" class="search-go-back">' . esc_html(__('back.to.results', WWP_THEME_TEXTDOMAIN)) . '</a>';
    }

    public function getFooterSingleResultMarkup(){
        return '</ul>';
    }

    public function getSingleResultMarkup(SearchResultInterface $res, $query){
        $markup = '';
        if (method_exists($res, 'getLink') && !empty($res->getLink())) {
            $markup .= '<a href="' . esc_url($res->getLink()) . '">';
        }

        if(method_exists($res, 'getTitle')){
            $markup .= '<span class="res-title">' . $this->highlightSearchTerm(esc_html(wp_strip_all_tags((string) $res->getTitle())), $query) . '</span>';
        }

        if (method_exists($res, 'getContent') && !empty($res->getContent())) {
            $markup .= '<div class="res-content">' . $this->getMeaningFulContent($res->getContent(), $query) . '</div>';
        }

        if (method_exists($res, 'getLink') && !empty($res->getLink())) {
            $markup .= '</a>';
        }

        return $markup;
    }

    /**
     * @param array $opts
     *
     * @return string
     */
    public function getNoResultMarkup(array $opts = [])
    {
        return apply_filters('wwp.search.noresult', 'No result');
    }

    /**
     * @param $content
     * @param $query
     * @return mixed|string
     */
    protected function getMeaningFulContent($content, $query)
    {
        $text = str_replace(["\r\n", "\r"], " ", strip_tags($content));
        $text_without_accent = $this->removeAccents($text);
        $query_without_accent = $this->removeAccents($query);
        $testpos = !empty($query) ? mb_stripos($text_without_accent, $query_without_accent) : 0;

        $size    = 140;
        $half    = ceil($size / 2);
        $mindif  = $testpos - $half;
        $maxdif  = $testpos + $half;

        if ($mindif < 0) {
            $minbound = 0;
            $pre_     = '';
        } else {
            $minbound = $mindif;
            $pre_     = '...';
        }
        if ($maxdif > $size) {
            $maxbound = $size;
            $sr_      = '...';
        } else {
            $maxbound = $maxdif;
            $sr_      = '...';
        }

        $text = $pre_ . substr($text, $minbound, $maxbound) . $sr_;
        if ($text == '...') {
            $text = '';
        }

        $text = $this->highlightSearchTerm(esc_html($text), $query);

        return $text;

    }

    /**
     * Hihglight search term in search results markup
     *
     * @param string $text   , search result text
     * @param string $search , the search term
     *
     * @return string
     */
    protected function highlightSearchTerm($text, $search)
    {
        $search = trim((string) $search);
        if ($search === '') {
            return (string) $text;
        }
        // $text is already HTML-escaped (SEARCH-003): look for the escaped form of the term, literally.
        $highlighted = preg_replace('#' . preg_quote(esc_html($search), '#') . '#iu', '<span class="match">$0</span>', (string) $text);

        return $highlighted ?? (string) $text;
    }

    /**
     * @param $text
     * @return string
     */
    protected function removeAccents($text)
    {
        $transform = ['Š'=>'S', 'š'=>'s', 'Ž'=>'Z', 'ž'=>'z', 'À'=>'A', 'Á'=>'A', 'Â'=>'A', 'Ã'=>'A', 'Ä'=>'A',
            'Å'=>'A', 'Æ'=>'A', 'Ç'=>'C', 'È'=>'E', 'É'=>'E', 'Ê'=>'E', 'Ë'=>'E', 'Ì'=>'I', 'Í'=>'I', 'Î'=>'I',
            'Ï'=>'I', 'Ñ'=>'N', 'Ò'=>'O', 'Ó'=>'O', 'Ô'=>'O', 'Õ'=>'O', 'Ö'=>'O', 'Ø'=>'O', 'Ù'=>'U', 'Ú'=>'U',
            'Û'=>'U', 'Ü'=>'U', 'Ý'=>'Y', 'Þ'=>'B', 'ß'=>'Ss', 'à'=>'a', 'á'=>'a', 'â'=>'a', 'ã'=>'a', 'ä'=>'a',
            'å'=>'a', 'æ'=>'a', 'ç'=>'c', 'è'=>'e', 'é'=>'e', 'ê'=>'e', 'ë'=>'e', 'ì'=>'i', 'í'=>'i', 'î'=>'i',
            'ï'=>'i', 'ð'=>'o', 'ñ'=>'n', 'ò'=>'o', 'ó'=>'o', 'ô'=>'o', 'õ'=>'o', 'ö'=>'o', 'ø'=>'o', 'ù'=>'u',
            'ú'=>'u', 'û'=>'u', 'ý'=>'y', 'þ'=>'b', 'ÿ'=>'y'];

        return strtr($text, $transform);
    }
}
