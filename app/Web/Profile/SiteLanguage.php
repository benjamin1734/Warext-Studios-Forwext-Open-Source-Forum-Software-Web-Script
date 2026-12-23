<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use Forwext\Core\Http\Cookie\ResponseCookie;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\I18n\Translator;

final class SiteLanguage
{
    public const COOKIE = 'forwext_language';

    private static ?Translator $translator = null;

    /** @var array<string,string>|null */
    private static ?array $combinedCache = null;

    private static function translator(): Translator
    {
        return self::$translator ??= new Translator(dirname(__DIR__, 3) . '/resources/lang', 'tr');
    }

    public static function countLabel(string $key, int $count, ?string $language = null): string
    {
        return self::translator()->plural('counts', $key, $count, locale: $language ?? self::currentFromGlobals());
    }
    /** @return array<string,string> */
    private static function uiTranslations(): array
    {
        return self::translator()->catalog('en', 'ui');
    }

    /** @return array<string,string> */
    private static function translations(): array
    {
        return self::$combinedCache ??= (self::translator()->catalog('en', 'ui') + self::translator()->catalog('en', 'titles'));
    }

    private const BROWSER_KEYS = [
        'İçerik byte sınırını aşıyor.',
        'İçerik karakter sınırını aşıyor.',
        'İçerik minimum karakter sınırının altında.',
        'İçerik kelime sınırını aşıyor.',
        'İçerik minimum kelime sınırının altında.',
        'İçerik sınırları karşılanmıyor.',
        'Geri alınacak değişiklik yok.',
        'Yinelenecek değişiklik yok.',
        'Değişiklik geri alındı.',
        'Değişiklik yinelendi.',
        'Geçerli mesaj kimliği bulunamadı.',
        'Link önizlemesi hazırlanıyor…',
        'Link önizlemesi oluşturulamadı.',
        'Link önizlemesi hazır.',
        'Link önizlemesi isteği başarısız oldu.',
        'Öneri uygulandı. Denetimi yeniden çalıştırabilirsin.',
        'Yazım denetimi için metin gerekli.',
        'Yazım denetleniyor…',
        'Yazım denetimi isteği başarısız oldu.',

        ' yazım önerisi bulundu.', '${username} üye kartı', 'Alıntı eklendi.', 'Alıntı hazırlanıyor…',
        'Alıntı isteği başarısız oldu.', 'Alıntılanacak mesaj kimliği', 'Arama sonucu açıklaması burada görünür.',
        'Arka plan adresi önizlemeye yüklendi.', 'Bağlantı', 'Bağlantı ekle', 'Bağlantı önizlemesi',
        "Başlık 1\tBaşlık 2\nHücre 1\tHücre 2", 'Başlık düzeyi', 'Başlık ekle', 'Bildirimler',
        'Bildirimler, ${count} okunmamış', 'Biçimlendirme temizlendi.',
        'Bu hesap için görüntülenebilir yönetim bölümü yok. Erişim izinlerini kontrol et.',
        'Bu profil artık görüntülenemiyor.', 'Büyük', 'Büyük başlık', 'Değişiklikleri geri al', 'E-posta adresi',
        'E-posta bağlantısı', 'Ek yönetim bölümü bulunamadı. Görüntüleme iznin olan temel bağlantılar kullanılabilir.',
        'En büyük', 'Form şu anda panel içinde açılamadı. Formu yeni sekmede açabilirsin.', 'Formu yeni sekmede aç',
        'Geçerli mesaj kimliği bulunamadı.', 'Geçersiz bağlantı.', 'Görsel ekle',
        'HTTPS adresi', 'HTTPS görsel adresi', 'HTTPS veya site içi adres', 'Kalıtsın', 'Kaydedilmemiş değişiklikler',
        'Konu görüntüleyenleri şu anda yenilenemiyor.', 'Kullanıcı adı', 'Kullanıcı adını yaz', 'Kullanıcı etiketle',
        'Küçük', 'Küçük başlık', 'Logo adresi önizlemeye yüklendi.',
        'Menü güncellenemedi. Görüntüleme iznin olan yönetim bağlantıları kullanılabilir.', 'Mesaj alıntılanamıyor.',
        'Mesaj kimliği', 'Mesajı alıntıla', 'Metin denetim sırasında değişti; tekrar çalıştır.',
        'Mevcut yüklenmiş logo korunuyor.', 'Normal', 'Orta', 'Orta başlık', 'Ortala', 'Paragraf hizası', 'Sağa',
        'Sola', 'Varsayılan Forwext logosu kullanılacak.', 'Video adresi veya kimliği', 'Video bağlantısını veya kimliğini gir',
        'Yazı boyutu', 'Yazı tipi', 'Yazım denetimi isteği başarısız oldu.', 'Yazım denetimi için yetkin yok.',
        'Yazım denetimi tamamlanamadı.', 'Yazım denetimi tamamlandı; öneri yok.', 'Yönetim',
        'Yönetim menüsü yüklenemedi. Oturum veya erişim iznini kontrol et.', 'Yüklenen arka plan önizlemesi hazır.',
        'Yüklenmiş arka plan kaydedildiğinde kaldırılacak.', 'ad@ornek.com', 'https://ornek.com',
        'https://ornek.com veya /sayfa', 'https://ornek.com/gorsel.png', 'Çevrimiçi durumun doğrulanamadı. Sayfayı yenileyip tekrar dene.',
        'Çevrimiçi durumuna şu anda ulaşılamıyor. Biraz sonra yeniden dene.',
        'Çevrimiçi üye listesi şu anda yenilenemiyor. Biraz sonra yeniden dene.', 'Çevrimiçi görünürlüğün “Gizli”; bu nedenle listede görünmüyorsun.',
        'Çok büyük', 'Çok küçük', 'Önizleme hazır.', 'Önizleme hazır; içerik limitleri karşılanmıyor.',
        'Önizleme hazırlanıyor…', 'Önizleme isteği başarısız oldu.', 'Önizleme oluşturulamadı.',
        'Üye bilgileri için oturumunu yenilemen gerekiyor.', 'Üye bilgileri şu anda yüklenemedi. Biraz sonra yeniden deneyebilirsin.',
        'Üye bilgileri yükleniyor…', 'Üye bilgileri yeniden yükleniyor…', 'Üye rolleri', 'İki yana', 'İzin ver', 'Şu anda çevrimiçi',
        '${count} dosya yükleniyor…', '${complete}/${total} dosya hazır.', '${count} dosya gönderime hazır.',
        ' dosya yükleniyor…', ' dosya hazır.', ' dosya gönderime hazır.', '${count} yazım önerisi bulundu.',
        'Slayt ${index + 1}’i göster', 'Slayt ${index + 1}\'i göster', 'Dosya ${size} MB sınırını aşıyor.',
        '${removed} etiketi kaldırıldı.', '${tag} etiketi kaldırıldı.', '${tag} etiketini kaldır', '${count} yerleşim · ${device}',
        'Arka plan adresi HTTPS olmalı veya geçerli bir yükleme yolu kullanmalı.', 'Arka plan seçilmedi; mevcut ayar korunur.',
        '${visibleTotal} / ${rows.length} izin gösteriliyor', 'Akış adresi geçersiz.',
        'Akış adresi kopyalandı. Bunu RSS veya Atom okuyucuna ekleyebilirsin.', 'Alıntı hızlı yanıta eklendi.',
        'Alıntıyı ekle', 'Aşağı', 'Bağlantı kopyalandı.', 'Beğen', 'Bildirimi aç', 'Bildirimlerimi gör',
        'Biçimlendirme eklendi.', 'Bu dosya bir görsel olarak okunamadı. Başka bir dosya seç.',
        'Bu forumda dosya yükleme iznin yok.', 'Bu forumdaki taslağı kaydedip seçtiğin foruma geçelim mi? Ek dosyaları yeniden seçmen gerekir.',
        'Bu tarayıcı passkey doğrulamasını desteklemiyor. Başka bir MFA yöntemi kullan.',
        'Bu tarayıcı passkey oluşturmayı desteklemiyor. TOTP yöntemini kullan.', 'BİLDİRİM ALINDI',
        'Dosya formdan çıkarıldı; geçici yükleme otomatik temizlenecek.',
        'Dosya türü, boyutu veya kota sınırı nedeniyle reddedildi.', 'Dosya yüklemesi tamamlanmadan form gönderilemez.',
        'Dosya yüklenemedi. Tekrar deneyebilirsin.', 'Emoji önizlemesi hazır.', 'Geçerli bir e-posta adresi gir.',
        'Geçerli bir kullanıcı adı gir.', 'Geçerli bir video adresi veya kimliği gir.', 'Gönderi boş olamaz.',
        'Gönderi paylaşılamadı.', 'Gönderi paylaşıldı.', 'Görsel adresi HTTPS kullanmalı.',
        'Görsel önizlemesi yüklenemedi. Adresi veya dosyayı kontrol et.', 'Görünürlük ayarını aç', 'Görünürlük güncellendi.',
        'Görünürlük güncellenemedi.', 'HTTPS bağlantısı gir.', 'HTTPS bağlantısı veya / ile başlayan site içi adres gir.',
        'Hata bildirim formu yükleniyor…', 'Hata bildirimin başarıyla gönderildi', 'Hazırlanmış dosya',
        'Henüz konuşma yok.', 'Hızlı yanıt editörü kullanılamıyor.', 'JPEG, PNG veya WebP biçiminde bir görsel seç.',
        'Kaldır', 'Kaydedilmedi · önizleme anında güncelleniyor', 'Kayıt kimliği', 'Kontrol paneline dön',
        'Kontrol panelini aç', 'Kopyalama engellendi. Adres çubuğundaki bağlantıyı kopyalayabilirsiniz.',
        'Kopyalama engellendi. Mesaj numarasındaki bağlantıyı kullanın.', 'Kopyalanamadı. Sunucu adresini seçip kopyalayabilirsin.',
        'Kullanıcı araması başarısız oldu.', 'Kullanıcı aranıyor…', 'Kullanıcı bulunamadı.', 'Kullanıcı takip ediliyor.',
        'Kullanıcı yok sayılıyor.', 'Kızgın', 'Logo adresi HTTPS olmalı.', 'Logo önizlemesi yüklenemedi; kayıtlı logo korunur.',
        'Mesaj alıntılanamadı.', 'Moderasyon işlemi tamamlanamadı. Sayfayı yenileyip tekrar deneyin.',
        'Passkey doğrulaması başlatılıyor…', 'Passkey doğrulaması iptal edildi veya zaman aşımına uğradı.',
        'Passkey doğrulaması tamamlanamadı. Yeniden deneyebilir veya başka bir MFA yöntemi kullanabilirsin.',
        'Passkey doğrulandı. Oturum tamamlanıyor…', 'Passkey oluşturma başlatılıyor…',
        'Passkey oluşturma iptal edildi veya zaman aşımına uğradı.',
        'Passkey oluşturulamadı. Yeniden deneyebilir veya TOTP yöntemini kullanabilirsin.',
        'Passkey oluşturuldu. Kurulum tamamlanıyor…', 'Profil bulunamadı', 'Profili görüntüle',
        'Rapor gönderilemedi. Lütfen sayfayı yenileyip tekrar deneyin.', 'Rol adı', 'Route koşulu',
        'Sayfa bağlantısı kopyalandı.', 'Seçilen görselin önizlemesi', 'Sunucu adresi kopyalandı.', 'Takibi bırak',
        'Takip bırakıldı.', 'Takip durumu güncellenemedi.', 'Takip etmek için önce yok saymayı kaldır.',
        'Tepki kaldırılamadı.', 'Tepkiler yüklenemedi.', 'Tepkin kaldırıldı.', 'Yer imi kaldırılamadı.', 'Yer imi kaldırıldı.',
        'Yok sayma durumu güncellenemedi.', 'Yok sayma kaldırıldı.', 'Yok saymayı kaldır', 'Yorum boş olamaz.',
        'Yorum gönderildi.', 'Yorum gönderilemedi.', 'Yukarı',
        'Yönetim ekibi bildirimi inceleyecek. Durumunu daha sonra bildirimler sayfasından takip edebilirsin.',
        'Yüklenen logo önizlemesi hazır.', 'Yükleniyor…', 'Çoğalt', 'Çıkar',
        'Önizleme hazır. Fotoğrafı kaydetmek için Yükle’ye bas.', 'Önizleme için geçerli bir HTTPS adresi gir.',
        'Önizleme şu anda kullanılamıyor.', 'Önizlemeyi aç', 'Üye', 'Üye kartı açılamadı', 'Üzgün', 'önizleme hazır',
        'İptal', 'Şu anda bu konuyu görüntüleyen yok.', 'Şu anda bu konuyu görüntülüyor',
        'Şu anda görünür çevrimiçi üye bulunmuyor.',
    ];

