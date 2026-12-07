<?php

declare(strict_types=1);

namespace Forwext\App\Web\Admin;

use Forwext\Core\Module\FirstParty\FirstPartyModuleDataState;
use Forwext\Core\Module\FirstParty\FirstPartyModuleDefinition;
use Forwext\Core\Module\FirstParty\FirstPartyModuleRecord;
use Forwext\Core\Module\FirstParty\FirstPartyModuleScope;
use Forwext\Core\Module\FirstParty\FirstPartyModuleSettingDefinition;
use Forwext\Core\Module\FirstParty\FirstPartyModuleSettingType;
use Forwext\Core\Module\FirstParty\FirstPartyModuleState;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Entity\EntityId;

final class AdminModuleManagerHtml
{
    /** @param array<string,mixed> $snapshot */
    public static function page(
        array $snapshot,
        BasePath $basePath,
        string $csrf,
        bool $updated,
        string $search,
        string $state,
        ?EntityId $actor = null,
        ?PermissionAuthorizer $authorizer = null,
    ): string {
        /** @var list<FirstPartyModuleDefinition> $definitions */
        $definitions = $snapshot['definitions'];
        /** @var array<string,FirstPartyModuleRecord> $records */
        $records = $snapshot['records'];
        /** @var ?FirstPartyModuleDefinition $selected */
        $selected = $snapshot['selected'];
        /** @var ?FirstPartyModuleRecord $selectedRecord */
        $selectedRecord = $snapshot['selected_record'];
        /** @var array<string,bool|int|string> $settings */
        $settings = $snapshot['settings'];
        /** @var list<array{id:string,label:string}> $scopeTargets */
        $scopeTargets = $snapshot['scope_targets'];
        $selectedScope = $snapshot['selected_scope'];
        $selectedScopeId = $snapshot['selected_scope_id'];
        $pendingStorage = (int) $snapshot['pending_storage_count'];
        $search = trim($search);
        $visibleDefinitions = array_values(array_filter(
            $definitions,
            static function (FirstPartyModuleDefinition $definition) use ($records, $search, $state): bool {
                $record = $records[$definition->key];
                if ($state !== 'all' && $record->state->value !== $state) {
                    return false;
                }
                if ($search === '') {
                    return true;
                }
                $haystack = strtolower($definition->key . ' ' . $definition->label . ' ' . $definition->description);

                return str_contains($haystack, strtolower($search));
            },
        ));

        $enabledCount = 0;
        $disabledCount = 0;
        $uninstalledCount = 0;
        foreach ($records as $record) {
            if ($record->state === FirstPartyModuleState::Enabled) {
                ++$enabledCount;
            } elseif ($record->state === FirstPartyModuleState::Disabled) {
                ++$disabledCount;
            } else {
                ++$uninstalledCount;
            }
        }

        $overview = '<section class="platform-overview" aria-label="Modül özeti">'
            . AdminPlatformNavHtml::stat('Toplam', count($definitions), 'Yerleşik modül')
            . AdminPlatformNavHtml::stat('Aktif', $enabledCount, 'Runtime açık')
            . AdminPlatformNavHtml::stat('Kapalı', $disabledCount, 'Kurulu ama pasif')
            . AdminPlatformNavHtml::stat('Kaldırılmış', $uninstalledCount, 'Uninstalled state')
            . '</section>';

        $action = self::escape($basePath->prepend('/admin/modules'));
        $moduleList = '';
        foreach ($visibleDefinitions as $definition) {
            $record = $records[$definition->key];
            $selectedClass = $selected?->key === $definition->key ? ' is-selected' : '';
            $moduleList .= '<a class="mod-list-item' . $selectedClass . '" href="'
                . self::moduleUrl($action, $definition->key, $search, $state) . '"><span><strong>'
                . self::escape($definition->label) . '</strong><small>' . self::escape($definition->key)
                . '</small></span><span class="mod-state state-' . self::escape($record->state->value) . '">'
                . self::escape(self::stateLabel($record->state)) . '</span></a>';
        }

        if ($moduleList === '') {
            $moduleList = '<p class="mod-muted">Filtreyle eşleşen yerleşik modül yok.</p>';
        }

        $detail = $selected !== null && $selectedRecord !== null
            ? self::detail(
                $selected,
                $selectedRecord,
                $records,
                $settings,
                $scopeTargets,
                $selectedScope,
                $selectedScopeId,
                $pendingStorage,
                $snapshot['dependents'],
                $snapshot['conflicts'],
                $action,
                $csrf,
            )
            : '<section class="mod-empty"><h2>Bir modül seç</h2><p>Yaşam döngüsü, bağımlılıklar, veri politikası ve kapsam ayarlarını yönetmek için soldan bir yerleşik modül seç.</p></section>';

        $notice = $updated
            ? '<div class="mod-notice" role="status">Modül yapılandırması güncellendi.</div>'
            : '';
        $stateOptions = '';
        foreach (['all'=>'Tüm durumlar','enabled'=>'Aktif','disabled'=>'Kapalı','uninstalled'=>'Kaldırılmış'] as $key=>$label) {
            $stateOptions .= '<option value="' . self::escape($key) . '"' . ($state === $key ? ' selected' : '') . '>'
                . self::escape($label) . '</option>';
        }
        $filter = '<form class="mod-filter" method="get" action="' . $action . '">'
            . '<label>Modüllerde ara<input name="q" maxlength="80" value="' . self::escape($search)
            . '" placeholder="Ad, key veya açıklama"></label><label>Durum<select name="state">' . $stateOptions
            . '</select></label><button class="mod-button primary" type="submit">Filtrele</button>'
            . '<a class="mod-button" href="' . $action . '">Filtreyi sıfırla</a></form>';

        return '<section class="module-manager platform-workspace">'
            . (($actor !== null && $authorizer !== null)
                ? AdminPlatformNavHtml::render($basePath, 'modules', $actor, $authorizer)
                : '')
            . '<header class="platform-head"><div><span class="platform-kicker">PLATFORM</span><h1>Forwext modülleri</h1>'
            . '<p>Lifecycle, dependency/conflict graph, veri politikası ve scoped ayarları tek yoğun çalışma alanında yönet.</p></div>'
            . '<span class="platform-badge">' . count($visibleDefinitions) . ' / ' . count($definitions) . ' görünür</span></header>'
            . $overview
            . AdminUxQualityHtml::guidance(
                'Yerleşik modülleri adına, anahtarına, açıklamasına ve durumuna göre filtrele; bağımlılıkları ve etki alanını incele.',
                'Scoped ayarlar post → thread → forum → group → global → güvenli varsayılan sırasıyla çözülür; filtreleme hiçbir state değiştirmez.',
                'Effective değer, dependency/conflict graph ve veri durumu mutasyondan önce görünür.',
                'Setting override kaldırılabilir; uninstall sırasında veriyi koruma seçeneği vardır ve veri silme exact module key onayı ister.',
            )
            . $notice
            . $filter
            . '<div class="mod-shell"><aside class="mod-sidebar" aria-label="Yerleşik modüller">' . $moduleList
            . '</aside><div class="mod-detail">' . $detail . '</div></div></section>';
    }

