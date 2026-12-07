<?php

declare(strict_types=1);

namespace Forwext\App\Web\Moderation;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Moderation\Discipline\WarningDefinition;
use Forwext\Core\Routing\BasePath;

final class DisciplineWarningFormHtml
{
    /** @param list<WarningDefinition> $definitions */
    public static function page(array $definitions, BasePath $basePath, ?string $targetUsername): string
    {
        $options = '';
        foreach ($definitions as $definition) {
            if (!$definition->active) {
                continue;
            }
            $options .= '<option value="' . self::e($definition->key) . '">'
                . self::e($definition->label) . ' · ' . $definition->points . ' puan'
                . ($definition->expiryDays === null ? '' : ' · ' . $definition->expiryDays . ' gün')
                . '</option>';
        }

        $disabled = $options === '';
        $content = '<section class="moderation-subpage discovery-page discipline-warning-page">'
            . '<header class="surface-head moderation-subpage-head"><div><span class="forum-eyebrow">FORUM EKİBİ</span>'
            . '<h1>Uyarı ver</h1><p>Konu veya mesaj bağlamından ayrılmadan, yetkili olduğun uyarı işlemini uygula.</p></div>'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend('/')) . '">Foruma dön</a></header>'
            . '<section class="surface-panel moderation-create"><header><h2>Uyarı bilgileri</h2>'
            . '<p>İşlem, seçilen kullanıcıya ve açıklamaya göre kaydedilir.</p></header>'
            . ($disabled ? '<div class="surface-empty"><strong>Etkin uyarı tanımı bulunamadı.</strong>'
                . '<span>Uyarı uygulayabilmek için yönetim ekibinden etkin bir tanım istemelisin.</span></div>'
                : '<form method="post" action="' . self::e($basePath->prepend('/moderation/discipline/actions'))
                    . '" data-moderation-form class="search-form discipline-warning-form">'
                    . '<input type="hidden" name="action_type" value="warning">'
                    . '<input type="hidden" name="reason_code" value="discipline.manual">'
                    . '<label><span>Kullanıcı adı</span><input name="username" maxlength="128" value="'
                    . ($targetUsername === null ? '' : self::e($targetUsername)) . '" required></label>'
                    . '<label><span>Uyarı tanımı</span><select name="warning_definition" required>' . $options . '</select></label>'
                    . '<label class="search-wide"><span>Açıklama</span><textarea name="reason_text" maxlength="2000" rows="5" required></textarea></label>'
                    . '<div class="search-actions"><a class="fx-btn" href="' . self::e($basePath->prepend('/'))
                    . '">Vazgeç</a><button type="submit">Uyarıyı uygula</button></div></form>')
            . '</section><script src="' . self::e($basePath->prepend('/assets/moderation-workspace.js'))
            . '" defer></script></section>';

        return ProfileHtml::page(
            'Uyarı ver',
            $content,
            $basePath,
            breadcrumbs: \Forwext\App\Web\Forum\ForumWorkflowBreadcrumbs::trail('Moderasyon', '/moderation', 'Uyarı ver'),
            authenticated: true,
        );
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
