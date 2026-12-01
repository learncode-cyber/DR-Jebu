# Gemini provider — status

Build: v101 (see the zip name in the delivery message).

Verified offline (stubbed transport, real database, real PHP):
- Group 1 logic: 30/30 (classification, Pacific reset time, privacy guard, credentials, routing).
- Group 2 queue: 38/38 (success, privacy block with no API call, daily/minute quota, 500 to manual,
  503/network retry, 400 fail, invalid key failover in the same project, revoked key to manual,
  model fallback, medical no-downgrade, project ledgers, paid lock, daily cap, claim race, stale recovery, retry/cancel).
- Group 3 worker lock: 3/3 (second connection blocks the worker; released lock lets it run).
- Group 4 paid switch: 2/2 (paid key used only after owner switch).

NOT verified (sandbox cannot reach generativelanguage.googleapis.com; no owner key available):
- Real Gemini requests, real 429 payloads and Retry-After behaviour, real model list.
- Live credential verification with the owner's key.
- The owner's Hostinger cron running gem_worker_tick.

Known gaps:
- Facebook post generator and other older AI calls still use gemini_generate() directly (not the queue).
- API keys are stored in the gem_credentials table (admin-only DB access); not encrypted at rest.
- Health checks are cheap database counts; they make no AI calls.

## Facebook comments (approval first) — v97
- Comments are stored and queued as drafts through the Gemini queue. Nothing is sent until the owner approves in admin > Facebook কমেন্ট.
- Medical or health-risk comments are held for the owner; AI does not draft them.
- One private reply per commenter; private replies only within 7 days; approved text passes the privacy guard.
- Tests: gemini_tests/t5_comments.php (14/14, stubbed Gemini and Meta).
- Not verified live: Meta calls (no token in the sandbox), and whether the owner's webhook subscription delivers comment events.
- Still open (from the discussion): auto-send after two weeks, content sources, image policy, and the manual pin step.

## Facebook posts from source notes (approval first) — v98
- Owner enters a source name and a short summary (not a full copy). Gemini drafts through the queue.
- Finished text: no links (removed in code), credit line "সূত্র: …" and educational line always added in code.
- Nothing goes to the Page until the owner approves. Post goes to /feed; the appointment link is the FIRST comment.
- Tests: gemini_tests/t6_sources.php (12/12, stubbed Gemini and Meta). Needs meta_page_id and meta_page_token set to run.
- Not built: scraping or automatic source fetching; image search and upload; automatic posting after two weeks.

## Image SEO for blog covers — v99
- sitemap.xml: each published blog post with a real cover image gets an image:image entry (caption = image alt, else title).
- Blog post schema: cover is an ImageObject (url, contentUrl, caption).
- Checked: sitemap output is valid XML; temporary test post removed.
- Not done: width/height for OG images; alt text for images without a saved alt.

## Gemini phase 3: every direct call uses the ledger — v101
- gemini_generate() (chat, Facebook post generator, clinical helpers) now uses the credential manager, project ledger, quota blocks, daily cap and privacy guard.
- Patient-type text (phone, email, patient ID, prescription number) is not sent; the chat tells the visitor to contact the clinic directly.
- Trade-off: a chat that includes a phone number cannot pass the conversation to Gemini, so AI-assisted booking with a phone number stops working until the owner decides otherwise.
- Tests: gemini_tests/t7_direct_calls.php (11/11). All groups 1–7 pass offline (110 checks).
- Still open: live verification with a real key; the chat is still real-time (not queued, by design).
- v102: the chat refusal message now includes the appointment form link, so visitors can still book after a phone number is blocked.

## Comment auto-send (time-gated, OFF by default) — v103
- Settings: fb_comments_auto_send (0/1) and fb_auto_from (start date). Both must be set; otherwise nothing is sent.
- Only 'ready' drafts of non-medical comments are sent, through the same checks as the approve button (privacy guard, 7-day window, one reply per person, hourly limit).
- Tests: gemini_tests/t8_autosend.php (run with MODE=on and MODE=off, 3/3 and 1/1).

---

# v104 — Phase A (security and reliability), Phase B (gap analysis), Phase C (part), Phase D (checklist)

## Phase A — done (offline tests; no live calls made)
1. Gemini API key no longer plain text: AES-256-GCM (app/secrets.php). One-time migration of existing rows. Test: t9.
2. Encryption key: <account home>/secure/enc.key, outside public_html, mode 0600, never in the database.
   Fallback (folder not writable) derives the key from APP_KEY and is reported as weaker.
3. Old credentials migrated once (gem_migrate_keys, flag sec_gem_keys_v1). Plain settings of type secret are
   migrated on first read (sec_migrate_settings). Test: t9.
4. Every Facebook post publish goes through the DB queue (app/fb_queue.php): fbp_publish and fbs_publish now enqueue.
5. Duplicate prevention: job_key = kind:ref_id is UNIQUE; a job whose Facebook id exists is never sent again.
   Test: t10 (re-queued post sends nothing).
