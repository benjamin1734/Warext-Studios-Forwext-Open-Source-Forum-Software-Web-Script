# PWA ve güvenlik başlıklarının dağıtım kontrolü

## Service worker

Tarayıcıda /sw.js isteği 200 dönmeli, Content-Type JavaScript olmalı ve yanıt HTML içermemelidir. Alt dizin kurulumunda adres /alt-dizin/sw.js olur. Uygulama sabit public/sw.js dosyasını PHP rotasından sunabilir. Apache kök dizin kuralı sürüm eşitlemesi sırasında yönetilir. Mevcut .htaccess dosyası yazılabilir değilse kuralı hosting yöneticisi eklemelidir.

Nginx üzerinde proje kökü belge kökü ise mevcut PHP front-controller yapılandırmasına aşağıdaki eşlemeyi ekleyin.

```nginx
location = /sw.js {
    rewrite ^ /index.php last;
}
```

Belge kökü public/ ise public/sw.js dosyası doğrudan sunulabilir. MIME eşlemesini ve kapsamı doğrulayın. Alt dizin kullanılıyorsa konum ve yönlendirmeyi kurulum yoluna uyarlayın. Proje köküne genel dosya erişimi açmayın.

## CSP

Canlı yanıtı curl -I ile ve tarayıcının Network panelinden kontrol edin. Uygulama script-src 'self' üretir. Yanıtta unsafe-eval, unsafe-inline veya https: script kaynakları görülüyorsa CDN, ters proxy ve web sunucusu başlıklarını da inceleyin. Birden fazla CSP başlığı tarayıcıda birlikte uygulanır. Üretimde değişiklikten önce oturum açma, ödeme ve yönetim ekranlarını test edin.

HSTS preload ve Trusted Types ayrı dağıtım kararlarıdır. Alan adının tüm alt alanları ve üçüncü taraf kod uyumluluğu değerlendirilmeden etkinleştirmeyin.

## Arka plan CSS önbelleği

/site-background.css yönetici ayarlarına bağlıdır. ETag ile yeniden doğrulanır ve kısa süreli önbellek kullanır. Aynı URL için uzun süreli önbellek yönetici değişikliklerinin geç görünmesine yol açabilir.