    /**
     * @param array<string,FirstPartyModuleRecord> $records
     * @param array<string,bool|int|string> $settings
     * @param list<array{id:string,label:string}> $scopeTargets
     * @param list<FirstPartyModuleDefinition> $dependents
     * @param list<FirstPartyModuleDefinition> $conflicts
     */
    private static function detail(
        FirstPartyModuleDefinition $definition,
        FirstPartyModuleRecord $record,
        array $records,
        array $settings,
        array $scopeTargets,
        FirstPartyModuleScope $selectedScope,
        ?string $selectedScopeId,
        int $pendingStorage,
        array $dependents,
        array $conflicts,
        string $action,
        string $csrf,
    ): string {
        $head = '<section class="mod-panel"><div class="mod-head"><div><span class="mod-state state-'
            . self::escape($record->state->value) . '">' . self::escape(self::stateLabel($record->state))
            . '</span><h1>' . self::escape($definition->label) . '</h1><p class="mod-muted">'
            . self::escape($definition->description) . '</p></div><div><small class="mod-muted">Data: '
            . self::escape(self::dataLabel($record->dataState)) . '</small></div></div>'
            . '<div class="mod-grid"><article class="mod-card"><h3>Route kapsamı</h3><p>'
            . self::escape($definition->routePrefixes === [] ? 'Route dışı / dahili entegrasyon' : implode(', ', $definition->routePrefixes))
            . '</p></article><article class="mod-card"><h3>Silme kapsamı</h3><p>'
            . count($definition->purgeTables) . ' tablo · ' . count($definition->storagePathQueries)
            . ' storage kaynağı</p></article><article class="mod-card"><h3>Son değişiklik</h3><p>'
            . self::escape($record->updatedAt?->format('Y-m-d H:i:s') ?? 'Migration varsayılanı')
            . '</p></article></div>'
            . self::lifecycle($definition, $record, $pendingStorage, $action, $csrf)
            . '</section>';

        $graph = '<section class="mod-panel"><h2>Dependency / Conflict Graph</h2><p class="mod-muted">Lifecycle işlemleri backend’de bu graph üzerinden doğrulanır; yalnız buton gizlemeye güvenilmez.</p><div class="mod-graph">'
            . self::graphColumn('Bağımlılıklar', $definition->dependencies, $records)
            . self::graphDefinitionColumn('Bağımlı modüller', $dependents, $records)
            . self::graphDefinitionColumn('Çakışmalar', $conflicts, $records)
            . '</div></section>';

        $settingsHtml = self::settings(
            $definition,
            $record,
            $settings,
            $scopeTargets,
            $selectedScope,
            $selectedScopeId,
            $action,
            $csrf,
        );

        return $head . $graph . $settingsHtml;
    }