6. Failed jobs: transient errors (network, 5xx, Graph codes 1/2/4/17/32/613) retry with backoff (1, 2, 4, 8 min…,
   max 5 attempts). Permanent errors and exhausted retries go to 'dead' and raise an alert. Stale locks (10 min)
   are recovered. Owner can re-queue or cancel on admin page "Facebook পাঠানোর কিউ". Test: t10.
7. Cron heartbeat: dispatch.php already writes sys_cron_dispatch_at; the queue worker writes sys_fbq_tick_at.
   The queue page warns when the last run is more than 15 minutes old. Live check: Phase D.
8. First comment is a separate job (kind fbs_comment). A failed comment never re-sends the post. Test: t10.
9. og:image:width and og:image:height are read from the real file; og:image:alt falls back to the page title. Verified
   on the sandbox server (home page). Image alt inside pages: unchanged (empty alt stays empty for decorative images).
10. Static audit: every Gemini HTTP call is in gem_http (router worker, router verify) or gemini_generate (guard, cap,
    ledger). Two router callers and one guarded caller; no other file contains generativelanguage calls.

## Phase C (part) — done
- Approved Medical Source Library (app/medical_sources.php, admin "অনুমোদিত মেডিকেল উৎস"): 8 owner-approved sources;
  each has a terms check (owner marks it after reading the terms). Research items need https on the source's own host.
  Only doctor-approved items pass ms_can_use(). Nothing is fetched or scraped. Test: t11 (19/19).

## Offline test totals (all pass)
t1 30 · t2 38 · t3 3 · t4 2 · t5 14 · t6 12 · t7 11 · t8 on 3 / off 1 · t9 20 · t10 24 · t11 19  = 177 checks.
Run: /home/claude/jebu_medical/gemini_tests (see README.md). Some suites need switches set first; they are listed there.

## NOT verified (sandbox limits)
- No live Gemini call, no live Meta/Graph call, no live LinkedIn or TikTok call. The Facebook queue is tested with a stub.
- The admin pages were syntax-checked only; the sandbox cannot log in to /jebu-cp-3hr3f.
- The Hostinger cron running dispatch.php every 5 minutes is not verified.

## Known gaps (still open)
- The encryption key is on the same server as the database. Keep secure/ out of shared backups.
- Facebook comment reply/private-reply calls are not in the queue yet (only post and first-comment publishing is).
- The AI Facebook post generator is still synchronous (it is ledgered, but not queued).

## v105 — Phase C: SEO keyword plan
- app/seo_keywords.php + admin "কিওয়ার্ড পরিকল্পনা" (SEO group). Owner enters keywords (one per line); the system marks each
  as covered (a published post matches), draft only, or gap (no post matches). Matching uses title, meta title, focus keyword,
  tags and excerpt. No external data, no AI.
- Bug found and fixed during tests: the normaliser removed Bangla vowel signs (\p{M}), which broke Bangla matching.
- Tests: t12_keywords.php 18/18. Offline total now 195 checks.
- Not built: automatic keyword discovery, search volume, competitor data (no approved data source yet).

## v106 — SEO audit (all pages) and title fixes
- Crawled all 74 sitemap URLs (local server): all 200; title, description, one H1, canonical, JSON-LD, image alt and OG image present on all.
- Changed (copy only, design unchanged): search titles for conditions, treatments, services, specialties, procedures, contact and appointment pages.
- Report (Bangla DOCX, not in the ZIP): NAP inconsistencies across directory sites, Search Console findings, owner action list.
- Not verified live: HTTPS/www redirect, 404 status on unknown URLs, Core Web Vitals, Search Console state.
- Open owner data: chamber address, hours and fee (chamber_address is empty; Physician schema has no address).

