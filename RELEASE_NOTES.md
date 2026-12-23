# Forwext 1.0.948

- Ana sayfa CSS üretiminde yönetim, konu ve hesap ekranlarına özgü seçiciler ayrıldı.
- SSS sayaçları Türkçe ve İngilizce çoğul çeviri anahtarlarını kullanıyor.
- CSS ayrımı ve çeviri sayaçları için regresyon testleri eklendi.
- Güncel şablonlara göre SSS ve ortak stil testleri düzeltildi.
- Tam web test matrisinde kalan eski sözleşme hataları teslim raporunda belirtilmiştir.

# Forwext 1.0.947

## Tema ve mobil gezinme

- Çevrimiçi üye kartları ve dosya seçiciler koyu tema paletiyle uyumlu hale getirildi.
- Mobil gezinme bağlantıları iki sütuna alındı, menü ve hesap araçları panel genişliğini kullanır.
- Mobil slayt kontrollerinin dokunma alanları büyütüldü.
- Mobil menü genişliği için tarayıcı denetimi eklendi.

## Theme and mobile navigation

- Corrected dark colors for online member cards and attachment controls.
- Made mobile navigation compact and aligned controls across the panel.
- Increased carousel touch targets and added a mobile navigation regression check.

# Forwext 1.0.946

## Forum ve geliştirme altyapısı

- Forum ana sayfası için mağaza ve sunucu detay stillerinden arındırılmış CSS çıktısı eklendi. Diğer sayfalarda tam stil korunur.
- Editör doğrulama ve durum mesajlarının İngilizce çevirileri genişletildi.
- Şablon oluşturucusuna güvenli tema override ve dil kataloğuna tekil/çoğul desteği eklendi.
- Geliştirme testlerinde araç autoload eşlemesi ve webhook tekrar teslim testi düzeltildi.

## Forum and development infrastructure

- Added a smaller stylesheet for the forum home, retaining the complete stylesheet for other pages.
- Expanded English editor messages and added theme template overrides and plural translation support.
- Fixed test tooling autoloading and the duplicate webhook test expectation.
- The legacy web contract suite still has 51 failures. Full visual and performance validation remains pending.

# Forwext 1.0.945

## PWA ve dağıtım

- Kök dizin kurulumlarında /sw.js için PHP rotası ve Apache yönlendirmesi eklendi.
- Service worker doğru JavaScript türü ve yeniden doğrulama başlıklarıyla sunulur.
- Dinamik arka plan CSS yanıtlarına ETag eklendi.
- Service worker ve önbellek davranışları için testler, CSP dağıtım rehberi eklendi.

## PWA and deployment

- Added a service worker route for root installations and Apache routing.
- Added conditional ETag responses for generated background CSS.
- Added worker regression tests and deployment guidance for CSP.

# Forwext 1.0.944

## Navigation and browser audit
- Removed the page loader beforeunload listener while retaining unsaved ACP form warnings.
- Browser audit reports network failures and JavaScript exceptions.

## Gezinme ve tarayıcı denetimi
- Sayfa yükleyicisi beforeunload dinleyicisini kullanmıyor. ACP kaydedilmemiş değişiklik uyarısı korunur.
- Tarayıcı denetimi ağ hatalarını ve JavaScript istisnalarını raporlar.

# Forwext 1.0.943

## Erişilebilirlik ve performans
- Forum carousel grupları geçerli ARIA yapısına geçirildi. Forum yolu, sayaç ve yan kart metinlerinin kontrastı iyileştirildi.
- Ana sayfa görseli yüksek öncelikle önceden yükleniyor. CSS derlemesi özdeş kuralları güvenli biçimde ayıklıyor.
- Sayfa yükleyicisi geçişi sadeleştirildi ve tarayıcı performans denetimi eklendi.

## Accessibility and performance
- Corrected carousel semantics and improved contrast for breadcrumbs, counters and sidebar text.
- Preload the home hero image and remove identical CSS rules during the build.

# Forwext 1.0.942

## Eşzamanlı webhook idempotency sağlamlaştırması
- Forum Mağazası artık webhook'un ilk teslimatını rastgele işlem talep belirteciyle belirler; aynı event kimliğinin yeniden gönderimleri bu belirteç eşleşmediği için tekrar uygulanmaz.
- İşlem, PDO/MySQL `rowCount()` ve `MYSQL_ATTR_FOUND_ROWS` ayarlarından bağımsızdır. Mevcut imza, sipariş, tutar ve para birimi kontrolleri korunur.
- `forwext_store_webhook_events.claim_token` sütununu ekleyen idempotent migrasyon eklendi; eski kayıtlar NULL kalır ve yinelenen teslimat olarak güvenle tanınır.
- Kapalı üst ve alt dil menülerinin herkese açık ve yönetim sayfalarında görünür kalıp ekran dışına taşmasına neden olan CSS düzeltildi.

## Concurrent webhook idempotency hardening
- The first Forum Store webhook delivery is identified by a random per-transaction claim token; retries with the same event ID cannot apply the event again.
- Processing no longer depends on PDO/MySQL `rowCount()` or `MYSQL_ATTR_FOUND_ROWS`. Signature, order, amount and currency checks remain in place.
- Added an idempotent migration for `forwext_store_webhook_events.claim_token`; existing rows remain NULL and are safely treated as prior deliveries.
- Fixed closed header and footer language menus remaining visible and overflowing the viewport on public and admin pages.

# Forwext 1.0.941

## Forum Mağazası ödeme webhook eşzamanlılığı
- Aynı ödeme sağlayıcısı olayı eşzamanlı yeniden gönderildiğinde veritabanında yinelenen anahtar hatası oluşup HTTP 500 dönmesi engellendi. Sağlayıcı olayı işlem içinde tekilleştirilip kilitlenir; ilk teslimat siparişe uygulanır, sonraki teslimatlar güvenle yinelenen olay olarak sonuçlanır.
- Aynı sağlayıcı olay kimliği farklı bir siparişe bağlanırsa işlem reddedilir. İmza, tutar, para birimi ve sipariş referansı doğrulamaları korunur.

## Forum Store webhook concurrency
- Prevented duplicate-key failures and HTTP 500 responses when a payment provider retries the same event concurrently. The provider event is serialized and locked in the transaction; the first delivery updates the order and later deliveries return idempotently.
- The same provider event ID remains rejected if it is associated with a different order. Signature, amount, currency and order-reference validation remain in place.
# Forwext 1.0.940

## Navbar genişlik düzeni
- Geniş masaüstü navbar’ı artık sabit 1600px sınırında tutulmuyor; logo, görünür navigasyon başlıkları ve oturum açmış kullanıcı araçlarının doğal toplam genişliğine göre genişliyor ve ortalanıyor.
- 1440–1799px aralığında navbar tam kullanılabilir genişliği kullanıyor; başlıklar gerekiyorsa sonraki satıra geçiyor, yatay kaydırma çubuğu gösterilmiyor.
- Dar ekranların ve yönetim panelinin navigasyon kuralları değişmedi.

## Navbar width behavior
- On wide desktops, the navbar is no longer capped at 1600px. It grows to the intrinsic combined width of the logo, navigation labels and signed-in account tools, then remains centered.
- From 1440–1799px, the navbar uses the available width and wraps labels when needed without a horizontal scrollbar.
- Narrow layouts and admin navigation are unchanged.
# Forwext 1.0.939

