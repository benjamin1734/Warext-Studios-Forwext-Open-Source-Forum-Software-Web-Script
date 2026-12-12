<?php

declare(strict_types=1);

namespace Forwext\App\Web\Store;

use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Store\ForumStoreService;
use Forwext\Core\Payment\PaymentAttemptState;
use Forwext\Core\Payment\PaymentProviderException;
use InvalidArgumentException;

/**
 * @phpstan-import-type StoreProduct from ForumStoreService
 * @phpstan-import-type StoreOrder from ForumStoreService
 * @phpstan-import-type ManagedStoreOrder from ForumStoreService
 */
final readonly class ForumStoreHandler implements RequestHandlerInterface
{
    public function __construct(
        private ForumStoreService $store,
        private TransactionalQueryExecutor $database,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
        private bool $management = false,
    ) {
    }

    public function handle(Request $request): Response
    {
        $actor = $this->viewers->resolve($request);
        if ($actor === null && ($this->management || $request->method() === HttpMethod::Post)) {
            return Response::redirect($this->basePath->prepend('/login'), 303)->withHeader('Cache-Control', 'no-store');
        }
        try {
            $csrf = $request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
            if ($request->method() === HttpMethod::Post && (!is_string($csrf) || $csrf === '')) {
                return Response::text('Internal Server Error', 500)->withHeader('Cache-Control', 'no-store');
            }
            $csrf = is_string($csrf) ? $csrf : '';
            $notice = '';
            if ($request->method() === HttpMethod::Post) {
                $body = $request->parsedBody();
                $action = $body['action'] ?? '';
                if (!is_string($action)) {
                    throw new InvalidArgumentException('Invalid store action.');
                }
                if ($this->management) {
                    if ($action === 'save_product') {
                        $this->store->saveProduct($actor, $body);
                    } elseif ($action === 'update_order') {
                        $this->store->updateOrder($actor, self::field($body, 'order_id', 32), self::field($body, 'status', 24), self::optional($body, 'staff_note', 1000) ?? '');
                    } else {
                        throw new InvalidArgumentException('Unknown store management action.');
                    }
                } else {
                    if ($action !== 'request_purchase') {
                        throw new InvalidArgumentException('Unknown store action.');
                    }
                    $purchaseActor = $actor;
                    if ($purchaseActor === null) {
                        throw new InvalidArgumentException('Sign-in is required to purchase.');
                    }
                    $payment = $this->store->requestPurchase(
                        $purchaseActor,
                        self::field($body, 'product_id', 32),
                        self::field($body, 'provider_key', 64),
                        self::field($body, 'idempotency_key', 32),
                        $this->basePath->prepend('/store'),
                        $this->basePath->prepend('/store'),
                        self::optional($body, 'buyer_note', 1000) ?? ''
                    );
                    if ($payment['state'] === PaymentAttemptState::RequiresAction && $payment['checkout_url'] !== null) {
                        return Response::redirect($payment['checkout_url'], 303)->withHeader('Cache-Control', 'no-store')
                            ->withHeader('Referrer-Policy', 'no-referrer')->withHeader('X-Robots-Tag', 'noindex,nofollow');
                    }
                    $notice = 'Ödeme durumu: ' . $payment['state']->value;
                }
                if ($this->management) {
                    $notice = 'Changes saved.';
                }
            }
            $products = $this->store->products(!$this->management);
            if ($this->management) {
                $html = $this->managementHtml($products, $this->store->orders($actor), $csrf, $notice, $actor->value());
            } else {
                $html = $this->storeHtml($products, $actor === null ? [] : $this->store->ordersForUser($actor), $csrf, $notice, $actor !== null, $actor?->value());
            }
            return Response::html($html)->withHeader('Cache-Control', $this->management || $actor !== null ? 'private, no-store' : 'public, max-age=60')
                ->withHeader('X-Robots-Tag', $this->management ? 'noindex,nofollow' : 'index,follow');
        } catch (PaymentProviderException) {
            return Response::text('Payment provider unavailable.', 502)->withHeader('Cache-Control', 'no-store');
        } catch (PermissionDeniedException) {
            return Response::text('Forbidden', 403)->withHeader('Cache-Control', 'no-store');
        } catch (InvalidArgumentException) {
            return Response::text('Bad Request', 400)->withHeader('Cache-Control', 'no-store');
        }
    }

    /**
     * @param list<StoreProduct> $products
     * @param list<StoreOrder> $orders
     */
    private function storeHtml(array $products, array $orders, string $csrf, string $notice, bool $authenticated, ?string $viewerId): string
    {
        $items = '';
        $providers = $this->store->checkoutProviderKeys();
        foreach ($products as $p) {
            $type = (string)$p['product_type'];
            $typeLabel = match ($type) {
                'membership'=>'Üyelik','advertising'=>'Reklam','permanent'=>'Süresiz ürün',default=>'Ürün'
            };
            $duration = $p['duration_days'] === null ? 'Süresiz' : (int)$p['duration_days'] . ' gün';
            $price = number_format(((int)$p['price_minor']) / 100, 2, ',', '.') . ' ' . self::e((string)$p['currency']);
            $description = nl2br(self::e((string)$p['description']));
            $availableProviders = $type === 'membership' ? array_values(array_intersect($this->store->subscriptionProviderKeys(), $providers)) : $providers;
            $action = $authenticated
                ? '<form method="post" action="' . self::e($this->basePath->prepend('/store')) . '"><input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="action" value="request_purchase"><input type="hidden" name="product_id" value="' . self::e((string)$p['product_id']) . '"><input type="hidden" name="idempotency_key" value="' . bin2hex(random_bytes(16)) . '"><label>Ödeme<select name="provider_key" required>' . $this->providerOptions($availableProviders) . '</select></label><label>Notunuz <input name="buyer_note" maxlength="1000"></label><button class="button" type="submit">Satın al</button></form>'
                : '<a class="button" href="' . self::e($this->basePath->prepend('/login')) . '">Satın almak için giriş yap</a>';
            $items .= '<article class="store-product"><span class="store-kind">' . $typeLabel . '</span><h2 class="store-user-content">' . self::e((string)$p['title']) . '</h2><p class="store-user-content">' . $description . '</p>'
                . ($type === 'membership' ? '<small>Plan: <span class="store-user-content">' . self::e((string)($p['plan_name'] ?? 'Üyelik planı')) . '</span> · ' . $duration . '</small>' : '')
                . '<strong class="store-price">' . $price . '</strong>' . $action . '</article>';
        }
        if ($items === '') {
            $items = '<p class="store-empty">Mağazada henüz yayında ürün yok.</p>';
        }
        $orderHtml = '';
        foreach ($orders as $order) {
            $orderHtml .= '<article class="store-order"><strong>' . self::e((string)$order['product_title']) . '</strong><span>' . self::e((string)$order['status']) . ' · ' . number_format(((int)$order['amount_minor']) / 100, 2, ',', '.') . ' ' . self::e((string)$order['currency']) . ' · ' . self::e((string)$order['created_at_utc']) . '</span></article>';
        }
        return $this->layout('<main class="store-wrap"><header class="store-hero"><span>FORWEXT · FORUM MAĞAZASI</span><h1>Forum mağazası</h1><p>Forwext topluluğuna özel üyelikleri, reklam alanlarını ve dijital ürünleri keşfet.</p></header>'
            . ($notice !== '' ? '<p class="store-notice">' . self::e($notice) . '</p>' : '') . '<section class="store-grid">' . $items . '</section><section class="store-admin-section"><h2>Siparişlerim</h2>' . ($orderHtml ?: '<p>Henüz mağaza siparişin yok.</p>') . '</section></main>', $authenticated, $viewerId);
    }

    /**
     * @param list<StoreProduct> $products
     * @param list<ManagedStoreOrder> $orders
     */
    private function managementHtml(array $products, array $orders, string $csrf, string $notice, string $viewerId): string
    {
        $rawPlans = $this->database->fetchAll(new CompiledQuery('SELECT plan_id,name,price_minor,currency,duration_days,active FROM forwext_subscription_plans ORDER BY active DESC,name LIMIT 300'));
        $plans = array_map(static fn(array $plan): array=>[
            'plan_id' => self::rowString($plan, 'plan_id'),'name' => self::rowString($plan, 'name'),
            'price_minor' => self::rowInt($plan, 'price_minor'),'currency' => self::rowString($plan, 'currency'),
            'duration_days' => self::rowNullableInt($plan, 'duration_days'),'active' => self::rowInt($plan, 'active'),
        ], $rawPlans);
        $planOptions = '<option value="">— Üyelik planı seç —</option>';
        foreach ($plans as $plan) {
            $planOptions .= '<option value="' . self::e((string)$plan['plan_id']) . '">' . self::e((string)$plan['name']) . ' · ' . self::e((string)$plan['currency']) . ' · ' . ($plan['duration_days'] === null ? 'Süresiz' : (int)$plan['duration_days'] . ' gün') . ((int)$plan['active'] === 1 ? '' : ' · Pasif') . '</option>';
        }
        $cards = '';
        foreach ($products as $p) {
            $productPlanOptions = '<option value="">Üyelik planı yok</option>';
            foreach ($plans as $plan) {
                $selected = ($p['subscription_plan_id'] ?? null) === $plan['plan_id'] ? ' selected' : '';
                $productPlanOptions .= '<option value="' . self::e((string)$plan['plan_id']) . '"' . $selected . '>' . self::e((string)$plan['name']) . ' · ' . self::e((string)$plan['currency']) . ' · ' . ($plan['duration_days'] === null ? 'Süresiz' : (int)$plan['duration_days'] . ' gün') . ((int)$plan['active'] === 1 ? '' : ' · Pasif') . '</option>';
            }
            $typeOptions = '';
            foreach (['membership' => 'Üyelik','advertising' => 'Reklam ürünü','permanent' => 'Süresiz ürün'] as $type => $label) {
                $selected = $p['product_type'] === $type ? ' selected' : '';
                $typeOptions .= '<option value="' . $type . '"' . $selected . '>' . $label . '</option>';
            }
            $cards .= '<details class="store-admin-section"><summary><strong class="store-user-content">' . self::e((string)$p['title']) . '</strong> · ' . self::e((string)$p['product_type']) . ' · ' . ((int)$p['active'] === 1 ? 'Yayında' : 'Taslak') . '</summary><form class="store-admin-form" method="post"><input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="action" value="save_product"><input type="hidden" name="product_id" value="' . self::e((string)$p['product_id']) . '"><label>Ürün anahtarı<input name="product_key" required maxlength="64" value="' . self::e((string)$p['product_key']) . '"></label><label>Tür<select name="product_type">' . $typeOptions . '</select></label><label>Başlık<input name="title" required maxlength="160" value="' . self::e((string)$p['title']) . '"></label><label>Açıklama<textarea name="description" maxlength="20000">' . self::e((string)$p['description']) . '</textarea></label><label>Ücret<input name="price" required value="' . number_format(((int)$p['price_minor']) / 100, 2, '.', '') . '"></label><label>Para birimi<input name="currency" maxlength="3" value="' . self::e((string)$p['currency']) . '"></label><label>Süre (gün)<input name="duration_days" type="number" min="1" max="3650" value="' . self::e((string)($p['duration_days'] ?? '')) . '"></label><label>Üyelik planı<select name="subscription_plan_id">' . $productPlanOptions . '</select></label><label>Sıra<input name="sort_order" type="number" min="0" max="65535" value="' . (int)$p['sort_order'] . '"></label><label class="check"><input name="active" type="checkbox" value="1"' . ((int)$p['active'] === 1 ? ' checked' : '') . '> Yayında</label><button type="submit">Ürünü kaydet</button></form></details>';
        }
        $orderRows = '';
        foreach ($orders as $o) {
            $orderRows .= '<article class="store-admin-item"><strong class="store-user-content">' . self::e((string)$o['product_title']) . ' · ' . self::e((string)$o['username']) . '</strong><span>' . self::e((string)$o['status']) . ' · ' . number_format(((int)$o['amount_minor']) / 100, 2, ',', '.') . ' ' . self::e((string)$o['currency']) . ' · ' . self::e((string)$o['created_at_utc']) . '</span>' . ((string)$o['buyer_note'] !== '' ? '<small>Alıcı notu: <span class="store-user-content">' . self::e((string)$o['buyer_note']) . '</span></small>' : '') . '<form method="post"><input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="action" value="update_order"><input type="hidden" name="order_id" value="' . self::e((string)$o['order_id']) . '"><input name="staff_note" maxlength="1000" placeholder="İç işlem notu"><input type="hidden" name="status" value="fulfilled"><button type="submit">Teslim edildi</button></form></article>';
        }
        $newForm = '<form class="store-admin-form" method="post"><input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="action" value="save_product"><label>Ürün anahtarı<input name="product_key" required maxlength="64" pattern="[a-z][a-z0-9._-]{1,63}"></label><label>Tür<select name="product_type"><option value="membership">Üyelik</option><option value="advertising">Reklam ürünü</option><option value="permanent">Süresiz ürün</option></select></label><label>Başlık<input name="title" required maxlength="160"></label><label>Açıklama<textarea name="description" maxlength="20000"></textarea></label><label>Ücret (plan ile eşleşmeli)<input name="price" required inputmode="decimal" placeholder="100.00"></label><label>Para birimi<input name="currency" value="TRY" maxlength="3" required></label><label>Gün (üyelik; boş=süresiz)<input name="duration_days" type="number" min="1" max="3650"></label><label>Bağlı abonelik planı<select name="subscription_plan_id">' . $planOptions . '</select></label><label>Sıra<input name="sort_order" type="number" min="0" max="65535" value="100"></label><label class="check"><input name="active" type="checkbox" value="1"> Doğrudan yayımla</label><button type="submit">Ürünü kaydet</button></form>';
        return $this->layout('<main class="store-wrap"><header class="store-hero"><span>YÖNETİM · TİCARET</span><h1>Forum mağazası yönetimi</h1><p>Bu katalog Marketplace ilanlarından ve satıcı siparişlerinden ayrıdır.</p></header>' . ($notice !== '' ? '<p class="store-notice">' . self::e($notice) . '</p>' : '')
            . '<section class="store-admin-section"><h2>Yeni ürün oluştur</h2>' . $newForm . '</section><section class="store-admin-section"><h2>Ürün kataloğu</h2>' . $cards . '</section><section class="store-admin-section"><h2>Siparişler</h2>' . ($orderRows ?: '<p>Henüz mağaza siparişi yok.</p>') . '</section></main>', true, $viewerId);
    }

    private function layout(string $content, bool $authenticated, ?string $viewerId): string
    {
        $styles = '<style>.store-wrap{max-width:1180px;margin:40px auto;padding:0 20px;color:var(--text)}.store-hero,.store-admin-section,.store-product{background:var(--panel);border:1px solid var(--line);border-radius:16px;padding:24px;margin-bottom:20px}.store-hero{background:linear-gradient(125deg,#0e2d20,#183d2d)}.store-hero span,.store-kind{color:#8ce0b4;font-weight:700;letter-spacing:.08em}.store-hero h1{font-size:clamp(2rem,5vw,3.3rem);margin:.5rem 0}.store-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px}.store-product{margin:0;display:flex;flex-direction:column;gap:12px}.store-price{font-size:1.35rem}.store-product form,.store-admin-item form{display:flex;gap:8px;flex-wrap:wrap}.store-wrap input,.store-wrap textarea,.store-wrap select{max-width:100%;padding:10px;border-radius:8px;border:1px solid var(--line);background:var(--panel2);color:var(--text)}.store-wrap button,.store-wrap .button{border:0;border-radius:8px;padding:11px 16px;background:var(--accent);color:#fff;font-weight:700;text-decoration:none;cursor:pointer}.store-admin-form{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px}.store-admin-form label{display:flex;flex-direction:column;gap:6px}.store-admin-form textarea{min-height:90px}.store-admin-form .check{flex-direction:row;align-items:center}.store-admin-form button{align-self:end}.store-admin-item{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 0;border-bottom:1px solid var(--line)}.store-order{display:flex;justify-content:space-between;gap:16px;padding:12px 0;border-bottom:1px solid var(--line)}.store-notice{padding:12px;border-radius:8px;background:#173b2a}.store-empty{text-align:center;padding:50px}@media(max-width:640px){.store-admin-item,.store-order{align-items:flex-start;flex-direction:column}}</style>';
        return ProfileHtml::page('Forum Mağazası', $styles . $content, $this->basePath, authenticated: $authenticated, viewerId: $viewerId);
    }
    /** @param list<string> $providers */
    private function providerOptions(array $providers): string
    {
        $html = '';
        foreach ($providers as $key) {
            $html .= '<option value="' . self::e($key) . '">' . self::e(ucfirst($key)) . '</option>';
        }
        return $html !== '' ? $html : '<option value="" disabled>Ödeme sağlayıcısı yapılandırılmamış</option>';
    }
    /** @param array<string,mixed> $data */
    private static function field(array $data, string $key, int $max): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || trim($value) === '' || strlen($value) > $max) {
            throw new InvalidArgumentException('Store request field is invalid.');
        }return trim($value);
    }
    /** @param array<string,mixed> $data */
    private static function optional(array $data, string $key, int $max): ?string
    {
        $value = $data[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }if (!is_string($value) || strlen($value) > $max) {
            throw new InvalidArgumentException('Store request field is invalid.');
        }return trim($value) === '' ? null : trim($value);
    }
    /** @param array<string,mixed> $row */
    private static function rowString(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        if (!is_string($value)) {
            throw new \UnexpectedValueException('Store query returned an invalid text field.');
        }return $value;
    }
    /** @param array<string,mixed> $row */
    private static function rowInt(array $row, string $key): int
    {
        $value = $row[$key] ?? null;
        if (is_int($value)) {
            return $value;
        }if (is_string($value) && preg_match('/^-?[0-9]+$/D', $value) === 1) {
            return (int)$value;
        }throw new \UnexpectedValueException('Store query returned an invalid numeric field.');
    }
    /** @param array<string,mixed> $row */
    private static function rowNullableInt(array $row, string $key): ?int
    {
        if (!array_key_exists($key, $row) || $row[$key] === null) {
            return null;
        }return self::rowInt($row, $key);
    }
    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
