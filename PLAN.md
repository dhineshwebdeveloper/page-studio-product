# Intelligent Page Studio — product plan

AI page builder sold as a hosted service (SaaS). Companies sign up, connect their website,
define their own page types, and Intelligent Page Studio writes, checks and publishes SEO pages.

## Decisions (2026-12-15)
- Hosted SaaS: each company = one workspace with its own users, pages, settings and keys.
- Publish to WordPress first, then Webflow, Shopify, HTML/ZIP export and webhook.
- Custom page-type builder (fields, URL pattern, sections, prompt, rules) per company.
- Customer's own AI keys (10 services, or a custom one). No AI cost for us.
- Payments: Stripe (worldwide) + Razorpay (India).
- Free 3 months, card / mandate taken at sign-up; billing starts after the trial. Plans decided later.
- Database: MySQL.

## Tech stack
| Part | Choice |
|---|---|
| Language | PHP 8.3 |
| Framework | Laravel 12 |
| Screens | Blade + Livewire 3 + Alpine.js + Tailwind CSS 4 (built with Vite) |
| Database | MySQL 8 (local: MariaDB/MySQL in XAMPP or MySQL 8) |
| Background jobs | Laravel queue in the database, Supervisor on the server; Redis later if needed |
| Timers | Laravel scheduler (one server cron line) |
| Multi-company | One database, `workspace_id` on every table, automatic scoping |
| Login | Laravel Fortify: email verify, password reset, 2-step login (2FA), roles per workspace |
| Secrets | AI keys and site passwords stored encrypted (Laravel encrypted casts) |
| AI | 10 AI services via HTTP behind one "AI provider" interface; most are one line in `app/Ai/CompatibleAi.php` |
| Data in | Google Sheets API (column mapping), CSV upload, manual rows |
| Publishers | WordPress (own plugin "Intelligent Page Studio Connector" + REST API), Webflow CMS API, Shopify Admin API, HTML/ZIP, webhook |
| Search data | Google Search Console API (service account per workspace), PageSpeed Insights API |
| SEO tools | Semrush API v4, Ahrefs API v3, own website check |
| Payments | Stripe Checkout + Razorpay Subscriptions over HTTP, one billing layer in `app/Billing` |
| Email | Brevo / Amazon SES via Laravel Mail |
| Files | Local disk now, S3-compatible storage later |
| Tests | Pest (PHP) + Playwright (laptop, tablet, phone) |
| Code | GitHub dhineshwebdeveloper/page-studio-product |
| Hosting (later) | Own VPS (DigitalOcean / Cloudways) with Nginx, PHP-FPM, MySQL, Redis, SSL |

