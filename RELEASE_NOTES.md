# Forwext 1.0.902

## Fixes

- Browser regression checks now wait for the page loader to finish after reload before interacting with forum categories.
- Collapsed forum categories keep their child rows hidden across responsive layouts.

---

# Forwext 1.0.901

## Fixes

- Collapsed forum categories now explicitly hide their rows, keeping the disclosure state consistent in mobile browsers.

# Forwext 1.0.900

## Kurulum kurtarma ve nitelendirme düzeltmeleri
- Migration’ları tamamlanmış fakat ilk tema tohumu eksik kalmış kurulumlar, seçilen temayı kurulum kurtarmasında da güvenli biçimde oluşturur.
- Destek talebi XSS regresyon testi, güncel ortak topluluk hero tasarımını doğrular.
- Kurulum smoke kontrolü, ana sayfanın ortak slider yapısını doğrular.
- Upgrade smoke kontrolü, yayın migration’ını ve doğrulama drift’i onarımını ikinci geçişteki idempotency ile birlikte sınar.
- Chromium smoke kontrolü, kurulumun gerçek temel yolunda mobil menü betiğini doğrular.
- Önceki 1.0.899 izin matrisi/migration düzeltmeleri ve 1.0.898 arayüz çalışmaları dahildir.
- Update paketi 1.0.898 sürümünden yükseltir.

## Installation recovery and qualification fixes
- Recovery now safely seeds the selected initial theme when migrations are already present but no published theme exists, while preserving published themes.
- The support ticket XSS regression test now checks the shared public community hero.
- The install smoke check now validates the homepage's shared carousel markup.
- The upgrade smoke check validates the release migration and idempotent recovery of schema drift across the first and second passes.
- Chromium smoke validates the mobile navigation script under the application's configured base path.
- Includes the permission-matrix and migration fixes from 1.0.899 and interface improvements from 1.0.898.
- The update package upgrades from 1.0.898.

---

# Forwext 1.0.899

## Kurulum doğrulaması ve release düzeltmeleri
- MariaDB/MySQL migration smoke denetimi artık ikinci geçişte yeniden uygulanan migration kimliklerini hata çıktısında gösterir; idempotency hatasını kök migration’a kadar izlemek mümkün.
- Reaksiyon migration sözleşmesi yedi türü (olumlu, nötr ve olumsuz) doğrular; forum metadata sorgu beklentisi güncel şemayla eşleşir.
- Browser nitelendirme akışının eksik `browser:thread-share` komutu eklendi.
- Marketplace ilan verme yerleşimi ve mobil hesap menüsü iyileştirmeleri 1.0.898’den devralındı.
- Update paketi 1.0.898 sürümünden yükseltir.

## Migration verification and release fixes
- The MariaDB/MySQL migration smoke check reports migration IDs reapplied on its second pass, exposing the exact source of idempotency failures.
- Failed pre-pass migration contracts are included with their verification diagnostics.
- Added a forward-only migration that restores moderator, support-ticket and appeal-review permission boundaries after installer-owner grants.
- Updated reaction migration contracts to verify all seven positive, neutral and negative reactions, and aligned forum metadata query expectations with the current schema.
- Added the missing `browser:thread-share` command used by browser qualification.
- Carries forward Marketplace listing placement and mobile account menu improvements from 1.0.898.
- The update package upgrades from 1.0.898.

---

# Forwext 1.0.898

## Kurulum güvenilirliği ve arayüz düzeltmeleri
- Kurulum migration’ları tarih tabanlı kimliğe göre sıralanır; sosyal etkileşim ve Site Sahibi rol onarımları gibi bağımlı adımların yanlış sırada çalışması önlenir.
- Marketplace’teki “İlan ver” eylemi arama panelinin üstüne taşındı.
- Mobil hesap menüsündeki alan kullanımı iyileştirildi ve gereksiz iç kaydırma azaltıldı.
- Update paketi doğrudan 1.0.897 kurulumlarından yükseltir.