## Geniş masaüstü navbar çakışması
- Oturum açılmış menüde ana navigasyon bağlantıları hesap araçlarının alanına taşıyordu. 1440px ve üzerindeki ekranlarda ana bağlantılar artık ayrılmış yatay kaydırılabilir bir alanda kalıyor; kullanıcı adı, bakiye, mesaj, bildirim, arama ve tema kontrolleriyle çakışmıyor.
- Kural genel site başlığına uygulanır ve yönetim panelinin gezinmesini etkilemez. Orta ve dar ekranların mevcut iki satırlı düzeni korunur.

## Wide desktop navbar overlap
- On authenticated pages, primary navigation links could spill into the account controls. At 1440px and wider, primary links now stay in their own horizontally scrollable lane and no longer overlap the username, wallet, messages, notifications, search or theme controls.
- The rule applies to the public site header and does not affect admin navigation. Existing medium and narrow layouts remain unchanged.
# Forwext 1.0.938

## Statik dosya ve tema erişimi
- Canlı sayfada HTML 200 dönerken site CSS, tema JavaScript'i ve favicon istekleri HTTP 500 dönüyordu. Bu nedenle sayfa tarayıcı varsayılan fontlarıyla ve düzen olmadan görünüyordu.
- v1.0.937 dosya izinlerini düzeltmişti; ancak mevcut dizin izinleri de güncelleme sırasında web sunucusunun `public/assets` içindeki dosyalara ulaşmasını engelleyebilirdi.
- Güncelleyici `public` ve `public/assets` dizinlerini 0755, bu ağaçtaki herkese açık varlıkları 0644 yapar. Var olan kök ve `public` `.htaccess` dosyalarının içeriğini korur, yalnızca web sunucusunun okuyabilmesi için izinlerini 0644 olarak onarır. Hassas `storage` dizinleri bu işlemden etkilenmez.
- FULL paketi kök ve `public` `.htaccess` yönlendirme dosyalarını, `public`/`public/assets` dizinlerini 0755 ve üretim dosyalarını 0644 Unix moduyla içerir. UPDATE, sunucuya özel kök `.htaccess` dosyalarını koruyup yalnızca statik varlık dizinlerinin erişimini onarır.

## Static asset and theme access
- The live page returned HTTP 200 while the site CSS, theme JavaScript and favicon returned HTTP 500, leaving the page in browser-default styling.
- Version 1.0.937 corrected file modes, but restrictive directory modes could still prevent the web server from traversing `public/assets` after an update.
- The updater sets `public` and `public/assets` directories to 0755 and public assets in that tree to 0644. It preserves existing root and `public` `.htaccess` contents while repairing their read mode to 0644. Sensitive `storage` directories are untouched.
- The FULL archive includes the root and `public` `.htaccess` routing files, records `public`/`public/assets` directories as 0755, and production files as 0644 Unix modes. UPDATE preserves host-specific `.htaccess` files and repairs only static asset directory access.
# Forwext 1.0.937

## CSS dosyaları için ZIP izin düzeltmesi
- v1.0.936 paketlerindeki üretim dosyaları 0600 Unix izin bitiyle arşivlenmişti. Bazı Apache/LiteSpeed kurulumlarında bu durum web sunucusunun CSS ve diğer statik dosyaları okuyamamasına, tema görünümünün kaybolmasına neden olabilir.
- FULL ve UPDATE paketleri artık üretim dosyalarını web tarafından okunabilir 0644 izinleriyle taşır. UPDATE paketi v1.0.936 kurulumlarında statik dosya izinlerini de onarır; kullanıcı verisi ve kurulum sırları korumalı kalır.

## ZIP permission repair
- Production files in the v1.0.936 archives were recorded with Unix mode 0600. On some Apache/LiteSpeed setups, the web server could not read CSS and other static assets, making the site appear unthemed or blank.
- FULL and UPDATE assets now carry web-readable 0644 permissions. The UPDATE package repairs file modes for v1.0.936 installs while preserving user data and installation secrets.

# Forwext 1.0.936

## Üst menüde hesap alanı ve mobil düzen
- Orta ekran genişliklerinde gezinme bağlantıları ayrı satırda yatay kayar; hesap kontrolleri kendi satırına alınır. SSS, hesap/avatar ve bakiye alanları artık üst üste binmez.
- Dar ekran hesap menüsündeki sütunlar gerçek araç sayısına göre ayrıldı; kullanıcı adı daraldığında kesilerek gösterilir.
- Yüklenme sırasında görünen “Kullanıcı adı” yer tutucusu kaldırıldı. Kimlik bilgisi gelince gerçek kullanıcı adı (ör. benjamin17) gösterilir; istek başarısız olursa “Hesabım” görünür.
- Bakiye isteği tamamlanana kadar yanıltıcı üç nokta yerine kısa çizgi gösterilir ve erişilebilir yüklenme durumu temizlenir.

## Account and responsive navigation
- Mid-sized desktop navigation now scrolls in its own row, with account controls on a separate row so the FAQ link, avatar/account name and wallet cannot overlap.
- The compact member menu grid now allocates a column for each tool, and long account names truncate safely.
- Removed the misleading “Username” placeholder; the actual account identity is displayed when loaded (for example, benjamin17), with a clear account fallback if the request fails.
- The wallet uses a neutral dash until its balance request completes instead of showing an ambiguous ellipsis.

# Forwext 1.0.935

## Forum mağazası şema onarımı
- Canlı `/store` hatası loglarda `forwext_store_products` tablosunun eksik olmasıyla doğrulandı. Yeni idempotent migrasyon, önceki mağaza migrasyonunu tekrar doğrular ve eksik mağaza tablolarını/izinlerini veri silmeden oluşturur.
- Bu migrasyon temiz kurulumda da çalışır; mevcut `.934` kurulumları `.934 → .935` UPDATE paketini yerleşik güncelleyiciyle uygulayarak onarabilir. FTP ile dosya kopyalamak veritabanı migrasyonu çalıştırmaz.
- FULL paketi yeni kurulum içindir. Kurulum sihirbazı tamamlanınca yönetim panelindeki Sistem Operasyonları sağlık bölümünde tüm migrasyonların uygulandığı doğrulanmalıdır.

## Forum Store schema repair
- The live `/store` failure was confirmed in logs as a missing `forwext_store_products` table. A new idempotent migration revalidates the previous store migration and recreates missing store tables and permissions without deleting existing store data.
- The migration also runs on clean installation. Existing `.934` installations can recover through the built-in updater using the `.934 → .935` UPDATE package. Copying files over FTP does not run database migrations.
- Use the FULL package for a fresh installation. After setup, confirm all migrations are applied in the admin System Operations health section.

# Forwext 1.0.934

## Düzeltmeler ve doğrulama
- Sistem ve entegrasyon kataloğunda İngilizce kalan alan adları, açıklamalar ve gizli anahtar etiketleri tutarlı Türkçe metinlerle değiştirildi. Kapsam; e-posta, OAuth, Duo MFA, Turnstile, ödeme sağlayıcıları, AI, depolama, önbellek, kuyruk, arama, anlık iletişim ve API/webhook ayarlarını içerir.
- Entegrasyon kataloğu için karışık dil kullanımını önleyen regresyon testi eklendi.
- Forum Mağazası Marketplace’ten ayrı `/store` ve `/admin/store` sayfaları, ayrı izinleri ve ayrı ürün/sipariş tablolarıyla pakette korunuyor. Üyelik, reklam ve süresiz ürün tipleri bu mağazada yönetilir.
- PHP 8.4.26 üzerinde hedefli entegrasyon kataloğu, mağaza ürün kalıcılığı, MySQL upsert dönüştürücüsü ve migrasyon kayıt testleri geçti. Tam PHPUnit kapısında bilinen eski web-yüzeyi sözleşme hataları sürdüğü için tam paket yeşil olarak raporlanmıyor.
- Sürüm başlığı, `VERSION` ve Service Worker önbellek sürümü eşitlenmiştir. Üretim FULL ve 1.0.933 → 1.0.934 UPDATE paketleri aynı sürüm için üretilir.

