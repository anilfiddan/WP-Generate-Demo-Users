<?php

declare(strict_types=1);

namespace WpGenerateDemoUsers;

use RuntimeException;
use WpGenerateDemoUsers\Admin\Ajax\GenerateController;
use WpGenerateDemoUsers\Admin\SettingsPage;
use WpGenerateDemoUsers\Service\ContentGenerator;
use WpGenerateDemoUsers\Service\OpenAIClient;
use WpGenerateDemoUsers\Service\UserGenerator;

class Plugin
{
    private SettingsPage $settings_page;

    private GenerateController $generate_controller;

    public function __construct()
    {
        $this->settings_page = new SettingsPage($this);
        $this->generate_controller = new GenerateController($this);
    }

    public function init(): void
    {
        add_action('admin_menu', [$this->settings_page, 'register_menu']);
        add_action('admin_init', [$this->settings_page, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this->settings_page, 'enqueue_assets']);

        add_action('wp_ajax_wp_gdu_generate', [$this->generate_controller, 'handle']);
        add_action('wp_ajax_nopriv_wp_gdu_generate', [$this->generate_controller, 'handle']);

        add_action('wp_gdu_generate_scheduled_content', [$this, 'maybe_run_scheduled_job']);
    }

    public function get_settings(): array
    {
        $defaults = [
            'openai_api_key'        => '',
            'persona_count'         => 3,
            'persona_comment_style' => '',
            'comment_tone'          => 'samimi',
            'content_template'      => 'blog_comment',
            'comment_context'       => '',
            'comment_target_id'     => 0,
            'users_per_batch'       => 1,
            'comment_post_type'     => 'post',
            'language'              => 'tr',
            'default_role'          => 'subscriber',
            'enable_cron'           => 0,
        ];

        $settings = get_option('wp_gdu_settings', []);

        return wp_parse_args(is_array($settings) ? $settings : [], $defaults);
    }

    public function maybe_run_scheduled_job(): void
    {
        $settings = $this->get_settings();
        if (empty($settings['enable_cron'])) {
            return;
        }

        try {
            $this->generate_demo_content();
        } catch (RuntimeException $exception) {
            do_action('wp_gdu_generation_failed', $exception->getMessage());
        }
    }

    public function generate_demo_content(?int $user_count = null, string $intent = 'users'): array
    {
        $settings = $this->get_settings();
        $api_key = (string) ($settings['openai_api_key'] ?? '');

        if ($api_key === '') {
            throw new RuntimeException(__('OpenAI API anahtarı ayarlanmamış.', 'wp-generate-demo-users'));
        }

        $user_count = $user_count ?? max(1, (int) ($settings['users_per_batch'] ?? 1));

        $client = new OpenAIClient($api_key, $settings['language'] ?? 'tr');
        $user_generator = new UserGenerator($client, $settings);
        $content_generator = new ContentGenerator($client, $settings);

        $intent = $intent === 'comments' ? 'comments' : 'users';

        $created_users = [];
        $users_for_comments = [];

        if ($intent === 'users') {
            $created_users = $user_generator->create_users($user_count);
            $users_for_comments = $created_users;
        } else {
            $users_for_comments = $this->get_existing_demo_users($user_count);

            if (empty($users_for_comments)) {
                $created_users = $user_generator->create_users($user_count);
                $users_for_comments = $created_users;
            }
        }

        $created_comments = [];

        foreach ($users_for_comments as $user) {
            $comment_id = $content_generator->create_comment_for_user((int) $user['user_id']);
            if ($comment_id) {
                $created_comments[] = $comment_id;
            }
        }

        return [
            'users'    => $created_users,
            'comments' => $created_comments,
        ];
    }

    /**
     * @return array<int,array{user_id:int,persona:array<string,mixed>}>
     */
    private function get_existing_demo_users(int $limit): array
    {
        $query = new \WP_User_Query([
            'number'       => $limit,
            'orderby'      => 'rand',
            'meta_query'   => [
                [
                    'key'     => 'wp_gdu_persona',
                    'compare' => 'EXISTS',
                ],
            ],
            'fields'       => 'all',
        ]);

        $results = [];
        foreach ($query->get_results() as $user) {
            if (! $user instanceof \WP_User) {
                continue;
            }

            $persona = get_user_meta($user->ID, 'wp_gdu_persona', true);
            if (! is_array($persona)) {
                $persona = [
                    'name' => $user->display_name ?: __('Demo Kullanıcı', 'wp-generate-demo-users'),
                    'expertise' => __('Genel içerik', 'wp-generate-demo-users'),
                ];
            }

            $results[] = [
                'user_id' => (int) $user->ID,
                'persona' => $persona,
            ];
        }

        return $results;
    }
}
