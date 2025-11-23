<?php

declare(strict_types=1);

namespace WpGenerateDemoUsers\Admin;

use WpGenerateDemoUsers\Plugin;

class SettingsPage
{
    private Plugin $plugin;

    private string $menu_slug = 'wp-gdu-settings';

    public function __construct(Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public function register_menu(): void
    {
        add_menu_page(
            __('AI Demo Kullanıcılar', 'wp-generate-demo-users'),
            __('AI Demo Kullanıcılar', 'wp-generate-demo-users'),
            'manage_options',
            $this->menu_slug,
            [$this, 'render_page'],
            'dashicons-admin-users',
            56
        );
    }

    public function register_settings(): void
    {
        register_setting(
            'wp_gdu_settings_group',
            'wp_gdu_settings',
            [
                'type'              => 'array',
                'sanitize_callback' => [$this, 'sanitize_settings'],
                'default'           => $this->plugin->get_settings(),
            ]
        );
    }

    public function enqueue_assets(string $hook): void
    {
        if ($hook !== 'toplevel_page_' . $this->menu_slug) {
            return;
        }

        wp_enqueue_style(
            'wp-gdu-admin',
            WP_GDU_URL . 'assets/css/admin.css',
            [],
            WP_GDU_VERSION
        );

        wp_enqueue_script(
            'wp-gdu-admin',
            WP_GDU_URL . 'assets/js/admin.js',
            ['jquery'],
            WP_GDU_VERSION,
            true
        );

        wp_localize_script(
            'wp-gdu-admin',
            'WP_GDU',
            [
                'ajaxUrl'        => admin_url('admin-ajax.php'),
                'nonce'          => wp_create_nonce('wp_gdu_generate'),
                'successMessage' => __('İşlem başarıyla tamamlandı.', 'wp-generate-demo-users'),
                'errorMessage'   => __('Beklenmeyen bir hata oluştu. Lütfen tekrar deneyin.', 'wp-generate-demo-users'),
            ]
        );
    }

    public function render_page(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(__('Bu sayfayı görüntüleme yetkiniz yok.', 'wp-generate-demo-users'));
        }

        $settings = $this->plugin->get_settings();
        $post_types = get_post_types(['public' => true], 'objects');
        $roles = wp_roles();
        $tones = [
            'samimi'      => __('Samimi', 'wp-generate-demo-users'),
            'sert'        => __('Sert', 'wp-generate-demo-users'),
            'isyankar'    => __('İsyankar', 'wp-generate-demo-users'),
            'mutlu'       => __('Mutlu', 'wp-generate-demo-users'),
            'profesyonel' => __('Profesyonel', 'wp-generate-demo-users'),
            'mizahi'      => __('Mizahi', 'wp-generate-demo-users'),
            'duyarli'     => __('Duyarlı', 'wp-generate-demo-users'),
        ];
        $templates = [
            'blog_comment'      => __('Blog Yorumu', 'wp-generate-demo-users'),
            'forum_topic'       => __('Forum Konusu', 'wp-generate-demo-users'),
            'forum_reply'       => __('Forum Yanıtı', 'wp-generate-demo-users'),
            'ecommerce_review'  => __('Ürün Yorumu', 'wp-generate-demo-users'),
            'support_answer'    => __('Destek Cevabı', 'wp-generate-demo-users'),
            'news_comment'      => __('Haber Yorumu', 'wp-generate-demo-users'),
            'microblog_thread'  => __('Mikroblog Gönderisi', 'wp-generate-demo-users'),
        ];
        $recent_posts = get_posts([
            'post_type'      => $settings['comment_post_type'] ?? 'post',
            'post_status'    => 'publish',
            'posts_per_page' => 10,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);
        $suggestions = $this->get_context_suggestions();
        ?>
        <div class="wrap wp-gdu-wrap">
            <div class="wp-gdu-hero">
                <div class="wp-gdu-hero__content">
                    <h1><?php esc_html_e('AI Demo Kullanıcılar', 'wp-generate-demo-users'); ?></h1>
                    <p><?php esc_html_e('OpenAI destekli demo kullanıcılar oluşturun, persona ve şablon ayarlarıyla gerçek kullanıcı akışını simüle edin.', 'wp-generate-demo-users'); ?></p>
                </div>
                <div class="wp-gdu-hero__stats">
                    <div class="wp-gdu-hero__stat">
                        <span><?php esc_html_e('Persona Sayısı', 'wp-generate-demo-users'); ?></span>
                        <strong><?php echo esc_html((int) ($settings['persona_count'] ?? 3)); ?></strong>
                    </div>
                    <div class="wp-gdu-hero__stat">
                        <span><?php esc_html_e('Yorum Tonu', 'wp-generate-demo-users'); ?></span>
                        <strong><?php echo esc_html($tones[$settings['comment_tone'] ?? 'samimi'] ?? __('Bilinmiyor', 'wp-generate-demo-users')); ?></strong>
                    </div>
                    <div class="wp-gdu-hero__stat">
                        <span><?php esc_html_e('Hedef Tür', 'wp-generate-demo-users'); ?></span>
                        <strong><?php echo esc_html(get_post_type_object($settings['comment_post_type'] ?? 'post')->labels->singular_name ?? __('Yazı', 'wp-generate-demo-users')); ?></strong>
                    </div>
                </div>
            </div>

            <div class="wp-gdu-layout">
                <div class="wp-gdu-main">
                    <form method="post" action="options.php">
                        <?php
                        settings_fields('wp_gdu_settings_group');
                        do_settings_sections('wp_gdu_settings_group');
                        ?>

                        <div class="wp-gdu-grid">
                            <div class="wp-gdu-card">
                                <h2><?php esc_html_e('API ve Persona Ayarları', 'wp-generate-demo-users'); ?></h2>
                                <table class="form-table wp-gdu-table">
                                    <tr>
                                        <th scope="row"><label for="wp-gdu-openai-key"><?php esc_html_e('OpenAI API Anahtarı', 'wp-generate-demo-users'); ?></label></th>
                                        <td>
                                            <input type="password" id="wp-gdu-openai-key" name="wp_gdu_settings[openai_api_key]" value="<?php echo esc_attr($settings['openai_api_key'] ?? ''); ?>" class="regular-text" autocomplete="off" />
                                            <p class="description"><?php esc_html_e('Kullanıcı kendi API anahtarını buraya girmelidir.', 'wp-generate-demo-users'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label for="wp-gdu-persona-count"><?php esc_html_e('Otomatik Persona Sayısı', 'wp-generate-demo-users'); ?></label></th>
                                        <td>
                                            <input type="number" id="wp-gdu-persona-count" name="wp_gdu_settings[persona_count]" value="<?php echo esc_attr((int) ($settings['persona_count'] ?? 3)); ?>" min="1" max="10" />
                                            <p class="description"><?php esc_html_e('OpenAI her çalıştırmada bu sayıda benzersiz persona üretir.', 'wp-generate-demo-users'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label for="wp-gdu-persona-style"><?php esc_html_e('Persona Yorum Tarzı', 'wp-generate-demo-users'); ?></label></th>
                                        <td>
                                            <textarea id="wp-gdu-persona-style" name="wp_gdu_settings[persona_comment_style]" rows="4" class="large-text" placeholder="<?php esc_attr_e('Örn: Her persona problemi analiz etsin, kanıt sunsun, gerektiğinde link önersin.', 'wp-generate-demo-users'); ?>"><?php echo esc_textarea($settings['persona_comment_style'] ?? ''); ?></textarea>
                                            <p class="description"><?php esc_html_e('Personaların yorum yaparken nasıl davranacağını, hangi çizgide kalacağını burada tarif edin.', 'wp-generate-demo-users'); ?></p>
                                        </td>
                                    </tr>
                                </table>
                            </div>

                            <div class="wp-gdu-card">
                                <h2><?php esc_html_e('İçerik ve Şablon Ayarları', 'wp-generate-demo-users'); ?></h2>
                                <table class="form-table wp-gdu-table">
                                    <tr>
                                        <th scope="row"><label for="wp-gdu-users-per-batch"><?php esc_html_e('Her Çalıştırmada Oluşturulacak Kullanıcı', 'wp-generate-demo-users'); ?></label></th>
                                        <td>
                                            <input type="number" id="wp-gdu-users-per-batch" name="wp_gdu_settings[users_per_batch]" value="<?php echo esc_attr((int) ($settings['users_per_batch'] ?? 1)); ?>" min="1" max="10" />
                                            <p class="description"><?php esc_html_e('Bir seferde oluşturmak istediğiniz maksimum kullanıcı sayısı.', 'wp-generate-demo-users'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label for="wp-gdu-comment-post-type"><?php esc_html_e('Hedef İçerik Türü', 'wp-generate-demo-users'); ?></label></th>
                                        <td>
                                            <select id="wp-gdu-comment-post-type" name="wp_gdu_settings[comment_post_type]">
                                                <?php foreach ($post_types as $type) : ?>
                                                    <option value="<?php echo esc_attr($type->name); ?>" <?php selected($settings['comment_post_type'] ?? 'post', $type->name); ?>>
                                                        <?php echo esc_html($type->labels->singular_name); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <p class="description"><?php esc_html_e('Yorumların hangi gönderi türüne ait olacağını seçin (blog, forum, ürün vb.).', 'wp-generate-demo-users'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label for="wp-gdu-default-role"><?php esc_html_e('Varsayılan Kullanıcı Rolü', 'wp-generate-demo-users'); ?></label></th>
                                        <td>
                                            <select id="wp-gdu-default-role" name="wp_gdu_settings[default_role]">
                                                <?php foreach ($roles->get_names() as $role => $label) : ?>
                                                    <option value="<?php echo esc_attr($role); ?>" <?php selected($settings['default_role'] ?? 'subscriber', $role); ?>>
                                                        <?php echo esc_html(translate_user_role($label)); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label for="wp-gdu-language"><?php esc_html_e('İçerik Dili', 'wp-generate-demo-users'); ?></label></th>
                                        <td>
                                            <input type="text" id="wp-gdu-language" name="wp_gdu_settings[language]" value="<?php echo esc_attr($settings['language'] ?? 'tr'); ?>" class="regular-text" />
                                            <p class="description"><?php esc_html_e('ISO dil kodu (ör. tr, en).', 'wp-generate-demo-users'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label for="wp-gdu-content-template"><?php esc_html_e('İçerik Şablonu', 'wp-generate-demo-users'); ?></label></th>
                                        <td>
                                            <select id="wp-gdu-content-template" name="wp_gdu_settings[content_template]">
                                                <?php foreach ($templates as $value => $label) : ?>
                                                    <option value="<?php echo esc_attr($value); ?>" <?php selected($settings['content_template'] ?? 'blog_comment', $value); ?>>
                                                        <?php echo esc_html($label); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <p class="description"><?php esc_html_e('Forum konusu, ürün yorumu, destek cevabı gibi hazır şablonlardan birini seçin.', 'wp-generate-demo-users'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label for="wp-gdu-comment-tone"><?php esc_html_e('Yorum Tonu', 'wp-generate-demo-users'); ?></label></th>
                                        <td>
                                            <select id="wp-gdu-comment-tone" name="wp_gdu_settings[comment_tone]">
                                                <?php foreach ($tones as $key => $label) : ?>
                                                    <option value="<?php echo esc_attr($key); ?>" <?php selected($settings['comment_tone'] ?? 'samimi', $key); ?>>
                                                        <?php echo esc_html($label); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <p class="description"><?php esc_html_e('Üretilen yorumların stilini (samimi, sert, isyankar vb.) belirleyin.', 'wp-generate-demo-users'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label for="wp-gdu-comment-context"><?php esc_html_e('Yorum Alanı Tanımı', 'wp-generate-demo-users'); ?></label></th>
                                        <td>
                                            <textarea id="wp-gdu-comment-context" name="wp_gdu_settings[comment_context]" rows="3" class="large-text" placeholder="<?php esc_attr_e('Örn: Teknoloji forumunun WordPress eklenti bölümünde konuşulacak.', 'wp-generate-demo-users'); ?>"><?php echo esc_textarea($settings['comment_context'] ?? ''); ?></textarea>
                                            <p class="description"><?php esc_html_e('Yorumların hangi ortamda yayınlanacağını detaylandırın (forum sekmesi, ürün kategorisi vb.).', 'wp-generate-demo-users'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label for="wp-gdu-comment-target"><?php esc_html_e('Yorum Hedefi', 'wp-generate-demo-users'); ?></label></th>
                                        <td>
                                            <select id="wp-gdu-comment-target" name="wp_gdu_settings[comment_target_id]">
                                                <option value="0"><?php esc_html_e('Otomatik seç (rastgele gönderi)', 'wp-generate-demo-users'); ?></option>
                                                <?php foreach ($recent_posts as $post_item) : ?>
                                                    <option value="<?php echo esc_attr($post_item->ID); ?>" <?php selected((int) ($settings['comment_target_id'] ?? 0), $post_item->ID); ?>>
                                                        <?php echo esc_html(get_the_title($post_item)); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <p class="description"><?php esc_html_e('Belirli bir gönderi seçerseniz tüm yorumlar bu sayfaya bırakılır.', 'wp-generate-demo-users'); ?></p>
                                        </td>
                                    </tr>
                                </table>
                            </div>

                            <div class="wp-gdu-card wp-gdu-panel--accent">
                                <h2><?php esc_html_e('Otomasyon', 'wp-generate-demo-users'); ?></h2>
                                <table class="form-table wp-gdu-table">
                                    <tr>
                                        <th scope="row">
                                            <label for="wp-gdu-enable-cron"><?php esc_html_e('WP-Cron ile Otomatik Çalıştır', 'wp-generate-demo-users'); ?></label>
                                        </th>
                                        <td>
                                            <label>
                                                <input type="checkbox" id="wp-gdu-enable-cron" name="wp_gdu_settings[enable_cron]" value="1" <?php checked(! empty($settings['enable_cron'])); ?> />
                                                <?php esc_html_e('Saatlik olarak otomatik demo içerik üret.', 'wp-generate-demo-users'); ?>
                                            </label>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <?php submit_button(__('Ayarları Kaydet', 'wp-generate-demo-users')); ?>
                    </form>
                </div>

                <div class="wp-gdu-side">
                    <div class="wp-gdu-card wp-gdu-card--action">
                        <div>
                            <h2><?php esc_html_e('Hızlı Demo İçerik Üret', 'wp-generate-demo-users'); ?></h2>
                            <p><?php esc_html_e('Butonlara basarak yeni kullanıcılar veya mevcut kullanıcılarla yorumlar oluşturabilirsiniz.', 'wp-generate-demo-users'); ?></p>
                        </div>
                        <div class="wp-gdu-action">
                            <button type="button" class="button button-primary button-hero" id="wp-gdu-generate-now">
                                <span class="wp-gdu-spinner" aria-hidden="true"></span>
                                <span class="wp-gdu-button-label"><?php esc_html_e('Demo Kullanıcı Üret', 'wp-generate-demo-users'); ?></span>
                            </button>
                            <button type="button" class="button button-secondary button-hero" id="wp-gdu-start-comments">
                                <span class="wp-gdu-spinner" aria-hidden="true"></span>
                                <span class="wp-gdu-button-label"><?php esc_html_e('Yorumları Başlat', 'wp-generate-demo-users'); ?></span>
                            </button>
                        </div>
                        <div id="wp-gdu-generate-result" class="wp-gdu-result" aria-live="polite"></div>
                    </div>

                    <div class="wp-gdu-card wp-gdu-card--suggestions">
                        <h2><?php esc_html_e('Yorum Alanı Önerileri', 'wp-generate-demo-users'); ?></h2>
                        <p><?php esc_html_e('Listeden bir öğe seçip "Yorum alanına ekle" butonuyla tanım bölümüne aktarabilirsiniz.', 'wp-generate-demo-users'); ?></p>
                        <div class="wp-gdu-suggestion-groups">
                            <?php foreach ($suggestions as $group) : ?>
                                <div>
                                    <h3><?php echo esc_html($group['label']); ?></h3>
                                    <?php if (! empty($group['items'])) : ?>
                                        <ul class="wp-gdu-suggestion-list">
                                            <?php foreach ($group['items'] as $item) : ?>
                                                <li class="wp-gdu-suggestion-item">
                                                    <span class="wp-gdu-suggestion-title"><?php echo esc_html($item['title']); ?></span>
                                                    <div class="wp-gdu-suggestion-actions">
                                                        <a href="<?php echo esc_url($item['url']); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Görüntüle', 'wp-generate-demo-users'); ?></a>
                                                        <button type="button" class="button button-secondary button-small wp-gdu-fill-context" data-context="<?php echo esc_attr($item['context']); ?>"><?php esc_html_e('Yorum alanına ekle', 'wp-generate-demo-users'); ?></button>
                                                    </div>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php else : ?>
                                        <p class="description"><?php esc_html_e('Uygun içerik bulunamadı.', 'wp-generate-demo-users'); ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function sanitize_settings(array $input): array
    {
        $output = [];

        $output['openai_api_key'] = sanitize_text_field($input['openai_api_key'] ?? '');

        $persona_count = (int) ($input['persona_count'] ?? 3);
        $output['persona_count'] = max(1, min(10, $persona_count));

        $output['persona_comment_style'] = sanitize_textarea_field($input['persona_comment_style'] ?? '');

        $users_per_batch = (int) ($input['users_per_batch'] ?? 1);
        $output['users_per_batch'] = max(1, min(10, $users_per_batch));

        $post_type = sanitize_key($input['comment_post_type'] ?? 'post');
        $output['comment_post_type'] = post_type_exists($post_type) ? $post_type : 'post';

        $language = sanitize_text_field($input['language'] ?? 'tr');
        $output['language'] = $language !== '' ? $language : 'tr';

        $roles = array_keys(wp_roles()->roles);
        $default_role = sanitize_key($input['default_role'] ?? 'subscriber');
        $output['default_role'] = in_array($default_role, $roles, true) ? $default_role : 'subscriber';

        $tones = ['samimi', 'sert', 'isyankar', 'mutlu', 'profesyonel', 'mizahi', 'duyarli'];
        $tone = sanitize_key($input['comment_tone'] ?? 'samimi');
        $output['comment_tone'] = in_array($tone, $tones, true) ? $tone : 'samimi';

        $templates = ['blog_comment', 'forum_topic', 'forum_reply', 'ecommerce_review', 'support_answer', 'news_comment', 'microblog_thread'];
        $template = sanitize_key($input['content_template'] ?? 'blog_comment');
        $output['content_template'] = in_array($template, $templates, true) ? $template : 'blog_comment';

        $output['comment_context'] = sanitize_textarea_field($input['comment_context'] ?? '');

        $target_id = (int) ($input['comment_target_id'] ?? 0);
        $output['comment_target_id'] = $target_id > 0 ? $target_id : 0;

        $output['enable_cron'] = empty($input['enable_cron']) ? 0 : 1;

        return $output;
    }

    /**
     * @return array<int,array{label:string,items:array<int,array{title:string,url:string,context:string}>}>
     */
    private function get_context_suggestions(): array
    {
        $groups = [];

        $latest_posts = get_posts([
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => 4,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);

        $groups[] = [
            'label' => __('Blog Yazıları', 'wp-generate-demo-users'),
            'items' => array_map([$this, 'map_post_to_suggestion'], $latest_posts),
        ];

        if (post_type_exists('product')) {
            $products = get_posts([
                'post_type'      => 'product',
                'post_status'    => 'publish',
                'posts_per_page' => 4,
                'orderby'        => 'date',
                'order'          => 'DESC',
            ]);

            $groups[] = [
                'label' => __('Ürünler', 'wp-generate-demo-users'),
                'items' => array_map([$this, 'map_post_to_suggestion'], $products),
            ];
        }

        $comment_pages = get_pages([
            'number' => 4,
        ]);

        $groups[] = [
            'label' => __('Sayfalar / Yorum Bölümleri', 'wp-generate-demo-users'),
            'items' => array_map([$this, 'map_post_to_suggestion'], $comment_pages),
        ];

        return $groups;
    }

    /**
     * @param \WP_Post $post
     * @return array{title:string,url:string,context:string}
     */
    private function map_post_to_suggestion($post): array
    {
        $title = get_the_title($post);
        $link = get_permalink($post);

        $context = sprintf(
            '%s için tartışma alanı. Bağlantı: %s',
            $title,
            $link
        );

        return [
            'title'   => $title,
            'url'     => $link,
            'context' => $context,
        ];
    }
}
