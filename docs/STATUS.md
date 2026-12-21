# Gilllda — status & open items

_Last updated: 2026-12-21._ Keep this short; newest on top.

## Parked idea (2026-12-21) — auto-post to Instagram (posts, reels, stories) until Nowruz
Owner asked whether the stories automation can publish to the Gilllda Instagram on a schedule. **Not started**; revisit later.
- **Possible:** Instagram API (Content Publishing) supports feed posts, carousels, reels and stories for Business/Creator accounts; cap ~50–100 API posts / 24 h (Meta docs disagree; check `/<IG_ID>/content_publishing_limit`). The ad videos (720×1280, ~17 s) fit reels and stories. **API stories cannot carry a link sticker**, so the link goes in the caption or the bio.
- **Blockers (owner decides):**
  - Instagram/Meta are filtered in Iran: if the host is in Iran, the calls need a relay outside Iran (like the Telegram relay in `inc/channels/`).
  - A Meta developer app linked to the page is needed; with sanctions, the app or even the page may be restricted.
- **Plan A (API):** add Instagram as a channel in «انتشار در کانال‌ها» (queue, windows, spacing, retries already there).
  - Build a content calendar to 29 Esfand from what exists: 5 ad videos + Lili cinematic → reels, product and magazine posters → stories, each new article → carousel (poster + TL;DR + takeaways), flash sales / campaigns.
  - Seasonal windows come from `gl_st_pin_until` / `gl_st_until`.
  - Preview in the dashboard; the first week publishes only after approval, then fully automatic.
- **Plan B (no API, no risk):** the site sends a daily «بسته آماده» (file + caption + hashtags) to Telegram/Bale; the owner posts it by hand in ~1 min. Reuses the channels code.
- **Questions to ask first:**
  - Is the page a Professional account linked to a Facebook Page?
  - Is the host in Iran? Is a server or Cloudflare account outside Iran available?
  - API risk OK, or Plan B?

## 2026-12-21 — stories phase 2 + videos (shipped)
- Phase 2: banner, «بازاریابی ← استوری‌ها» screen, stats + order attribution, auto-ranking, campaign → «ویژه» (8353563).
- Videos (83b045c): 5 landing ads + Lili cinematic in `theme/media/stories/`. Posters set as `gl_st_banner`: product media 17817–17822, articles 17823–17827 + 17816 (Venus poster shows once it is back in stock).
- Seasonal windows (a1785f0) set for: Yalda 17750, Sepandarmazgan 17762, Eid 17784 / 17786 / 17787 / 17791.
- Open: the owner mentioned 2 videos of their own, but only 1 was in the folder.

## 2026-12-12 — size-compare images (on-model photos show bags too big)
- Same layout as Lily's: bag photo to scale (scaled by Woo «طول» = horizontal width) next to a 500 ml bottle, phone, A5. Generator: scratch `make.mjs` (Chrome screenshot, Peyda); dims from the Woo length/width/height fields (owner measured them).
- Added as 3rd gallery image, `-geo` on-model photos moved to the end: دنیز مینی 17806, نیکا 17807, پرنیا 17808, ونوس 17809.
- Done: لیلی 25×9×20 → 17810 (replaces 17746 in her gallery; 17746 still in the media library) and پرستو 28×12×33 → 17811 (width measured on the body, hanging strap excluded). Owner confirmed the Woo fields are L × W × H.

## Shipped 2026-12-07 — marketing: campaigns + timed product discounts (`inc/promo/`, guide `themes/Gilllda/PROMO.md`)
- «کمپین‌ها و پاپ‌آپ»: top bar / popup / banner, 8 presets, schedule (range or daily hours + weekdays), live preview, stats, coupon hand-over `?glc=`.
- «تخفیف زمان‌دار» per product (until a date, or daily hours): price, cart, card/product/landing timers switch together; cache purged at each boundary.
- Shop banners: 2 new images (Lily, collection to scale; media 17742–17745) seeded once by `inc/promo/seed.php`; Lily gallery got a size-compare image (17746, 2nd) and the on-model photos moved to the end.
- Old ACF popup (`template-parts/global/popup.php`) removed; its ACF fields are deleted after deploy.
- Coupon free shipping: when a free-shipping rate is available, paid rates are hidden (`shop-actions.php`); live free-shipping methods (requires coupon) added via MCP.
- Bale bot token: one-time seed into channel bot settings (`inc/channels/legacy.php`), editable in «انتشار در کانال‌ها».
- Lily's dims confirmed 25 × 9 × 20 (2026-12-12).

