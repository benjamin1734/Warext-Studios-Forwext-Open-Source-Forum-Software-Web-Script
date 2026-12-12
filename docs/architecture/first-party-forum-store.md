# First-party Forum Store

The Forum Store is the platform's own catalog at `/store`. It is deliberately separate from Marketplace seller listings, carts, seller ledgers, and seller payout flows.

## Products and fulfillment

- `membership` products link to an active subscription plan. Store price, currency, and duration must match the linked plan when saved and again immediately before checkout. Existing subscription purchase, entitlement, provider, and signed webhook flows remain authoritative.
- `advertising` products and `permanent` products create first-party store orders. They use the configured payment-provider registry, verify signed provider webhooks, snapshot product and price details, and require staff fulfillment after a confirmed payment.
- Product catalog and order state are stored in `forwext_store_products`, `forwext_store_orders`, and `forwext_store_webhook_events`.

## Access control

- `store.purchase` gates member purchase and order-history access. Public visitors can browse the published catalog but must sign in to purchase.
- `store.manage` gates `/admin/store`, product publication, and fulfillment. Existing administrator/member role templates receive the corresponding defaults through the additive core migration.
- The order page is private and non-cacheable for signed-in users. The public catalog can be cached briefly.

## Operating notes

Configure payment providers in the existing integration settings before publishing purchasable products. Stripe and PayPal are currently eligible for store checkout; PayTR and iyzico require buyer billing data that this store form does not collect, so they are deliberately not offered. Point provider webhooks at the existing `/payments/webhooks/{providerKey}` endpoint: it verifies the signature once and routes the event to the independent store or Marketplace payment record. Membership purchases continue through the subscription webhook flow. Membership plans must be active. Advertising and permanent-item fulfillment is a manual staff action after provider confirmation; the store does not itself create ad inventory or deliver a particular digital asset.

The store migration is additive and runs after the subscription and payment schemas are installed. No Marketplace tables are altered.
