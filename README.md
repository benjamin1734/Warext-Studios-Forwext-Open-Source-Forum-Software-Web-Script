# Forwext

Forwext, Warext Studios tarafından geliştirilen modern, kaynak kodu erişilebilir bir topluluk forum altyapısıdır. PHP 8.4.26+ (8.4 serisi) veya PHP 8.5.11+, MySQL/MariaDB ve Apache veya Nginx üzerinde çalışır.

## Lisans

1.0.846 ve sonrasında Warext Studios tarafından ilk kez bu koşullarla yayımlanan sürümler [Forwext Attribution License 1.0](LICENSE) ile dağıtılır. Lisans, herkese açık şekilde çalıştırılan kurulumlarda kullanıcıya görünen site footer'ında şu kredinin ve portföy bağlantısının korunmasını şart koşar: **This site was designed and developed by benjamin17.** Önceki sürümler, dağıtıldıkları sırada kendileriyle birlikte gelen lisans koşullarına tabi olmaya devam eder. Üçüncü taraf bileşenler kendi lisanslarında kalır; ayrıntılar için `THIRD_PARTY_NOTICES.md` dosyasına bakın.

Bu lisans OSI onaylı bir açık kaynak lisansı değildir. Koşulları dağıtım veya canlı kullanım öncesinde hukuk uzmanına inceletin. Ayrıntılar ve kapsam için [`docs/licensing.md`](docs/licensing.md) dosyasına bakın.

## Neler var?

- Forumlar, kategoriler, konular, mesajlar, arama ve içerik keşfi
- Üyelik, profil, hesap merkezi, davetler, imza, bildirimler ve mesajlaşma
- Reaksiyonlar, yer imleri, takipler, profil duvarı ve medya alanları
- Moderasyon, raporlar, denetim kayıtları, görev kuyruğu ve destek akışları
- Yönetim paneli: topluluk, izinler, görünüm, navigasyon, entegrasyonlar, yedekler ve sistem işlemleri
- API v1, OpenAPI sözleşmesi, webhook teslimatları, MFA (TOTP, kurtarma kodu, passkey ve SMTP üzerinden e-posta kodu), CAPTCHA ve güvenlik başlıkları
- XenForo tipi görünür `/whats-new` içerik keşfi ve mobil/PWA kurulabilirlik
- Doğrulanmış full ve differential update paketleri

## Gereksinimler

- PHP 8.4.26+ (8.4 serisi) veya PHP 8.5.11+
- PHP PDO MySQL, mbstring, intl, json, openssl, fileinfo ve zip uzantıları
- MySQL 8.0+ veya MariaDB 10.6+
- Apache `mod_rewrite` veya eşdeğer Nginx front-controller yönlendirmesi
- HTTPS (üretim kullanımı için zorunlu)

## Hızlı kurulum

1. Full ZIP’i açın ve içindeki `forwext-<sürüm>/` klasörünün içeriğini alan adının document root’una yükleyin.
2. `storage/`, `storage/files/`, `storage/logs/`, `storage/backups/` ve `config/` yazılabilir olmalıdır.
3. Alan adını `install.php` adresine yönlendirin.
4. Veritabanı, yönetici hesabı ve site ayarlarını installer üzerinden tanımlayın.
5. Kurulum tamamlandıktan sonra `install.php` erişimini web sunucusunda kapatın veya installer kilidinin oluştuğunu doğrulayın.

Installer eksik PHP uzantılarını, yazma izinlerini, HTTPS/proxy ayarlarını ve veritabanı bağlantısını kontrol eder. Başarısız preflight ile kurulum tamamlanmaz.

## Güncelleme

1. Güncelleme başlamadan önce veritabanı ve `storage/` yedeği alın.
2. Admin panelindeki sistem güncelleme ekranına `forwext-v<hedef>-update.zip` dosyasını yükleyin.
3. Paket kaynağının mevcut kurulum sürümüyle eşleştiğini ve SHA-256 manifest doğrulamasının geçtiğini kontrol edin.
4. Güncelleme sırasında bakım modu açık kalır; dosya transaction’ı hata durumunda rollback snapshot’ını kullanır.
5. Güncelleme sonrası admin sistem sağlığı, cron/queue durumu, giriş, yeni konu, cevap, dosya yükleme ve mobil görünümü kontrol edin.

Update paketleri `config/`, kullanıcı yüklemeleri, loglar, yedekler ve kurulum sürümü gibi mutable verileri değiştirmez. Aynı içerikteki mevcut hedef dosyalar idempotent kabul edilir; farklı içerikteki beklenmeyen dosyalar üzerine yazılmaz.

## Üretim sağlık kontrolü

Kurulum veya güncelleme sonrasında document root içinden aşağıdaki komutla PHP uzantılarını, sürümü, yazma izinlerini, kurulum durumunu, korunması gereken dosyaları ve Apache yönlendirmesini tek seferde doğrulayın:

```bash
php bin/forwext-health.php
```