## Kurulum reliability and interface fixes
- Installation migrations now run in timestamp order, preventing prerequisite-dependent steps such as social interactions and Site Owner role repairs from running out of order.
- Moved the Marketplace “Create listing” action above the search panel.
- Improved mobile account menu spacing and reduced unnecessary inner scrolling.
- The update package upgrades directly from 1.0.897.

---

# Forwext 1.0.897

## Kurulum güvenilirliği ve ortak sistemler
- Kurulumdan önce korumalı Site Sahibi rolünü düzelten yeni idempotent migration eklendi; tekrar kurulum/upsert sırasında rolün yetki türü, korunması ve önceliği kaybolmuyor.
- Giriş yapan kullanıcılar Hesap Merkezi'nden sınırlandırılmış JSON hesap verisi dışa aktarımı indirebilir. Kimlik doğrulama sırları ve ikili dosyalar hariç tutulur.
- API v1 için mesaj tepkisi ekleme ve kaldırma uçları eklendi. `posts.write` API kapsamı ve içerik izinleri uygulanır.
- Bakım modu, yetkisiz ziyaretçileri Türkçe/İngilizce bakım ekranına yönlendirir; bakım yetkisi olan yönetici ve gerekli operasyonel uçlar çalışmaya devam eder.
- Üye sıralaması, `mbstring` uzantısı bulunmayan paylaşımlı hosting ortamlarında da profil baş harfini üretebilir.

## Açık kalan büyük işler
- Hesap silme akışı, Web Push, forum içe aktarıcıları ve e-posta digest/yanıt akışları bu sürümün kapsamına dahil değildir.

---

# Forwext 1.0.896

## Arayüz tutarlılığı ve erişilebilirlik
- Açık renkli genel arayüzde yerel tarayıcı kontrollerinin koyu görünmesine neden olan sabit `color-scheme: dark` değeri `light` olarak düzeltildi.
- Genel sayfalardaki ortak slider kontrolleri tek bir hizalama ve tıklama hedefi ölçüsünde toplandı; klavye odağı daha görünür hale getirildi.
- Paket metadatası, bağımlılık envanteri, PWA açıklamaları ve proje belgeleri özel Forwext Attribution License 1.0 ile uyumlu hale getirildi; üçüncü taraf bağımlılık lisansları değişmedi.
- Sıralama kodu, sıralamaya girecek etkinliği olmayan üyeleri sıfır değerlerle göstermiyor. Bu filtre 1.0.895 kaynak hattında bulunuyordu ve pakette yer alıyor.
- Cüzdan, ödeme yönetimi ve sağlayıcı ayarları: `/marketplace/wallet`, `/admin/payments`, `/admin/integrations?section=payments`.

## Security review scope
Template override, yazma destekli API, Web Push, forum içe aktarıcıları, hesap verisi dışa aktarma/silme ve e-posta bülten/yanıt akışları bu sürümde tamamlanmış değildir; ayrı mimari işleri olarak açık kalır.

## Interface consistency and accessibility
- Fixed dark native browser controls on the light public interface by setting the public color scheme to light.
- Normalized shared carousel control alignment, target sizes and visible keyboard focus.
- Corrected package metadata, dependency inventory, PWA descriptions and project documents to match the custom Forwext Attribution License 1.0; third-party dependency licenses remain unchanged.
- Ranking filters that exclude users without eligible activity are included in this package.
- Wallet, payment administration and provider settings are available at `/marketplace/wallet`, `/admin/payments` and `/admin/integrations?section=payments`.

The review items for template overrides, write-capable API, Web Push, forum importers, account data portability/deletion and email digest/reply workflows remain future architecture work.
# Forwext 1.0.891

## Üye Kartı (Hovercard) Fallback Kullanıcı Adı Kontrastı
- Özel kapak görseli olmayan profillerde (`.member-hovercard--fallback`) kullanıcı adının koyu yeşil kapak üzerinde koyu renkte (`#1b2921`) kalmasına neden olan CSS kuralı `#f4f8f5` olarak düzeltildi.

# Forwext 1.0.890

