# STOCKMIND public landing page

**Historical verification.** This report records the first public landing-page checkpoint, before the later visual refinements.

The React application previously mapped `/` to `Entry`, which delegated to `SessionDestination` and sent guests to `/login`. There was no public landing page. The root now renders the public landing page for guests and resolves signed-in accounts through the existing destination rules. Login, registration, Company, account status and Platform routes retain their existing guards.

The page includes a responsive navigation bar, an illustrated dashboard preview, inventory problems and solutions, seven product features, an onboarding sequence, reference pricing, expandable FAQs, and registration actions. It uses existing branding, theme and locale controls. The illustration contains sample values and is labeled in both languages. The HTML description and localized root title describe the product.

## Pricing source

The public page shows static USD monthly references from the existing seeder. It makes no plan API requests. The current plan endpoints are Platform-only, and runtime plan changes require administrator confirmation during setup. Seeded annual prices are unset. [Plan seeder](../backend/database/seeders/PlanSeeder.php) · [Platform route protection](../backend/routes/stockmind-platform-api.php)

| Plan | USD/month | Warehouses | Employee seats | Parts | Forecasting | Local AI |
| --- | ---: | ---: | ---: | ---: | --- | --- |
| Starter | 29 | 1 | 5 | 500 | Unavailable | Unavailable |
| Business | 59 | 5 | 20 | 5,000 | Included | Unavailable |
| Enterprise | 99 | Unlimited | Unlimited | Unlimited | Included | Included |

## Verification

- Chrome 158.0.8127.108 and Edge 158.0.4370.61 each passed 16 layout checks at 1440, 1024, 768 and 390 px in English LTR and Arabic RTL, with both themes. Checked the document and key components for horizontal overflow. Both browsers reported zero application console errors or uncaught exceptions.
- Both browsers verified direct public access, all four desktop navigation anchors, mobile navigation, keyboard opening and Escape focus return, pricing and feature links, FAQ expansion, and the login and registration actions. Direct authentication URLs and a protected URL redirect also passed.
- Real Laravel HTTP and disposable demo MariaDB verified sign-in and root navigation for an eligible Company Admin, an expired Company Admin and a Super Admin. No browser request reached the protected Platform plans endpoint. Registration writes and the full backend regression suite used retained evidence.
- Frontend lint, production build, `git diff --check` and the 153-route and 46-permission audits passed. The six existing owner UI files, study guide and dependency lockfiles matched their previous fingerprints. The official v1.0.0 tag still resolves to `79800d7`.

Browser checks used headless viewport emulation on Windows loopback. Pricing follows the seed reference and can differ from the current plan catalog. Live public pricing would require a separately authorized backend contract.

## Historical checkpoint scope

`feat: add public STOCKMIND SaaS landing page` covers exactly seven paths.

~~~text
docs/landing-page-verification.md
frontend/index.html
frontend/src/App.jsx
frontend/src/context/Preferences.jsx
frontend/src/pages/landing/LandingPage.jsx
frontend/src/pages/landing/copy.js
frontend/src/pages/landing/landing.css
~~~

The owner UI files and study guide remain separate from this scope.
