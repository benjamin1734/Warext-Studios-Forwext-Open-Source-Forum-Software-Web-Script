<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\Core\Admin;

use Forwext\Core\Admin\Integration\IntegrationSection;
use Forwext\Core\Admin\Integration\SystemIntegrationCatalog;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SystemIntegrationCatalogTest extends TestCase
{
    public function testCoreCatalogCoversEveryRoadmapIntegrationSection(): void
    {
        $catalog = SystemIntegrationCatalog::coreDefaults();
        $covered = [];

        foreach ($catalog->settings() as $setting) {
            $covered[$setting->section->value] = true;
        }
        foreach ($catalog->secrets() as $secret) {
            $covered[$secret->section->value] = true;
        }

        foreach (IntegrationSection::cases() as $section) {
            self::assertArrayHasKey($section->value, $covered);
        }

        self::assertNotEmpty($catalog->settings());
        self::assertNotEmpty($catalog->secrets());
    }

    public function testMailCatalogExposesNativeSmtpRuntimeSettings(): void
    {
        $catalog = SystemIntegrationCatalog::coreDefaults();

        self::assertSame('mail.smtp.timeout_seconds', $catalog->setting('integration.mail.smtp_timeout')->configPath);
        self::assertSame(1, $catalog->setting('integration.mail.smtp_timeout')->minimum);
        self::assertSame(30, $catalog->setting('integration.mail.smtp_timeout')->maximum);
        self::assertSame('mail.smtp.password', $catalog->secret('integration.mail.smtp_password')->secretName);
    }

    public function testRegistrationPolicyCatalogKeysAreAcceptedAtRuntime(): void
    {
        $catalog = SystemIntegrationCatalog::coreDefaults();

        self::assertSame('registration.mode', $catalog->setting('registration.policy.mode')->configPath);
        self::assertSame('registration.email_verification_required', $catalog->setting('registration.policy.email_verification')->configPath);
        self::assertSame('registration.email_verification_ttl_seconds', $catalog->setting('registration.policy.verification_ttl')->configPath);
        self::assertSame('registration.rate_limit.ip_attempts', $catalog->setting('registration.policy.ip_attempts')->configPath);
        self::assertSame('registration.rate_limit.email_attempts', $catalog->setting('registration.policy.email_attempts')->configPath);
        self::assertSame('registration.rate_limit.window_seconds', $catalog->setting('registration.policy.rate_window')->configPath);
    }

    public function testApiAndWebhookSwitchesStayReadOnlyUntilRoadmapStepNineteen(): void
    {
        $catalog = SystemIntegrationCatalog::coreDefaults();

        self::assertFalse($catalog->setting('integration.api.enabled')->editable);
        self::assertFalse($catalog->setting('integration.webhooks.enabled')->editable);

        $this->expectException(InvalidArgumentException::class);
        $catalog->setting('integration.api.enabled')->normalize('1');
    }

    public function testEndpointAndSameOriginValidationRejectUnsafeShapes(): void
    {
        $catalog = SystemIntegrationCatalog::coreDefaults();

        $rejected = 0;
        foreach ([
            'http://example.com/moderate',
            'https://user:pass@example.com/moderate',
            'https://example.com/moderate#secret',
        ] as $unsafe) {
            try {
                $catalog->setting('integration.ai.custom_endpoint')->normalize($unsafe);
                self::fail('Unsafe HTTPS endpoint shape was accepted: ' . $unsafe);
            } catch (InvalidArgumentException) {
                ++$rejected;
            }
        }

        foreach (['//gateway/ws', '/a/../ws', '/ws?token=x'] as $unsafePath) {
            try {
                $catalog->setting('integration.realtime.websocket_path')->normalize($unsafePath);
                self::fail('Unsafe same-origin path was accepted: ' . $unsafePath);
            } catch (InvalidArgumentException) {
                ++$rejected;
            }
        }

        self::assertSame(6, $rejected);
    }

    public function testSecretDefinitionsNeverExposeDefaultSecretValues(): void
    {
        $catalog = SystemIntegrationCatalog::coreDefaults();

        foreach ($catalog->secrets() as $secret) {
            self::assertStringStartsWith('integration.', $secret->key);
            self::assertStringNotContainsString('=', $secret->secretName);
            self::assertGreaterThanOrEqual(8, $secret->maxLength);
        }
    }

    public function testIntegrationCatalogUsesConsistentTurkishLabelsAndDescriptions(): void
    {
        $catalog = SystemIntegrationCatalog::coreDefaults();
        $expectedLabels = [
            'integration.mail.driver' => 'E-posta gönderim yöntemi',
            'integration.mfa.duo.enabled' => 'Duo MFA etkin',
            'integration.turnstile.required' => 'CAPTCHA zorunlu',
            'integration.ai.provider' => 'Yapay zekâ sağlayıcısı',
            'integration.storage.driver' => 'Depolama yöntemi',
            'integration.cache.driver' => 'Önbellek yöntemi',
            'integration.queue.driver' => 'İş kuyruğu yöntemi',
            'integration.search.driver' => 'Arama altyapısı',
            'integration.api.enabled' => 'REST API etkin',
            'integration.webhooks.enabled' => 'Webhook etkin',
        ];

        foreach ($expectedLabels as $key => $label) {
            self::assertSame($label, $catalog->setting($key)->label, $key);
            self::assertNotSame('', trim($catalog->setting($key)->description), $key . ' description');
        }

        self::assertSame('SMTP parolası', $catalog->secret('integration.mail.smtp_password')->label);
        self::assertSame('Stripe gizli API anahtarı', $catalog->secret('integration.payments.stripe_secret_key')->label);
        self::assertSame('S3 erişim anahtarı', $catalog->secret('integration.storage.s3_access_key')->label);
    }
}
