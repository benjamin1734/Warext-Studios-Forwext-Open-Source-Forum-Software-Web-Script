<?php

declare(strict_types=1);

namespace Forwext\Core\Forum\Editor;

final class BbCodeReferenceCatalog
{
    /** @return list<array{tag:string,label:string,example:string,description:string}> */
    public static function all(): array
    {
        return [
            ['tag'=>'b','label'=>'Kalın','example'=>'[b]metin[/b]','description'=>'Metni kalın vurgular.'],
            ['tag'=>'i','label'=>'İtalik','example'=>'[i]metin[/i]','description'=>'Metni italik vurgular.'],
            ['tag'=>'u','label'=>'Altı çizili','example'=>'[u]metin[/u]','description'=>'Metnin altını çizer.'],
            ['tag'=>'s','label'=>'Üstü çizili','example'=>'[s]metin[/s]','description'=>'Metnin üstünü çizer.'],
            ['tag'=>'color','label'=>'Renk','example'=>'[color=#35a56b]metin[/color]','description'=>'Metne güvenli HEX renk uygular.'],
            ['tag'=>'size','label'=>'Boyut','example'=>'[size=5]metin[/size]','description'=>'Metin boyutunu 1–7 aralığında ayarlar.'],
            ['tag'=>'font','label'=>'Yazı tipi','example'=>'[font=Georgia]metin[/font]','description'=>'İzin verilen yazı tiplerinden birini uygular.'],
            ['tag'=>'align','label'=>'Hizalama','example'=>'[align=center]metin[/align]','description'=>'Paragrafı sola, ortaya, sağa veya iki yana hizalar.'],
            ['tag'=>'quote','label'=>'Alıntı','example'=>'[quote=Kullanıcı]metin[/quote]','description'=>'Kaynak etiketiyle alıntı bloğu oluşturur.'],
            ['tag'=>'list','label'=>'Liste','example'=>"[list]\n[*]Birinci öğe\n[*]İkinci öğe\n[/list]",'description'=>'Madde işaretli veya numaralı liste oluşturur.'],
            ['tag'=>'url','label'=>'Bağlantı','example'=>'[url=https://example.com]bağlantı[/url]','description'=>'Güvenli bağlantı politikası üzerinden URL oluşturur.'],
            ['tag'=>'email','label'=>'E-posta','example'=>'[email=uye@example.com]Üyeye yaz[/email]','description'=>'Doğrulanmış e-posta adresine mailto bağlantısı oluşturur.'],
            ['tag'=>'user','label'=>'Üye profili','example'=>'[USER=uye-kimligi]Kullanıcı adı[/USER]','description'=>'Üye kimliği çözümlenebiliyorsa güvenli profil bağlantısı oluşturur.'],
            ['tag'=>'img','label'=>'Görsel','example'=>'[img]https://example.com/gorsel.png[/img]','description'=>'HTTPS görsel bağlantısını içerikte gösterir.'],
            ['tag'=>'media','label'=>'Medya','example'=>'[MEDIA=youtube]video-kimligi[/MEDIA]','description'=>'Onaylı YouTube ve Vimeo videolarını gizlilik korumalı oynatıcıda gösterir.'],
            ['tag'=>'code','label'=>'Kod','example'=>'[code]echo "Merhaba";[/code]','description'=>'İçeriği kod bloğu olarak gösterir.'],
            ['tag'=>'icode','label'=>'Satır içi kod','example'=>'[icode]değişken[/icode]','description'=>'Kısa kodu satır içinde biçimlendirir.'],
            ['tag'=>'spoiler','label'=>'Spoiler','example'=>'[spoiler]Gizli içerik[/spoiler]','description'=>'İçeriği kullanıcı isteyince açılan blokta gösterir.'],
            ['tag'=>'ispoiler','label'=>'Satır içi spoiler','example'=>'[ispoiler]Gizli sözcük[/ispoiler]','description'=>'Satır içindeki gizli metni açılır biçimde gösterir.'],
            ['tag'=>'indent','label'=>'Girinti','example'=>'[indent=2]Girintili içerik[/indent]','description'=>'İçeriği kontrollü seviyede girintiler.'],
            ['tag'=>'heading','label'=>'Başlık','example'=>'[HEADING=2]Alt başlık[/HEADING]','description'=>'İçeriği 1–3 seviyesinde semantik başlık olarak gösterir.'],
            ['tag'=>'table','label'=>'Tablo','example'=>"[TABLE]\n[TR][TH]Başlık[/TH][/TR]\n[TR][TD]İçerik[/TD][/TR]\n[/TABLE]",'description'=>'Kaydırılabilir satır ve hücrelerden oluşan tablo gösterir.'],
            ['tag'=>'plain','label'=>'Düz metin','example'=>'[PLAIN][B]etiket yazısı[/B][/PLAIN]','description'=>'İçerideki BBCode söz dizimini düz metin gösterir.'],
            ['tag'=>'attach','label'=>'Ek dosya','example'=>'[ATTACH=full]32-karakterli-ek-kimliği[/ATTACH]','description'=>'Ek dosya görüntüleme rotasına yetki kontrollü bağlantı verir.'],
            ['tag'=>'hr','label'=>'Ayırıcı','example'=>'[hr]','description'=>'İçerik arasına ayırıcı çizgi ekler.'],
            ['tag'=>'mention','label'=>'Bahsetme','example'=>'[mention=<kullanıcı-id>]','description'=>'Geçerli kullanıcı kimliği için mention üretir.'],
            ['tag'=>'emoji','label'=>'Emoji','example'=>'[emoji=smile]','description'=>'Forwext emoji kataloğundan bir emoji gösterir.'],
            ['tag'=>'embed','label'=>'Gömme','example'=>'[embed]https://example.com[/embed]','description'=>'İzin verilen sağlayıcılar için güvenli gömme çıktısı üretir.'],
        ];
    }
}