## v107 — Google Search Central checks (title links, structured data, sitemap, localized versions)
- Titles: a one-time data fix (seo_migrate_v107, run from cron) makes two records with the same search title distinct; owner-edited titles are never changed.
- Titles: a title that already carries the doctor's name is no longer given it twice; long titles are cut at a word boundary (trim_words) with the cap of 60 characters kept.
- Structured data: BlogPosting image uses the doctor's portrait when a post has no cover, never the placeholder graphic.
- Checked, no change needed: unique meta descriptions, one H1 per page, canonical on every page, no noindex on indexable pages, sitemap URLs canonical with lastmod only where it is real, robots.txt sitemap line, alt text on every img, width/height and lazy loading on content images.
- Localized versions: each page has one URL for both languages (language by cookie / ?lang), canonical points to that URL, so no hreflang is emitted (Google's hreflang rules need separate URLs per language).
- Owner action: the LocalBusiness/Physician schema has no address; add the chamber address in settings (Google requires address for LocalBusiness). Do not invent it.
- Offline: run_all.sh 195/195; crawl of the 74 sitemap URLs: all 200, no duplicate titles or descriptions, one H1 each.

## v108 — Facebook comment reply through the queue
- fb_comment_approve() now saves the draft and runs the job fbc_reply:<comment id> (app/fb_queue.php → fbq_do_fbc_reply in app/fb_comments.php).
- Each step is recorded (public_status, private_status). A retry never repeats a public reply that already succeeded.
- Meta codes 10, 100, 190, 200 are permanent (dead-letter with alert); other errors retry with backoff.
- Test: gemini_tests/t13_fbc_reply.php (16/16). Full offline suite 211/211.
- Still not verified live: the Page's comment and private reply on real Meta (see LIVE_CHECKLIST_BN.md).

## v109 — Phase C items 7, 8, 9
- LinkedIn posting goes through the queue (kind li_post): li_post() submits, fbq_do_li_post() classifies. HTTP 400/401/403/404/422 are permanent; other failures retry with backoff. A posted draft is never sent again.
- TikTok: offline tests for the publish flow (gemini_tests/t14_li_tt_errors.php). Public posting still BLOCKED until TikTok's app audit.
- Error center: error_center_snapshot() in app/alerts.php, shown as a panel on the admin system page (jebu-cp-3hr3f/system.php). Admin-only; the public site is unchanged.
- Test hooks added: $GLOBALS['li_http_stub'] (linkedin.php) and $GLOBALS['tt_http_stub'] (tiktok.php), used only by suites.
- Full offline suite: 226/226 (15 runs in run_all.sh).
- Not done in this round: Phase C items 3, 4, 5 (blog drafting from approved research, claim check and doctor approval, blog image picker); item 2 BLOCKED on owner data.

## v110 — Phase C items 3, 4, 5 (blog drafts, claim check, approval, cover source)
- app/blog_drafts.php (new): migration blog_migrate_v109 adds doctor_approved_at, doctor_approved_by, med_research_id, cover_source, cover_credit to blog_posts and creates blog_draft_requests. Existing live posts are marked approved by the migration so they stay published.
- Draft request only for doctor-approved research (ms_can_use). Gemini task blog_draft through gem_submit (privacy guard, usage). blog_collect_drafts() (cron, every 5 min, and the admin page) turns finished output into draft posts. Each draft gets a source block: source name, title, URL, research date.
- Claim check: blog_risk_check() lists absolute or guaranteed-outcome phrases; blog_doctor_approve() refuses while any remain and refuses if the research is no longer approved.
- Publish gate: jebu-cp-3hr3f/entity.php refuses publishing a blog post without doctor_approved_at (single and bulk).
- Cover: the blog form has cover_source and cover_credit; a cover without a source is refused. No automatic image search, copy or generation.
- Admin page: jebu-cp-3hr3f/blog-drafts.php ("ব্লগ খসড়া ও অনুমোদন"), nav item added.
- Public site unchanged.
- Offline: gemini_tests/t15_blog_gate.php 23/23. Full run_all.sh: 249/249 (16 runs).
- Not verified: Gemini live output quality; the admin form's publish gate in a browser.

## v111 — Cover from the owner library, Facebook draft from approved blog (gap items 9, 17)
- blog_set_cover(): cover picked from the owner library (the uploads folder, via upload_files()); the file must exist there; source and credit recorded.
- blog_repurpose_fb(): an approved blog post (doctor_approved_at set, no risk phrase in title, excerpt or body) becomes a Facebook post in fb_posts with status queued and no schedule. The cron only sends queued posts that have a schedule, so the owner publishes it by hand. Refused if already added.
- Admin page blog-drafts.php: library gallery, cover form per approved post, Facebook button per approved post.
- Offline: gemini_tests/t16_cover_fb.php 13/13. Full run_all.sh: 262/262 (17 runs).
- Not built: separate media manager; LinkedIn and TikTok repurposing; automatic image search (by policy).

## v112 — Messenger owner decision 1 fixed; Messenger and UTM tests
- Found: the Messenger rules (app/meta.php fb_safety_rules rule 6) and the booking line of the system prompt (app/fb_reply.php) still asked for name and mobile number. This broke owner decision 1. Both now say: no name, phone or health detail in chat; send the appointment link.
- Behaviour change (intended): the bot no longer asks for a mobile number in Messenger. Bookings go through https://drjebunnesa.online/appointment.
- Test: gemini_tests/t17_messenger_leads.php 11/11 (prompt rules, handoff and pause, silent paused chat, reply with no phone request, UTM stored and cut to length).
- Full run_all.sh: 273/273 (17 runs).
- Not verified live: Gemini replies on real Messenger.

## v113 — Analytics tests (gap item 19), UTM status (item 18)
- Test: gemini_tests/t18_analytics.php 9/9. Server-side Meta Lead and GA4 generate_lead go only to active, server-enabled accounts; phone and email are sent only as SHA-256 hashes; the browser event id is reused for deduplication.
- Test hook added: $GLOBALS['tracking_http_stub'] in app/tracking.php tracking_http_post() (test suites only).
- Item 18 (UTM) is covered by t17.
- Full run_all.sh: 282/282 (18 runs).
- Not verified live: real Meta and GA4 receipt of events.

## v114 — tracking master prompt (GTM, dedup lock, last name, phone click)
- GTM ID moved from admin Settings to the Google Analytics tracking page (own card, act gtm_save). Value still stored as gtm_container_id. Empty = GTM off (no change to the live site). A valid GTM-XXXX ID turns GTM on: GTM is the only browser tag manager, direct gtag/Pixel loaders are not printed, events go to window.dataLayer. Malformed IDs are rejected.
- Thank-you page: one-time lock per lead (table tracking_fired, keyed by event_id). Refresh and back-button do not fire browser events again. Server events are unchanged.
- Meta CAPI: last name sent as a hashed value (ln) for Advanced Matching; raw name never sent.
- Phone-call click (tel: links): dataLayer event phone_call_click in GTM mode; in direct mode gtag event (beacon transport) and Meta Contact. The direct-mode Meta Contact has no event_id (no server twin), so it is not deduplicated.
- Not applicable to this clinic: e-commerce events (view_item, add_to_cart, purchase, begin_checkout).
- Tests: gemini_tests/t19_tracking.php (14/14), registered in run_all.sh. Full offline run: 296 checks, all passing.
- Not verified live: GTM container tags, GA4 and Meta receipt, real tel: click, Advanced Matching quality in Events Manager.

## v116b — Gemini model routes moved into code
- Model order per task is now only in gem_default_routes() (app/gemini_router.php). The admin JSON editor and the gemini_routes setting are removed.
- Medical tasks never use lite/nano models: filtered on every read in gem_routes().
- Changing a model now needs a code update (new ZIP), not an admin edit.
- t1 checks: no admin save function, and every medical task has a non-lite route.

## v118 — tracking hub, browser test mode, duplicate report
- Admin page "সব ট্র্যাকিং ও টেস্ট" (tracking-hub): GTM ID (moved here from the GA4 page), all accounts with server test buttons, browser test mode, duplicate and safety report, event list.
- Browser test mode: 10 minutes, admin browser only (token in link or cookie). Thank-you and phone-click events print to the console as [jebu-test]; nothing goes to gtag, Pixel or dataLayer; real form submissions from that browser send no server events; the one-time lock is not used.
- Duplicate report: warns when GTM's GA4 tag may repeat the server generate_lead; warns when a Meta test code is left on.
- Platform pages (Meta, Google Ads, GA4) stay for add/edit.
- Tests: gemini_tests/t20_tracking_test.php (13/13). Full offline run: 21 suites, all passing.
- Not verified live: the console report in a real browser, GTM Preview, Meta Test Events tab, the hub page rendered in the admin.

## v119 — GTM on its own admin page
- Admin page tracking-gtm (sidebar: Google Tag Manager (GTM)) holds the GTM ID and setup steps. The hub links to it.

## v120 — Khulna SEO start
- Homepage English title (full_title): "<doctor name> | Gynecologist in Khulna" (was "Infertility Specialist in Khulna"). Bangla title and H1 unchanged. No design change.
- Not started, waiting for owner data: /gynecologist-khulna page (needs chamber address, degrees, doctor approval), Semrush error list (36 errors), Google Business Profile and Search Console.

## v121 — Audit fixes (SEO, technical)
- Duplicate title: seo_migrate_v121() gives /services/womens-lifespan-care its own title (only when it is empty or still equal to the specialty title); run from cron dispatch.
- HSTS header added in .htaccess (max-age 1 year, HTTPS only).
- Not changed, decision needed or intentional: credit footer links (arvanceagency.com, arqudrix.com) to verify live; /blog?cat= and ?page=2 and empty /videos stay noindex by design; 302 on ?lang= switch is the cookie language design.

## v122 — Khulna landing page
- New page /gynecologist-khulna (EN + BN): services links to existing service pages, chamber address/hours from settings, BMDC 72244, FAQ, Physician + FAQ schema. Added to sitemap.
- Published on owner instruction (doctor can edit later). Medical wording avoids guarantees and unverified figures.

## v123 — Schema fix
- Homepage Physician schema: availableService now typed Service objects (was plain text). Fixes the 3 markup errors reported for the homepage. Visible text unchanged.

## v124 — Meta privacy gate and Facebook preflight
- Pixel and CAPI are OFF: site setting meta_pixel_privacy_cleared = 0 by default. While off: no fbevents.js, no PageView, no noscript pixel, no Lead/Contact browser event, no server event (tracking_meta_send refuses without a network call). Owner sets it to 1 after the medical privacy review.
- Found and fixed: the public site was loading the Meta pixel and sending Lead events with content_name/lead_type before any review.
- New admin page Facebook যাচাই (fb-preflight.php): shows PASS / WARNING / BLOCKED / NOT CONFIGURED from saved settings only; makes no Meta call; no PASS is shown.
- New offline suite t21_meta_gate.php (6 checks). t18 and t19 now set the clearance for their own run.
- Planning: app/PLANNING.md added (Facebook page automation first, then Pixel/CAPI).
- Not verified live: Page publishing, comment webhook, Messenger, permissions. Owner must provide the Meta app, Page ID and token (in Settings, not chat).

## v125 — Facebook gap analysis, 90-day schedule, overview
- app/FB_GAP_ANALYSIS.md: 23 Facebook features with status (no LIVE-VERIFIED yet).
- Scheduling: a post can be planned up to 90 days ahead; later times refused (fbp_schedule_ok, t22).
- Admin Facebook ওভারভিউ (fb-overview.php): counts from local data only; no Meta call.
- New suite t22 (10 checks). All 23 suites pass.
- Not verified live: publishing, comments, Messenger, permissions, webhook delivery.

## v126 — Scheduling window is a setting, default one year
- fb_schedule_max_days (default 365, clamped 1..3650). Admin refuses later times.
- Meta API scheduling limit: 30 or 75 days (Meta docs differ). Our queue posts with cron, so the limit does not apply; kept a configurable cap for review of stale content.
- t22 updated (12 checks). All 23 suites pass.

## v127 — Comment policy and signature test
- Comment categories (10), rule-based. Emergency, medical advice and pregnancy questions go to medical hold. Spam and negative to owner review.
- Auto-send only for greeting and appreciation; a comment with no category is never sent.
- New column fb_comments.category (added on table setup).
- t23 (23 checks): signature cases and category policy. All 23 suites pass.

## v128 — Admin clinic theme (blue, default)
- Admin panel default theme is now Clinic Blue (white cards, blue actions, light blue background), matching the owner-chosen reference.
- Old black-and-white (mono) is no longer the default; a saved mono choice is ignored. The theme switch keeps all four options.
- Admin only. Public site design unchanged.

## v129 — Clinic theme palette
- Clinic theme now uses an indigo primary (instead of plain blue), lavender-grey background, with green and rose accent classes. Matches the reference more closely. Admin only.

## v130 — Social Media navigation
- Facebook menu now: Dashboard, Settings & Integration, Posts Overview, Publishing Queue, Comments Overview, Messenger, Analytics, AI Automation, Webhooks, Permissions & Diagnostics, Errors & Logs. LinkedIn, TikTok and existing items kept.
- Real pages: Dashboard, Posts, Queue, Comments, Messenger, Permissions (preflight), Errors & Logs (new, from fb_jobs last_error), Webhooks (facts only: callback URL, saved verify token and secret yes/no).
- Settings & Integration opens the site settings page where Meta credentials are saved. A full Meta settings center is NOT built yet.
- Analytics and AI Automation are NOT IMPLEMENTED (pages say so, show no numbers).

## v131 — Facebook configuration center (2026-11-21)
- Done (offline, tested): settings defaults; `app/fb_config.php` validators (App, AI reply, publishing, official URL, first-comment text); `jebu-cp-3hr3f/fb-settings.php` (App config, App Secret replace-only, verify token generator, callback copy); `fb-publishing.php` (mode, per day, max queue, first comment); `fb-ai.php` (AI reply tone/language/CTA/threshold/attempts; human approval always on); `fb-guide.php` (setup steps with official Meta doc links); nav updated; `fb_max_queue` enforced on admin add.
- Tests: t24 (21 checks) added; full suite t1–t24 passes in sandbox.
- NOT TESTED LIVE (BLOCKED until owner gives Meta app and Page credentials): OAuth connect, live permission check (/me/permissions), webhook subscribe check (subscribed_apps), live diagnostics, Messenger live test, comment reply live test, Insights sync. Labelled LIVE-PENDING; not PASS.
- Not implemented: Analytics and AI Automation as separate dashboards (AI reply config exists; analytics still NOT IMPLEMENTED).

## v132 — Data deletion page, privacy policy, internal links (2026-11-22)
- New /data-deletion page (BN/EN): what data is held (Page comments, Messenger, forms), how to request (phone and contact page only), what is deleted and the 30-day target, legal-record exception, how to remove app access in Facebook.
- /privacy-policy rewritten: Facebook Page and Messenger data section; Pixel and CAPI stated as OFF; link to deletion page; no advertiser-sharing claim.
- Footer legal line links /data-deletion; footer links /gynecologist-khulna (was an orphan); sitemap lists /data-deletion.
- Legacy /en/... URLs now 301 (were 302); ?lang= switch stays 302 (cookie based, by design).
- Internal link crawl (local, DB seeded from schema): 2999 URLs in BN and EN (cookie) mode, 0 broken internal links, 0 orphans.
- Tests: t1-t24 all pass (gem_tables() needed on a fresh DB).
- OWNER TO CONFIRM: 30-day deletion target; that FB data is used only for Page replies; the deletion contact is phone and contact page only (no email added).
- LIVE-PENDING: Meta will re-check the URLs after submission; the pages must be opened from a public browser (not logged in).

## v133 — Footer logo and social icons (2026-11-22)
- Footer now shows the doctor's portrait above the name (same image as the header logo).
- Facebook, YouTube and Instagram links have a small inline SVG icon; the text label stays.
- CSS added only for the new classes (.f-mark, .f-ico, .f-social a). No existing rule changed.
- Checked locally at 390px and 1280px: no horizontal overflow. Test social URLs were set in the local DB only and are not shipped.

## v134 — QR Studio, phase P1 (2026-11-24)
- New admin section "টুলস" → "QR স্টুডিও" (admin page tools-qr, image endpoint tools-qr-image; permission: content).
- Link types: any https link (www and bare domain accepted, http refused), ওয়েবসাইটের পেজ (from the existing link list), WhatsApp (wa.me with message), phone (tel:+880…), plain text (≤500).
- Design: module colour, background, corner colour, optional gradient (diagonal or vertical), module shape (square, rounded, dot), corner shape (square, rounded, circle), error correction (auto/L/M/Q/H), logo in centre (PNG/JPG/WEBP ≤2 MB, re-encoded to PNG, private storage, logo size 12–22%).
- Every design is checked for contrast (≥4:1) before rendering.
- Formats: PNG, JPG, SVG, PDF (single page, image embedded as JPEG, no text yet).
- Encoding: chillerlan/php-qrcode 6.0.1 + settings container 3.2.1 (MIT / Apache-2.0), vendored under app/lib/qr; no Composer needed.
- Tests: t25 (42 checks) passes; full suite t1–t25 passes. Scan check: 13/13 PNG designs and 4/4 formats (PNG, JPG, SVG rendered by rsvg, PDF rendered by pdftoppm) decode to the exact payload (zxing-cpp). Tools: gemini_tests/qr_scan_gen_cases.php and qr_scan_check.py.
- NOT DONE YET (later phases): image-background QR (P2), saved library (P2), dynamic QR with scan counts (P3), card/poster designer with Bangla text in PDF (P4), doctor's tools (P5), SEO tools (P6).
- LIVE-PENDING: owner should scan printed or on-screen samples with a real phone (Android and iPhone camera) before printing.


## v135 — QR Studio, phase P2 (2026-11-24)
- Picture QR: any uploaded image (PNG/JPG/WEBP ≤2 MB, re-encoded to PNG, max 1200 px) is used as the colour source for the modules. Light modules become pale tiles (luminance ≥0.86), dark modules stay dark (luminance ≤0.12), and the hue is kept. Mix slider 0–100%.
- Picture mode turns the gradient off. The logo and the picture cannot be used together in the same design (picture takes the module colours; the logo stays in the centre).
- Saved library "সংরক্ষিত QR" (tools-qr-library): save a design with a title, reopen it, download PNG or PDF, delete. Only whitelisted design keys are stored. Table qr_items is created in code.
- Private picture and logo store: app/storage/qr (Require all denied). Uploaded files are not yet removed when a library item is deleted (planned cleanup).
- Tests: t25 (42) and t26 (23) pass; full suite passes with zero failures.
- NOT DONE YET: dynamic QR with scan counts (P3), card/poster designer (P4), doctor's tools (P5), SEO tools (P6).
- LIVE-PENDING: scan a picture QR with a real phone (Android and iPhone) before printing.

## v136 — QR Studio, phase P3 (2026-11-24)
- Dynamic QR: the printed code holds a short link https://drjebunnesa.online/q/TOKEN (12 letters/digits). The site counts each GET scan, then redirects (302) to the current target. The owner can change the target later; the printed code stays the same.
- Privacy: no IP address, user agent, referrer or cookie is stored. Only the total count and the time of the last scan. HEAD requests and switched-off codes are not counted.
- Responses are sent with no-store caching and noindex, so every scan reaches the server and the short links stay out of search.
- Admin: "ডায়নামিক QR" (tools-qr-dynamic) under টুলস: create, rename or re-target, switch on/off, delete, QR download (uses the QR studio).
- Table qr_dynamic is created in code. Rewrite rule 4b in .htaccess: /q/TOKEN → q.php?t=TOKEN.
- Tests: t27 (25 checks) passes; full suite passes with zero failures. q.php checked over local HTTP (302, headers, HEAD not counted, POST 405).
- LIVE-PENDING: the .htaccess rule could not be tested under Apache in this sandbox. After upload, open one created /q/ link and confirm it redirects and the count goes up in the admin.
- Limit: bots that send GET requests are counted too. Scan counts are a total, not unique people.
- NOT DONE YET: card/poster designer (P4), doctor's tools (P5), SEO tools (P6).

## v137 — Card and poster designer, phase P4 (first version, 2026-11-24)
- Admin: টুলস → "কার্ড ও পোস্টার" (tools-card). Sizes: A4 poster, 1080×1080 square, 1080×1920 story, business card 3.5×2 in. Two layouts: মাঝে সাজানো (centred) and উপরে রঙের ব্যান্ড (colour band at top).
- Fields: headline (≤90), sub-heading (≤120), up to 4 body lines (≤140 each), contact line (≤160), optional QR (https or www.domain.com, uses the QR studio), background, text and accent colours (six-digit hex).
- Downloads: PNG (zoom 2–4), PDF (fonts embedded), SVG. Text shrinks automatically when it would overflow, and the page says so.
- Bangla shaping: rendered by rsvg-convert with the project's Tiro Bangla font (conjuncts and vowel signs checked visually). The PDF text layer keeps the Bangla text.
- REQUIRES rsvg-convert on the server. Without it the page shows a notice and offers SVG only. Owner must check on the live host (ask hosting support, or the page will show the notice).
- Temp files are removed after each render. Font cache in app/storage/cards is regenerated automatically and is not shipped.
- Tests: t28 (31 checks) passes; full suite passes with zero failures.
- LIVE-PENDING: check the PNG/PDF buttons on the live host; check the Bangla text with a real Bangla font on your PC for the SVG download (browsers without Tiro Bangla use a fallback font).
- NOT DONE YET: saving card designs to a library, more layouts, photo backgrounds; doctor's tools (P5); SEO tools (P6).

## v138 — Doctor's tools, step 1 of P5 (2026-11-24)
- Admin: টুলস → "ডাক্তারের QR" (tools-doctor). Four ready QR codes: অ্যাপয়েন্টমেন্ট পেজ (/appointment), WhatsApp বার্তা (clinic number with a prepared message), Facebook পেজ (facebook_url setting), Google রিভিউ.
- Google রিভিউ link is saved from the same page (https only, setting key google_review_url). Until it is saved the card asks for it.
- Each card: preview, PDF (1200 px) and PNG (1200 px) downloads, and "স্টুডিওতে খুলুন" to change colours or logo.
- No health data is entered or stored. Only links and contact details.
- Tests: t29 (20 checks) passes; full suite passes with zero failures.
- LIVE-PENDING: scan each printed sample with a real phone (WhatsApp opens with the message; Google review opens the review page).
- NOT DONE YET: EDD and BMI calculators (need owner decision on disclaimers and whether visitors see the results); SEO tools (P6).

## v139 — Health calculators, step 2 of P5 (2026-11-24)
- Public pages: /due-date-calculator (প্রসবের আনুমানিক তারিখ: Naegele rule, gestational weeks, trimester) and /bmi-calculator (BMI with WHO and Asia-Pacific bands).
- Each page shows a disclaimer: approximate only, not diagnosis or treatment, the doctor's date is more reliable after ultrasound, seek care for problems. No input is stored: pages use GET parameters and write nothing to the database.
- Input limits: due date not in the future, not older than 300 days; weight 20–300 kg; height 100–250 cm.
- Tests: t30 (20 checks) passes; full suite passes with zero failures. Both pages loaded over local HTTP (200, results correct).
- NOT ADDED YET (owner decision): links in the site menu and sitemap entries (menu change touches the design; sitemap can be added on approval). English versions of the pages not done.
- NOT DONE YET: SEO tools (P6).

## v140 — Website and SEO tools, phase P6 (first version, 2026-11-24)
- Admin: SEO group → "সাইট চেক (লাইভ)" (tools-site-check, permission: content). Reads /sitemap.xml, then checks the public pages in batches of 12 the way a search engine reads them: status, title length, meta description length, H1 count, canonical, images without alt, slow load (over 2.5 s), and broken internal links (up to 80 links per batch).
- Read-only: nothing changed and nothing stored. Results are shown on the page only.
- Relative links resolve against the folder of the current page; fragments are ignored; other sites, mail, phone and cdn links are skipped.
- Tests: t31 (23 checks) passes; full suite passes with zero failures. Also run against real pages through the local router: all listing pages return 200 with correct titles, descriptions and H1.
- Existing tools kept as they are: SEO health (seo), content checker (seo-content), keyword planner (seo-keywords).
- LIVE-PENDING: run the checker on the live site once; it depends on the server being able to reach its own sitemap over HTTPS. If it shows "সাইটম্যাপ পড়া যায়নি", check that /sitemap.xml opens in a browser.
- NOT DONE YET: scheduled runs, saving results, Google Search Console data, sitemap submission from the admin.

## v141 — Final verification and production release (2026-11-24)
Checked in the build sandbox (not on the live server):
- Lint: every PHP file in public_html and gemini_tests passes php -l.
- Test suite: t1–t31 pass with zero failures (includes QR studio, picture QR, dynamic QR, card designer, doctor's tools, calculators, live site checker).
- Smoke test through the local router, logged in: all public pages return 200 with no PHP errors (home, about, appointment, contact, services, blog, faqs, privacy, terms, data deletion, calculators with and without input, sitemap.xml, robots.txt); /en/ pages return 301; unknown /q/ token returns 404.
- Admin pages return 200 with no PHP errors: QR studio, saved QR, dynamic QR, card designer, doctor's QR, live site check, SEO pages.
- Admin form with CSRF: a dynamic QR created through the real form, scanned twice (2 counted, HEAD not counted), then removed.
- Binary endpoints: QR PNG and PDF, card PNG (1080×1080) and PDF; unauthenticated image request redirects to login; card with no headline returns 422.
- Security review of new admin pages: permission check on every page; CSRF on every POST form; output escaped; no secrets in new files.
- Browser check (390 px and 1280 px): no horizontal overflow on any checked public page. The only console errors are external Google Fonts requests blocked by the sandbox.
- Design: site.css and layout.php changed only by additions since v132 (footer logo and icons; calculator component classes added at the end of site.css). No existing rule was changed.
- Packaging: app/config.php, .env files, secure/ folder, font cache, test images and sandbox files are excluded.

Not verifiable in the sandbox (must be checked on the live site):
- Apache .htaccess rules, including the /q/ short-link rewrite (rule 4b) and the /en/ redirect.
- Admin appearance (the admin styling loads from a CDN the sandbox cannot reach).
- rsvg-convert availability on the live host (needed for PNG and PDF cards).
- Printed QR codes scanned with real Android and iPhone cameras.
- Live site checker run, and the Meta app-review pages.

## v142 — Offline appointment booking (2026-11-26)
- Patients can book with no internet. The request is saved on the phone (IndexedDB) and sent when the connection returns (online event, page open, Background Sync where supported).
- Shown to the patient: the approved messages (saved offline / received / synced later / expired / rejected), with the clinic phone number and a call button. A "still waiting" note shows the number of requests on the phone.
- Requests are kept on the phone for 3 days. After that they are marked expired, personal data is removed, and the patient is asked to call.
- Server: /appointment-sync (JSON, POST only, 8 KB limit). Same validation as the normal form (lead_create), honeypot, and a client id so a resent request creates one lead only. Requests older than 3 days or dated in the future are refused (410).
- Busy network (the existing 5-per-10-minutes limit per IP) returns 429: the phone keeps the request and tries again later. It is not treated as rejected.
- Validation errors return 422: the patient sees the "call us" message and the request stays on the phone for review.
- Service worker v43: appointment page cached (opens offline after one online visit), outbox shared module, background sync tag "jebu-appointments".
- Each offline booking is logged in the lead timeline as "offline_sync" with the time it was saved on the phone.
- Tests: t32 (22 checks) passes; full suite passes with zero failures. Browser test (Playwright, Chromium): gemini_tests/e2e/offline_appt.js covers online submit, offline open and submit, sync on reconnect, expiry, and server rejection. All checks pass.
- Limits: works offline only on a device that has opened the appointment page online at least once. Data stays on that browser only. iPhone Safari has no Background Sync, so the request is sent on the next page open. English messages are shown on /en/ pages.
- LIVE-PENDING: test on a real Android phone (Chrome) and an iPhone (Safari) with airplane mode; check the admin lead timeline shows "offline_sync".

## v143 — Follow-up items (2026-11-29)
- Menu, footer and sitemap now list the EDD and BMI calculators (আরও menu, footer যোগাযোগ, sitemap.php).
- Calculators have English text on English pages (the same URL with the English language setting). Bangla is unchanged.
- Saved card library: "এই ডিজাইন সংরক্ষণ করুন" on the card designer, list at সংরক্ষিত কার্ড (open, edit, download, delete). Test t33.
- Weekly site check: app/cron/site_check.php (command line only, refuses web access, lock file against overlap). Results are stored as a summary (totals and problem pages only, last 60 runs). Admin page shows the history, details and a CSV download. Set the cron command shown on the page in the hosting panel. Test t34.
- Admin leads: "অফলাইন" badge for bookings that came from an offline phone, filter "শুধু অফলাইনে জমা", and the total. Test t35.
- Dynamic QR: daily scan totals (no IP, no device data) in table qr_dynamic_daily; admin shows a 14-day bar chart for each code. Deleting a code also deletes its daily totals.
- Full suite (t1–t35): all pass; lint clean.
- LIVE-PENDING: set the weekly cron in the hosting panel and run it once; check the calculator menu on mobile; check the admin badge after a real offline booking.

## v144 — Site check alerts (2026-11-29)
- Weekly site check: if any page has a critical problem, the cron sends a Telegram alert (existing bot settings) and an alert in the admin system monitor (সিস্টেম মনিটর). Email goes to the notification address when MAIL_FROM is set.
- If the weekly run itself fails, an error alert is sent.
- Admin site-check page shows a red banner when the latest run has critical problems. Test t36.
- LIVE-PENDING: check Telegram and email reach you after a run with a critical problem (set MAIL_FROM in config.php on the server; Telegram token/chat id in settings).

## v145 — Production release (2026-11-29)
- Full test suite (t1–t36): 37 result groups, 0 failures. All PHP files pass lint. No debug output, no TODO markers, no test data left in the database.
- Packaging excludes app/config.php, .env, secure/, storage caches, qa and .bak files.
- Server steps before going live:
  1. Upload the package. Keep the server's config.php and .env (do not overwrite).
  2. Set MAIL_FROM in config.php if the email alert is wanted.
  3. Add the weekly cron job (see the site-check admin page). Run it once and check the history.
  4. Open /appointment on a phone and test airplane mode (see the phone checklist in chat).
  5. Check the Apache rules: /q/TOKEN redirects, /en/ pages, and that app/ and cron/ return 403 from the web.
- Known limits: iPhone Safari has no background sync (requests send on the next visit); the offline form needs one online visit first; rsvg-convert must exist on the host for PNG/PDF cards.
