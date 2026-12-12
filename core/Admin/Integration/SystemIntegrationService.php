<?php

declare(strict_types=1);

namespace Forwext\Core\Admin\Integration;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Audit\AuditAction;
use Forwext\Core\Audit\AuditEvent;
use Forwext\Core\Audit\AuditRecorder;
use Forwext\Core\Audit\AuditRequestId;
use Forwext\Core\Audit\AuditScope;
use Forwext\Core\Capability\CapabilityResolver;
use Forwext\Core\Config\ConfigRepository;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Security\Secret\SecretStore;
use SensitiveParameter;

final readonly class SystemIntegrationService
{
    private const ACP_PERMISSION = 'acp.access';

    public function __construct(
        private SystemIntegrationCatalog $catalog,
        private ConfigRepository $config,
        private GeneratedConfigStore $generated,
        private SecretStore $secrets,
        private PermissionAuthorizer $authorizer,
        private AuditRecorder $audit,
        private CapabilityResolver $capabilities = new CapabilityResolver(),
    ) {
    }

    public function snapshot(EntityId $actor): SystemIntegrationSnapshot
    {
        $this->requireAcpAccess($actor);
        $legacyManage = $this->authorizer->allows(
            $actor,
            PermissionKey::fromString(SystemIntegrationAccessPolicy::LEGACY_PERMISSION),
        );
        $secretManage = $this->authorizer->allows(
            $actor,
            PermissionKey::fromString(SystemIntegrationAccessPolicy::SECRET_PERMISSION),
        );
        $sectionAccess = [];
        $secretAccess = [];
        foreach (IntegrationSection::cases() as $section) {
            $sectionAccess[$section->value] = $legacyManage
                || $this->authorizer->allows($actor, PermissionKey::fromString($section->permissionKey()));
            $secretAccess[$section->value] = $legacyManage
                || ($sectionAccess[$section->value] && $secretManage);
        }

        $values = [];
        $environment = [];
        foreach ($this->catalog->settings() as $definition) {
            if (!($sectionAccess[$definition->section->value] ?? false)) {
                continue;
            }
            $values[$definition->key] = $this->config->get($definition->configPath);
            $environment[$definition->key] = getenv(self::environmentName($definition->configPath)) !== false;
        }

        $settings = array_values(array_filter(
            $this->catalog->settings(),
            static fn (IntegrationSettingDefinition $definition): bool =>
                $sectionAccess[$definition->section->value] ?? false,
        ));
        $secretConfigured = [];
        foreach ($this->catalog->secrets() as $definition) {
            if (!($secretAccess[$definition->section->value] ?? false)) {
                continue;
            }
            $secretConfigured[$definition->key] = $this->secrets->has($definition->secretName);
        }
        $secrets = array_values(array_filter(
            $this->catalog->secrets(),
            static fn (IntegrationSecretDefinition $definition): bool =>
                $secretAccess[$definition->section->value] ?? false,
        ));

        if ($settings === [] && $secrets === []) {
            $this->requireAnySectionPermission($actor);
        }

        return new SystemIntegrationSnapshot(
            $settings,
            $secrets,
            $values,
            $environment,
            $secretConfigured,
            $this->capabilities->resolve()->all(),
        );
    }

    public function saveSetting(
        EntityId $actor,
        string $key,
        mixed $rawValue,
        AuditRequestId $requestId,
        DateTimeImmutable $at,
    ): void {
        $definition = $this->catalog->setting($key);
        $this->requireSection($actor, $definition->section);
        $value = $definition->normalize($rawValue);
        $before = $this->config->get($definition->configPath);

        $event = $this->event(
            $actor,
            'integration.setting.update',
            'integration.setting',
            $key,
            ['configured_value'=>$before],
            [
                'configured_value'=>$value,
                'environment_override'=>getenv(self::environmentName($definition->configPath)) !== false,
            ],
            $requestId,
            $at,
        );
        $this->audit->mutate($event, fn (): mixed => $this->generated->set($definition->configPath, $value));
    }

    public function resetSetting(
        EntityId $actor,
        string $key,
        AuditRequestId $requestId,
        DateTimeImmutable $at,
    ): void {
        $definition = $this->catalog->setting($key);
        $this->requireSection($actor, $definition->section);
        if (!$definition->editable) {
            throw new \InvalidArgumentException('This integration setting is read-only in this runtime.');
        }
        $before = $this->config->get($definition->configPath);
        $event = $this->event(
            $actor,
            'integration.setting.reset',
            'integration.setting',
            $key,
            ['configured_value'=>$before],
            ['generated_override_removed'=>true],
            $requestId,
            $at,
        );
        $this->audit->mutate($event, fn (): mixed => $this->generated->delete($definition->configPath));
    }

    public function setSecret(
        EntityId $actor,
        string $key,
        #[SensitiveParameter] mixed $rawValue,
        AuditRequestId $requestId,
        DateTimeImmutable $at,
    ): void {
        $definition = $this->catalog->secret($key);
        $this->requireSecretPermission($actor, $definition->section);
        $value = $definition->normalize($rawValue);
        $before = $this->secrets->has($definition->secretName);
        $event = $this->event(
            $actor,
            'integration.secret.update',
            'integration.secret',
            $key,
            ['configured'=>$before],
            ['configured'=>true],
            $requestId,
            $at,
        );
        $this->audit->mutate($event, function () use ($definition, $value): void {
            $this->secrets->set($definition->secretName, $value);
        });
    }

    public function deleteSecret(
        EntityId $actor,
        string $key,
        AuditRequestId $requestId,
        DateTimeImmutable $at,
    ): void {
        $definition = $this->catalog->secret($key);
        $this->requireSecretPermission($actor, $definition->section);
        $before = $this->secrets->has($definition->secretName);
        $event = $this->event(
            $actor,
            'integration.secret.delete',
            'integration.secret',
            $key,
            ['configured'=>$before],
            ['configured'=>false],
            $requestId,
            $at,
        );
        $this->audit->mutate($event, fn (): bool => $this->secrets->delete($definition->secretName));
    }

    public function authorizeSection(EntityId $actor, IntegrationSection $section): void
    {
        $this->requireSection($actor, $section);
    }

    private function requireSection(EntityId $actor, IntegrationSection $section): void
    {
        $this->requireAcpAccess($actor);
        if (!SystemIntegrationAccessPolicy::canManageSection($actor, $section, $this->authorizer)) {
            throw new PermissionDeniedException(
                $this->authorizer->resolve($actor, PermissionKey::fromString($section->permissionKey())),
            );
        }
    }

    private function requireSecretPermission(EntityId $actor, IntegrationSection $section): void
    {
        $this->requireAcpAccess($actor);
        if (!SystemIntegrationAccessPolicy::canManageSecrets($actor, $section, $this->authorizer)) {
            throw new PermissionDeniedException(
                $this->authorizer->resolve($actor, PermissionKey::fromString(SystemIntegrationAccessPolicy::SECRET_PERMISSION)),
            );
        }
    }

    private function requireAnySectionPermission(EntityId $actor): void
    {
        $decision = $this->authorizer->resolve(
            $actor,
            PermissionKey::fromString(SystemIntegrationAccessPolicy::LEGACY_PERMISSION),
        );
        if (!$decision->isAllowed()) {
            throw new PermissionDeniedException($decision);
        }
    }

    private function requireAcpAccess(EntityId $actor): void
    {
        $decision = $this->authorizer->resolve($actor, PermissionKey::fromString(self::ACP_PERMISSION));
        if (!$decision->isAllowed()) {
            throw new PermissionDeniedException($decision);
        }
    }

    /** @param array<string,mixed> $before @param array<string,mixed> $after */
    private function event(
        EntityId $actor,
        string $action,
        string $targetType,
        string $targetId,
        array $before,
        array $after,
        AuditRequestId $requestId,
        DateTimeImmutable $at,
    ): AuditEvent {
        return new AuditEvent(
            AuditEvent::generateId(),
            AuditScope::Administration,
            $actor,
            AuditAction::fromString($action),
            $targetType,
            $targetId,
            null,
            $action,
            $requestId,
            $before,
            $after,
            $at->setTimezone(new DateTimeZone('UTC')),
        );
    }

    private static function environmentName(string $configPath): string
    {
        return 'FORWEXT_CONFIG__' . strtoupper(str_replace('.', '__', $configPath));
    }
}