## Fixes and verification (English)
- Normalized remaining English setting names, descriptions, and secret labels in the system integration catalog to Turkish across mail, OAuth, Duo MFA, Turnstile, payments, AI, storage, cache, queue, search, realtime, and API/webhook settings.
- Added a regression test for consistent Turkish catalog labels.
- The Forum Store remains separate from Marketplace with `/store` and `/admin/store`, dedicated permissions, and its own product/order tables. Membership, advertising, and permanent products are managed in this store.
- Targeted integration catalog, store product persistence, MySQL upsert rewriter, and migration registry tests passed on PHP 8.4.26. Known stale web-surface contract failures remain in the full PHPUnit suite, so the complete test gate is not reported as green.
- The release heading, `VERSION`, and Service Worker cache version are synchronized. FULL and 1.0.933 → 1.0.934 UPDATE packages are generated for this release.

# Forwext 1.0.933

## Düzeltmeler ve doğrulama
- Tarihsel migrasyonları değiştirmeden, MySQL 8.0.19 ve üzerindeki `ON DUPLICATE KEY UPDATE ... VALUES(column)` sorguları çalışma anında satır takma adı sözdizimine çevrilir. Kurulu migrasyon kaynak parmak izleri korunur; MariaDB ve eski MySQL sürümlerine sorgu yeniden yazımı uygulanmaz.
- Hata bildirimi penceresi altı ayrı stil dosyası yerine derlenmiş `site-core.css` dosyasını yükler; koyu tema biçimleri ve sayfa yükleyici aynı paketten gelir.
- Global hata bildirimi düğmesine erişilebilir ad eklendi.
- Release sözleşmesi, `VERSION`, en üst sürüm notu başlığı ve Service Worker önbellek sürümünün aynı sürümü göstermesini zorunlu kılar.

## Düzeltmeler ve doğrulama (English)
- On MySQL 8.0.19 and later, legacy `ON DUPLICATE KEY UPDATE ... VALUES(column)` statements are rewritten at runtime to row-alias syntax without changing fingerprinted migration sources. The rewrite is disabled for MariaDB and older MySQL versions.
- The bug-report dialog now loads the compiled `site-core.css` bundle instead of six separate stylesheets; dark-theme rules and the page loader are included.
- Added an accessible name to the global bug-report action.
- Release contracts now require `VERSION`, the first release-notes heading, and the Service Worker cache version to match.

## Doğrulama sınırı
- Mağaza, migrasyon, paket denetimi, SQL dönüştürücü ve hata bildirimi için hedefli gruplar toplam 35 test / 173 assertion ile geçti.
- Bu makinede `pdo_mysql` / `pdo_sqlite` sürücüsü kurulu olmadığından MySQL 8.4 ve MariaDB üzerinde gerçek veritabanı matrisi çalıştırılamadı.
- Tam PHPUnit paketi 1.374 test / 7.916 assertion sonucunda 56 başarısızlık, 8 bildirim ve 4 atlanan test verdi. Başarısızlıklar eski web-yüzeyi sözleşmelerindedir; tam test kapısı yeşil değildir.

# Forwext 1.0.931

## Düzeltmeler ve doğrulama
- Service Worker önbellek sürümü uygulamanın `VERSION` değeriyle eşitlendi; eski 1.0.929 statik önbelleği etkinleştirme sırasında temizlenir.
- Üretim paketindeki boş gizli değişken alanları içeren `.env.example`, örnek ayar dosyası olarak `env.example` adına taşındı; ZIP doğrulaması `.env` benzeri dosyaları güvenlik nedeniyle reddeder. Mevcut değerler yalnızca boş yer tutuculardı.
- Yönetilen gezinmede devre dışı bırakılan SSS bağlantısı alt bilgi menüsünde görünmeye devam ediyordu; alt bilgi artık aynı görünür gezinme yapılandırmasını izliyor.
- `tools/verify-release-contracts.php` içindeki eskimiş `1.0.894` sabit sürüm varsayımı kaldırıldı; smoke kontrolü artık manifest hedefini `VERSION` ile, kaynak/hedef sırasını semantik sürüm karşılaştırmasıyla doğruluyor.
- 1.0.926 inceleme raporundaki mağaza kapsamı mevcut kod üzerinden yeniden doğrulandı: Forum Mağazası `/store` ve `/admin/store` altında, Marketplace siparişlerinden ve yetkilerinden ayrı çalışır; üyelik ürünleri mevcut abonelik planına bağlanır, reklam ve süresiz ürün siparişleri yetkili ekip tarafından teslim edildi olarak işaretlenir.
- Canlı 1.0.930 `/store` hatası `forwext.jsonl` içindeki referans `75F12AC2CE12` ile doğrulandı: `forwext_store_products` tablosu yok. İdempotent `CreateFirstPartyForumStore` migrasyonu kayıtlıdır ve yerleşik güncelleyici bütün kayıtlı migrasyonları çalıştırdığından, bu UPDATE paketini yerleşik güncelleyiciyle uygulamak tabloyu oluşturur; dosyaları FTP ile elle kopyalamak veritabanı migrasyonlarını çalıştırmaz.
- Önceki rapordaki bazı rakip-parite iddialarının güncel kodda artık geçerli olmadığı belirlendi: üç modlu (açık/koyu/sistem) tema, tema şablon derleme/önbelleği, API v1 tepki yazma uçları ve temel alıntı özellikleri mevcut. Bunlar tam importer, tam yazma API'si, WYSIWYG editör, VAPID push, digest/bounce veya eksiksiz RTL desteği anlamına gelmez.
- Tam PHPUnit yeniden çalıştırıldı: 1.368 test / 7.796 assertion; 68 başarısızlık, 8 bildirim, 4 atlanan test. Hedefli mağaza, dışa aktarma, gezinme ve release grubu 13 test / 230 assertion ile geçti. Tam test kapısı yeşil değildir; kalan web-yüzeyi sözleşmelerinin kaynak metni varsayımları güncel uygulamayla uyumsuz görünüyor, fakat tamamı tek tek davranış testiyle doğrulanmadı.
- Tarihsel migrasyonlardaki `VALUES(column)` kullanımı, kurulu sitelerin migrasyon kaynak parmak izlerini bozacağı için yerinde değiştirilmedi. MySQL 8.4 üzerinde deprecated uyarı riski sürer; ayrı geriye uyumlu migrasyon çalışması gerektirir.