    private static function lifecycle(
        FirstPartyModuleDefinition $definition,
        FirstPartyModuleRecord $record,
        int $pendingStorage,
        string $action,
        string $csrf,
    ): string {
        $html = '<div class="mod-actions mod-actions--spaced">';
        if ($record->state === FirstPartyModuleState::Enabled) {
            $html .= self::actionForm($action, $csrf, $definition->key, 'disable', 'Devre dışı bırak');
        } elseif ($record->state === FirstPartyModuleState::Disabled) {
            $html .= self::actionForm($action, $csrf, $definition->key, 'enable', 'Etkinleştir', true);
        } elseif ($record->state === FirstPartyModuleState::Uninstalled
            && $record->dataState !== FirstPartyModuleDataState::PurgePending
        ) {
            $html .= self::actionForm($action, $csrf, $definition->key, 'install', 'Kur', true);
        }
        if ($record->state === FirstPartyModuleState::Uninstalled
            && $record->dataState === FirstPartyModuleDataState::PurgePending
        ) {
            $html .= self::actionForm(
                $action,
                $csrf,
                $definition->key,
                'retry_purge',
                'Storage temizliğini yeniden dene (' . $pendingStorage . ')',
                true,
            );
        }
        $html .= '</div>';

        if ($record->state === FirstPartyModuleState::Disabled) {
            $html .= '<div class="mod-warning mod-warning--spaced"><strong>Uninstall veri politikası</strong>'
                . '<p class="mod-muted">Keep data modülü kaldırır ancak veriyi korur. Delete data kayıtlı modül tablolarını ve scope ayarlarını siler; storage nesneleri güvenli purge kuyruğundan temizlenir. İşlemden önce modül anahtarını birebir yazman gerekir.</p>'
                . '<div class="mod-actions">'
                . self::uninstallForm($action, $csrf, $definition->key, false)
                . self::uninstallForm($action, $csrf, $definition->key, true)
                . '</div></div>';
        }

        return $html;
    }

    private static function settings(
        FirstPartyModuleDefinition $definition,
        FirstPartyModuleRecord $record,
        array $settings,
        array $scopeTargets,
        FirstPartyModuleScope $selectedScope,
        ?string $selectedScopeId,
        string $action,
        string $csrf,
    ): string {
        $supported = [];
        foreach ($definition->settings as $setting) {
            foreach ($setting->scopes as $scope) {
                $supported[$scope->value] = $scope;
            }
        }

        $scopeNav = '<nav class="mod-scope-nav" aria-label="Modül ayar scope">';
        foreach (FirstPartyModuleScope::cases() as $scope) {
            if (!isset($supported[$scope->value])) {
                continue;
            }
            $url = $action . '?module=' . rawurlencode($definition->key)
                . '&scope=' . rawurlencode($scope->value);
            $scopeNav .= '<a href="' . self::escape($url) . '"'
                . ($selectedScope === $scope ? ' aria-current="page"' : '') . '>'
                . self::escape(self::scopeLabel($scope)) . '</a>';
        }
        $scopeNav .= '</nav>';

        $target = '';
        if ($selectedScope->needsTarget()) {
            $options = '';
            foreach ($scopeTargets as $option) {
                $options .= '<option value="' . self::escape($option['id']) . '">'
                    . self::escape($option['label']) . '</option>';
            }
            $target = '<form class="mod-target" method="get" action="' . $action . '">'
                . '<input type="hidden" name="module" value="' . self::escape($definition->key) . '">'
                . '<input type="hidden" name="scope" value="' . self::escape($selectedScope->value) . '">'
                . '<label class="mod-field"><span>Scope target ID</span><input name="scope_id" maxlength="191" required list="module-scope-targets" value="'
                . self::escape($selectedScopeId ?? '') . '" placeholder="Forum / group / thread / post ID"></label>'
                . '<datalist id="module-scope-targets">' . $options . '</datalist>'
                . '<button class="mod-button primary" type="submit">Targetı yükle</button></form>';
        }

        $body = '';
        $targetReady = !$selectedScope->needsTarget() || $selectedScopeId !== null;
        if ($record->state === FirstPartyModuleState::Uninstalled) {
            $body = '<p class="mod-muted">Uninstalled modülün ayarları düzenlenemez. Önce modülü kur.</p>';
        } elseif (!$targetReady) {
            $body = '<p class="mod-muted">Bu scope için ayarları görüntülemek ve değiştirmek üzere geçerli bir target ID seç.</p>';
        } else {
            foreach ($definition->settings as $setting) {
                if (!$setting->supports($selectedScope)) {
                    continue;
                }
                $body .= self::settingRow(
                    $definition,
                    $setting,
                    $settings,
                    $selectedScope,
                    $selectedScopeId,
                    $action,
                    $csrf,
                );
            }
            if ($body === '') {
                $body = '<p class="mod-muted">Bu modül seçilen scope için ayar tanımlamıyor.</p>';
            }
        }

        return '<section class="mod-panel"><h2>Scoped settings</h2><p class="mod-muted">Öncelik post → thread → forum → group → global → güvenli varsayılan şeklindedir. Reset, bu scope override’ını kaldırır ve üst fallback’i yeniden etkinleştirir.</p>'
            . $scopeNav . $target . '<div class="mod-settings-body">' . $body . '</div></section>';
    }

