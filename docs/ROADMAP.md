# Roadmap and implementation plan

Each phase ends with: summary, files changed, tests run with real output, open issues, checklist update, recommendation, **stop for approval**.

## Phase 0 — Research, architecture, documentation ✅ (awaiting approval)
Deliverables: this documentation set, decision register.

## Phase 1 — Bootstrap, database, admin framework
- Final name applied (D-01): headers, slug, namespace, text domain, prefixes.
- `composer.json` (PSR-4, Strauss prefixing, WPCS, PHPCompatibilityWP, PHPUnit, brick/math), `package.json` (@wordpress/scripts, Chart.js, Playwright, @wordpress/env).
- Main file, `Plugin` container, dependency/version checks, `Requires Plugins: woocommerce`.
- `Schema` + `Migrator` + all tables from DATABASE.md; activation/deactivation/uninstall.
- Capabilities; Settings object with schema; admin menu shells; React app shell with routing, i18n, RTL CSS; Status page (versions, HPOS, Action Scheduler).
- CI: PHP lint (8.1/8.3/8.5), PHPCS, PHPUnit unit job, JS build/lint, wp-env integration job skeleton.
- Tests: activation creates tables; uninstall respects setting; migrations idempotent; capability matrix for shell routes.

## Phase 2 — Product costs and calculation engine
- `Finance\` engine (Decimal, Calculator, Comparison, Rounding) — fixtures F1–F12 as unit tests **before** any UI.
- Cost sources (native, plugin meta, interface for third party), `CostResolver`, cost history repository with interval invariants.
- Product/variation cost fields, bulk editor, history view, CSV import (preview/commit), missing-cost detection.
- Tests: engine fixtures, resolver precedence, history invariants, CSV validation and injection cases.

## Phase 3 — Order sync, historical import, refunds
- Verify WooCommerce hook names/meta for refunds and restock against current source.
- `OrderReader` → `OrderInput`, `Snapshotter`, listeners, unique jobs, locks, reconciler, historical import job with cursor/retries, sync errors, refund snapshots and COGS reversal modes, captured item costs, backfill wizard.
- Tests: integration on HPOS (sync off), HPOS (sync on), legacy; orders via classic checkout, Store API checkout, admin, REST; refunds of each type; duplicate job execution; interrupted import resume.

## Phase 4 — Expenses, shipping costs, gateway fees
- Expense CRUD + categories + overlap guard; fee rules (versioned) + estimator + actual overrides + re-apply job; shipping rules + estimator + actual overrides; order drill-down editing.
- Tests: double-counting guard, rule versioning, refunds and fees, F12.

## Phase 5 — Dashboard, reports, exports
- Summary builder and dirty-day rebuild; ReportService; dashboard KPIs, comparisons, charts (+ table views); order, product, expense, missing-cost reports; CSV exports (sync + job); onboarding wizard.
- Tests: dashboard = export totals; comparison rules; timezone boundaries; empty states; Playwright flows.

## Phase 6 — Security, performance, compatibility
- Permission matrix tests, PCP, PHPCS clean, audit for escaping; seeded 10k/100k datasets; measure import throughput, memory, endpoint latency, `EXPLAIN` plans; compatibility matrix run; then add compatibility declarations.

## Phase 7 — Documentation, packaging, WordPress.org compliance
- `readme.txt`, screenshots, FAQ (refund dating, missing costs, taxes), hooks reference, `LICENSES/`, build script producing clean ZIP, source/build instructions, SVN release instructions, known-issues document.

## Phase 8 — Beta and release preparation
- Closed beta on 3–5 real stores (staging copies), feedback triage, fix release, final release checklist sign-off. **No submission without explicit approval.**

## Post-1.0 (Pro add-on candidates, not in free plugin)
Automated gateway fees, ad platform imports, recurring expenses, advanced reports, PDF/email reports, currency conversion, forecasting, low-margin alerts, multi-store.

---

## Implementation checklist

Legend: ☐ not started · ◐ in progress · ☑ done (tests executed and passing)

### Phase 0
- ☑ Environment inspected (fresh workspace; PHP 8.3, Node 22, no DB/WP-CLI/Docker)
- ☑ Official docs reviewed: WP plugin header requirements & Plugin Dependencies, WordPress.org naming/trademark rules, Woo trademark guidelines, HPOS recipe book & FeaturesUtil, native COGS developer API, WC version/PHP policy, WP 7.x PHP requirements, Plugin Check
- ☑ PRD, Architecture, Database, Financial calculations, API, Security, Roadmap, Test plan, Release checklist, Changelog, AGENTS.md, Decisions
- ☐ Decisions D-01 … D-18 approved
- ☐ Final name/slug chosen

### Phase 1
- ☐ Rename applied · ☐ Composer/npm tooling · ☐ Bootstrap & dependency checks · ☐ Schema & migrations · ☐ Capabilities · ☐ Settings · ☐ Admin shell (React, i18n, RTL) · ☐ Status page skeleton · ☐ CI workflows · ☐ Phase 1 tests run

### Phase 2
- ☐ Decimal/Money · ☐ Calculator · ☐ Fixtures F1–F12 passing · ☐ Cost sources · ☐ CostResolver · ☐ Cost history · ☐ Product/variation fields · ☐ Bulk editor · ☐ CSV import · ☐ Missing-cost detection

### Phase 3
- ☐ Hook verification · ☐ OrderReader · ☐ Snapshotter · ☐ Listeners · ☐ Locks & unique jobs · ☐ Historical import · ☐ Reconciler · ☐ Refund snapshots · ☐ COGS reversal modes · ☐ Backfill wizard · ☐ Storage-mode matrix tests

### Phase 4
- ☐ Expenses & categories · ☐ Overlap guard · ☐ Fee rules & estimator · ☐ Shipping rules & estimator · ☐ Actual overrides · ☐ Re-apply job

### Phase 5
- ☐ Summary builder · ☐ ReportService · ☐ Dashboard · ☐ Charts + tables · ☐ Reports · ☐ CSV exports · ☐ Onboarding · ☐ Export = dashboard test

### Phase 6
- ☐ Permission matrix · ☐ PCP clean · ☐ PHPCS clean · ☐ 10k benchmark · ☐ 100k benchmark · ☐ Compatibility matrix · ☐ Compatibility declarations

### Phase 7
- ☐ readme.txt · ☐ Screenshots · ☐ Hooks reference · ☐ Licenses · ☐ Build ZIP · ☐ SVN instructions · ☐ Known issues

### Phase 8
- ☐ Beta · ☐ Fixes · ☐ Release checklist signed · ☐ Approval to submit
