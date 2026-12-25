# My Coupons Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** One screen in the customer app with every coupon the customer owns, split into usable / used / expired.

**Architecture:** A new `GET promotions/wallet` returns every saved promotion with a server-decided status, so old app builds keep reading `promotions/saved` unchanged. The app merges it with `loyalty/coupons` in a pure function and draws one new screen.

**Tech Stack:** Laravel (PHP 8.3), Flutter, Provider

**Spec:** docs/superpowers/specs/2026-12-25-my-coupons-design.md

## Global Constraints

- `GET promotions/saved` keeps its shape and its usable-only behaviour
- "Usable or not" is decided in `PromotionService` only
- New UI text goes into app_th, app_en and app_zh ARB files
- No gradients, no shadows; type sizes from `AppText`
- Expired coupons are shown for 90 days

## Review Focus

- A code used once, without a per-person limit, that later expires: shown as used, not expired
- A booking cancelled after using a code: the coupon returns to usable
- A sold-out limited coupon the customer already holds: still usable
- The network fails while opening: cached usable coupons stay visible, other tabs offer retry
- A coupon removed by mistake: undo brings it back

### Task 1: Backend wallet endpoint

**Files:** `app/Services/PromotionService.php`, `app/Http/Controllers/Api/V1/PromotionController.php`, `routes/api.php`, test `tests/Feature/PromotionWalletTest.php`

**Produces:** `PromotionService::walletState(Promotion, int $uses, bool $holdsClaim): ?array{status, reason, ended_at}` and `GET promotions/wallet` rows = the public promotion fields + `wallet_status` (`usable|used|expired`), `wallet_reason` (`expired|used_up|closed|null`), `used_at`, `ended_at`, `trip` (`{slug,title}` when the code is for exactly one trip on sale)

- [ ] Write the tests, see them fail, implement, see them pass

### Task 2: App coupon model and screen

**Files:** create `lib/models/my_coupon.dart`, `lib/screens/my_coupons_screen.dart`; modify `lib/config/api_endpoints.dart`, ARB files, `profile_screen.dart`, `home_explore.part.dart`; tests `test/models/my_coupon_test.dart`, `test/screens/my_coupons_screen_test.dart`

**Produces:** `MyCoupon.merge(wallet:, loyalty:, now:) -> List<MyCoupon>`, `MyCoupon.guest(saved:, active:)`, `MyCouponsScreen()`

- [ ] Write the tests, see them fail, implement, see them pass
- [ ] Add both entry points, run gen-l10n, analyze and the full app suite
