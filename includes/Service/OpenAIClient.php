<?php

declare(strict_types=1);

namespace WpGenerateDemoUsers\Service;

use RuntimeException;

class OpenAIClient
{
    private string $api_key;

    private string $language;

    private string $model;

    public function __construct(string $api_key, string $language = 'tr', string $model = 'gpt-3.5-turbo')
    {
        $this->api_key = $api_key;
        $this->language = $language;
        $this->model = $model;
    }

    public function generate_text(string $prompt, int $max_tokens = 300, float $temperature = 0.9): string
    {
        $response = $this->request([
            'model'       => $this->model,
            'max_tokens'  => $max_tokens,
            'temperature' => $temperature,
            'messages'    => [
                [
                    'role'    => 'system',
                    'content' => sprintf('Tüm cevapları %s dilinde ve sıcak, insani bir tonda yaz.', $this->language),
                ],
                [
                    'role'    => 'user',
                    'content' => $prompt,
                ],
            ],
        ]);

        $choices = $response['choices'] ?? [];
        if (empty($choices[0]['message']['content'])) {
            throw new RuntimeException(__('OpenAI yanıtı alınamadı.', 'wp-generate-demo-users'));
        }

        return trim((string) $choices[0]['message']['content']);
    }

    /**
     * @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    private function request(array $body): array
    {
        $request = wp_remote_post('https://api.openai.com/v1/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->api_key,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode($body),
            'timeout' => 30,
        ]);

        if (is_wp_error($request)) {
            $this->log_error($request->get_error_message());
            throw new RuntimeException(__('OpenAI isteği başarısız oldu.', 'wp-generate-demo-users'));
        }

        $code = (int) wp_remote_retrieve_response_code($request);
        if ($code < 200 || $code >= 300) {
            $body_message = wp_remote_retrieve_body($request);
            $this->log_error('API yanıtı: ' . $body_message);
            throw new RuntimeException(__('OpenAI API beklenmeyen bir yanıt döndürdü.', 'wp-generate-demo-users'));
        }

        $decoded = json_decode((string) wp_remote_retrieve_body($request), true);
        if (! is_array($decoded)) {
            throw new RuntimeException(__('OpenAI yanıtı çözümlenemedi.', 'wp-generate-demo-users'));
        }

        return $decoded;
    }

    private function log_error(string $message): void
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[WP_GDU] ' . $message); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }
}