## Fixes and verification
- The Service Worker cache version now matches the application `VERSION`; activation removes the old 1.0.929 static cache.
- The production package's blank-secret-variable `.env.example` is renamed to `env.example` as a sample configuration; ZIP verification rejects `.env`-named files for safety. The old sample contained blank placeholders only.
- A managed navigation link disabled in the navigation registry remained visible in the footer. The footer now follows the same visible navigation configuration.
- Removed the stale `1.0.894` assumption from `tools/verify-release-contracts.php`; the smoke check now verifies manifest target equality with `VERSION` and requires a semantically newer target than source.
- Re-verified the first-party Forum Store against the 1.0.926 review: `/store` and `/admin/store` remain separate from Marketplace orders and permissions. Membership products link to existing subscription plans; advertising and permanent-product orders are marked fulfilled by an authorized staff member.
- Confirmed the live 1.0.930 `/store` failure from `forwext.jsonl`, reference `75F12AC2CE12`: table `forwext_store_products` is missing. The idempotent `CreateFirstPartyForumStore` migration is registered and the built-in updater executes all registered migrations, so applying this UPDATE through the built-in updater creates the table; copying files by FTP alone does not run database migrations.
- Several competitor-parity claims in the earlier report are no longer current: light/dark/system theme, compiled and cached theme templates, API v1 reaction write endpoints, and basic quoting exist. These do not amount to a full importer, complete write API, WYSIWYG editor, VAPID push, digest/bounce handling, or complete RTL support.
- Full PHPUnit rerun: 1,368 tests / 7,796 assertions; 68 failures, 8 notices, 4 skipped. The targeted store, export, navigation, and release group passed 13 tests / 230 assertions. The full test gate is not green; remaining web-surface source-text assumptions appear out of sync with the current application, but have not all been individually validated through behavior tests.
- Historical migrations using `VALUES(column)` were not edited in place because installed sites verify migration source fingerprints. The MySQL 8.4 deprecation-warning risk remains and requires a separate backward-compatible migration effort.

# Forwext 1.0.930

## Düzeltmeler ve doğrulama
- Hesap verisi dışa aktarma kapsamı, açık tablo ve sütun izin listesi korunarak genişletildi: üyenin kendi özel mesajları, destek talepleri ve yalnızca kendi yazdığı herkese açık destek yanıtları, hata bildirimleri, yasal onayları, cüzdan ve abonelik kayıtları, Forum Mağazası siparişleri ve Marketplace siparişleri eklenir.
- Marketplace siparişinde alıcının kendi fatura bilgileri yalnız alıcı dışa aktarımına eklenir; satıcı görünümü bu bilgiyi içermez. Personel iç notları, başka kişilerin mesajları, moderasyon kayıtları, ödeme sağlayıcı makbuz/gizli yükleri ve ilişki kayıtlarının karşı tarafı dışarı aktarılmaz. 5 dakikada 5 istek, tablo başına 2.000 ve toplam 20.000 satır sınırları korunur.
- Forum Mağazası `/store`, `/admin/store`, `store_orders` ve `store.manage` / `store.purchase` yetkileriyle Marketplace’ten ayrı kalır. Mağaza sayfalarının tema renkleri, mobil form ve kart yerleşimi ile klavye odak görünümü ortak site CSS katmanına taşındı; sayfa içine açık tema varsayan gömülü stil kaldırıldı.
- Paylaşılan CSS paketi kaynak katmanlarından yeniden üretildi; `php tools/build-site-core-css.php --check` doğrulandı.
- Kritik hedefli PHPUnit grupları: 31 test / 531 assertion geçti. Tam PHPUnit koşusu: 1.367 test / 7.757 assertion; 70 başarısızlık, 8 bildirim ve 4 atlanan test. Başarısızlıkların çoğu güncel ortak kabuk/CSS/route uygulamasından önceki sabit kaynak dizgilerine bağlı web yüzeyi sözleşmeleridir. Sürüm yeşil tam test kapısı olarak nitelenmez.
- Tarihsel migrasyonlardaki MySQL 8.4 `VALUES(column)` deprecated kullanımları yerinde değiştirilmedi: kurulu siteler migrasyon kaynak parmak izlerini doğrular. Sözdizimi MySQL 8.4'te hâlâ çalışır; yeni ve ayrı bir migrasyon çalışmasında uyumluluk matrisiyle ele alınmalıdır.

## Fixes and verification
- Account data export now includes the member's own direct messages, support tickets and only their own public support replies, bug reports, legal acceptances, wallet and subscription records, first-party Forum Store orders, and Marketplace orders, while keeping explicit table and column allowlists.
- A buyer's billing details are included only in that buyer's Marketplace order export; seller exports do not contain buyer billing information. Staff notes, other participants' messages, moderation records, provider receipts/secrets, and the other side of relationships remain excluded. The 5 requests per 5 minutes, 2,000 rows per table, and 20,000 total row limits remain enforced.
- The Forum Store stays separate from Marketplace through `/store`, `/admin/store`, `store_orders`, and `store.manage` / `store.purchase` permissions. Store styling now uses the shared theme-aware CSS layer with mobile layouts and keyboard focus; the page-level light-theme assumption was removed.
- The generated shared stylesheet was rebuilt from source layers and verified with `php tools/build-site-core-css.php --check`.
- Critical targeted PHPUnit groups: 31 tests / 531 assertions passed. Full PHPUnit run: 1,367 tests / 7,757 assertions; 70 failures, 8 notices, 4 skipped. Most failures are web-surface contracts tied to fixed source strings from before the shared shell/CSS/route refactors. This release is not described as having a green full-suite gate.
- Historical migration files using MySQL 8.4-deprecated `VALUES(column)` were not edited in place because installed sites verify migration source fingerprints. The syntax remains supported on MySQL 8.4 and should be addressed in a separately matrix-tested migration effort.

# Forwext 1.0.929

## Düzeltmeler ve doğrulama
- Apache public-root kurulumunda mevcut Forwext rewrite kuralları korunur; tekrar kurulum mevcut cPanel/yönetilen yönlendirme bloğunu gereksiz yere değiştirmez.
- Gelişmiş görünüm kılavuzu, erişilemeyen gelişmiş seçenekleri artık gizlemek yerine kilitli olarak açıklar. Eylemler yine sunucu tarafındaki izin denetiminden geçer.
- Yetki kapsamı, PHP sürüm gereksinimi, çevrimiçi görünürlük ve kimlik doğrulama migrasyonu test beklentileri mevcut uygulama davranışıyla eşleştirildi; legacy oturum kimliği kaldırma migrasyonu bağımsız olarak sınanıyor.
- Forum Mağazası `/store` ve yönetimi `/admin/store` Marketplace'ten ayrı kalır; bu sürümde aynı ürün anahtarı çakışması, sipariş/ödeme ve üyelik erişimi kontrolleri ayrıca doğrulandı.
- Kritik hedefli PHPUnit grupları: 153 test ve 875 assertion geçti (Apache yönlendirme, görünüm izinleri, kabiliyet matrisi, presence gizliliği, oturum migrasyonu, mağaza, entegrasyon kataloğu ve update/migration çekirdeği).
- Tam PHPUnit koşusu: PHP 8.4.26 üzerinde 1.374 test, 7.534 assertion; 94 başarısızlık, 0 hata, 8 PHPUnit bildirimi ve 4 atlanan test. Başarısızlıklar mevcut web davranışı yerine eski kaynak dizgilerine ve CSS dosya katmanlarına bağlanan sözleşmelerde yoğunlaşıyor; sürüm yeşil test kapısı olarak nitelenmez. Hedefli kritik test grubu geçti.