## Build phases (local only until the owner says go)
1. DONE 2026-12-15: project setup + company workspaces, sign-up, login, 2-step sign in, roles, team invites, switcher, settings, activity log.
2. DONE 2026-12-15: page-type builder (fields, URL pattern, SEO patterns, sections, writing brief, quality rules, live preview with the AI instructions, rule test box, 3 starters).
3. DONE 2026-12-25: data sources (Google Sheet by share link, CSV upload, rows typed in; column matching, sync, skipped-row reasons).
4. DONE 2026-12-25: AI keys (OpenAI, Claude, Gemini, OpenRouter, Mistral, Groq, DeepSeek, xAI, Together, Cerebras, and any custom service in OpenAI's format), writing queue, rule checks, near-copy check, automatic fixes (2 rounds), retries.
5. DONE 2026-12-25: review (To check, correct by hand, send back to the AI, approve, reject with reason, comments, version history). "Approved" becomes "Live" when step 6 publishes it.
6. DONE 2026-12-25: publishing to WordPress (own plugin in `resources/wordpress`, tested on a real WordPress 7.2, also with Yoast), Webflow, Shopify, signed webhook, HTML download; publish / update / take offline. Webflow and Shopify are tested against stand-ins only, not yet with a real account.
7. DONE 2026-12-25: Google results screen. Search Console through a service account (clicks, views, position, searches, advice per page), PageSpeed on phones with the company's own key, nightly update. Not yet tried with a real Google account.
8. DONE 2026-12-25: billing with Stripe and Razorpay (own small HTTP clients, not Cashier), free months with card, plan limits for pages, people and websites. Off until keys are set. Tested against stand-ins only, not yet with a real account.
9. DONE 2026-12-25: product website (`/`, `/pricing`, `/docs`), terms and privacy as drafts, sitemap, robots.txt, hosting guide in [DEPLOY.md](DEPLOY.md). Hosting itself waits for a server and a domain.
10. DONE 2026-12-25: SEO work. Website check, Semrush (API v4) and Ahrefs (API v3), report with AI summary and CSV, AI fixes, approval by owner or admin, publishing, proof on the live page, 4 weeks of watching the place in Google, undo, weekly run with email. Semrush and Ahrefs not yet tried with a real key.
11. DONE 2026-12-25: the work of an SEO analyst. Deeper website check (detours, orphan pages, click depth, near duplicates, robots.txt and AI bots, sitemap, slow answers, phone and language settings, structured data), health score with trend, link repairs and new internal links on WordPress with approval and undo (plugin 1.2.0), company details as schema.org, structured data and related links on published pages, Search Console for the whole website with the 28 days before, two pages for one search, lost visitors, competitor gaps, followed searches, content plan from real searches, printable report.
12. DONE 2026-12-25: the last open features. Monthly report by email (with a link to stop it), image texts by the AI, start a page from the content plan (new page type "Article or guide"), structured data on Shopify and Webflow, fixes of other pages on Shopify and Webflow, place in Google Maps from nine points plus a check of the Business Profile, websites that link to competitors only. Plugin 1.3.0. Google Places, Shopify and Webflow not yet tried with a real account.
13. DONE 2026-12-25: SEO for AI answers. Questions put to ChatGPT and Claude with web search (named, linked, who else, which sources), Google's own AI numbers from Search Console, daily news of Google and Bing with clicks before and after each ranking update, and an advisor that writes the to-do list, weekly if wanted. Not yet tried with a real key.
14. DONE 2026-12-25: the writing rules of the owner's Alfaa Page Studio (1.29.1), made general: numbers only from the data, search phrase in title, description and first question, questions from real Google searches, answers about this city or product only, a 45 to 60 word answer on top, no talk about the page itself, no long dashes, enough facts before a page is written, small corrections in place of a full rewrite, an optional second look by the AI. Search Console: a drop of the whole website no longer blames single pages, and pages Google never shows are listed.
15. DONE 2026-12-25: new look for the website and the product, with movement: page changes, sliding tabs, own question boxes, the typed row on the home page that flies into its page. All of it is off for people who asked their device for less movement. The owner chose the logo on 2026-12-25: a robot hand with a pen that draws a page (`public/logo.svg`, `public/favicon.svg` without the hand for small sizes); the theme follows it: red, orange, charcoal on a soft rose ground.
16. DONE 2026-12-25: walked through the whole product as a new customer and repaired what was wrong. Tamil and Hindi rows get an address and are counted right, online pages keep their address when the pattern changes, an approved page goes back to check when its data changes, published headings are the approved ones, deleted rows stay deleted, unread pages are no longer called fixed, a moved home page stops the check, undo only takes back the last change, limits on emails and checks, password needed to change the email, old tabs cannot write into another workspace. New: a few approved pages a day, example CSV, invite link to copy, hand over a workspace, delete an account, deleted workspaces are erased after 30 days, a warning when the worker or scheduler does not run, "Next to check", own error pages, `php artisan mail:try you@example.com`. Plugin 1.3.1.
Also done: private Google Sheets through the service account, and nightly sheet sync.

## Left out on purpose
- Web research by the AI: conflicts with "only facts from the data". Owner to decide.
- SEO fixes not made from here: headings, pages hidden from Google, robots.txt, speed, links in menus and page builders. The report says what to do.
- Changing the Google Business Profile and answering reviews: needs Google's approval for its Business Profile API.
- Asking Gemini and Perplexity customer questions: Google's rules on keeping such answers have to be read first, and Perplexity is moving to a new interface. Google's AI answers are covered by Search Console.
- llms.txt and special AI markup: Google says it does not use them.
- Sending emails to websites that could link: the company writes to them itself.

## Still open
- Before payments are switched on: the monthly page count goes down when a page is deleted, the free trial can be used on several workspaces, and Razorpay customers cannot change their plan themselves.
- The checks for boasts, promises and unproven claims know English only; the editor says so.
- Domain name.
- Prices and plan limits. `config/billing.php` holds placeholders (100 / 1,000 / 10,000 pages a month).
- Company name and address for terms and privacy (`LEGAL_NAME`, `LEGAL_ADDRESS`), and a lawyer's reading of both.
- Accounts to test with: an AI key, Google service account, Semrush, Ahrefs, Webflow, Shopify, Stripe, Razorpay.
