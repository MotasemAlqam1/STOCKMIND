# Graduation candidate review

The candidate starts at design commit `d3a6996d790092d3a0372dbdf76abae8544f9cbf` on top of v1.3.0. Release execution awaits owner approval. The [previous workspace report](employee-workspaces-phase-07-report.md) is historical.

| Verification on the selected application | Result |
|---|---|
| SQLite | 171 passed, 3,539 assertions |
| Disposable MariaDB | 167 passed, 3,293 assertions, four SQLite-only skips |
| Frontend | 25 Node tests, ESLint and Vite passed |
| Contention | 25 inventory and receiving cases, six controlled schedules, seven purchasing races and two duplicate-number races |
| Local rehearsal | Two restored instances, five roles, Chrome and Edge. One movement posted for 18 accepted units. A retry returned the original result. |

The approved registry counts 119 company endpoints, 32 platform endpoints, three API authentication endpoints, one webhook, login, logout and the Sanctum CSRF endpoint. That gives **158 application routes**. The **156 API-prefixed routes** include API health and exclude the three non-prefixed login, logout and CSRF routes. Laravel lists 163 in total including the root page, two health routes and two storage routes. No migration or permission was added.

The English and Arabic screenshots use an isolated demo. The offline sequence is catalog → stock history → purchase approval → arrival → inspection → allocation → manager confirmation → reconciliation. With synthetic stock at 16 and 10 units, confirming 18 on one shelf gives 34 and 10. A 60-unit order then has 42 outstanding.

All results are local. Automated accessibility checks leave some contrast cases for visual review. Check keyboard use, screen readers, real touch targets and the presentation device before acceptance. Provider payments, external AI, CI and production deployment are outside this result.