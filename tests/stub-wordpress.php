<?php

declare(strict_types=1);

namespace {
    if (!function_exists('apply_filters')) {
        function apply_filters($hook, $value, ...$args)
        {
            if (isset($GLOBALS['wwp_test_filters'][$hook])) {
                return ($GLOBALS['wwp_test_filters'][$hook])($value, ...$args);
            }

            return $value;
        }
    }

    if (!function_exists('add_test_filter')) {
        function add_test_filter(string $hook, callable $callback): void
        {
            $GLOBALS['wwp_test_filters'][$hook] = $callback;
        }
    }

    if (!function_exists('clear_test_filters')) {
        function clear_test_filters(): void
        {
            $GLOBALS['wwp_test_filters'] = [];
        }
    }

    if (!function_exists('get_post_stati')) {
        function get_post_stati(array $args = [])
        {
            if (!empty($args['public'])) {
                return ['publish' => 'publish'];
            }
            if (!empty($args['private'])) {
                return ['private' => 'private'];
            }

            return [];
        }
    }

    if (!function_exists('get_post_type_object')) {
        function get_post_type_object($postType)
        {
            if (!isset($GLOBALS['wwp_test_post_types'][$postType])) {
                return null;
            }

            $cap = new \stdClass();
            $cap->read_private_posts = 'read_private_posts';

            $object = new \stdClass();
            $object->cap = $cap;

            return $object;
        }
    }

    if (!function_exists('is_user_logged_in')) {
        function is_user_logged_in()
        {
            return !empty($GLOBALS['wwp_test_caps']);
        }
    }

    if (!function_exists('current_user_can')) {
        function current_user_can($capability)
        {
            return in_array($capability, $GLOBALS['wwp_test_caps'] ?? [], true);
        }
    }

    if (!class_exists('wpdb', false)) {
        class wpdb
        {
            public string $posts = 'wp_posts';

            /** @var list<string> */
            public array $executedQueries = [];

            /** @var list<array{query: string, args: array}> */
            public array $preparedCalls = [];

            public function get_results($query)
            {
                $this->executedQueries[] = (string) $query;

                return [];
            }

            public function prepare($query, ...$args)
            {
                if (count($args) === 1 && is_array($args[0])) {
                    $args = $args[0];
                }
                $this->preparedCalls[] = ['query' => $query, 'args' => $args];

                $i = 0;
                return preg_replace_callback('/%[sd]/', function ($matches) use ($args, &$i) {
                    $value = $args[$i] ?? '';
                    $i++;

                    return $matches[0] === '%d' ? (string) (int) $value : "'" . addslashes((string) $value) . "'";
                }, (string) $query);
            }
        }
    }
}
