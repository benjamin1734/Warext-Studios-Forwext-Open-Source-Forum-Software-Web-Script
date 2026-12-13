<?php

declare(strict_types=1);

namespace Forwext\Core\Admin\Integration;

use InvalidArgumentException;

final readonly class SystemIntegrationCatalog
{
    /** @var array<string,IntegrationSettingDefinition> */
    private array $settings;

    /** @var array<string,IntegrationSecretDefinition> */
    private array $secrets;

    /**
     * @param list<IntegrationSettingDefinition> $settings
     * @param list<IntegrationSecretDefinition> $secrets
     */
    public function __construct(array $settings, array $secrets)
    {
        $settingMap = [];
        $paths = [];
        foreach ($settings as $setting) {
            if (isset($settingMap[$setting->key]) || isset($paths[$setting->configPath])) {
                throw new InvalidArgumentException('Integration catalog contains a duplicate setting.');
            }
            $settingMap[$setting->key] = $setting;
            $paths[$setting->configPath] = true;
        }
        $secretMap = [];
        $names = [];
        foreach ($secrets as $secret) {
            if (isset($secretMap[$secret->key]) || isset($names[$secret->secretName])) {
                throw new InvalidArgumentException('Integration catalog contains a duplicate secret.');
            }
            $secretMap[$secret->key] = $secret;
            $names[$secret->secretName] = true;
        }
        $this->settings = $settingMap;
        $this->secrets = $secretMap;
    }

    public static function coreDefaults(): self
    {
        $s = [];
        $add = static function (
            string $key,
            IntegrationSection $section,
            string $path,
            string $label,
            string $description,
            IntegrationSettingType $type,
            bool $nullable = false,
            array $allowed = [],
            ?int $min = null,
            ?int $max = null,
            int $maxLength = 500,
            bool $editable = true,
            ?string $note = null,
        ) use (&$s): void {
            $s[] = new IntegrationSettingDefinition(
                $key, $section, $path, $label, $description, $type, $nullable,
                $allowed, $min, $max, $maxLength, $editable, $note,
            );
        };

        $add('integration.mail.driver', IntegrationSection::Mail, 'mail.driver', 'E-posta gönderim yöntemi', 'Giden e-postalarda kullanılacak taşıyıcıyı seçin.', IntegrationSettingType::Enum, false, ['disabled','php_mail','smtp']);
        $add('integration.mail.from_address', IntegrationSection::Mail, 'mail.from_address', 'Gönderen adresi', 'Giden e-postalarda kullanılacak varsayılan adres.', IntegrationSettingType::Email, true);
        $add('integration.mail.from_name', IntegrationSection::Mail, 'mail.from_name', 'Gönderen adı', 'Giden e-postalarda görüntülenecek varsayılan ad.', IntegrationSettingType::String, false, [], null, null, 120);
        $add('integration.mail.smtp_host', IntegrationSection::Mail, 'mail.smtp.host', 'SMTP sunucusu', 'Gelişmiş e-posta gönderimi için SMTP sunucu adı.', IntegrationSettingType::String, true, [], null, null, 253);
        $add('integration.mail.smtp_port', IntegrationSection::Mail, 'mail.smtp.port', 'SMTP bağlantı noktası', 'SMTP TCP bağlantı noktası.', IntegrationSettingType::Integer, false, [], 1, 65535);
        $add('integration.mail.smtp_encryption', IntegrationSection::Mail, 'mail.smtp.encryption', 'SMTP şifrelemesi', 'SMTP aktarım güvenliği yöntemi.', IntegrationSettingType::Enum, false, ['none','starttls','tls']);
        $add('integration.mail.smtp_username', IntegrationSection::Mail, 'mail.smtp.username', 'SMTP kullanıcı adı', 'İsteğe bağlı SMTP kimlik doğrulama kullanıcı adı.', IntegrationSettingType::String, true, [], null, null, 254);
        $add('integration.mail.smtp_timeout', IntegrationSection::Mail, 'mail.smtp.timeout_seconds', 'SMTP zaman aşımı', 'Bağlantı ve okuma zaman aşımı (saniye).', IntegrationSettingType::Integer, false, [], 1, 30);

        foreach (['google','discord'] as $provider) {
            $label = ucfirst($provider);
            $add("integration.oauth.$provider.enabled", IntegrationSection::OAuth, "oauth.providers.$provider.enabled", "$label ile giriş etkin", "$label hesabıyla OAuth girişini etkinleştir.", IntegrationSettingType::Flag);
            $add("integration.oauth.$provider.client_id", IntegrationSection::OAuth, "oauth.providers.$provider.client_id", "$label istemci kimliği", "Herkese açık OAuth istemci kimliği.", IntegrationSettingType::String, true, [], null, null, 255);
            $add("integration.oauth.$provider.redirect_uris", IntegrationSection::OAuth, "oauth.providers.$provider.redirect_uris", "$label yönlendirme adresleri", "Her satıra izin verilen bir HTTPS yönlendirme adresi yazın.", IntegrationSettingType::HttpsUrlList, false, [], null, null, 2048);
        }

        $add('integration.discord.enabled', IntegrationSection::Discord, 'discord.enabled', 'Discord sunucu eşlemesi etkin', 'Bot ile sunucu üyeliğini doğrula ve grup rollerini eşitle.', IntegrationSettingType::Flag);
        $add('integration.discord.notifications_enabled', IntegrationSection::Discord, 'discord.notifications_enabled', 'Forum bildirimlerini Discord’a gönder', 'Yalnız yayına alınan yeni konular için Discord kanalına bildirim gönder.', IntegrationSettingType::Flag);
        $add('integration.discord.guild_id', IntegrationSection::Discord, 'discord.guild_id', 'Discord sunucu kimliği', 'Botun eklendiği Discord sunucusunun sayısal kimliği.', IntegrationSettingType::String, true, [], null, null, 24);
        $add('integration.discord.role_mappings', IntegrationSection::Discord, 'discord.role_mappings', 'Forwext grup/rol → Discord rol eşlemeleri', 'Her satıra group:grup_anahtarı=DiscordRolKimliği veya role:rol_anahtarı=DiscordRolKimliği yaz. Yalnız bu listedeki roller yönetilir.', IntegrationSettingType::StringList, false, [], null, null, 16000);

        $add('integration.mfa.duo.enabled', IntegrationSection::Mfa, 'mfa.duo.enabled', 'Duo MFA etkin', 'Duo kimlik bilgileri tamamlandığında Universal Prompt yöntemini ikinci adım olarak sun.', IntegrationSettingType::Flag);
        $add('integration.mfa.duo.client_id', IntegrationSection::Mfa, 'mfa.duo.client_id', 'Duo istemci kimliği', 'Duo Web SDK uygulama istemci kimliği.', IntegrationSettingType::String, true, [], null, null, 255);
        $add('integration.mfa.duo.api_host', IntegrationSection::Mfa, 'mfa.duo.api_host', 'Duo API sunucusu', 'Web SDK uygulamasında verilen Duo API ana makine adı.', IntegrationSettingType::String, true, [], null, null, 253);

        $add('integration.turnstile.required', IntegrationSection::Turnstile, 'registration.captcha.required', 'CAPTCHA zorunlu', 'Üye kaydı sırasında CAPTCHA doğrulaması iste.', IntegrationSettingType::Flag);
        $add('integration.turnstile.site_key', IntegrationSection::Turnstile, 'registration.captcha.site_key', 'Site anahtarı', 'Herkese açık Cloudflare Turnstile site anahtarı.', IntegrationSettingType::String, true, [], null, null, 255);
        $add('integration.turnstile.hostname', IntegrationSection::Turnstile, 'registration.captcha.expected_hostname', 'Beklenen ana makine adı', 'Turnstile yanıtlarında isteğe bağlı alan adı eşleştirmesi yapar.', IntegrationSettingType::String, true, [], null, null, 253);
        $add('integration.turnstile.action', IntegrationSection::Turnstile, 'registration.captcha.expected_action', 'Beklenen işlem', 'Turnstile yanıtında doğrulanacak işlem değeri.', IntegrationSettingType::String, false, [], null, null, 64);

        $add('registration.policy.mode', IntegrationSection::Registration, 'registration.mode', 'Yeni üye kayıtları', 'Yeni hesap kabulünü aç, onaya bağla, davetiyeyle sınırla veya kapat.', IntegrationSettingType::Enum, false, ['closed', 'open', 'approval', 'invite_only']);
        $add('registration.policy.email_verification', IntegrationSection::Registration, 'registration.email_verification_required', 'E-posta doğrulaması zorunlu', 'Yeni hesaplar e-posta adresini doğrulamadan etkinleşmez.', IntegrationSettingType::Flag);
        $add('registration.policy.verification_ttl', IntegrationSection::Registration, 'registration.email_verification_ttl_seconds', 'Doğrulama bağlantısı süresi (saniye)', 'E-posta doğrulama bağlantısının geçerlilik süresi.', IntegrationSettingType::Integer, false, [], 300, 604800);
        $add('registration.policy.ip_attempts', IntegrationSection::Registration, 'registration.rate_limit.ip_attempts', 'IP başına kayıt denemesi', 'Zaman aralığı içinde IP adresi başına izin verilen deneme sayısı.', IntegrationSettingType::Integer, false, [], 1, 100);
        $add('registration.policy.email_attempts', IntegrationSection::Registration, 'registration.rate_limit.email_attempts', 'E-posta başına kayıt denemesi', 'Zaman aralığı içinde e-posta başına izin verilen deneme sayısı.', IntegrationSettingType::Integer, false, [], 1, 50);
        $add('registration.policy.rate_window', IntegrationSection::Registration, 'registration.rate_limit.window_seconds', 'Kayıt sınırı zaman aralığı (saniye)', 'Kayıt denemesi sınırlarının yeniden başlaması için gereken süre.', IntegrationSettingType::Integer, false, [], 60, 86400);

        foreach (['stripe','paypal','iyzico','paytr'] as $provider) {
            $providerName = match ($provider) { 'stripe' => 'Stripe', 'paypal' => 'PayPal', 'iyzico' => 'iyzico', default => 'PayTR' };
            $add("integration.payments.$provider.enabled", IntegrationSection::Payments, "payments.$provider.enabled", "$providerName ödemeleri etkin", "Kimlik bilgilerini ve sağlayıcı paneli ayarlarını doğruladıktan sonra $providerName ile ödemeyi aç.", IntegrationSettingType::Flag);
            $testMode=$provider!=='stripe';
            $add("integration.payments.$provider.test_mode", IntegrationSection::Payments, "payments.$provider.test_mode", "$providerName deneme modu", 'Canlı işlem yerine sağlayıcının deneme ortamını kullan.', IntegrationSettingType::Flag, false, [], null, null, 500, $testMode, $testMode?null:'Stripe deneme/canlı ortamı API anahtarına göre seçilir.');
        }

        $add('integration.seo.site_name', IntegrationSection::Seo, 'seo.site_name', 'Site adı', 'Sayfa başlıklarında ve yapılandırılmış veride kullanılan marka adı.', IntegrationSettingType::String, false, [], null, null, 120);
        $add('integration.seo.site_description', IntegrationSection::Seo, 'seo.site_description', 'Arama sonucu açıklaması', 'Ana sayfa ve site genelindeki arama açıklaması. Kısa, özgün ve forumun amacını anlatan bir metin kullanın.', IntegrationSettingType::String, false, [], null, null, 320);
        $add('integration.seo.keywords', IntegrationSection::Seo, 'seo.keywords', 'Arama anahtar kelimeleri', 'Her satıra bir kelime veya kısa ifade yazın. En fazla 50 ifade saklanır. Google arama bu meta alanını sıralama için kullanmaz; konu etiketleri içerik sayfalarında gösterilir.', IntegrationSettingType::StringList, false, [], null, null, 200);

        $add('integration.ai.provider', IntegrationSection::Ai, 'ai.moderation.provider', 'Yapay zekâ sağlayıcısı', 'İçerik denetimi için kullanılacak yapay zekâ sağlayıcısını seç.', IntegrationSettingType::Enum, false, ['disabled','openai','gemini','anthropic','openrouter','custom']);
        $add('integration.ai.model', IntegrationSection::Ai, 'ai.moderation.model', 'Model kimliği', 'Sağlayıcının model tanımlayıcısı.', IntegrationSettingType::String, true, [], null, null, 120);
        $add('integration.ai.custom_endpoint', IntegrationSection::Ai, 'ai.moderation.custom_endpoint', 'Özel HTTPS uç noktası', 'Özel sağlayıcı adresi. Sağlayıcı uç nokta güvenlik politikası yine uygulanır.', IntegrationSettingType::HttpsUrl, true, [], null, null, 2048);
        $add('integration.ai.timeout_ms', IntegrationSection::Ai, 'ai.moderation.timeout_ms', 'Zaman aşımı (ms)', 'Sağlayıcı isteği için üst sınırı belirlenmiş zaman aşımı.', IntegrationSettingType::Integer, false, [], 100, 30000);

        $add('integration.storage.driver', IntegrationSection::Storage, 'storage.driver', 'Depolama yöntemi', 'Yerleşik PHP çalışma zamanı şu anda yerel depolamayı kullanır; S3 bilgileri gelişmiş kurulum için kaydedilebilir.', IntegrationSettingType::Enum, false, ['local'], null, null, 500, true, 'S3 uyumlu sağlayıcı arayüzü vardır; yerleşik WebApplicationFactory yalnızca yerel depolamayı oluşturur.');
        $add('integration.storage.public_base_url', IntegrationSection::Storage, 'storage.local.public_base_url', 'Herkese açık depolama adresi', 'Yerel herkese açık dosyalar için isteğe bağlı adres öneki.', IntegrationSettingType::HttpsUrl, true, [], null, null, 2048);
        $add('integration.storage.s3_bucket', IntegrationSection::Storage, 'storage.s3.bucket', 'S3 bucket adı', 'Gelişmiş çalışma zamanı kurulumu için S3 uyumlu bucket adını önceden kaydet.', IntegrationSettingType::String, true, [], null, null, 255);
        $add('integration.storage.s3_prefix', IntegrationSection::Storage, 'storage.s3.prefix', 'S3 dosya öneki', 'İsteğe bağlı nesne anahtarı öneki.', IntegrationSettingType::String, true, [], null, null, 512);
        $add('integration.storage.s3_endpoint', IntegrationSection::Storage, 'storage.s3.endpoint', 'S3 uç noktası', 'S3 uyumlu HTTPS adresi.', IntegrationSettingType::HttpsUrl, true, [], null, null, 2048);
        $add('integration.storage.s3_region', IntegrationSection::Storage, 'storage.s3.region', 'S3 bölgesi', 'İsteğe bağlı S3 bölgesi.', IntegrationSettingType::String, true, [], null, null, 100);

        $add('integration.cache.driver', IntegrationSection::Cache, 'cache.driver', 'Önbellek yöntemi', 'Tercih edilen önbellek altyapısı.', IntegrationSettingType::Enum, false, ['file','database','redis']);
        $add('integration.cache.ttl', IntegrationSection::Cache, 'cache.default_ttl_seconds', 'Varsayılan önbellek süresi', 'Varsayılan önbellek süresi (saniye).', IntegrationSettingType::Integer, false, [], 1, 86400);

        $add('integration.queue.driver', IntegrationSection::Queue, 'queue.driver', 'İş kuyruğu yöntemi', 'Tercih edilen iş kuyruğu altyapısı. Redis için ext-redis ve bağlantı ayarları gerekir.', IntegrationSettingType::Enum, false, ['database','redis']);
        $add('integration.queue.visibility_timeout', IntegrationSection::Queue, 'queue.visibility_timeout_seconds', 'Görünürlük zaman aşımı', 'Worker rezervasyonunun görünürlük süresi (saniye).', IntegrationSettingType::Integer, false, [], 1, 86400);
        $add('integration.queue.max_attempts', IntegrationSection::Queue, 'queue.default_max_attempts', 'Varsayılan deneme sayısı', 'İşler için izin verilen varsayılan deneme sayısı.', IntegrationSettingType::Integer, false, [], 1, 100);
        $add('integration.queue.redis_host', IntegrationSection::Queue, 'redis.host', 'Redis sunucusu', 'Gelişmiş önbellek, kuyruk ve oturum kurulumlarında kullanılan Redis sunucu adı.', IntegrationSettingType::String, true, [], null, null, 253);
        $add('integration.queue.redis_port', IntegrationSection::Queue, 'redis.port', 'Redis bağlantı noktası', 'Redis TCP bağlantı noktası.', IntegrationSettingType::Integer, false, [], 1, 65535);
        $add('integration.queue.redis_database', IntegrationSection::Queue, 'redis.database', 'Redis veritabanı', 'İsteğe bağlı Redis mantıksal veritabanı.', IntegrationSettingType::Integer, true, [], 0, 65535);
        $add('integration.queue.redis_timeout_ms', IntegrationSection::Queue, 'redis.timeout_ms', 'Redis zaman aşımı (ms)', 'Redis bağlantı zaman aşımı.', IntegrationSettingType::Integer, false, [], 100, 30000);

        $add('integration.search.driver', IntegrationSection::Search, 'search.driver', 'Arama altyapısı', 'Yerleşik çalışma zamanı izinleri gözeten MySQL/MariaDB arama dizinini kullanır.', IntegrationSettingType::Enum, false, ['native'], null, null, 500, true, 'ExternalSearchClient sağlayıcı arayüzüdür; harici sağlayıcıların gerçek bağlantısı eklenti veya gelişmiş çalışma zamanı gerektirir.');
        $add('integration.search.external_endpoint', IntegrationSection::Search, 'search.external.endpoint', 'Harici arama adresi', 'Gelecekteki harici arama sağlayıcısı için HTTPS adresini önceden kaydet.', IntegrationSettingType::HttpsUrl, true, [], null, null, 2048);

        $add('integration.realtime.mode', IntegrationSection::Realtime, 'realtime.mode', 'Anlık iletişim yöntemi', 'İstemciye bildirim taşıma tercihi: polling, SSE veya harici WebSocket ağ geçidi.', IntegrationSettingType::Enum, false, ['polling','sse','websocket']);
        $add('integration.realtime.poll_interval', IntegrationSection::Realtime, 'realtime.poll_interval_ms', 'Ön planda yenileme aralığı (ms)', 'Görünür sekmeler için yenileme aralığı.', IntegrationSettingType::Integer, false, [], 1000, 60000);
        $add('integration.realtime.hidden_interval', IntegrationSection::Realtime, 'realtime.hidden_poll_interval_ms', 'Arka planda yenileme aralığı (ms)', 'Arka plan sekmeleri için yenileme aralığı.', IntegrationSettingType::Integer, false, [], 1000, 300000);
        $add('integration.realtime.sse_retry', IntegrationSection::Realtime, 'realtime.sse_retry_ms', 'SSE yeniden deneme süresi (ms)', 'SSE istemcisi için yeniden deneme gecikmesi.', IntegrationSettingType::Integer, false, [], 1000, 60000);
        $add('integration.realtime.websocket_path', IntegrationSection::Realtime, 'realtime.websocket_path', 'WebSocket yolu', 'İsteğe bağlı aynı kaynaklı WebSocket ağ geçidi yolu.', IntegrationSettingType::SameOriginPath, true, [], null, null, 500);

        $add('integration.api.enabled', IntegrationSection::ApiWebhook, 'api.enabled', 'REST API etkin', 'Sürümlü REST API ayrı platform adımıyla sağlanır; platform kurulana kadar bu ayar salt okunur kalır.', IntegrationSettingType::Flag, false, [], null, null, 500, false, 'REST API platformu yol haritasının 19.01 adımında tamamlandı.');
        $add('integration.webhooks.enabled', IntegrationSection::ApiWebhook, 'webhooks.enabled', 'Webhook etkin', 'İmzalı webhook ve yeniden deneme desteği ayrı platform adımıyla sağlanır; platform kurulana kadar bu ayar salt okunur kalır.', IntegrationSettingType::Flag, false, [], null, null, 500, false, 'Webhook platformu yol haritasının 19.03 adımında tamamlandı.');

        $secrets = [
            new IntegrationSecretDefinition('integration.mail.smtp_password', IntegrationSection::Mail, 'mail.smtp.password', 'SMTP parolası', 'Şifrelenmiş SMTP kimlik bilgisi.'),
            new IntegrationSecretDefinition('integration.oauth.google.client_secret', IntegrationSection::OAuth, 'oauth.google.client_secret', 'Google istemci sırrı', 'Şifrelenmiş Google OAuth istemci sırrı.'),
            new IntegrationSecretDefinition('integration.oauth.discord.client_secret', IntegrationSection::OAuth, 'oauth.discord.client_secret', 'Discord istemci sırrı', 'Şifrelenmiş Discord OAuth istemci sırrı.'),
            new IntegrationSecretDefinition('integration.discord.bot_token', IntegrationSection::Discord, 'discord.bot_token', 'Discord bot belirteci', 'Şifrelenir ve bir daha ekranda gösterilmez.'),
            new IntegrationSecretDefinition('integration.discord.webhook_url', IntegrationSection::Discord, 'discord.webhook_url', 'Discord kanal webhook adresi', 'Gelen webhook adresi şifrelenir ve bir daha gösterilmez.', 2048),
            new IntegrationSecretDefinition('integration.mfa.duo.client_secret', IntegrationSection::Mfa, 'mfa.duo.client_secret', 'Duo istemci sırrı', 'Şifrelenmiş Duo Web SDK istemci sırrı.'),
            new IntegrationSecretDefinition('integration.turnstile.secret', IntegrationSection::Turnstile, 'turnstile.secret', 'Turnstile sırrı', 'Şifrelenmiş Cloudflare Turnstile sunucu sırrı.'),
            new IntegrationSecretDefinition('integration.payments.stripe_secret_key', IntegrationSection::Payments, 'payments.stripe.secret_key', 'Stripe gizli API anahtarı', 'Şifrelenmiş Stripe API gizli anahtarı.'),
            new IntegrationSecretDefinition('integration.payments.stripe_webhook_secret', IntegrationSection::Payments, 'payments.stripe.webhook_secret', 'Stripe webhook imza sırrı', 'Şifrelenmiş Stripe webhook imza sırrı.'),
            new IntegrationSecretDefinition('integration.payments.paypal_client_id', IntegrationSection::Payments, 'payments.paypal.client_id', 'PayPal istemci kimliği', 'Şifrelenmiş PayPal REST istemci kimliği.'),
            new IntegrationSecretDefinition('integration.payments.paypal_client_secret', IntegrationSection::Payments, 'payments.paypal.client_secret', 'PayPal istemci sırrı', 'Şifrelenmiş PayPal REST istemci sırrı.'),
            new IntegrationSecretDefinition('integration.payments.paypal_webhook_id', IntegrationSection::Payments, 'payments.paypal.webhook_id', 'PayPal webhook kimliği', 'İmza doğrulamasında kullanılan şifrelenmiş PayPal webhook kimliği.'),
            new IntegrationSecretDefinition('integration.payments.iyzico_api_key', IntegrationSection::Payments, 'payments.iyzico.api_key', 'iyzico API anahtarı', 'Şifrelenmiş iyzico mağaza API anahtarı.'),
            new IntegrationSecretDefinition('integration.payments.iyzico_secret_key', IntegrationSection::Payments, 'payments.iyzico.secret_key', 'iyzico imza sırrı', 'Şifrelenmiş iyzico HMAC imza sırrı.'),
            new IntegrationSecretDefinition('integration.payments.paytr_merchant_id', IntegrationSection::Payments, 'payments.paytr.merchant_id', 'PayTR mağaza kimliği', 'Şifrelenmiş PayTR mağaza tanımlayıcısı.'),
            new IntegrationSecretDefinition('integration.payments.paytr_merchant_key', IntegrationSection::Payments, 'payments.paytr.merchant_key', 'PayTR mağaza anahtarı', 'Şifrelenmiş PayTR istek ve callback HMAC anahtarı.'),
            new IntegrationSecretDefinition('integration.payments.paytr_merchant_salt', IntegrationSection::Payments, 'payments.paytr.merchant_salt', 'PayTR mağaza tuzu', 'Şifrelenmiş PayTR callback ve istek tuzu.'),
            new IntegrationSecretDefinition('integration.ai.openai', IntegrationSection::Ai, 'ai.openai.api_key', 'OpenAI API anahtarı', 'Şifrelenmiş OpenAI kimlik bilgisi.'),
            new IntegrationSecretDefinition('integration.ai.gemini', IntegrationSection::Ai, 'ai.gemini.api_key', 'Gemini API anahtarı', 'Şifrelenmiş Gemini kimlik bilgisi.'),
            new IntegrationSecretDefinition('integration.ai.anthropic', IntegrationSection::Ai, 'ai.anthropic.api_key', 'Anthropic API anahtarı', 'Şifrelenmiş Anthropic kimlik bilgisi.'),
            new IntegrationSecretDefinition('integration.ai.openrouter', IntegrationSection::Ai, 'ai.openrouter.api_key', 'OpenRouter API anahtarı', 'Şifrelenmiş OpenRouter kimlik bilgisi.'),
            new IntegrationSecretDefinition('integration.ai.custom', IntegrationSection::Ai, 'ai.custom.api_key', 'Özel yapay zekâ erişim anahtarı', 'Şifrelenmiş özel sağlayıcı erişim bilgisi.'),
            new IntegrationSecretDefinition('integration.storage.s3_access_key', IntegrationSection::Storage, 'storage.s3.access_key', 'S3 erişim anahtarı', 'Şifrelenmiş S3 uyumlu erişim anahtarı.'),
            new IntegrationSecretDefinition('integration.storage.s3_secret_key', IntegrationSection::Storage, 'storage.s3.secret_key', 'S3 gizli anahtarı', 'Şifrelenmiş S3 uyumlu gizli anahtar.'),
            new IntegrationSecretDefinition('integration.redis.password', IntegrationSection::Queue, 'redis.password', 'Redis parolası', 'İsteğe bağlı şifrelenmiş Redis parolası.'),
            new IntegrationSecretDefinition('integration.search.external_api_key', IntegrationSection::Search, 'search.external.api_key', 'Harici arama API anahtarı', 'Şifrelenmiş harici arama sağlayıcısı kimlik bilgisi.'),
            new IntegrationSecretDefinition('integration.api.signing_secret', IntegrationSection::ApiWebhook, 'api.signing_secret', 'API imza sırrı', 'Yol haritasının 19. adımı için ayrılmış şifrelenmiş imza sırrı.'),
            new IntegrationSecretDefinition('integration.webhooks.signing_secret', IntegrationSection::ApiWebhook, 'webhooks.signing_secret', 'Webhook imza sırrı', 'Yol haritasının 19. adımı için ayrılmış şifrelenmiş imza sırrı.'),
        ];

        return new self($s, $secrets);
    }

    /** @return list<IntegrationSettingDefinition> */
    public function settings(): array
    {
        return array_values($this->settings);
    }

    /** @return list<IntegrationSecretDefinition> */
    public function secrets(): array
    {
        return array_values($this->secrets);
    }

    public function setting(string $key): IntegrationSettingDefinition
    {
        return $this->settings[$key] ?? throw new InvalidArgumentException('Unknown integration setting.');
    }

    public function secret(string $key): IntegrationSecretDefinition
    {
        return $this->secrets[$key] ?? throw new InvalidArgumentException('Unknown integration secret.');
    }
}
