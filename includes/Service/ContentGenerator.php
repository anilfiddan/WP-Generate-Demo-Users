<?php

declare(strict_types=1);

namespace WpGenerateDemoUsers\Service;

use RuntimeException;
use WP_Comment;
use WP_Post;

class ContentGenerator
{
    private OpenAIClient $client;

    /**
     * @var array<string,mixed>
     */
    private array $settings;

    private ?string $last_error = null;

    public function __construct(OpenAIClient $client, array $settings)
    {
        $this->client = $client;
        $this->settings = $settings;
    }

    public function create_comment_for_user(int $user_id): ?int
    {
        $post = $this->get_random_post();
        if (! $post instanceof WP_Post) {
            $this->last_error = __('Yorum atamak için uygun yayın bulunamadı.', 'wp-generate-demo-users');
            return null;
        }

        $prompt = $this->build_prompt($user_id, $post);

        try {
            $comment_content = $this->client->generate_text($prompt, 220, 0.85);
        } catch (RuntimeException $exception) {
            $this->last_error = $exception->getMessage();
            return null;
        }

        $user = get_userdata($user_id);
        $author_name = $user instanceof \WP_User ? $user->display_name : __('Demo Kullanıcı', 'wp-generate-demo-users');
        $author_email = $user instanceof \WP_User ? $user->user_email : ('demo-' . $user_id . '@example.com');

        $comment_id = wp_insert_comment([
            'comment_post_ID'      => $post->ID,
            'comment_content'      => wp_kses_post($comment_content),
            'user_id'              => $user_id,
            'comment_author'       => $author_name,
            'comment_author_email' => $author_email,
            'comment_approved'     => 1,
        ]);

        if ($comment_id instanceof WP_Comment) {
            $this->last_error = null;
            return (int) $comment_id->comment_ID;
        }

        if ($comment_id instanceof \WP_Error) {
            $this->last_error = $comment_id->get_error_message();
            return null;
        }

        $this->last_error = null;
        return (int) $comment_id;
    }

    private function build_prompt(int $user_id, WP_Post $post): string
    {
        $persona = get_user_meta($user_id, 'wp_gdu_persona', true);
        $display_name = get_the_author_meta('display_name', $user_id) ?: __('Demo Kullanıcı', 'wp-generate-demo-users');

        $persona_name = is_array($persona) && ! empty($persona['name']) ? $persona['name'] : $display_name;
        $expertise = is_array($persona) && ! empty($persona['expertise']) ? $persona['expertise'] : __('Genel içerik', 'wp-generate-demo-users');

        $post_title = get_the_title($post) ?: __('Girdi', 'wp-generate-demo-users');
        $post_excerpt = wp_strip_all_tags($post->post_excerpt ?: wp_trim_words($post->post_content, 60));

        $tone_instruction = $this->get_tone_instruction();
        $persona_style = trim((string) ($this->settings['persona_comment_style'] ?? ''));
        $comment_context = trim((string) ($this->settings['comment_context'] ?? ''));
        $dynamic_context = $this->build_dynamic_context();
        $template = sanitize_key($this->settings['content_template'] ?? 'blog_comment');

        switch ($template) {
            case 'forum_topic':
                $template_text = __(
                    'Bir forumda yeni konu açıyorsun. Kısa bir giriş, sorular ve tartışmayı ateşleyen istekler ekle.',
                    'wp-generate-demo-users'
                );
                break;
            case 'forum_reply':
                $template_text = __(
                    'Bir forumda başkasının konusuna yanıt veriyorsun. Deneyim paylaş ve özgün öneriler ver.',
                    'wp-generate-demo-users'
                );
                break;
            case 'ecommerce_review':
                $template_text = __(
                    'Bir e-ticaret sitesinde ürün yorumu yaz. Kısa bir giriş, deneyim ve puanlamaya uygun öneriler ekle.',
                    'wp-generate-demo-users'
                );
                break;
            case 'support_answer':
                $template_text = __(
                    'Bir destek forumunda resmi bir cevap veriyorsun. Sorunu tanımla, çözüm adımlarını sırala.',
                    'wp-generate-demo-users'
                );
                break;
            case 'news_comment':
                $template_text = __(
                    'Bir haber sitesinde gündemi değerlendiren kısa ama vurucu bir yorum yaz.',
                    'wp-generate-demo-users'
                );
                break;
            case 'microblog_thread':
                $template_text = __(
                    'Mikroblog (ör. X/Twitter) için 2-3 cümlelik bir paylaşım yaz, gerektiğinde etiket kullan.',
                    'wp-generate-demo-users'
                );
                break;
            case 'blog_comment':
            default:
                $template_text = __(
                    'Bir blog yazısına 2-3 cümlelik, değer katan içten bir yorum yaz.',
                    'wp-generate-demo-users'
                );
                break;
        }

        $style_instruction = $persona_style !== ''
            ? sprintf(__('Persona özel talimatı: %s', 'wp-generate-demo-users'), $persona_style)
            : '';

        $context_text = $comment_context !== '' ? $comment_context . ' ' : '';
        $context_text .= $dynamic_context;

        $context_instruction = $context_text !== ''
            ? sprintf(__('Yorumun yayınlanacağı ortam: %s', 'wp-generate-demo-users'), trim($context_text))
            : '';

        return sprintf(
            "Sen %s adında, %s konusunda uzman bir insansın. %s %s %s %s"
            . " Aşağıdaki gönderiyi referans al: \n" 
            . "Gönderi başlığı: %s\nGönderi özeti: %s",
            $persona_name,
            $expertise,
            $tone_instruction,
            $template_text,
            $style_instruction,
            $context_instruction,
            $post_title,
            $post_excerpt
        );
    }