## Fixes and verification
- Existing Forwext rewrite rules are preserved on Apache public-root installs; rerunning installation no longer needlessly changes cPanel or host-managed routing.
- Advanced appearance-guide options the user cannot access are now shown as locked guidance. Actions remain protected by server-side permissions.
- Permission scope, supported PHP version, online visibility and authentication-migration tests now match current application behavior; legacy raw session-ID removal is covered by its own migration test.
- The first-party `/store` and `/admin/store` remain separate from Marketplace; store key collisions, order/payment and membership access checks were re-verified.
- Targeted PHPUnit suites: 153 tests and 875 assertions passed (Apache routing, appearance permissions, capability matrix, presence privacy, session migration, store, integration catalog, and update/migration core).
- Full PHPUnit run: 1,374 tests and 7,534 assertions on PHP 8.4.26; 94 failures, no errors, 8 PHPUnit notices and 4 skipped. Failures cluster around contracts tied to old source strings and CSS file layers instead of current web behavior; this release is not described as having a green test gate. The targeted critical suites passed.
- Legacy `VALUES(column)` migration expressions warn as deprecated on MySQL 8.4 but remain supported. No blanket edit was made that would invalidate migration fingerprints on installed sites.

# Forwext 1.0.928

## Düzeltmeler ve kalite
- Forum içi `/store` mağazasında yeni ürün, başka bir ürünün aynı anahtarla sessizce güncellenmesine artık yol açmaz. Ürün oluşturma ve düzenleme ayrı veritabanı işlemleridir; çakışan anahtar reddedilir.
- Marketplace ilanları ve siparişlerinden ayrı forum mağazası katalog/sipariş alanı korunur. Üyelikler süreli abonelik planlarına bağlanır; reklam ve süresiz ürünler mağaza siparişi üzerinden yönetilir.
- Windows üzerinde mutlak dizin kullanan eklenti paketleri artık geçerli kabul edilir.
- Koyu tasarım token'ındaki vurgu mavisi metin kontrastı WCAG AA 4.5:1 eşiğini geçecek şekilde koyulaştırıldı.
- Üretim ZIP'i 180 karakteri aşan göreli dosya yollarını reddeder; bu, Windows'un uzun yol özelliği kapalı arşiv çıkarıcılarındaki riski azaltır.
- Migrasyon bütünlük doğrulaması, kaynak içeriği aynı kaldığında yalnızca LF/CRLF satır sonu dönüşümünü uyumlu sayar; gerçek kod değişiklikleri ve mevcut parmak izi kontrolleri reddedilmeye devam eder.
- Eski kurulumlarda migrasyon kaynak parmak izleri saklandığı için yayımlanmış migrasyon dosyaları yerinde değiştirilmedi. Mevcut `VALUES(column)` kullanımları MySQL 8.4'te deprecated uyarısıdır; şu an desteklenmektedir ve temizliği ayrı, matris doğrulamalı migrasyon çalışması olarak bırakılmıştır.
- PHPUnit tam koşusu: PHP 8.4.26 üzerinde 1.372 test, 7.489 assertion; 108 başarısızlık, 0 hata, 8 PHPUnit bildirimi ve 4 atlanan test. Bunların çoğu güncel olmayan statik web yüzeyi sözleşmeleridir; sürüm yeşil test kapısı olarak nitelenmez. İlgili çekirdek, kayıt, profil, eklenti, mağaza, paketleme ve migrasyon kontrolleri ayrıca geçti.

## Fixes and quality
- Forum-first `/store` product creation can no longer overwrite another product when a key collides. Create and edit use distinct database statements, and duplicate keys are rejected.
- The first-party forum store remains separate from Marketplace listings and orders. Membership products link to time-based subscription plans; advertising and permanent products use independent store orders.
- Add-on package inspection now accepts absolute Windows drive paths.
- The dark design-token accent blue now meets the WCAG AA 4.5:1 text-contrast threshold.
- Production ZIP generation rejects relative paths longer than 180 characters, reducing extraction risk with Windows tools that have legacy path limits.
- Migration integrity checks tolerate LF/CRLF-only source normalization while continuing to reject semantic source changes.
- Published migration source files were not rewritten because installations retain migration fingerprints. Existing `VALUES(column)` upserts are deprecated in MySQL 8.4 but remain supported; cleanup remains a separately matrix-verified migration task.
- Full PHPUnit run: 1,372 tests and 7,489 assertions on PHP 8.4.26; 108 failures, no errors, 8 PHPUnit notices and 4 skipped. Most failures are stale static web-surface contracts; this release is not described as having a green test gate. Targeted core, registration, profile, add-on, store, packaging and migration checks passed.

# Forwext 1.0.927

## Forum mağazası
- Marketplace satıcı ilanlarından ayrı, herkese açık `/store` kataloğu eklendi. Misafirler ürünleri görebilir; satın alma ve sipariş geçmişi oturum/izin kontrolünden geçer.
- Üyelik ürünleri etkin abonelik planlarına bağlanır; ürün fiyatı, para birimi ve süre planla eşleşmelidir. Üyelik tahsilatı mevcut güvenli abonelik sağlayıcı akışına yönlendirilir.
- Reklam ve süresiz ürünler için mağaza siparişi, sağlayıcı checkout'u ve imzalı webhook durum takibi eklendi. Ödenen siparişler yönetim panelinden teslim edilir; ödeme kanıtı olmadan sipariş ödenmiş yapılamaz.
- `/admin/store` ile ürün kataloğu, yayına alma ve sipariş teslimi ayrı `store.manage` izniyle yönetilir. Mağaza verileri Marketplace tablolarından ayrıdır; kullanıcı dil seçimine göre Türkçe/İngilizce arayüz kullanılır.
- Üyelik planı katalog fiyatından sonra değiştirilirse eski fiyat gösterilerek satın alma başlatılamaz; tekrarlanan ve başka siparişe ait webhook olayları reddedilir.

## Release quality
- İlk taraf mağaza migrasyonu ve ana gezinme kaydı için regresyon doğrulamaları eklendi.
- Paket sürüm başlığı eşleşmesi CI sürüm doğrulamasına eklendi.

## Known limitations
- Legacy migrations still contain deprecated MySQL `VALUES(column)` upsert expressions. They remain supported in MySQL 8.4; a blanket rewrite needs MySQL/MariaDB migration-matrix verification and is not silently applied here.
- Full local PHPUnit run (PHP 8.4.26): 1,370 tests, 7,379 assertions, 22 errors, 113 failures, 8 notices and 4 skipped. GitHub PHP 8.4 and 8.5 web-surface qualification each report 96 contract failures; Chromium responsive/accessibility regression also fails. Security, performance, and the MySQL 8.4 / MariaDB 10.11 install, upgrade, and module migration checks pass. The release is not represented as having a green test gate. New store permission, migration registry, navigation and webhook routing checks passed separately.

## English summary
- Added a first-party `/store` catalog and `/admin/store` management area, separate from Marketplace listings and order data.
- Membership products link to active subscription plans and are priced/activated through the existing subscription checkout. Advertising and permanent products have independent store orders, provider checkout and signed webhook payment confirmation; staff fulfill paid orders.
- Added scoped `store.purchase` and `store.manage` permissions plus migration and navigation regression checks.
- CI now validates the release notes version header. The full local PHPUnit run has 22 errors and 113 failures; the new store checks pass separately. Legacy MySQL `VALUES(column)` upserts remain for compatibility pending a verified MySQL/MariaDB migration matrix.

# Forwext 1.0.926

## Düzeltme
- Kayıt politikası ayar anahtarları entegrasyon ayarı doğrulama kuralına tanıtıldı. Bu, katalog oluşturulurken oluşan çalışma zamanı hatasını ve tüm HTTP isteklerini etkileyen HTTP 500 sorununu giderir.

