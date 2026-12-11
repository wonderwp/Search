<?php

declare(strict_types=1);

namespace {
    if (!function_exists('apply_filters')) {
        function apply_filters($hook, $value, ...$args)
        {
            return $value;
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