    private function get_random_post(): ?WP_Post
    {
        $target_id = isset($this->settings['comment_target_id']) ? (int) $this->settings['comment_target_id'] : 0;
        if ($target_id > 0) {
            $target_post = get_post($target_id);
            if ($target_post instanceof WP_Post && $target_post->post_status === 'publish') {
                return $target_post;
            }
        }

        $post_type = sanitize_key($this->settings['comment_post_type'] ?? 'post');

        $posts = get_posts([
            'post_type'      => $post_type,
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'orderby'        => 'rand',
        ]);

        return $posts[0] ?? null;
    }

    private function build_dynamic_context(): string
    {
        $pieces = [];

        $latest_posts = get_posts([
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => 3,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);

        if (! empty($latest_posts)) {
            $links = array_map(static function ($post): string {
                return sprintf('%s (%s)', get_the_title($post), get_permalink($post));
            }, $latest_posts);
            $pieces[] = sprintf(
                __('Güncel blog yazıları: %s', 'wp-generate-demo-users'),
                implode(' | ', $links)
            );
        }

        if (class_exists('WooCommerce')) {
            $products = get_posts([
                'post_type'      => 'product',
                'post_status'    => 'publish',
                'posts_per_page' => 3,
                'orderby'        => 'date',
                'order'          => 'DESC',
            ]);

            if (! empty($products)) {
                $product_links = array_map(static function ($product): string {
                    return sprintf('%s (%s)', get_the_title($product), get_permalink($product));
                }, $products);

                $pieces[] = sprintf(
                    __('Öne çıkan ürünler: %s', 'wp-generate-demo-users'),
                    implode(' | ', $product_links)
                );
            }
        }

        $comment_pages = get_pages([
            'meta_key'   => '_wp_page_template',
            'meta_value' => 'comments.php',
            'number'     => 3,
        ]);

        if (! empty($comment_pages)) {
            $page_links = array_map(static function ($page): string {
                return sprintf('%s (%s)', get_the_title($page), get_permalink($page));
            }, $comment_pages);

            $pieces[] = sprintf(
                __('Yorum bölümleri: %s', 'wp-generate-demo-users'),
                implode(' | ', $page_links)
            );
        }

        return implode(' — ', $pieces);
    }

    private function get_tone_instruction(): string
    {
        $tone = sanitize_key($this->settings['comment_tone'] ?? 'samimi');

        $map = [
            'samimi'      => __('Yazının tonu samimi, yardımsever ve yapıcı olsun.', 'wp-generate-demo-users'),
            'sert'        => __('Yorum kararlı, direkt ve gerektiğinde eleştirel olsun.', 'wp-generate-demo-users'),
            'isyankar'    => __('Ton isyankar, meydan okuyan ama saygıyı koruyan bir dille olsun.', 'wp-generate-demo-users'),
            'mutlu'       => __('Mutlu, enerjik ve pozitif bir üslup kullan.', 'wp-generate-demo-users'),
            'profesyonel' => __('Kurumsal, profesyonel ve veriye dayalı ifadeler seç.', 'wp-generate-demo-users'),
            'mizahi'      => __('Hafif esprili, eğlenceli ama saygılı bir tarz seç.', 'wp-generate-demo-users'),
            'duyarli'     => __('Empati kur, hassas ve anlayışlı bir dil kullan.', 'wp-generate-demo-users'),
        ];

        return $map[$tone] ?? $map['samimi'];
    }
}
