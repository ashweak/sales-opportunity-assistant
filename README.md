# AI Sales Opportunity Assistant — local prototype

Working name; a final commercial brand is still to be chosen before any public launch.

This web app helps small Philippine retailers do five things:

- spot product bundles they could sell today,
- check the margin before posting,
- publish an owner-approved pickup page with a link and QR code,
- track reserved stock, pickups, payments and returns,
- report attributed results.

It implements the v1.0 plan (13 Nov 2026).

**Status:** this is a tested local prototype that runs on fictional demo data. It has **not** been validated with real merchants, has no live hosting, and is not ready for real customer data. Results are attributed sales, not proven extra income.

## Run it (WSL Ubuntu, PHP 8.3+, Composer)

```bash
cd ~/sales-opportunity-assistant
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite          # or configure MySQL below
php artisan migrate --seed              # fictional demo shop
php artisan storage:link
php artisan serve                       # http://localhost:8000
```

Demo accounts all use the password `demo-pass-123`:

| Account | Role |
|---|---|
| `owner@demo.test` | Owner: everything, including publishing and margin policy |
| `manager@demo.test` | Manager: catalog, stock, drafts, orders and reports |
| `staff@demo.test` | Staff: prepares and completes orders assigned to them |
| `admin@demo.test` | Platform admin: account health only |

Compiled CSS/JS is included in `public/build`, so you don't need Node. Install it only if you change the styles (`npm install && npm run build`).

**MySQL (optional):** create a separate database, for example `soa_dev`. Don't reuse the GlutaHomePH or Vendra databases. Then set the following in `.env`:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=soa_dev
DB_USERNAME=...
DB_PASSWORD=...
```

**Scheduler:** run `php artisan schedule:work` in a second terminal. It handles:

- expiring pending requests (also enforced on each request),
- ending expired offers,
- the daily backup,
- retention pruning,
- deleting closed accounts.

**Tests:** run `php artisan test`. There are 40 tests covering pricing, stock, orders, roles, tenancy, public pages, import/export, AI validation, MFA, throttling and report reconciliation.

## Using the app

1. **Products:** add products or import a CSV (download the sample). Each product needs a cost before it can go into an offer.
2. **Stock:** record opening stock, receipts and sales made outside offers, then use **Confirm counts**. Offers are blocked if stock hasn't been confirmed in the last 24 hours.
3. **Products → Pairings:** approve the product pairs or category pairs that go well together.
4. **Opportunities Today:** up to five rule-based suggestions, each showing its evidence, data freshness, minimum price and estimated contribution. Click **Review offer** to start a draft.
5. **Offer editor:** adjust products, price, dates and quantity cap, and draft a caption in English, Tagalog or Taglish. The owner ticks the approval box and publishes. This creates an immutable version.
6. **Share:** copy the Facebook, Messenger or other link, or print the QR code. Each link records its source.
7. **Customer:** opens the page, chooses a quantity, enters their name and contact, reviews, then submits. Stock is reserved and they get a private receipt link.
8. **Orders:** confirm with a pickup deadline (and optionally assign staff), then prepare, then mark collected. Stock is deducted once at collection. Record verified payments, refunds and returns separately.
9. **Reports:** net sales, estimated contribution (with the full calculation shown), cash collected, stock moved, completion rate and per-offer/source activity.

## Key rules implemented

- **Money:** stored as integer centavos (no floating point).
  - Contribution = P(1 − r) − C − F.
  - Minimum price = ⌈(C + F)/(1 − r − m)⌉, and it is rejected when r + m ≥ 100%.
  - Default margin floor is 20%. Only the owner can change it, and must give a reason.
- **Inventory:**
  - Free stock = on hand − reserved.
  - Submitting a request locks the stock rows and reserves in one transaction.
  - Requests are idempotent: the same submission key returns the same order.
  - Negative stock is blocked, and outside sales can't use reserved units.
  - Posted movements can't be edited; mistakes are fixed with linked corrections.
  - Order cost and price snapshots never change after submission.
- **Published offers:**
  - If costs or the margin floor change and an offer falls below the floor, it is paused automatically.
  - Changing the price creates a new version.
  - Offer expiry is checked at request time.
- **Security:**
  - Every tenant record carries `business_id`, and route binding is scoped to the business.
  - Composite foreign keys block references across businesses.
  - Role matrix as in plan §11.
  - TOTP two-step verification (required for the owner before live mode).
  - Login and order throttling, plus a honeypot field and a per-contact limit on pending requests.
  - CSV exports neutralise spreadsheet formulas; image uploads are restricted.
  - Platform admins can see business content only through a time-limited, owner-granted and logged support permission.
- **AI:**
  - Off by default (`AI_PROVIDER=template`), and every workflow runs without it.
  - Gemini is supported through an adapter with a timeout, one retry, a schema check, per-plan monthly limits and a usage log.
  - Only public offer facts are sent: never costs, customers or sales records.
  - Any wrong amount, percentage, link or scarcity/guarantee claim in a draft is rejected, and an editable template is used instead.
- **Operations:**
  - Activity log.
  - Full JSON export plus CSV exports.
  - Backup/restore with `soa:backup` and `soa:restore`. Restore only works into an empty database and re-applies recorded deletions.
  - Account closure with a 30-day recovery window, plus a switch to pause all public requests.

## Launch gate (before any real data — plan §19)

The app's own checklist is in **Settings → Launch gate**. It covers owner two-step verification, pickup policy, costs and stock freshness.

These items sit outside the software. Set `LAUNCH_GATE_CONFIRMED=true` only after all of them are done:

- a committed merchant and an accepted budget and service scope,
- production hosting with a worker/scheduler and TLS,
- AI provider terms reviewed (paid tier if any private data could reach it),
- a customer data notice and retention schedule,
- a backup restore tested on off-device storage,
- monitoring, support hours and a named technical contact,
- correct opening stock and costs entered,
- pilot training done.

## Not included (deferred by the plan)

- automated Messenger, SMS or WhatsApp sending,
- online payments and delivery fees,
- marketplace or POS integrations,
- loyalty and referrals,
- multi-branch support,
- native apps,
- forecasting.

## Known limitations

- **Livewire:** the UI uses plain Blade with small scripts, so it doesn't depend on Livewire.
- **Images:** uploads are type- and size-checked but not re-encoded.
- **Email:** no outbound email. The merchant contacts customers manually, as the plan requires.
- **Concurrency:** row locking (`lockForUpdate`) only works fully on MySQL. SQLite serialises writes instead.
- **Retention:** transaction, refund and consent retention periods still need deciding for the actual business.
