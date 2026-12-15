# Intelligent Page Studio — product plan

AI page builder sold as a hosted service (SaaS). Companies sign up, connect their website,
define their own page types, and Intelligent Page Studio writes, checks and publishes SEO pages.

## Decisions (2026-12-15)
- Hosted SaaS: each company = one workspace with its own users, pages, settings and keys.
- Publish to WordPress first, then Webflow, Shopify, HTML/ZIP export and webhook.
- Custom page-type builder (fields, URL pattern, sections, prompt, rules) per company.
- Customer's own AI keys (OpenAI, Gemini). No AI cost for us.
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
| Background jobs | Laravel queues on Redis, Laravel Horizon dashboard, Supervisor on the server |
| Timers | Laravel scheduler (one server cron line) |
| Multi-company | One database, `workspace_id` on every table, automatic scoping |
| Login | Laravel Fortify: email verify, password reset, 2-step login (2FA), roles per workspace |
| Secrets | AI keys and site passwords stored encrypted (Laravel encrypted casts) |
| AI | OpenAI + Gemini via HTTP, one "AI provider" interface so more can be added |
| Data in | Google Sheets API (column mapping), CSV upload, manual rows |
| Publishers | WordPress (own plugin "Intelligent Page Studio Connector" + REST API), Webflow CMS API, Shopify Admin API, HTML/ZIP, webhook |
| Search data | Google Search Console API (OAuth per workspace), PageSpeed Insights API |
| Payments | Laravel Cashier (Stripe) + Razorpay Subscriptions SDK, one billing layer |
| Email | Brevo / Amazon SES via Laravel Mail |
| Files | Local disk now, S3-compatible storage later |
| Tests | Pest (PHP) + Playwright (laptop, tablet, phone) |
| Code | GitHub dhineshwebdeveloper/page-studio-product |
| Hosting (later) | Own VPS (DigitalOcean / Cloudways) with Nginx, PHP-FPM, MySQL, Redis, SSL |

## Build phases (local only until the owner says go)
1. DONE 2026-12-15: project setup + company workspaces, sign-up, login, 2-step sign in, roles, team invites, switcher, settings, activity log.
2. DONE 2026-12-15: page-type builder (fields, URL pattern, SEO patterns, sections, writing brief, quality rules, live preview with the AI instructions, rule test box, 3 starters).
3. Data sources: Google Sheet with column mapping, CSV, manual rows.
4. AI writing queue: research, write, quality checks, similarity check, automatic fixes.
5. Review flow: To check, Correct, Reject, Move to live, comments, activity log.
6. Publishers: WordPress plugin + connector, then Webflow, Shopify, HTML export, webhook.
7. Search Console fixing + PageSpeed per workspace.
8. Billing: Stripe + Razorpay, 3-month free trial with card, plan limits.
9. Product website, docs, terms/privacy, then hosting.

## Still open
- Domain name.
- Price plans (after the builder works).