## Üye Kartı (Hovercard) Tasarım ve Rütbe Sıralaması Düzeltmeleri
- **Kullanıcı Adı Kontrastı:** Koyu kapak arka planı üzerinde okunmayan kullanıcı adı ve alt başlık metinleri yüksek kontrastlı açık renge (`#f4f8f5`) alındı.
- **Rozet/Banner Tutarlılığı:** `Topluluk üyesi`, `Çevrimiçi` ve rol bannerları (`.fx-role-banner`) aynı yükseklik (`26px`), iç boşluk (`4px 10px`) ve köşe yarıçapı (`7px`) ile hizalandı.
- **Rütbe Önceliği:** Üye kartında yüksek rütbeli rol bannerları (`Site Sahibi`, `Yetkili ekip` vb.) `Topluluk üyesi` rozetinden önce gösterilecek şekilde sıralandı.

# Forwext 1.0.889

## Güvenlik, PWA, Performans ve Mimari İyileştirmeler
- **İstek Başına `.htaccess` I/O Kaldırıldı:** `public/index.php` artık her HTTP isteğinde `.htaccess` dosyalarını diskten okuyup ayrıştırmıyor; sürüm başına tek seferlik senkronizasyon ve bozuk işaretçi durumunda 500 hatası yerine güvenli loglama eklendi.
- **PWA Service Worker Tamamlandı:** `public/sw.js` ve `public/assets/pwa-register.js` eklendi; statik varlıklar önbelleğe alınıyor, çevrimdışı durumlar için temiz fallback sağlanıyor ve `worker-src 'self'` CSP kuralı ile kök `.htaccess` manifest yönlendirmesi eşitlendi.
- **Çoklu Dil & Şablon Mimarisi:** `app/Web/Profile/SiteLanguage.php` içindeki ~370 KB sabit çeviri dizileri `resources/lang/en/{titles,ui}.php` dosyalarına taşındı ve `core/I18n/Translator.php` üzerinden tembel yükleme (lazy-loading) sağlandı. Yeni görünümler için otomatik kaçışlı `core/Ui/ViewRenderer.php` eklendi.
- **Kod Tekilleştirme ve Düzeltmeler:** `WebApplicationFactory.php` içindeki 41 tekrarlı CSRF yardımcı metodu tek parametreli yapıya indirgendi; `BbCodeRenderer.php` spoiler yerelleştirmesi ve tablo etiket hiyerarşisi eklendi; `MinecraftServerManageHandler.php` ham OS soket hata sızıntısı kapatıldı ve `public/install.php` yinelenen cron satırı temizlendi.

## Security, PWA, Performance & Architecture Improvements
- **Removed Per-Request `.htaccess` Disk I/O:** `public/index.php` now syncs `.htaccess` once per version instead of reading/parsing on every HTTP request, with safe logging on malformed markers.
- **Completed PWA Service Worker:** Added `public/sw.js` and `public/assets/pwa-register.js` with static asset caching, offline navigation fallback, `worker-src 'self'` CSP directive, and consistent root `.htaccess` manifest routing.
- **Modular i18n & View Layer:** Extracted ~370 KB of inline dictionaries from `SiteLanguage.php` into lazy-loaded `resources/lang/en/{titles,ui}.php` backed by `core/I18n/Translator.php`, and introduced auto-escaping `core/Ui/ViewRenderer.php`.
- **Deduplication & Fixes:** Consolidated 41 duplicate CSRF helper methods in `WebApplicationFactory.php`, localized BBCode spoiler labels and enforced table nesting in `BbCodeRenderer.php`, masked raw OS socket errors in `MinecraftServerManageHandler.php`, and removed a duplicate cron line in `public/install.php`.

# Forwext 1.0.888

## Discord sunucu entegrasyonu
- Discord OAuth ile giriş ve bağlı hesap akışına, bot üzerinden Discord sunucu üyeliği/rol senkronizasyonu eklendi.
- Yönetim panelindeki Sistem ve Entegrasyonlar → Discord bölümüne bot bağlantısı ve kanal webhook testleri eklendi. Bot tokenı ve webhook URL'si şifreli secret deposunda tutulur.
- Forwext grup ve rol anahtarları belirli Discord rol kimlikleriyle eşlenebilir. Eşitleme Discord bağlantısında/girişinde, yönetici grup/rol güncellemelerinde ve ödül otomasyonunun rol/grup atama-iptal işlemlerinden sonra çalışır; yalnızca eşlenen roller yönetilir.
- Yayına alınan yeni forum konuları isteğe bağlı olarak Discord kanalına bildirilir. Onay bekleyen konular gönderilmez.
- Kurulum ve bot izinleri için `docs/integrations/discord.md` eklendi.

