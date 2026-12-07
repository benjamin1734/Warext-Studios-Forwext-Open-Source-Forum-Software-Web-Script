<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use Forwext\Core\Routing\BasePath;

final class ProfileRoleBannerHtml
{
    /** @param list<array{name:string,kind:string,banner_text:?string,text_color:?string,banner_color:?string,gradient_from:?string,gradient_to:?string,gradient_angle:int,icon:?string,pattern:string,animation:string,show_mobile:bool}> $roles */
    public static function render(array $roles, BasePath $basePath): string
    {
        if ($roles === []) {
            return '';
        }

        $iconGlyphs = [
            'shield' => '◆', 'star' => '✦', 'crown' => '♛',
            'hammer' => '⚒', 'check' => '✓', 'diamond' => '◇',
        ];
        $html = '<div class="profile-role-banners" aria-label="Üye rolleri">';
        foreach ($roles as $role) {
            $styles = [];
            if ($role['text_color'] !== null) {
                $styles[] = '--profile-role-text:' . $role['text_color'];
            }
            if ($role['banner_color'] !== null) {
                $styles[] = '--profile-role-bg:' . $role['banner_color'];
            }
            if ($role['gradient_from'] !== null && $role['gradient_to'] !== null) {
                $styles[] = '--profile-role-gradient-from:' . $role['gradient_from'];
                $styles[] = '--profile-role-gradient-to:' . $role['gradient_to'];
                $styles[] = '--profile-role-gradient-angle:' . $role['gradient_angle'] . 'deg';
            }
            $iconValue = $role['icon'];
            $icon = $iconValue === null
                ? ''
                : (isset($iconGlyphs[$iconValue])
                    ? '<span class="profile-role-banner-icon" aria-hidden="true">' . $iconGlyphs[$iconValue] . '</span>'
                    : (preg_match('#^/uploads/role-icons/[a-f0-9]{32}\\.(?:png|jpe?g|webp)$#D', $iconValue) === 1
                        ? '<img class="profile-role-banner-icon profile-role-banner-image" src="' . ProfileHtml::escape($basePath->prepend($iconValue)) . '" alt="" aria-hidden="true">'
                        : '<span class="profile-role-banner-icon profile-role-banner-icon--custom" aria-hidden="true">'
                            . ProfileHtml::escape($iconValue) . '</span>'));
            $description = $role['banner_text'] === null || $role['banner_text'] === ''
                ? '' : '<span class="profile-role-banner-detail">' . ProfileHtml::escape($role['banner_text']) . '</span>';
            $pattern = in_array($role['pattern'], ['none', 'stripes', 'dots', 'grid', 'diagonal'], true)
                ? $role['pattern'] : 'none';
            $animation = in_array($role['animation'], ['none', 'pulse', 'glow', 'shimmer', 'rainbow'], true)
                ? $role['animation'] : 'none';
            $hasAppearance = $role['text_color'] !== null || $role['banner_color'] !== null
                || ($role['gradient_from'] !== null && $role['gradient_to'] !== null);
            $defaultStaffStyle = $role['kind'] === 'staff' && !$hasAppearance;
            $html .= '<span class="profile-role-banner'
                . ($role['gradient_from'] !== null && $role['gradient_to'] !== null ? ' profile-role-banner--gradient' : '')
                . ($defaultStaffStyle ? ' profile-role-banner--staff-default' : '') . '"'
                . ' data-pattern="' . ProfileHtml::escape($pattern) . '"'
                . ' data-animation="' . ProfileHtml::escape($animation) . '"'
                . ' data-show-mobile="' . ($role['show_mobile'] ? 'true' : 'false') . '"'
                . ($styles === [] ? '' : ' style="' . ProfileHtml::escape(implode(';', $styles)) . '"') . '>'
                . $icon . '<span class="profile-role-banner-name">' . ProfileHtml::escape($role['name']) . '</span>'
                . $description . '</span>';
        }

        return $html . '</div>';
    }
}
