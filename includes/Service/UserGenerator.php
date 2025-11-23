<?php

declare(strict_types=1);

namespace WpGenerateDemoUsers\Service;

use WP_Error;
use WP_User;

class UserGenerator
{
    private OpenAIClient $client;

    /**
     * @var array<string,mixed>
     */
    private array $settings;

    public function __construct(OpenAIClient $client, array $settings)
    {
        $this->client = $client;
        $this->settings = $settings;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function create_users(int $count): array
    {
        $persona_target = max($count, (int) ($this->settings['persona_count'] ?? 3));
        $personas = $this->generate_personas($persona_target);
        if (empty($personas)) {
            $personas = $this->build_fallback_personas($persona_target);
        }

        $created = [];
        for ($i = 0; $i < $count; $i++) {
            $persona = $personas[$i % count($personas)];
            $bio = $this->generate_bio($persona['name'], $persona['expertise']);
            $user_data = $this->prepare_user_data($persona['name'], $bio);

            $user_id = wp_insert_user($user_data);
            if ($user_id instanceof WP_Error) {
                continue;
            }

            if (! empty($bio)) {
                update_user_meta($user_id, 'description', wp_kses_post($bio));
            }

            update_user_meta($user_id, 'wp_gdu_persona', $persona);

            $created[] = [
                'user_id' => $user_id,
                'persona' => $persona,
                'bio'     => $bio,
            ];
        }

        return $created;
    }

    /**
     * @return array<int,array{name:string,expertise:string}>
     */
    private function generate_personas(int $count): array
    {
        $blog_name = get_bloginfo('name');
        $prompt = sprintf(
            '"%s" adlı WordPress sitesi için %d farklı Türk persona oluştur. '
            . 'Sadece JSON array çıktısı ver, açıklama yazma. Örnek: '
            . '[{"name":"İsim Soyisim","expertise":"kısa açıklama"}]. '
            . 'Her persona farklı meslek ve hobiler taşısın.',
            $blog_name,
            $count
        );

        try {
            $raw = $this->client->generate_text($prompt, 400, 0.85);
        } catch (\RuntimeException $exception) {
            return $this->build_fallback_personas($count);
        }

        $personas = $this->parse_persona_response($raw);
        if (count($personas) < $count) {
            $personas = array_merge($personas, $this->build_fallback_personas($count - count($personas)));
        }

        return array_slice($personas, 0, $count);
    }

    /**
     * @return array<int,array{name:string,expertise:string}>
     */
    private function parse_persona_response(string $raw): array
    {
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            // OpenAI bazen metinsel liste döndürebilir, JSON parçalarını regex ile yakalayalım
            preg_match_all('/\{[^}]+\}/', $raw, $matches);
            if (! empty($matches[0])) {
                $decoded = array_map(static function ($chunk) {
                    $chunk = trim($chunk);
                    $chunk = preg_replace('/,(\s*})/', '$1', $chunk);
                    return json_decode($chunk, true);
                }, $matches[0]);
            }
        }

        $personas = [];
        if (is_array($decoded)) {
            foreach ($decoded as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $name = sanitize_text_field($item['name'] ?? '');
                $expertise = sanitize_text_field($item['expertise'] ?? '');

                if ($name === '') {
                    continue;
                }

                $personas[] = [
                    'name'      => $name,
                    'expertise' => $expertise !== '' ? $expertise : __('Genel yazar', 'wp-generate-demo-users'),
                ];
            }
        }

        return $personas;
    }

    /**
     * @return array<int,array{name:string,expertise:string}>
     */
    private function build_fallback_personas(int $count): array
    {
        $first_names = ['Ayşe', 'Mehmet', 'Deniz', 'Burcu', 'Kerem', 'Eylül', 'Onur', 'Selin'];
        $last_names = ['Yıldız', 'Demir', 'Acar', 'Bulut', 'Güneş', 'Ersoy'];
        $expertises = [
            __('Teknoloji yazarı', 'wp-generate-demo-users'),
            __('Lezzet blogcusu', 'wp-generate-demo-users'),
            __('Outdoor meraklısı', 'wp-generate-demo-users'),
            __('E-ticaret yorumcusu', 'wp-generate-demo-users'),
            __('Forum moderatörü', 'wp-generate-demo-users'),
        ];

        $personas = [];
        $used = [];
        for ($i = 0; $i < $count; $i++) {
            $first = $first_names[array_rand($first_names)];
            $last = $last_names[array_rand($last_names)];
            $name = $first . ' ' . $last;

            if (isset($used[$name])) {
                $name .= ' #' . wp_rand(100, 999);
            }

            $used[$name] = true;
            $persona_expertise = $expertises[$i % count($expertises)];

            $personas[] = [
                'name'      => $name,
                'expertise' => $persona_expertise,
            ];
        }

        return $personas;
    }

    /**
     * @param array{name:string,expertise:string} $persona
     */
    private function generate_bio(string $name, string $expertise): string
    {
        $prompt = sprintf(
            "%s isimli bir persona için %s alanında kısa (yaklaşık 2 cümle) biyografi yaz."
            . ' Profesyonel ve sıcak bir ton kullan.',
            $name,
            $expertise
        );

        try {
            return $this->client->generate_text($prompt, 120, 0.7);
        } catch (\RuntimeException $exception) {
            return '';
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function prepare_user_data(string $name, string $bio): array
    {
        $username = sanitize_user($name, true);
        if ($username === '' || username_exists($username)) {
            $username = sanitize_user($this->slugify($name) . '-' . wp_generate_password(4, false), true);
        }

        $email = sanitize_email($this->slugify($username) . '+' . uniqid('', true) . '@example.com');
        if ($email === '' || email_exists($email)) {
            $email = $this->slugify($username) . '+' . uniqid('', true) . '@example.org';
        }

        $password = wp_generate_password(16, true, true);
        $role = sanitize_key($this->settings['default_role'] ?? 'subscriber');

        return [
            'user_login'   => $username,
            'user_pass'    => $password,
            'user_email'   => $email,
            'display_name' => $name,
            'nickname'     => $name,
            'description'  => $bio,
            'role'         => $role,
        ];
    }

    private function slugify(string $text): string
    {
        $text = remove_accents($text);
        $text = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $text) ?? 'user');

        return trim($text, '-');
    }
}
