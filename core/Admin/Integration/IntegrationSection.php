<?php

declare(strict_types=1);

namespace Forwext\Core\Admin\Integration;

enum IntegrationSection: string
{
    case Mail = 'mail';
    case OAuth = 'oauth';
    case Discord = 'discord';
    case Mfa = 'mfa';
    case Turnstile = 'turnstile';
    case Payments = 'payments';
    case Seo = 'seo';
    case Ai = 'ai';
    case Storage = 'storage';
    case Cache = 'cache';
    case Queue = 'queue';
    case Search = 'search';
    case Realtime = 'realtime';
    case ApiWebhook = 'api-webhook';
    case Registration = 'registration';

    public function permissionKey(): string
    {
        return match ($this) {
            self::Mail => 'integration.mail.manage',
            self::OAuth, self::Discord => 'integration.identity.manage',
            self::Mfa, self::Turnstile => 'integration.security.manage',
            self::Registration => 'registration.policy.manage',
            self::Payments => 'integration.payments.manage',
            self::Ai => 'integration.ai.manage',
            self::Storage => 'integration.storage.manage',
            self::Seo, self::Cache, self::Queue, self::Search, self::Realtime, self::ApiWebhook => 'integration.platform.manage',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Mail => 'Mail',
            self::OAuth => 'OAuth',
            self::Discord => 'Discord sunucu entegrasyonu',
            self::Mfa => 'MFA / Duo',
            self::Turnstile => 'Turnstile',
            self::Payments => 'Payments',
            self::Seo => 'Site ve SEO',
            self::Ai => 'AI Providers',
            self::Storage => 'Storage',
            self::Cache => 'Cache',
            self::Queue => 'Queue',
            self::Search => 'Search',
            self::Realtime => 'Realtime',
            self::ApiWebhook => 'API / Webhooks',
            self::Registration => 'Kayıt ve Üyelik',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Mail => 'Outgoing transactional mail for account verification, password recovery and runtime delivery.',
            self::OAuth => 'Google/Discord provider enablement, client ids and HTTPS redirect allowlists.',
            self::Discord => 'Bot bağlantısı, grup-rol eşlemesi ve Discord kanal bildirimleri.',
            self::Mfa => 'Multi-factor authentication providers and Duo Universal Prompt settings.',
            self::Turnstile => 'Registration CAPTCHA behavior and Cloudflare Turnstile identity settings.',
            self::Payments => 'Marketplace payment provider credentials and checkout settings.',
            self::Seo => 'Site adını, arama sonucu açıklamasını ve uyumluluk anahtar kelimelerini yönetin.',
            self::Ai => 'AI moderation provider/model/endpoint policy. Credentials remain in encrypted secret storage.',
            self::Storage => 'Native local storage and preconfiguration for advanced S3-compatible deployments.',
            self::Cache => 'Cache backend selection and TTL policy for native/advanced runtime compositions.',
            self::Queue => 'Database/Redis queue selection and bounded worker reservation policy.',
            self::Search => 'Native search baseline and external adapter preconfiguration.',
            self::Realtime => 'Polling/SSE/WebSocket client delivery policy and bounded timing configuration.',
            self::ApiWebhook => 'Disabled-by-default API/webhook integration configuration ahead of the versioned platform in roadmap step 19.',
            self::Registration => 'Public registration mode, email verification and bounded anti-abuse limits.',
        };
    }
}