## Shipped 2026-11-11 (v1.8.0)
- My Account redesign + animated 5-step order tracker (`inc/account/`), Woo 11.2.2 template sync.
- Compare (REST `gilllda/v1/compare`, tray, new page) and instant search (REST `gilllda/v1/search`, Persian/Arabic normalisation, results page).
- Footer rebuilt, FAQ page + content rewritten (24 Q; free-shipping claim removed, coupon = 5%), header unified, design system in CLAUDE.md.
- Fixes: mobile overflow on series posts, drop cap removed, cart/card/checkout layout, mobile phone required at every layer.
- Verified live: 13 key pages 200, no PHP notices, 390px width on mobile, endpoints OK.

## Shipped in the 2026-11-10 batch
- Deploy pipeline (GitHub Actions → FTPS, PHP lint, smoke test); plugin `plugins/gilllda-ai/` deployed by the same workflow.
- Security: OTP login takeover fixed (strict compare, attempt limits, endpoints only when Kavenegar configured), password brute-force limit, rating spam & fake Product stars removed, comment-reply leak, search input bounds.
- Login = email + password; guest checkout locked off in code; mobile required at checkout.
- Product landings `/l/{slug}/` + stats per utm_source; Telegram auto-post (needs bot token).
- «مجله گیلدا»: new single/archive/category templates, series («پرونده»), shop-the-look, TL;DR, takeaways.
- App shell: View Transitions, speculation-rules prefetch, nav progress bar, first-visit splash.
- App-like cart: AJAX add-to-cart (`?wc-ajax=gl_add_to_cart`), drawer, cart/checkout redesign (`inc/product/ajax-cart.php`, `javascript/cart.js`, `css/shop-flow.css`).
- Speed: Swiper modules only, Woo CSS only on cart/checkout/account, 404 SVG externalised, responsive banners, cached "other products", lighter related posts.
- SEO: page titles/descriptions (10 pages via MCP), schema cleanup in code, default product/category titles in code, sitemap exclusions, About page rewritten, FAQ & rules corrected, `pa_size` deleted.
- Content: 14 new articles (IDs 17710–17730) in 5 series; old 11 posts got series meta + links.

## Owner actions (manual)
1. **LiteSpeed Cache**: install in WP (cPanel bulk tool errored). Settings: Cache Mobile ON, logged-in OFF, REST OFF, TTL 36000, exclude `/cart/ /checkout/ /my-account/ /login/ /l/`, no minify/combine/lazy. Don't cache `?wc-ajax=gl_*`.
2. **Channels (Telegram + Bale)**: «بازاریابی ← انتشار در کانال‌ها» (doc `themes/Gilllda/CHANNELS.md`). First admin visit after the deploy migrates the old token/channels and deactivates + deletes the WP Telegram plugin. Add the Bale bot + channels, a «گالری مشتریان» channel, preview chat id; set a relay if the host can't reach api.telegram.org.
2b. **Customer gallery**: «بازاریابی ← دعوت و فرم تجربه» — create the Kavenegar lookup template (example in the doc) and enter its name; add `/gallery/` to a menu; send manual links to buyers outside the checkout.
3. **Activate plugin «Gilllda AI Visibility»** after deploy.
4. **Rank Math** (API can't): product titles/descriptions (defaults now generated in code), category title template, 404 Monitor on, homepage schema type.
5. **Free shipping**: FAQ mentions free shipping over 3M Toman but no such shipping method exists → add method or change the FAQ.
6. «دنیز مینی» is described as a shoulder bag but only in «کیف دستی زنانه».
7. Regenerate the MCP API key (it was shared in chat) and update `~/.gilllda-mcp-key`.
8. Kavenegar: to enable SMS login later, define `KAVENEGAR_API_KEY` + `KAVENEGAR_TEMPLATE` in wp-config (OTP UI appears automatically).

## Verify after each deploy
- `/`, `/shop/`, a product, `/blog/`, a post, `/l/deniz-mini/`, `/about-us/`, `/404-test` → 200/404, no PHP notices.
- Add to cart on product page & card, drawer qty/remove/undo, guest checkout shows account fields.
- Live WooCommerce is **11.2.2** (local copy is 10.7): check WooCommerce → Status → template overrides.
- `.ftp-deploy-sync-state.json` under the theme returns 403.

## Known leftovers / ideas
- Deploy state file (`.htftp-deploy-state.json`, old `.ftp-deploy-sync-state.json`) is publicly readable: this host ignores the theme `.htaccess` FilesMatch and doesn't block `.ht*`. Only lists theme file names/hashes. Could delete the old one via FTP.
- Product image filenames are swapped (ونوس uses `parastoo-*`, پرستو uses `nikka-*`) — images are correct, only names; rename for image SEO if desired.
- `header-content.php` still uses `wp_is_mobile()` for the mobile header (page-cache needs "Cache Mobile" ON).
- Product reviews: 0 — now collected automatically by the customer-gallery invites (verified reviews with photos).
- Category pages: add hero banners/description styling; shop page has no intro copy.