## Discord server integration
- Added bot-based Discord guild membership and role synchronization to the existing Discord OAuth sign-in/account-linking flow.
- Added bot connection and channel-webhook checks under Admin Panel → System Integrations → Discord. Bot tokens and webhook URLs are kept in encrypted secret storage.
- Forwext group and role keys can map to Discord role IDs. Synchronization runs when a Discord account is linked/used to sign in, after administrator group/role changes, and after reward automation grants/revokes a role or group; only explicitly mapped roles are managed.
- Newly visible forum topics can be announced in a Discord channel. Topics awaiting moderation are not sent.
- Added setup and bot-permission documentation at `docs/integrations/discord.md`.

# Forwext 1.0.885

## Navbar düzeni ve anlık bakiye
- Geniş masaüstü ekranlarda ortak gezinme alanı genişletildi; orta genişlikteki masaüstlerinde logo, ana menü ve hesap araçları ayrı satırlara yerleştirilerek üst üste binme engellendi.
- Navbar cüzdan kısayolu, yükleme sırasında kısa bir durum işareti ve bakiye hesabı yoksa sıfır tutar gösterir. Bakiye isteği başarısız olursa yanıltıcı “Cüzdanı gör” metni yerine erişilemeyen durum gösterilir.

## Navigation layout and live balance
- Widened the shared navigation on large desktop screens and separated the brand, main links and account tools at medium desktop widths to prevent overlap.
- The navbar wallet shortcut shows a brief loading state, displays zero when no wallet account exists, and uses an unavailable state if the balance request fails.
# Forwext 1.0.884

## Rankings and installer account verification
- Empty ranking categories no longer show member rows with zero contributions. The overview hides empty categories and shows a single helpful empty state when there is no eligible activity.
- The active-member ranking now labels the duration as total active time and keeps last activity as a separate secondary value.
- Added an idempotent upgrade migration that repairs the installer-created owner account using only explicit installation history/audit evidence, then verifies the protected owner role assignment and direct ACP access. It also checks the complete Site Owner permission set and numeric Site Manager permissions.
- Added the migration to the core migration registry. Existing administrator identities are not inferred from usernames or account age.

## Sıralamalar ve kurulum hesabı doğrulaması
- Katkısı sıfır olan üyeler sıralama listelerinde gösterilmez. Genel bakış boş kategorileri gizler; hiç sıralama verisi yoksa tek ve açıklayıcı bir boş durum gösterir.
- En aktif üyeler sıralamasında süre artık “toplam aktiflik” olarak açıkça etiketlenir; son etkinlik ayrı ve ikincil bilgi olarak kalır.
- Kurulumla oluşturulan Site Sahibi hesabını yalnızca açık kurulum geçmişi/denetim kaydıyla bulan, rol atamasını ve doğrudan ACP erişimini onaran idempotent yükseltme migration’ı eklendi. Site Sahibi’nin tüm izinlerini ve Yönetici’nin sayısal izinlerini de doğrular.
- Migration çekirdek kaydına eklendi. Kullanıcı adı veya hesap yaşına bakarak yönetici hesabı tahmin edilmez.

## Compatibility and limits
- Payment providers remain Stripe, PayPal, iyzico, and PayTR as documented in `docs/payment-providers.md`. Automatic seller settlement, withdrawals, chargeback handling, and provider-side reconciliation are not included; the current payout request flow remains staff-reviewed and manually transferred.
- No database-backed end-to-end run was possible without the installation’s database credentials. Migration SQL and permissions must be confirmed on the target installation after uploading the update.

