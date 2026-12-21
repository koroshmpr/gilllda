# Gilllda (gilllda.ir) — project guide

Persian (RTL, fa-IR) WooCommerce store selling **women's bags** (not shoes — old `pa_size` attribute is a leftover).
Repo root = `wp-content/`; versioned/deployed: the theme and `plugins/gilllda-ai/` (AI visibility plugin: llms.txt, AI-bot robots policy, markdown views, AI traffic reports — deployed to `…/plugins/gilllda-ai/`, path derived from `FTP_SERVER_DIR`). All other plugins are ignored. Live server path of the active theme: `wp-content/themes/Gilllda/theme/` (theme slug `Gilllda/theme`).

## Deploy (GitHub Actions → FTPS)
- Push to `main` touching `themes/Gilllda/**` → `.github/workflows/deploy.yml`: `npm ci && npm run production` → `php -l` all PHP → upload changed files of `themes/Gilllda/theme/` → smoke test `/`, `/shop/`, `/login/`.
- Secrets: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_SERVER_DIR` (must end `/themes/Gilllda/theme/`), optional `FTP_PROTOCOL`, `FTP_PORT`.
- **Owner preference: batch changes and deploy once** (Actions minutes are limited). Don't push after every small fix.
- No local WordPress is normally running (Local app is off) → verify with `php -l`, a scratch esbuild bundle, then check live after the batched deploy.

## Theme layout (`themes/Gilllda/`)
- `tailwind.css`, `tailwind/**` → `theme/style.css` (Tailwind v4). Custom CSS: `tailwind/custom/**` (motion/magazine styles in `components/motion.css`).
- `javascript/script.js` (+ `motion.js`, `cart.js`) → `theme/js/script.min.js` (esbuild). Alpine.js 3 global; body `x-data` in `theme/header.php` holds UI state (`cart`, `menuOpen`, `searchOpen`, …).
- `theme/functions.php` requires everything in `theme/inc/`. Asset versions = file mtime (`bluebox_asset_ver()`).
- Key modules:
  - `inc/landing/` — per-product landing pages `/l/{slug}/` (`landing-product.php`, standalone `css/landing.css` + `js/landing.js`). Toggle meta `gl_lp_on`=`yes`, settings meta `gl_lp_settings`, stats `_gl_lp_stats`. Admin: product box «لندینگ محصول», Products → «لندینگ‌ها». Setting `layout`=`3d` → dark-studio scroll story (`template-parts/landing/story-3d.php`, `css/landing-3d.css`, `js/landing-3d.js`): bag turns 360° from angle shots read from file names (`…-front/-3_4/-side/-back/-top/-inside`, `gl_lp_turntable()`), stacked-card sections + curtain jumps after it; optional `.glb` (`model`) renders via `js/landing-gl.min.js` (three.js, built from `javascript/landing-gl.js`).
  - `inc/blog/magazine.php` — «مجله گیلدا»: post meta `gl_tldr`, `gl_takeaways` (lines), `gl_series` + `gl_series_part` (series = posts sharing `gl_series`). ACF on posts: `faq_list` (question/answer), `related_product`. Templates: `single.php`, `index.php` (blog home, main query 9/page excluding 4 featured), `category.php`, `template-parts/blog/mag-*.php`.
  - `inc/otp-login-form.php` — login/register AJAX. OTP only registers when a Kavenegar key+template are configured (`gl_otp_enabled()`); default flow is email+password. `inc/account-rules.php` — guest checkout off, account required, mobile required.
  - `inc/app-shell.php` — `.js` class, speculation-rules prefetch (moderate), meta. `template-parts/global/preloader.php` — first-visit splash (ACF option `preloader`).
  - `inc/seo.php` — Rank Math JSON-LD cleanup, sitemap exclusions, default product/category titles.
  - `inc/channels/` — «بازاریابی ← انتشار در کانال‌ها»: new posts / products / approved customer-gallery items → Telegram + Bale channels (per-channel content types, posting window, spacing, retries, gradual queue, file upload, optional relay). Replaced the old `inc/telegram.php` and the WP Telegram plugin (one-time migrate + delete on first admin visit). `gl_header_channel()` lives here.
  - `inc/showcase/` — customer gallery: invite (SMS/e-mail) N days after an order is completed or via a manual link → form `/r/{key}/` (`showcase-share.php`, Alpine `glShowcase` in `javascript/showcase.js`, photos shrunk in the browser) → CPT `gl_showcase` (pending → publish) → `/gallery/`, product page via `gl_product_customer_photos()` (slides after the product images in `product-gallery.php` + «عکس‌های مشتریان» section in `product-content.php`; also picks up legacy `portfolio` posts with ACF `related_product`), verified product review, gallery channels. Settings «بازاریابی ← دعوت و فرم تجربه».
  - `inc/promo/` — «بازاریابی ← کمپین‌ها و پاپ‌آپ» + «تخفیف زمان‌دار». Self-contained (no Alpine/Tailwind; `css/promo*.css`, `js/promo*.js`), reusable on other Woo themes (drop `seed.php`). Campaigns (option `gl_pr_campaigns`): top bar (one shown at a time, by priority), popup (trigger/frequency/audience, max per page), banner in slots via `do_action('gl_promo_slot', 'shop|home|product|blog')` (several → slider; `shop` replaces `template-parts/shop/slider.php`). Schedule engine (always / date range / daily hours + weekdays) runs in PHP **and** JS (`promo.js` mirrors `gl_pr_sched_state`), so cached pages switch on time. Flash sale = product meta `_gl_flash` (box on the product edit screen + overview page): price filters make price = min(current, regular × (1 − pct)), cart pays the same; timers on card / product page / landing; cron `gl_flash_boundary` flushes product transients + purges page caches at every window edge. `?glc=CODE` hands a coupon to the cart. Guide: `themes/Gilllda/PROMO.md`.
  - `inc/stories/stories.php` — «استوری‌ها» rail on home (after hero) + shop (`shop-page-components.php`), fully automatic: groups «تخفیف» (flash), «تازه‌ها» (≤30 days), «مجله» (3 posts/day: cover + `gl_tldr` + `gl_takeaways`, least-recently-shown via option `gl_st_post_shown`), «مشتری‌ها» (`gl_showcase`), one circle per in-stock product (colour set / angle shots / size-compare / colours / customer photos rotate daily). Payload cached in option `gl_st_cache` (rebuilt per site day, on publish, stock/flash/meta change; cron `gl_st_midnight` purges home+shop). `GET /wp-json/gilllda/v1/stories`. Standalone `css/stories.css` + `js/stories.js` (no Alpine/Tailwind); seen state per frame in localStorage `gl_st_seen`, reset at local midnight; deep link `#story-<groupId>`. Phase 2: `stats.php` + `admin.php` beside it. Optional 9:16 banner meta `gl_st_banner` (box «بنر استوری» on products/posts) → first frame (type `banner`). Screen «بازاریابی ← استوری‌ها» (cap `manage_woocommerce`, option `gl_st_settings`: groups on/off, posts/day, frames/product, max circles, `rank`, `pin`/`hide` ids) with today's preview, «ساخت دوباره», 7/30-day report. Stats: JS batches o/d (group) + v/c (item key `gid.id`) via sendBeacon → `POST /wp-json/gilllda/v1/stories/ev` (only today's keys, per-IP limit) → option `gl_st_stats` [day][key][ev], 60 days; CTA sets cookie `gl_st_src` (7 d) → order meta `_gl_st_src` + n/r. Auto-ranking: ids with ≥50 views/14 d sorted by CTA rate, interleaved with the daily rotation; pinned → flash/new lead. Campaign field `story` («نمایش در استوری») → first group «ویژه» (`sp`) while live and status `on`.
  - `inc/admin-ui.php` — dashboard UI kit (`gl_ui_*`, PSB-CO structure in Gilllda colours); use it for every new settings screen.
  - Feature doc for both: `themes/Gilllda/CHANNELS.md`.
- WooCommerce overrides in `theme/woocommerce/**` — keep `@version` in sync with `plugins/woocommerce/templates/`.
- Use `is_admin_bar_showing()` (not `current_user_can('administrator')`) for admin-bar offsets.

## Live data / tools (`themes/Gilllda/tools/`, not deployed)
- `python3 -I tools/mcp.py <tool> '<json>'` — WebSensePro MCP (posts, pages, Woo, ACF, Rank Math, media, menus, redirects). Key in `~/.gilllda-mcp-key`. `list` / `schema <tool>` to discover. Underscore meta keys are refused.
- `node tools/shot.mjs <url> <prefix> mobile|desktop` — real-viewport screenshots (needs `npm i --no-save puppeteer-core@23.11.1` in `tools/`).
- `node tools/overflow-bisect.mjs <url>` — finds the element that makes a page wider than 390px; `node tools/pageerrors.mjs <url> [mobile]` — JS errors with stack.
- Public Store API for product data: `https://gilllda.ir/wp-json/wc/store/v1/products`.
- Audit history & open items: `docs/STATUS.md`.

## Design system (keep every template consistent)
- Colours: primary `#102542` (navy, text/buttons/dark bands), secondary `#9d0617` (accent, CTAs, highlights), greys from Tailwind `gray-*`; white surfaces on `gray-50` sections.
- Shapes: cards/panels `rounded-3xl border border-gray-100` + `shadow-sm` (hover: `-translate-y-1 shadow-xl shadow-primary/5`); buttons/inputs/steppers/thumbnails `rounded-2xl` (pill CTAs `rounded-full`); chips, swatches, badges `rounded-full`; images in cards `rounded-3xl`.
- Type: Peyda; page H1 `text-3xl lg:text-5xl font-black`; section H2 `text-2xl lg:text-4xl font-black`; kicker `text-sm font-bold text-secondary` with a `h-0.5 w-6` line; body `leading-8 text-gray-600`.
- Touch targets ≥ 44px (`min-h-11`), RTL first: "forward" chevrons point left, numbers/prices `dir="ltr"` only inside their own span.
- Motion: entrance `.mag-in` (+`--d`), scroll reveal `[data-reveal]` (+`--d`), page transitions via View Transitions — transform/opacity only; reduced-motion handled in `tailwind/custom/components/motion.css`.
- Never use `truncate`/`whitespace-nowrap` inside a flex/grid child without `min-w-0` (it widens the page on mobile — check with `tools/overflow-bisect.mjs`).
- Persian text: no `::first-letter` drop caps (breaks letter joining).

## Conventions
- Persian UI copy; Persian digits for display (`gl_fa_num()`); prices in Toman.
- Escape output (`esc_html/esc_attr/esc_url/wp_kses_post`), nonce + capability checks on every AJAX/REST write.
- Brand: primary `#102542`, secondary `#9d0617`, font Peyda.
