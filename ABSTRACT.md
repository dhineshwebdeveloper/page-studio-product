# Intelligent Page Studio — Project Abstract

**Intelligent Page Studio** is a hosted (SaaS) platform that helps businesses create large numbers of
high-quality SEO landing pages, such as "service in city" or "product for industry" pages, without
writing each page by hand and without making thin, duplicate or misleading pages.

**Problem.** Businesses that want to rank in many cities or industries need hundreds of pages.
Writing them by hand is slow and costly. Bulk AI tools produce near-duplicate "doorway" pages, invent
facts and hurt search rankings.

**Solution.** Each company gets its own workspace. In it the company:
1. **Defines page types** with a page-type builder: data fields, URL pattern, page sections, writing
   instructions and quality rules.
2. **Brings in its data** from a Google Sheet (columns are matched on screen), a CSV file or rows typed in.
3. **Lets the AI write**, using the company's own OpenAI or Gemini keys. The system researches and
   writes each page, then checks it against rules: no invented facts, no promised delivery times,
   required local facts, banned words and a similarity limit against the company's other pages.
   It fixes problems automatically where it can.
4. **Reviews** every page in a "To check" list: view, correct, reject, or move to live, with
   comments, roles (owner, admin, editor, viewer) and an activity log.
5. **Publishes** to the company's website: WordPress (through the Intelligent Page Studio Connector
   plugin) first, then Webflow, Shopify, HTML export and webhooks.
6. **Improves pages after launch** using Google Search Console data (for example, pages losing clicks
   get rewrite suggestions) and PageSpeed checks.

**Business model.** Monthly subscription through Stripe (worldwide) and Razorpay (India). The first
3 months are free, with a card or payment mandate taken at sign-up. Customers pay their own AI usage,
so the platform carries no AI cost.

**Technology.** PHP 8.3, Laravel 12, Livewire 3, Tailwind CSS, MySQL 8, Redis queues (Horizon),
Pest and Playwright tests, hosted on a dedicated VPS with SSL.

**Who it is for.** Manufacturers, service businesses with many locations, SEO agencies managing several
clients, and any company that needs location or industry pages at scale.