## Fix
- Registration policy keys are now accepted by integration setting validation, fixing the runtime exception that could cause HTTP 500 responses across the application.

## Dağıtım doğrulama notu
- Çalışma zamanı katalog duman kontrolü, PHP sözdizimi, paket ve güncelleme manifesti doğrulanmıştır.
- PHPUnit tam paketi çalıştırılmadı.

## Validation note
- Runtime catalog smoke check, PHP syntax, package and update manifest validation were performed.
- The full PHPUnit suite was not run.

## İyileştirmeler
- Kayıt politikası ACP içindeki Sistem ve Entegrasyonlar alanına taşındı: açık kayıt, yönetici onayı, yalnızca davetiyeyle kayıt ve kapalı seçenekleri artık panelden seçilebilir.
- E-posta doğrulaması ve kayıt deneme sınırları aynı alandan yönetilebilir; Turnstile gizli anahtarı şifreli sır deposunda kalır.
- Entegrasyon bölümleri ayrı izinlerle korunur. Gizli anahtar ekleme/değiştirme/silme için ayrıca hassas sır yönetimi izni gerekir.
- Eski `integration.manage` izni ve mevcut rol/grup atamaları geriye dönük uyumluluk için korunur. Yeni bölüm izinleri yönetici rol şablonuna eklenir; özel roller değiştirilmez.
- Salt okunur ayarların override değerini sıfırlama yolu hem arayüzde hem serviste kapatıldı.

## Improvements
- Registration mode, email verification and bounded registration attempt limits are configurable in the ACP.
- Integration sections now support scoped permissions; changing or deleting encrypted secrets requires an additional secret-management permission.
- The existing `integration.manage` permission remains compatible. Custom group and role assignments are preserved; the administrator template receives the new grants.
- Read-only integration settings can no longer have generated overrides reset from the UI or service.

## Dağıtım doğrulama notu
- PHP kaynak dosyalarının sözdizimi kontrolü geçti. FULL arşivinde beklenen dosyalar ve üretim dışı dosya hariç tutmaları kontrol edildi; UPDATE manifesti uygulama denetleyicisinden geçti.
- Tam PHPUnit paketi çalıştırılmadı; bu sürüm için testlerin geçtiği iddia edilmiyor.

## Validation note
- PHP source syntax checks passed. FULL package contents and developer-file exclusions were inspected; the UPDATE manifest passed the application package inspector.
- The full PHPUnit suite was not run; this release does not claim that the test suite passed.

## Önceki sürüm notları · 1.0.924

### Düzeltmeler
- FULL paket derlemesi sürüme ait eski staging içeriğini temizler; `CHANGELOG.md` üretim ZIP’lerine alınmaz ve paket doğrulaması bunu şart koşar.
- UPDATE manifesti, eski paketlerde bulunan `CHANGELOG.md` dosyasını kurulumdan kaldırır.
- Service worker önbellek anahtarı 1.0.924 sürümüne yükseltilir ve birleşik `site-core.css` içindeki `page-loader.css` dosyasını ayrı bir önbellek isteği olarak tekrar indirmez.
- Önceki sürümde doğrulanan web-yüzeyi test borcu bu sürümde de açıkça kaydedilmiştir; yönetim paneli kapsamı değiştirilmemiştir.

### Fixes
- The FULL package build clears stale version staging content; `CHANGELOG.md` is excluded from production ZIPs and the package verifier rejects it.
- The UPDATE manifest removes `CHANGELOG.md` from installations upgraded from older packages.
- The service worker cache key advances to 1.0.924 and no longer precaches `page-loader.css` separately because it is already part of `site-core.css`.
- The existing web-surface test debt is documented; administration-panel scope is unchanged.

---

# Forwext 1.0.923

## Düzeltmeler
- Marketplace güven kartlarının koyu temada beyaz kalmasına neden olan açık tema gradyanı kaldırıldı. Kart yüzeyi, başlık, açıklama ve ikon kontrastı koyu tema değişkenlerine bağlandı.
- Service worker önbelleği 1.0.923 sürümünde yenilendi.
- UPDATE paketi 1.0.922 kurulumlarını yükseltir.

## Fixes
- Removed the light-theme gradient that kept Marketplace trust cards white in dark mode. Card surfaces, headings, descriptions and icons now use dark-theme colors.
- Updated the service worker cache key for 1.0.923.
- The UPDATE package upgrades installations from 1.0.922.

---

# Forwext 1.0.922

## Düzeltmeler
- Ortak site stilleri tek `site-core.css` dosyasında birleştirildi. Ana kabuktaki altı statik CSS isteği bire iner; site arka planı ve sayfaya özel stiller ayrı kalır.
- Service worker yeni stil paketini çevrimdışı önbelleğe alır ve önbellek sürümü yenilenir.
- Paket içi değişiklik geçmişinde 1.0.919, 1.0.920 ve 1.0.921 ara sürümleri de bulunur.
- UPDATE paketi 1.0.921 kurulumlarını yükseltir.

## Fixes
- Combined the shared site styles into one `site-core.css` request. The six static stylesheet requests in the shared shell become one; the background and page-specific styles remain separate.
- The service worker precaches the combined stylesheet and uses a new cache version.
- Added the 1.0.919, 1.0.920 and 1.0.921 history sections to the in-package release notes.
- The UPDATE package upgrades from version 1.0.921.

---

# Forwext 1.0.921

## Düzeltmeler
- Tema düğmesi artık Sistem, Açık ve Koyu modları arasında geçiş yapar. Sistem modu işletim sistemi tercihine anında uyar.
- Hata bildirimi penceresi ile erişim/sunucu hata ekranları Sistem temasına uyar; hata formu yönlendirmelerinde seçili tema korunur.
- Eski veritabanı şemalarında puan sıralaması, gönderi tabloları kullanılamıyorsa görünürlük kurallarını koruyan hesap yaşı verisiyle çalışmayı sürdürür.
- Sıralama ve genel istek hata kayıtlarına SQLSTATE ve sürücü kodu eklendi; hassas SQL/metin günlüklenmez.
- Portföy test deposu yeni arayüz metotlarını uygular ve eski paket uyumluluğu testi mevcut paketleme iş akışına göre düzeltildi.
- Güvenlik ve paket iş akışlarında JavaScript bağımlılıkları kilit dosyasından tekrarlanabilir biçimde kurulur.
- Yönetim panelinde değişiklik yoktur. UPDATE paketi 1.0.920 kurulumlarından yükseltir.

## Fixes
- Added System, Light and Dark theme cycling. System mode follows the operating system preference and updates live.
- Error-report dialogs and standalone access/server error pages follow System theme; embedded form redirects preserve the selected preference.
- Points rankings fall back to account-age data when legacy schemas lack reaction or post tables, while retaining profile-visibility rules.
- Added safe SQLSTATE and database driver codes to ranking and request error logs without logging SQL or personal data.
- Updated the portfolio in-memory test repository and the legacy package compatibility contract.
- Made JavaScript dependency installation deterministic in security and release workflows by using the lockfile.
- No administration-panel changes. The UPDATE package upgrades from version 1.0.920.

---

# Forwext 1.0.920

## Düzeltmeler
- Üye puanı sıralaması artık sorguda bulunmayan `metrics.points` alanını kullanmaz.
- Eski şemalardaki hesap yaşı yedeği doğru sıralama alanıyla çalışır.