    public static function current(Request $request): string
    {
        $requested = $request->query()['lang'] ?? null;
        if (is_string($requested) && in_array($requested, ['tr', 'en'], true)) {
            return $requested;
        }
        return $request->cookie(self::COOKIE) === 'en' ? 'en' : 'tr';
    }

    public static function currentFromGlobals(): string
    {
        $requested = $_GET['lang'] ?? null;
        if (is_string($requested) && in_array($requested, ['tr', 'en'], true)) return $requested;
        return ($_COOKIE[self::COOKIE] ?? '') === 'en' ? 'en' : 'tr';
    }

    public static function title(string $title, string $language): string
    {
        if ($language !== 'en') return $title;
        $translations = self::translations();
        if (isset($translations[$title])) return $translations[$title];
        foreach ($translations as $turkish => $english) {
            if (str_starts_with($title, $turkish . ' · ')) {
                return $english . substr($title, strlen($turkish));
            }
        }
        return $title;
    }

    public static function navigation(string $label, string $language): string
    {
        if ($language !== 'en') return $label;
        $translations = self::translations();
        return $translations[$label] ?? $label;
    }

    public static function translateHtml(string $html, string $language): string
    {
        if ($language !== 'en' || $html === '') return $html;

        $translations = self::translations();
        $translateValue = static function (string $value) use ($translations): ?string {
            if (array_key_exists($value, $translations)) return $translations[$value];
            foreach ($translations as $source => $target) {
                if (!str_contains($source, '${')) continue;
                $parts = preg_split('/(\$\{[^}]+\})/', $source, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
                if (!is_array($parts)) continue;
                $pattern = '';
                $captureNames = [];
                foreach ($parts as $part) {
                    if (preg_match('/^\$\{([^}]+)\}$/', $part, $placeholder)) {
                        $pattern .= '(.+?)';
                        $captureNames[] = $placeholder[1];
                    } else {
                        $pattern .= preg_quote($part, '/');
                    }
                }
                if (!preg_match('/^' . $pattern . '$/u', $value, $matches) || count($matches) !== count($captureNames) + 1) continue;
                $values = [];
                foreach ($captureNames as $index => $name) $values[$name] = $matches[$index + 1];
                $translated = preg_replace_callback('/\$\{([^}]+)\}/', static fn (array $placeholder): string => $values[$placeholder[1]] ?? $placeholder[0], $target) ?? $target;
                return $translated;
            }
            return null;
        };
        $tokens = preg_split('/(<!--.*?-->|<![^>]*>|<[^>]*>|[^<]+)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if (!is_array($tokens)) return $html;

        $protectedClasses = [
            'thread-post-body', 'thread-post-content', 'fx-rich-text', 'profile-wall-body',
            'member-hovercard-about', 'member-hovercard-signature', 'profile-overview-about',
            'profile-signature', 'group-description', 'group-about', 'group-event-description',
            'group-discussion-content', 'market-detail-content', 'market-seller-about',
            'market-card-body', 'portfolio-project-content', 'minecraft-server-about',
            'minecraft-server-about-copy', 'giveaway-description', 'profile-about',
            'forum-last-content', 'forum-recent-content', 'thread-title', 'forum-thread-title',
            'member-name', 'username', 'thread-post-author-name', 'profile-content-row',
            'server-directory-card-content', 'server-name', 'market-card-title',
            'portfolio-project-title', 'group-card-title', 'giveaway-card-title', 'store-user-content',
        ];
        $stack = [];
        $protectedDepth = 0;
        $output = '';
        $void = ['area'=>true,'base'=>true,'br'=>true,'col'=>true,'embed'=>true,'hr'=>true,'img'=>true,'input'=>true,'link'=>true,'meta'=>true,'param'=>true,'source'=>true,'track'=>true,'wbr'=>true];
        foreach ($tokens as $token) {
            if ($token === '' || $token[0] !== '<' || str_starts_with($token, '<!')) {
                if ($protectedDepth === 0) {
                    $decoded = html_entity_decode($token, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $trimmed = trim($decoded);
                    $translated = $translateValue($trimmed);
                    if ($translated !== null) {
                        $leading = substr($token, 0, strlen($token) - strlen(ltrim($token)));
                        $trailing = substr($token, strlen(rtrim($token)));
                        $replacement = htmlspecialchars($translated, ENT_NOQUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
                        $token = $leading . $replacement . $trailing;
                    }
                }
                $output .= $token;
                continue;
            }

            if (preg_match('/^<\s*\/\s*([a-z][a-z0-9:-]*)/i', $token, $close)) {
                $tagName = strtolower($close[1]);
                for ($i = count($stack) - 1; $i >= 0; $i--) {
                    $entry = $stack[$i];
                    array_pop($stack);
                    if ($entry['protected']) $protectedDepth--;
                    if ($entry['tag'] === $tagName) break;
                }
                $output .= $token;
                continue;
            }

            if (preg_match('/^<\s*([a-z][a-z0-9:-]*)/i', $token, $open)) {
                $tagName = strtolower($open[1]);
                $isProtected = $protectedDepth > 0 || in_array($tagName, ['script','style','textarea','pre','code','blockquote'], true);
                if (preg_match('/\bclass\s*=\s*(["\'])(.*?)\1/is', $token, $classMatch)) {
                    $classes = preg_split('/\s+/', trim($classMatch[2])) ?: [];
                    if (array_intersect($protectedClasses, $classes) !== []) $isProtected = true;
                }
                if (!$isProtected) {
                    $token = preg_replace_callback('/\b(aria-label|placeholder|title|alt)\s*=\s*(["\'])(.*?)\2/is', static function (array $match) use ($translateValue): string {
                        $value = html_entity_decode($match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        $translated = $translateValue($value) ?? $value;
                        return $match[1] . '=' . $match[2] . htmlspecialchars($translated, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8') . $match[2];
                    }, $token) ?? $token;
                }
                $output .= $token;
                if (!isset($void[$tagName]) && !str_ends_with(rtrim($token), '/>')) {
                    $stack[] = ['tag'=>$tagName,'protected'=>$isProtected];
                    if ($isProtected) $protectedDepth++;
                }
                continue;
            }
            $output .= $token;
        }
        return $output;
    }

    /** @return array<string,string> */
    public static function browserCatalog(string $language): array
    {
        if ($language !== 'en') return [];
        $all = self::translations();
        return array_intersect_key($all, array_fill_keys(self::BROWSER_KEYS, true));
    }

    public static function apply(Response $response, Request $request, string $language, string $basePath): Response
    {
        $requested = $request->query()['lang'] ?? null;
        if (in_array($requested, ['tr', 'en'], true) && $request->method() === HttpMethod::Get) {
            $response = $response->withCookie(new ResponseCookie(
                self::COOKIE, $language, maxAge: 60 * 60 * 24 * 365, path: $basePath === '' ? '/' : $basePath . '/',
                secure: self::isHttps($request),
            ));
            $response = $response->withHeader('Cache-Control', 'private, no-store');
        }
        if ($language === 'en') {
            $location = $response->headers()->first('Location');
            if (is_string($location) && str_starts_with($location, '/') && !str_starts_with($location, '//')) {
                $response = $response->withHeader('Location', self::withLanguageParameter($location));
            }
        }
        if ($language === 'en' && str_contains(strtolower((string) ($response->headers()->first('Content-Type') ?? '')), 'text/html')) {
            $response = new Response(
                self::persistLanguageInNavigation(self::translateHtml($response->body(), 'en'), 'en'),
                $response->status(),
                $response->headers(),
            );
        }
        return $response;
    }

    public static function languageUrl(string $uri, string $basePath, string $language): string
    {
        $path = parse_url($uri, PHP_URL_PATH);
        $query = parse_url($uri, PHP_URL_QUERY);
        if (!is_string($path) || $path === '') $path = '/';
        if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) $path = substr($path, strlen($basePath)) ?: '/';
        $params = [];
        if (is_string($query)) parse_str($query, $params);
        $params['lang'] = $language;
        return ($basePath === '' ? '' : $basePath) . $path . '?' . http_build_query($params);
    }

    /** Carry the selected language through internal navigation even when the browser rejects cookies on local HTTP. */
    private static function persistLanguageInNavigation(string $html, string $language): string
    {
        if ($language !== 'en') return $html;

        return preg_replace_callback(
            '/<(a|form)\b[^>]*>/is',
            static fn (array $tag): string => preg_replace_callback(
                '/\b(href|action)=("|\')(.*?)\2/is',
                static function (array $match): string {
                    $value = html_entity_decode($match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if ($value === '' || str_starts_with($value, '#')
                        || preg_match('/^(?:[a-z][a-z0-9+.-]*:|\/\/)/i', $value) === 1) {
                        return $match[0];
                    }
                    $updated = self::withLanguageParameter($value);
                    return $match[1] . '=' . $match[2]
                        . htmlspecialchars($updated, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8')
                        . $match[2];
                },
                $tag[0],
            ) ?? $tag[0],
            $html,
        ) ?? $html;
    }

    private static function withLanguageParameter(string $uri): string
    {
        $parts = parse_url($uri);
        if (!is_array($parts) || !isset($parts['path'])) return $uri;
        parse_str((string) ($parts['query'] ?? ''), $query);
        if (($query['lang'] ?? null) === 'tr') return $uri;
        $query['lang'] = 'en';
        $updated = $parts['path'] . '?' . http_build_query($query);
        if (isset($parts['fragment'])) $updated .= '#' . $parts['fragment'];
        return $updated;
    }

    private static function isHttps(Request $request): bool
    {
        $server = $request->server();
        return ($server['HTTPS'] ?? null) === 'on'
            || (($server['SERVER_PORT'] ?? null) === '443')
            || strtolower((string) ($request->headers()->first('x-forwarded-proto') ?? '')) === 'https';
    }
}
