# Forwext üretim kurulum rehberi

## 1. Web sunucusu

Apache kullanıyorsanız kök `.htaccess` ve `public/.htaccess` dosyalarını değiştirmeden koruyun; `mod_rewrite` açık olmalıdır. PWA manifesti `/manifest.webmanifest` rotasından uygulama tarafından `application/manifest+json` içerik türüyle sunulur; dosya kökte statik olarak bulunmadığı için Apache ve Nginx aynı başlığı alır. Nginx kullanıyorsanız bilinmeyen yolları `index.php`’ye, statik `/assets/*` yollarını `public/assets/` dizinine yönlendirin.

Kök `.htaccess`, 403 ve 404 yanıtlarını paketteki `403.shtml` ve `404.shtml` sayfalarına yönlendirir. LiteSpeed/Apache bu dosyaları veya `storage/**/.htaccess` dosyalarını okuyamıyorsa istek engelleme kuralları çalışmayabilir ve sunucu hata günlüğüne izin hatası yazabilir.

Document root Forwext kök klasörü olmalıdır. `app`, `core`, `database`, `config`, `storage` ve `vendor` dizinlerini ayrı bir public klasör gibi yayınlamayın.

## 2. PHP ve veritabanı

PHP 8.4.26+ (8.4 serisi) veya PHP 8.5.11+ ve PDO MySQL gereklidir. `config/defaults.php` varsayılanları gösterir; gerçek sırları kaynak dosyalara yazmayın. Installer, veritabanı parolasını secret store üzerinden üretir.

## 3. Yazma izinleri

Installer sırasında aşağıdaki dizinler PHP kullanıcısı tarafından yazılabilir olmalıdır:

- `config/`
- `storage/`
- `storage/files/`
- `storage/logs/`
- `storage/backups/`
- `storage/update/`

Üretimde tüm kaynak kodu ve `vendor/` dizinini yazılabilir bırakmayın.

LiteSpeed/cPanel kullanıyorsanız `.htaccess` dosyalarının sahibinin hosting hesabınız veya PHP çalışan kullanıcısıyla uyumlu olduğunu ve dosya izinlerinin genellikle `644`, üst dizinlerde geçiş (execute) izninin genellikle `755` olduğunu doğrulayın. PHP yazma gerektiren `storage/` ve `config/` dizinlerini hosting hesabının PHP kullanıcısına ait yapın; sağlayıcının önerdiği en dar yazma iznini kullanın. `777` verme. cPanel Dosya Yöneticisi sahipliği değiştiremiyorsa hosting sağlayıcısından `storage/.htaccess`, `storage/logs/.htaccess` ve `storage/sessions/.htaccess` sahipliğini/okuma izinlerini düzeltmesini isteyin. Sağlık denetimi bu dosyalardaki erişim sorunlarını `web.storage-protection` uyarısında gösterir.

Bu proje klasöründeki `.htaccess` yalnız Forwext sanal hostuna uygulanır. Aynı sunucudaki `forum.warext.com` veya başka sanal hostlarda görülen hata sayfası/izin kayıtları, ilgili alan adının kendi document root ve hosting ayarlarında düzeltilmelidir.

## 4. Proxy ve HTTPS

TLS sonlandırması reverse proxy’de yapılıyorsa trusted proxy ayarlarını doğru tanımlayın. Yanlış proxy güveni istemci IP’si, HTTPS tespiti ve rate limit davranışını bozabilir. Üretim ortamında HTTPS olmadan giriş, MFA ve cookie güvenliği tamamlanmış sayılmaz.

## 5. Güncelleme öncesi kontrol

- Veritabanı dump’ı alın.
- `storage/files/` ve `storage/` yedeğini alın.
- Aktif PHP sürümünü doğrulayın.
- Admin panelinden sistem sağlığı ve başarısız görevleri kontrol edin.
- Update ZIP’in `update-manifest.json` ve SHA-256 doğrulamasını geçirdiğini kontrol edin.

## 6. Güncelleme sonrası kontrol

Giriş, çıkış, yeni konu, cevap, dosya ekleme, arama, bildirim, yönetim paneli, `/whats-new`, `/robots.txt` ve mobil menüyü kontrol edin. Hata varsa bakım modu kaydını ve admin sistem loglarını koruyun; rollback kararı vermeden önce kullanıcı verilerini silmeyin.