## Fixes
- Member point ranking no longer sorts by the nonexistent `metrics.points` field.
- The legacy account-age fallback uses the computed ranking value.

---

# Forwext 1.0.919

## Düzeltmeler
- Bakım modu, zorunlu MFA kaydı için `/mfa/enroll` rotasına izin verir.
- Erişim engeli sayfasındaki hesap bağlantısı kurulum alt yolunu ve seçili dili izler.
- FULL kurulum paketi doğrudan ZIP köküne açılır.

## Fixes
- Maintenance mode allows the mandatory MFA enrollment route.
- Forbidden-page account links follow the installation base path and selected language.
- The FULL installation archive uses a flat root.

---

# Forwext 1.0.918

## Düzeltmeler
- Hesap alanlarında açık, koyu ve sistem teması tutarlı hale getirildi; hata bildirimi penceresi de tema tercihini izler.
- Hata bildirimi ekleri dosya başına 2 MiB ve en fazla beş dosyayla sınırlandırıldı.
- Kişisel veri dışa aktarımında başka üyelerin ve moderasyon kayıtlarının dahil edilmesi engellendi.
- Resmî Next.js ön yüzü ve bağımlılık kilidi güncellendi.
- FULL ve 1.0.917 sürümünden UPDATE paketleri yayımlandı.

## Fixes
- Light, dark and system theme styling was aligned across account surfaces and the bug report dialog.
- Bug report attachments were limited to 2 MiB per file and five files per report.
- Personal data exports were hardened against including unrelated users and moderation records.
- Updated the official Next.js frontend workspace and dependency lock.
- Published FULL and UPDATE packages from version 1.0.917.

---

# Forwext 1.0.917


## Düzeltmeler
- Hesap verisi dışa aktarımı sabit bir izin listesine alındı; moderasyon ve üçüncü taraf ilişkileri dışarı aktarılmaz.
- Veri dışa aktarma kullanıcı başına 5 dakikada 5 isteğe sınırlandı.
- Hata bildirimi ekleri sunucu tarafında da dosya başına 2 MiB ve en fazla 5 dosyayla kısıtlandı.
- Koyu temada hesap menüsü, profil görseli önizlemesi ve hata bildirim penceresindeki açık yüzeyler düzeltildi.
- Satıcı ödeme formu küçük ekranlarda hizalanır; hata/erişim sayfaları koyu tema tercihini izler.
- SSS sayfasındaki önbellek, giriş durumuna göre özel ve önbelleksiz yanıt döndürür.
- Mobil hesap menüsünü etkileyen bozuk CSS medya sorguları düzeltildi.
- Çekilişler, varsayılan gezinmede oturum açmamış kullanıcılara da gösterilir.
- FULL paketten test, doküman, araç, örnek ve ön yüz geliştirme kaynakları çıkarıldı.
- Yönetim paneli değişiklik kapsamı dışındadır.
- UPDATE paketi 1.0.916 sürümünden yükseltir.

## Fixes
- Restricted account exports to an explicit table, column, and ownership allowlist; moderation records and third-party relationship records are excluded.
- Rate-limited exports to five requests per user every five minutes.
- Enforced a 2 MiB per-file limit and five-file maximum for bug report attachments on the server.
- Fixed dark-theme surfaces in the account menu, profile media previews and bug report dialog.
- Improved the seller payout form layout on small screens and made error pages follow the dark-theme preference.
- Made FAQ responses private and non-cacheable so authenticated and guest content cannot be mixed by caches.
- Repaired invalid mobile account-menu CSS media queries.
- Made Giveaways visible in default navigation to signed-out visitors.
- Excluded tests, docs, tools, examples and frontend development sources from FULL packages.
- No administration-panel changes are included.
- The UPDATE package upgrades from version 1.0.916.

---

# Forwext 1.0.916

## Düzeltmeler
- Hata bildirimi penceresindeki beyaz alanlar ve form kontrolleri koyu tema paletine alındı.
- Gömülü form artık site temasını takip eder.
- Yönetim paneli ve açık tema değiştirilmedi.
- UPDATE paketi 1.0.915 sürümünden yükseltir.

## Fixes
- Fixed the white dialog, header and form surfaces in the dark theme.
- The embedded report form now follows the selected site theme.
- The admin panel and light appearance were left unchanged.
- The UPDATE package upgrades from version 1.0.915.

---

# Forwext 1.0.915

## Düzeltmeler
- Hesap merkezi yan panel başlığı koyu tema yüzeyiyle eşitlendi.
- Yetkili araçları bölümü, başlığı ve bağlantıları koyu temaya uyarlandı.
- Yönetim paneli ve açık tema değiştirilmedi.
- UPDATE paketi 1.0.914 sürümünden yükseltir.

## Fixes
- Matched the account sidebar heading to the dark surface.
- Fixed light backgrounds in the staff tools section, heading and links.
- The admin panel and light appearance were left unchanged.
- The UPDATE package upgrades from version 1.0.914.

---

# Forwext 1.0.914

## Düzeltmeler
- Yetkili menüsü düğmeleri, çıkış bağlantısı ve hesap özeti kullanıcı adı koyu temada okunaklı hale getirildi.
- Yönetim paneli ve açık tema değiştirilmedi.
- UPDATE paketi 1.0.913 sürümünden yükseltir.

## Fixes
- Improved dark-theme contrast for staff menu actions, logout and the account summary username.
- The admin panel and light appearance were left unchanged.
- The UPDATE package upgrades from version 1.0.913.

---

# Forwext 1.0.913

## Düzeltmeler
- Hesap açılır menüsü ve hesap ayarları yan panel başlığındaki açık renk yüzeyler koyu temaya uyarlandı.
- Avatar ve banner görsel önizleme alanları koyu yüzey ve okunabilir simge/metin kullanır.
- UPDATE paketi 1.0.912 sürümünden yükseltir.

## Fixes
- Fixed remaining light surfaces in the account menu and account settings sidebar for dark appearance.
- Updated empty avatar and banner previews to use dark surfaces with visible icon and copy.
- The UPDATE package upgrades from version 1.0.912.

---
# Forwext 1.0.912

## Düzeltmeler
- Canlı koyu tema denetiminde bulunan üye dizini/slayt arka planı, mobil menü, forum sayaçları ve hesap özeti kontrast sorunları giderildi.
- Puan sıralaması, eski kurulumlarda tepki tabloları yoksa hesap yaşı ve görünür mesajlarla çalışır.
- Yönetim paneli ve açık görünüm değiştirilmedi.
- Destek talebi ekleri dosya başına en fazla 2 MiB olarak kalır.
- UPDATE paketi 1.0.911 sürümünden yükseltir.

## Fixes
- Fixed dark-theme contrast in the live member directory, mobile navigation, forum counts and account summary.
- Points ranking falls back to account age and visible posts when reaction tables are unavailable on older installations.
- The admin panel and light appearance were left unchanged.
- Support ticket attachments remain limited to 2 MiB per file.
- The UPDATE package upgrades from version 1.0.911.

---
# Forwext 1.0.911

## Düzeltmeler
- Koyu görünümde hesap menüsü, cüzdan boş durumları ve bazı hesap/Marketplace kartlarının kontrastı düzeltildi.
- Satıcı ödeme formu ekran genişliğine uyumlu hale getirildi.
- Destek taleplerine eklenen her dosya için sunucu tarafı sınırı 2 MiB oldu (en fazla 5 dosya).
- UPDATE paketi 1.0.910 sürümünden yükseltir.

