# Test plan

Rule: a test is reported as passed only after it has been executed and its output captured in the phase report.

## 1. Layers and tools

| Layer | Tool | Runs | Scope |
|---|---|---|---|
| Unit | PHPUnit 10/11, no WordPress | every push | `Finance\`, rounding, comparison, CSV escaper, validators, cost-interval logic |
| Integration | PHPUnit + WordPress/WooCommerce test suites in `@wordpress/env` | every push (matrix trimmed), nightly (full matrix) | snapshots, listeners, jobs, REST permissions, migrations, uninstall |
| Contract | PHPUnit against latest WooCommerce nightly | weekly | COGS API, refund/restock hooks, HPOS APIs still behave as assumed |
| E2E | Playwright + wp-env | every PR (smoke), nightly (full) | onboarding, cost editing, block & classic checkout, refunds, dashboard, exports, permissions in UI |
| Static | PHPCS (WPCS, PHPCompatibilityWP), PHPStan level 6 with WordPress/WooCommerce stubs, ESLint, Stylelint | every push | |
| Compliance | Plugin Check (PCP) via WP-CLI on built ZIP | every release candidate | |
| Performance | seeded datasets, custom benchmark script | Phase 6 and before each release | |

## 2. Fixtures

- `tests/fixtures/financial/F01…F12.json` — inputs and expected outputs from `FINANCIAL-CALCULATIONS.md` §12. Expected values are stored as 6-decimal strings; assertions compare exactly (no float tolerance).
- `tests/fixtures/orders/` — builders that create real WooCommerce orders (via `wc_create_order()` / CRUD) reproducing F1–F12, so integration tests assert the same expected values end to end.
- `bin/seed-orders.php` (dev only, excluded from ZIP) — deterministic seed (`--orders=100000 --seed=42`) generating products (30 % variable), costs (5 % missing, 2 % explicit zero), coupons (20 % of orders), refunds (8 % partial, 3 % full, half restocked), 3 gateways, 2 shipping methods, 2 currencies (10 % EUR), spread over 3 years in store timezone. Expected aggregate totals are computed independently by a Python script (`bin/expected_totals.py`) from the seed's JSON manifest and compared with the plugin's results.

## 3. Coverage matrix (brief §14 → tests)

| Requirement | Unit | Integration | E2E |
|---|---|---|---|
| Financial calculations | F1–F12, edge assertions | F1–F12 via real orders | dashboard shows F1 values |
| Coupons/discounts | F1, F9 | percent, fixed cart, fixed product coupons | apply coupon in block checkout |
| Full/partial refunds | F3, F3b, F4, F11 | each refund type via `wc_create_refund()` | refund from order screen |
| Tax excl./incl. | F2 | both store settings, multiple rates, zero-rated | |
| Shipping income/expense | F1 | rules, actual override, free shipping | |
| Gateway fees | F1, refund modes | versioned rule applied at order time | edit actual fee |
| Product cost changes | | change after order → snapshot unchanged | |
| Historical cost snapshots | interval logic | cost-as-of lookup across 3 changes | |
| Missing costs | F5 | completeness flags, report | banner shown |
| Zero-cost products | F6 | explicit zero vs empty | |
| Variable products | | per-variation costs, inheritance on/off, deleted variation | |
| Multiple currencies | F7 | no combined totals in any endpoint | currency switcher |
| Dates/timezones | F8, F10, DST boundaries (e.g. `America/New_York` March/November) | period queries | custom range |
| Duplicate job execution | | run same sync twice concurrently → identical rows; double import → no duplicates | |
| Migrations | | fresh install, upgrade from each prior DB version, re-run idempotent | |
| Permissions/REST security | | route × role matrix; nonce; cross-user export | shop manager cannot open settings |
| CSV export security | escaper cases | download auth, file cleanup | |
| Activation/deactivation/uninstall | | tables, caps, schedules, data removal opt-in | |
| HPOS & legacy | | full integration suite × 3 storage modes | |
| Classic & block checkout | | Store API checkout order captured | both checkouts end to end |
| Storefront leakage | | product page HTML, Store API, `wc/v3` responses contain no cost/profit | |
| Dashboard = export | | same filters → identical totals (precise export) | |

## 4. Performance tests (Phase 6)

Datasets: 10 000 and 100 000 orders (`bin/seed-orders.php`). Environment recorded in the report (CPU, RAM, PHP, DB, object cache on/off).

| Measurement | Target (to be validated, not promised) |
|---|---|
| Historical import throughput | ≥ 50 orders/s, peak memory < 128 MB per batch |
| Import resume after kill -9 mid-batch | completes, no duplicates, totals exact |
| `GET /summary` this year, warm | p95 < 1 s @100k |
| `GET /orders` page 1, sorted by contribution | p95 < 1.5 s @100k |
| `GET /products` this year | p95 < 2 s @100k |
| Summary rebuild for one day | < 2 s |
| Checkout overhead | ≤ 1 extra INSERT (Action Scheduler) per order; no extra queries on product/cart pages |

Each result table lists the actual numbers; failures are reported as failures with analysis.

## 5. Manual exploratory checklist (before beta)

RTL locale (Arabic/Hebrew) layout; screen reader pass (NVDA + Firefox) on dashboard and tables; keyboard-only cost editing; 200 % zoom; Windows Excel and Google Sheets opening exported CSVs (formula escape, UTF-8 BOM); store with 0 orders; store with 1 order; store with only refunded orders; deactivate WooCommerce while plugin active.

## 6. Environment note

The Phase 0 workspace has no database server, WordPress install or Docker, so only static checks and unit tests of pure PHP can run here. Integration, E2E and performance tests require `@wordpress/env` in GitHub Actions or a developer machine.
