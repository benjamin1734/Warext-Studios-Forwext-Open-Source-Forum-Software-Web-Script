<?php

declare(strict_types=1);

namespace Forwext\App\Web\Support;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\SiteLanguage;
use Forwext\App\Web\Forum\ForumCommunityHeroHtml;
use Forwext\App\Web\Forum\ForumWorkflowBreadcrumbs;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Support\Ticket\SupportTicket;

final class MyTicketsHtml
{
    /** @param list<SupportTicket> $tickets */
    public static function page(array $tickets, BasePath $basePath): string
    {
        $hero = ForumCommunityHeroHtml::render(
            $basePath,
            'Destek taleplerim',
            'Kendi hesabınla oluşturduğun taleplerin durumunu ve yönetim ekibinin yanıtlarını takip et.',
            [],
            true,
            '<a class="fx-btn fx-btn--primary" href="' . self::e($basePath->prepend('/support/new')) . '">Yeni talep</a>',
            [['eyebrow'=>'YARDIM MERKEZİ','title'=>'Destek taleplerim','intro'=>'Taleplerini ve yönetim ekibinin yanıtlarını tek yerde takip et.']],
        );
        $body=$hero.'<section class="support-tickets discovery-page"><section class="surface-panel support-ticket-panel"><div class="support-ticket-list">';
        if($tickets===[]){
            $body.='<div class="surface-empty">Henüz destek talebin yok.</div></div></section></section>';
            return ProfileHtml::page('Taleplerim',$body,$basePath,breadcrumbs:ForumWorkflowBreadcrumbs::trail('Yardım Merkezi','/help','Destek taleplerim'),authenticated:true);
        }

        foreach($tickets as $ticket){
            $href=$basePath->prepend('/support/tickets/'.rawurlencode($ticket->ticketId->value()));
            $language = SiteLanguage::currentFromGlobals();
            $statusLabel = SiteLanguage::navigation($ticket->status->label(), $language);
            $priorityLabel = SiteLanguage::navigation($ticket->priority->label(), $language);
            $body.='<a class="support-ticket-row" href="'.self::e($href).'"><div>'
                .'<span class="support-ticket-meta">'.self::e($ticket->categoryKey).' · '.self::e($statusLabel)
                .' · '.self::e($priorityLabel).'</span>'
                .'<strong>'.self::e($ticket->subject).'</strong>'
                .'<small>Güncellendi · '.self::e($ticket->updatedAt->format('Y-m-d H:i')).'</small></div>'
                .'<span aria-hidden="true">→</span></a>';
        }
        $body.='</div></section></section>';

        return ProfileHtml::page('Taleplerim',$body,$basePath,breadcrumbs:ForumWorkflowBreadcrumbs::trail('Yardım Merkezi','/help','Destek taleplerim'),authenticated:true);
    }

    private static function e(string $value):string { return ProfileHtml::escape($value); }
}