    /**
     * @param array<string,bool|int|string> $settings
     */
    private static function settingRow(
        FirstPartyModuleDefinition $module,
        FirstPartyModuleSettingDefinition $setting,
        array $settings,
        FirstPartyModuleScope $scope,
        ?string $scopeId,
        string $action,
        string $csrf,
    ): string {
        $hasOverride = array_key_exists($setting->key, $settings);
        $value = $hasOverride ? $settings[$setting->key] : $setting->defaultValue;
        $input = self::settingInput($setting, $value);

        $hidden = '<input type="hidden" name="_csrf" value="' . self::escape($csrf) . '">'
            . '<input type="hidden" name="module_key" value="' . self::escape($module->key) . '">'
            . '<input type="hidden" name="setting_key" value="' . self::escape($setting->key) . '">'
            . '<input type="hidden" name="scope" value="' . self::escape($scope->value) . '">'
            . ($scope->needsTarget()
                ? '<input type="hidden" name="scope_id" value="' . self::escape($scopeId ?? '') . '">'
                : '');

        $reset = $hasOverride
            ? '<form method="post" action="' . $action . '">' . $hidden
                . '<input type="hidden" name="action" value="reset_setting">'
                . '<button class="mod-button" type="submit">Override’ı kaldır</button></form>'
            : '';

        return '<article class="mod-setting"><div><h3>' . self::escape($setting->label) . '</h3><p>'
            . self::escape($setting->description) . '</p><small class="mod-muted">'
            . ($hasOverride ? 'Bu scope için override aktif.' : 'Override yok; fallback/default gösteriliyor.')
            . ' · Varsayılan: ' . self::escape(self::displayValue($setting->defaultValue)) . '</small></div>'
            . '<div class="mod-setting-actions"><form method="post" action="' . $action . '">' . $hidden
            . '<input type="hidden" name="action" value="save_setting"><label class="mod-field"><span>Değer</span>'
            . $input . '</label><button class="mod-button primary" type="submit">Kaydet</button></form>'
            . $reset . '</div></article>';
    }

    private static function settingInput(
        FirstPartyModuleSettingDefinition $setting,
        bool|int|string $value,
    ): string {
        if ($setting->type === FirstPartyModuleSettingType::Flag) {
            return '<select name="value"><option value="1"' . ($value === true ? ' selected' : '')
                . '>Açık</option><option value="0"' . ($value === false ? ' selected' : '') . '>Kapalı</option></select>';
        }

        if ($setting->type === FirstPartyModuleSettingType::Integer) {
            return '<input type="number" name="value" required value="' . self::escape((string) $value) . '"'
                . ($setting->minimum !== null ? ' min="' . $setting->minimum . '"' : '')
                . ($setting->maximum !== null ? ' max="' . $setting->maximum . '"' : '') . '>';
        }

        if ($setting->allowedStrings !== []) {
            $options = '';
            foreach ($setting->allowedStrings as $allowed) {
                $options .= '<option value="' . self::escape($allowed) . '"'
                    . ($value === $allowed ? ' selected' : '') . '>' . self::escape($allowed) . '</option>';
            }

            return '<select name="value">' . $options . '</select>';
        }

        return '<input type="text" name="value" maxlength="500" required value="'
            . self::escape((string) $value) . '">';
    }