CI veya izleme sistemleri için makine okunur çıktı alınabilir. `--strict`, uyarıları da başarısız sonuç olarak değerlendirir:

```bash
php bin/forwext-health.php --json
php bin/forwext-health.php --json --strict
php bin/forwext-health.php --json --expect-version=1.0.53
```

Health kontrolü kurulu `installed-version.json` değerini dağıtım kökündeki `VERSION` dosyasıyla karşılaştırır. `--expect-version` verildiğinde dağıtımın beklenen release sürümü olduğu ayrıca doğrulanır.

## Arama indeksi ve arka plan görevi

Arama indeksinin ilk kurulumu ve periyodik güncellemesi için `docs/search-index-maintenance.md` belgesindeki worker ve görev zamanlayıcı adımlarını uygulayın. Yeni içeriklerin aramada görünmesi için worker'ı düzenli çalıştırın; kurulum veya eski veritabanı aktarımından sonra bir defa `--rebuild` ile mevcut içerikleri indeksleyin.

Kurulum yapılmış canlı alan adının public sayfalarını ve temel güvenlik başlıklarını salt-okunur biçimde test etmek için smoke test çalıştırılabilir:

```bash
php bin/forwext-smoke.php https://forum.example.com
php bin/forwext-smoke.php --url=https://forum.example.com --json
php bin/forwext-smoke.php https://forum.example.com --max-ms=1200 --strict
```

Smoke test; ana forum, `whats-new`, üyeler, yardım, robots, sitemap, RSS/Atom, PWA manifest ve temel misafir hesap erişim yollarını kontrol eder. HTTP 5xx veya cevap alınamaması başarısız; beklenmeyen 4xx, hatalı Content-Type, eksik güvenlik başlığı, beklenmeyen durum kodu veya eksik erişim ekranı uyarı olarak raporlanır.

Salt-okunur giriş yapılmış kontroller için oturum çerezini pakete yazmadan çalışma anında verin. Çerez hiçbir sonuçta yazdırılmaz; araç önce misafir, sonra giriş yapılmış modu çalıştırır:

```bash
FORWEXT_SMOKE_COOKIE='forwext_session=...' php bin/forwext-smoke.php https://forum.example.com --json
php bin/forwext-smoke.php https://forum.example.com --cookie-file=/secure/forwext-cookie.txt --json
```

Giriş yapılmış modda kontrol edilen rotalar 200 HTML ve güvenlik başlıklarını bekler. CSV/indirme gibi HTML istemeyen çağrılar için çerez verilse bile araç içerik sözleşmesini değiştirmez.

`--max-ms=N` her salt-okunur isteğin yanıt süresini ölçer ve bütçe aşımını uyarı olarak raporlar. `--strict` kullanıldığında uyarılar da işlemi başarısız yapar. Metin çıktısında her rota için mod, HTTP durumu ve milisaniye süresi; JSON çıktısında `duration_ms`, `performance_budget_ms` ve `strict` alanları bulunur.

## Üretim güvenliği

Forwext v1.0.57 ve sonrası PHP 8.4.26+ (8.4 serisi) veya PHP 8.5.11+ sürümünü zorunlu tutar. PHP 8.4.25 ve altındaki 8.4 sürümleri ile PHP 8.5.0-8.5.10 aralığı ana uygulama ve installer tarafından gereksinim ekranında durdurulur.

- HTTPS ve güvenli cookie ayarlarını kullanın.
- `config/secret.key`, `config/generated.php` ve `storage/secrets/` dosyalarını web’den erişilemez tutun.
- Veritabanı hesabına yalnızca gerekli yetkileri verin.
- Yedekleri document root dışında veya ayrı erişim kontrollü depolamada saklayın.
- Admin MFA/WebAuthn ve güçlü parola politikalarını etkinleştirin. E-posta kodlu MFA için doğrulanmış hesap e-postası ve çalışan SMTP teslimatı gerekir.
- Production hata çıktısını ziyaretçiye açmayın; sistem loglarını admin panelinden izleyin.
- Güncellemeleri yalnızca güvenilir, checksum doğrulaması geçen paketlerle yapın.

## URL yüzeyi

- `/forums` forum ana sayfası
- `/whats-new` ve `/whats-new/<mode>` içerik keşfi
- `/members`, `/profile/<username>` üye ve profil yüzeyi
- `/account` hesap merkezi
- `/admin` yönetim paneli
- `/api/v1` API v1 ve `/api/v1/openapi.json` OpenAPI 3.0.3 sözleşmesi (public endpoint'ler anonim, private endpoint'ler Bearer API key olarak işaretlenir; ortak hata şeması ve 405/429/500 cevapları tanımlıdır)
- `/robots.txt`, `/sitemap.xml`, `/feed.rss`, `/feed.atom` SEO/feed yüzeyi

## Lisans ve katkı

Lisans ve üçüncü taraf bildirimleri için `LICENSE` ve `THIRD_PARTY_NOTICES.md` dosyalarına bakın. Katkı kuralları `CONTRIBUTING.md` içindedir.
