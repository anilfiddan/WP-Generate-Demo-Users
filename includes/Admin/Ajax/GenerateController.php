<?php

declare(strict_types=1);

namespace WpGenerateDemoUsers\Admin\Ajax;

use RuntimeException;
use WpGenerateDemoUsers\Plugin;

class GenerateController
{
    private Plugin $plugin;

    public function __construct(Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public function handle(): void
    {
        check_ajax_referer('wp_gdu_generate', 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error([
                'message' => __('Bu işlemi gerçekleştirme izniniz yok.', 'wp-generate-demo-users'),
            ], 403);
        }

        $count = isset($_POST['count']) ? (int) $_POST['count'] : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $intent = isset($_POST['intent']) ? sanitize_key((string) $_POST['intent']) : 'users'; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        try {
            $result = $this->plugin->generate_demo_content($count, $intent);
        } catch (RuntimeException $exception) {
            wp_send_json_error([
                'message' => $exception->getMessage(),
            ], 400);
        }

        wp_send_json_success([
            'message' => __('Demo içerikler başarıyla oluşturuldu.', 'wp-generate-demo-users'),
            'data'    => $result,
        ]);
    }
}