    /** @param list<string> $keys @param array<string,FirstPartyModuleRecord> $records */
    private static function graphColumn(string $label, array $keys, array $records): string
    {
        $items = [];
        foreach ($keys as $key) {
            $record = $records[$key] ?? null;
            $items[] = '<li><code>' . self::escape($key) . '</code>'
                . ($record !== null ? ' · ' . self::escape(self::stateLabel($record->state)) : '') . '</li>';
        }

        return '<article class="mod-card"><h3>' . self::escape($label) . '</h3>'
            . ($items === [] ? '<p class="mod-muted">Yok</p>' : '<ul>' . implode('', $items) . '</ul>')
            . '</article>';
    }

    /**
     * @param list<FirstPartyModuleDefinition> $definitions
     * @param array<string,FirstPartyModuleRecord> $records
     */
    private static function graphDefinitionColumn(string $label, array $definitions, array $records): string
    {
        return self::graphColumn(
            $label,
            array_map(static fn (FirstPartyModuleDefinition $definition): string => $definition->key, $definitions),
            $records,
        );
    }

    private static function actionForm(
        string $action,
        string $csrf,
        string $moduleKey,
        string $operation,
        string $label,
        bool $primary = false,
    ): string {
        return '<form method="post" action="' . $action . '">'
            . '<input type="hidden" name="_csrf" value="' . self::escape($csrf) . '">'
            . '<input type="hidden" name="action" value="' . self::escape($operation) . '">'
            . '<input type="hidden" name="module_key" value="' . self::escape($moduleKey) . '">'
            . '<button class="mod-button' . ($primary ? ' primary' : '') . '" type="submit">'
            . self::escape($label) . '</button></form>';
    }

    private static function uninstallForm(
        string $action,
        string $csrf,
        string $moduleKey,
        bool $deleteData,
    ): string {
        return '<form method="post" action="' . $action . '">'
            . '<input type="hidden" name="_csrf" value="' . self::escape($csrf) . '">'
            . '<input type="hidden" name="action" value="' . ($deleteData ? 'uninstall_delete' : 'uninstall_keep') . '">'
            . '<input type="hidden" name="module_key" value="' . self::escape($moduleKey) . '">'
            . '<label class="mod-field"><span><code>' . self::escape($moduleKey) . '</code> yaz</span>'
            . '<input class="mod-confirm" name="confirm_key" maxlength="64" required autocomplete="off"></label>'
            . '<button class="mod-button' . ($deleteData ? ' danger' : '') . '" type="submit">'
            . ($deleteData ? 'Uninstall + veriyi sil' : 'Uninstall + veriyi koru') . '</button></form>';
    }

    private static function stateLabel(FirstPartyModuleState $state): string
    {
        return match ($state) {
            FirstPartyModuleState::Enabled => 'Enabled',
            FirstPartyModuleState::Disabled => 'Disabled',
            FirstPartyModuleState::Uninstalled => 'Uninstalled',
        };
    }

    private static function dataLabel(FirstPartyModuleDataState $state): string
    {
        return match ($state) {
            FirstPartyModuleDataState::Retained => 'Retained',
            FirstPartyModuleDataState::PurgePending => 'Purge pending',
            FirstPartyModuleDataState::Purged => 'Purged',
        };
    }

    private static function scopeLabel(FirstPartyModuleScope $scope): string
    {
        return match ($scope) {
            FirstPartyModuleScope::Global => 'Global',
            FirstPartyModuleScope::Forum => 'Forum',
            FirstPartyModuleScope::Group => 'Group',
            FirstPartyModuleScope::Thread => 'Thread',
            FirstPartyModuleScope::Post => 'Post',
        };
    }

    private static function moduleUrl(string $action, string $moduleKey, string $search, string $state): string
    {
        $query = ['module'=>$moduleKey];
        if ($search !== '') {
            $query['q'] = $search;
        }
        if ($state !== 'all') {
            $query['state'] = $state;
        }

        return self::escape($action . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
    }

    private static function displayValue(bool|int|string $value): string
    {
        if (is_bool($value)) {
            return $value ? 'Açık' : 'Kapalı';
        }

        return (string) $value;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