## Wallet, payments and installer owner access
- Added a responsive navbar wallet shortcut that shows the signed-in member’s own balance and links directly to wallet top-ups and ledger history. Added a private, no-store summary endpoint that only resolves the current session identity.
- Added direct wallet and order links to the Marketplace sub-navigation.
- Reworked the ACP payment page into a clearer payment center, with a direct Payments provider-settings link under System and Integrations. Provider credentials remain in the existing encrypted settings store.
- Corrected Site Owner and Site Manager numeric permission grants. Numeric permission rules now carry an explicit maximum instead of an invalid null value.
- Installer bootstrap now ensures the setup account has a primary group, the protected Site Owner role and full permission grants, and verifies that assignment before installation can complete. An upgrade migration repairs the account recorded by the installer without elevating an unrelated user.
- Centered the full carousel control group against the hero at desktop and mobile widths.

## Cüzdan, ödemeler ve kurulum hesabı
- Navbar’a oturum açmış kullanıcının kendi bakiyesini gösteren, cüzdan hareketlerine ve bakiye yüklemeye götüren duyarlı bir kısayol eklendi. Bakiye özeti yalnızca mevcut oturum sahibine dönen, önbelleğe alınmayan bir uç noktadan yüklenir.
- Pazar yeri ikincil menüsüne Siparişlerim ve Cüzdan bağlantıları eklendi.
- Yönetim panelindeki ödeme ekranı sade bir ödeme merkezine dönüştürüldü. Sağlayıcı ayarları, Sistem ve Entegrasyonlar içindeki Ödemeler bölümüne doğrudan bağlandı; gizli anahtarlar şifreli ayar deposunda kalır.
- Site Sahibi ve Yönetici rolleri için sayısal izinlerin geçersiz boş değerle yazılması düzeltildi; en üst rol izinleri kurulumda ve yükseltmede onarılır. Kurulum hesabının primary group ve korumalı Site Sahibi rolü doğrulanmadan kurulum tamamlanmış sayılmaz. Yükseltme yalnızca kurulum geçmişinde kayıtlı hesabı onarır.
- Slider kontrollerinin tüm grubu masaüstü ve mobilde hero alanına göre ortalandı.
# Forwext 1.0.886

## Ortak ikincil gezinme çubuğu
- Ana navbarın altındaki ilgili bölüm bağlantıları artık sayfa HTML'inde ilk yüklemede doğru bölümle gösterilir. Görünmesi istemci JavaScript'inin çalışmasına bağlı değildir.
- Ana sayfa, forum, konu, üye dizini, konu oluşturma ve diğer genel sayfalarda ikincil gezinme çubuğunu gizleyen eski tema kuralları kaldırıldı. Yönetim paneli hariç tutulmaya devam eder.

## Shared secondary navigation
- The relevant section links below the main navbar are now rendered in the initial page HTML, without depending on client-side JavaScript.
- Removed legacy theme rules that hid the secondary navigation on the home page, forums, threads, member directory and topic creation pages. The admin panel remains excluded.

# Forwext 1.0.887

## Navbar alt satırı kaldırıldı
- Ana navbarın altındaki ikincil bağlantı satırı tüm genel sayfalardan kaldırıldı. Hesap ve topluluk bağlantıları mevcut kullanıcı menülerinde kalır.
- Navbar altında ikinci bir bağlantı çubuğu render edilmez; mobil menü ve yönetim paneli davranışı korunur.

## Removed secondary navigation row
- Removed the secondary link row from all public pages. Account and community links remain available in their existing user menus.
- No secondary link bar is rendered below the navbar; mobile navigation and the admin panel behavior are preserved.

# Forwext 1.0.898

## Marketplace ve mobil hesap menüsü
- Marketplace’teki “İlan ver” eylemi arama araçları panelinin üstüne alındı; arama alanı ve açıklama kartlarıyla aynı yüzey içinde düzenlendi.
- Mobil hesap menüsünün bağlantı ve yetkili kısayolları daha kompakt hale getirildi; kullanılabilir ekran alanı artırıldı.

## Marketplace and mobile account menu
- Moved the Marketplace listing action above the search field inside the shared search tools panel.
- Made account links and staff shortcuts more compact on mobile to reduce inner scrolling.

**Packages:** FULL for a fresh installation; UPDATE for 1.0.897 installations.

