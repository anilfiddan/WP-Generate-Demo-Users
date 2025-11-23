# WP Generate Demo Users

Modern mimaride hazırlanmış bu WordPress eklentisi, OpenAI API anahtarınızı kullanarak demo kullanıcılar ve içerikler üretir. Forum, blog veya e-ticaret sitelerinde gerçekçi kullanıcı hareketlerini simüle etmek için tasarlanmıştır. Persona tanımlarını otomatik oluşturur ve yorum tonunu (samimi, sert, isyankar, mutlu, profesyonel) seçmenize izin verir.

## Kurulum
1. Depoyu `wp-content/plugins/wp-generate-demo-users` dizinine kopyalayın.
2. WordPress yönetim panelinden eklentiyi etkinleştirin.
3. "AI Demo Kullanıcılar" menüsüne giderek OpenAI API anahtarınızı girin, otomatik persona sayısını ve yorum tonunu belirleyin.

## Özellikler
- OpenAI tabanlı otomatik persona üretimi
- OpenAI destekli yorum ve içerik oluşturma
- Yorum tonu seçimi (samimi, sert, isyankar, mutlu, profesyonel)
- Şablonlaşmış ayarlar: dil, hedef gönderi türü, varsayılan rol, cron tetikleyicisi
- AJAX üzerinden tek tıkla demo kullanıcı oluşturma

## Kullanım
- Ayarları kaydettikten sonra "Demo Kullanıcı Üret" butonuna basarak anlık içerik oluşturabilirsiniz.
- Saatlik otomasyon istiyorsanız "WP-Cron ile Otomatik Çalıştır" seçeneğini aktif edin.

## Güvenlik ve En İyi Uygulamalar
- API anahtarınızı yalnızca kendi WordPress kurulumunuzda kullanın.
- Üretilen kullanıcıları ve içerikleri canlı sitede yayınlamadan önce gözden geçirin.
- WooCommerce veya forum eklentileriyle genişletmek için `wp_gdu_generation_failed` gibi hook'ları kullanabilirsiniz.