## Fixes
- Improved dark-mode contrast in the account menu, wallet empty states and selected account/marketplace surfaces.
- Made the seller payout form responsive.
- Support ticket attachments are now limited server-side to 2 MiB per file, with up to five files.
- The UPDATE package upgrades from version 1.0.910.

---
# Forwext 1.0.910

## Düzeltmeler
- SSS sayfasının kişiye özel gezinme ve oturum bilgisi artık ortak önbellekte tutulmuyor; oturum açmış kullanıcılara eski misafir başlığı gösterilmiyor.
- Oturum açmış kullanıcıların “Diğer” menüsündeki Çekilişler bağlantısı tüm varsayılan sayfalarda tutarlı.
- Koyu temada ana sayfa boş durumları ve paylaşım araçları, Marketplace kartları, sunucu kategori listesi, üye dizini ve üye profil penceresinin renkleri/kontrastı iyileştirildi.
- Sayfa yükleme ekranı koyu temada açık renkli tam ekran yüzey bırakmıyor.
- Yönetim paneli ve açık görünüm değiştirilmedi.
- UPDATE paketi 1.0.909 sürümünden yükseltir.

## Fixes
- The FAQ page no longer exposes its user-specific navigation and session shell to shared caching, preventing a stale guest header from appearing after sign-in.
- The Giveaways link now appears consistently in the default More menu for signed-in users across pages.
- Improved dark-theme surfaces and contrast for homepage empty states and share controls, Marketplace cards, server categories, member directory and member profile popover.
- The page loader now uses the dark palette instead of a bright full-screen surface.
- The light appearance and admin panel were left unchanged.
- The UPDATE package upgrades from version 1.0.909.

---
# Forwext 1.0.908

## Koyu görünüm sayfa kapsamı
- Yardım Merkezi kartları, SSS satırları ve hero metinleri koyu görünümde okunaklı hale getirildi.
- Forum akışı ve filtre bağlantıları, Marketplace kategori/filtre/sepet/satıcı bölümleri, grup etkinlikleri, portfolyo yönetimi ve sunucu arama alanlarındaki sabit açık yüzeyler düzeltildi.
- Üye profil sekmeleri ve birincil düğmeler koyu modda tutarlı kontrasta geçirildi.
- Marka yeşilleri korundu; açık görünüm ve yönetim paneli paleti değiştirilmedi.
- UPDATE paketi 1.0.907 kurulumlarından yükseltir.

## Dark appearance page coverage
- Fixed contrast for Help Center cards, FAQ rows and hero copy in dark appearance.
- Corrected fixed light surfaces across forum feeds and filters, Marketplace categories/filters/cart/seller areas, group events, portfolio management and server search.
- Matched profile tabs and primary buttons to the dark palette with clear contrast.
- Preserved Forwext greens, light appearance and the admin palette.
- The UPDATE package upgrades from 1.0.907.

---

# Forwext 1.0.907

## Koyu görünüm sayfa düzeltmeleri
- Marketplace, forum, sunucu dizini, üye kartları, profil penceresi ve portfolyo aramasındaki açık kalan yüzeyler koyu modla uyumlu hale getirildi.
- Başlık, istatistik, kategori ve slider metinlerinin kontrastı düzeltildi; yeşil marka vurguları korundu.
- Açık tema ve yönetim panelinin renkleri değiştirilmedi.
- UPDATE paketi 1.0.906 kurulumlarından yükseltir.

## Dark appearance page fixes
- Remaining light surfaces across Marketplace, forums, server directory, member cards, profile popovers and portfolio search now match dark appearance.
- Improved contrast for headings, statistics, categories and carousel controls while retaining the green brand accents.
- Light appearance and the admin panel palette remain unchanged.
- The UPDATE package upgrades from 1.0.906.

---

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

# Forwext 1.0.909

## Koyu görünüm ve bağlantı düzeltmeleri
- Forum kategori simgeleri, Marketplace kategori kartları ve portfolyo sekmelerindeki açık renk bloklar koyu yüzeylerle değiştirildi.
- Zengin metin editörü araçları ve hesap/ilan yüzeylerinin koyu tema okunabilirliği iyileştirildi.
- İçerik yolu kontrastı artırıldı ve çekiliş sayfasındaki Topluluk bağlantısı düzeltildi.
- Yönetim paneli görünümü değişmedi.
- UPDATE paketi 1.0.908'den yükseltir.

## Dark appearance and link fixes
- Fixed light blocks on forum category icons, Marketplace category cards and portfolio tabs.
- Improved dark-mode readability for rich-text editor tools and account/listing surfaces.
- Improved breadcrumb contrast and corrected the Community link on the giveaway page.
- Admin panel appearance is unchanged.
- The UPDATE package upgrades from 1.0.908.

---
# Forwext 1.0.932

## Düzeltmeler ve doğrulama
- Koyu tema hata bildirimi penceresi ve gömülü formu, normal site ve yönetim paneli yüzeylerinde koyu renk paleti ve sistem yazı tipiyle tutarlı hale getirildi. Derlenmiş `site-core.css` yenilendi.
- Uygulanmış idempotent migrasyonun şema doğrulaması eksik tablo bulursa tekrar çalıştığını sınayan migrasyon regresyon testi eklendi. Bu, eksik `forwext_store_products` tablosunun güncelleme migrasyonuyla yeniden kurulmasını doğrular; güncelleme uygulamada yerleşik güncelleyiciyle yapılmalıdır.
- Güncel CSRF kapsamları, hesap/özel mesajlar, sistem operasyonları ve tema izin adları için web-yüzeyi test sözleşmeleri uygulamayla eşitlendi.
- Hedefli kontroller: koyu tema, migrasyon ve güncellenen web-yüzeyi grupları geçti. Tam PHPUnit: 1.370 test, 7.898 assertion; 57 başarısızlık, 8 bildirim, 4 atlanan test. Kalan web-yüzeyi sözleşmeleri sürüm notlarında açık borç olarak tutulur; tam test kapısı yeşil değildir.
- `ON DUPLICATE KEY UPDATE ... VALUES(col)` kullanan tarihsel migrasyonlar kaynak parmak izi ve MariaDB uyumluluğu nedeniyle değiştirilmedi. MySQL 8.4 deprecated uyarı riski sürüyor ve sürücüler arası uyumlu ayrı bir geçiş gerektiriyor.

## Fixes and verification
- The dark-theme bug-report dialog and embedded form now use consistent dark colors and system fonts on public and administration surfaces. The compiled `site-core.css` bundle was rebuilt.
- Added a migration regression test proving an applied idempotent migration is rerun when schema verification finds a missing table. This verifies repair of the missing `forwext_store_products` table through the update migration; apply the update with the built-in updater.
- Updated web-surface test contracts for the current CSRF scopes, account/conversation labels, system operations, and theme permission key.
- Targeted dark-theme, migration, and updated web-surface groups passed. Full PHPUnit: 1,370 tests, 7,898 assertions; 57 failures, 8 notices, 4 skipped. Remaining web-surface contracts are recorded as open debt; the full test gate is not green.
- Historical migrations using `ON DUPLICATE KEY UPDATE ... VALUES(col)` were not edited because of installed-source fingerprints and MariaDB compatibility. The MySQL 8.4 deprecation warning risk remains and requires a separate cross-driver migration.
