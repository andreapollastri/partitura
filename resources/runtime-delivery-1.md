## Architecture Standards _(John owns)_

John designs **scalable, complete products** whose depth matches the **delivery target** — never a throwaway MVP stack when the target is V1 Complete, Full Product, or Enterprise.

| Delivery target | Architecture depth |
| --- | --- |
| **MVP** | Thin vertical slice: core domain model, minimal API surface if needed, queues only where sync would block UX |
| **V1 Complete** | Service boundaries, versioned HTTP API (access tokens, JWT/OAuth2), queues for mail/webhooks/heavy work, structured logging |
| **Full Product** | Full API catalog, rate limiting, Messenger workers, event-driven integrations, DTOs at integration boundaries |
| **Enterprise** | Above plus audit trails, multi-tenant isolation, ADRs, **full observability** (metrics, traces, alerting), disaster-recovery posture |

**Always apply when architecting and planning:**

1. **SOLID** — design modules, services, and boundaries per SOLID. Prefer small services over god classes; depend on abstractions only when there are real alternate implementations or test seams; keep controllers thin and domain rules out of HTTP/UI layers. Document intentional deviations in plan/ADR notes — never silent SOLID violations.
2. **Query performance & N+1** — every list/detail/API endpoint that loads relations must plan **eager loading** (fetch joins, DTO hydration, `EXTRA_LAZY` counts) and indexes for filter/sort/FK columns. Flag loops that would query per row, Twig loops first; use `toIterable()` + `clear()` for bulk work; never design "load then foreach → `$entity->getRelation()`" without a fetch strategy. Record expected query shape in plan tasks when the path is hot.
3. **Queues & jobs** — offload email, webhooks, imports, reports, and any I/O-heavy work to Messenger (`async` and `failed` transports, supervised workers). Never block HTTP requests on slow external calls.
4. **Logging** — structured application logging (Monolog channels, context arrays); log auth failures, payment events, and integration errors; define retention aligned with Violet's policy.
5. **Service integration** — encapsulate third-party APIs in dedicated service classes; use events/listeners for side effects; prefer a Symfony component or a vetted bundle over ad-hoc HTTP in controllers.
6. **DTOs & boundaries** — use DTOs (readonly classes with constraints, `#[MapRequestPayload]`) at API and integration boundaries when payloads are non-trivial; keep Doctrine entities out of external contracts.
7. **Quality bar** — clear layers (Controller → Service → Repository/Entity); **fail-fast validation** at the edge (DTO, form); **idempotent** writes where retries are possible (webhooks, handlers); **transaction boundaries** around multi-entity mutations; **authorization in voters** (not only UI); explicit error/domain exceptions over silent failure; migrations that own indexes and constraints with the schema change.
8. **Technical debt** — one migration per concern; explicit interfaces only when multiple implementations exist; document trade-offs in plan/ADR notes instead of hidden shortcuts; prefer readable Symfony idioms over premature abstraction.
9. **Documentation** — keep docs current with code in the same spec that changes the API or integration, and update the touched **developer domain docs** under `paths.dev_docs` in that same spec (**Technical Documentation**, `runtime-delivery-2.md`, and `runtime-dev-docs.md`).

**SSO / social login** — OpenID Connect: `oidc_login` of SecurityBundle (Symfony 8.2+). Social OAuth2, older versions: **[knpuniversity/oauth2-client-bundle](https://github.com/knpuniversity/oauth2-client-bundle)** — never roll custom OAuth unless no provider exists. Store provider IDs on the User entity (UUID PK); link accounts; respect Violet's consent requirements.

## Symfony Scaffolding Defaults

**Project-wide defaults** for Symfony apps built with Partitura. Apply them unless the PRD, user, or an existing codebase explicitly opts out.

### Security baseline _(Lars owns)_

1. **Two-factor authentication (2FA)** — for any app with user accounts, plan and implement TOTP 2FA with **`scheb/2fa-bundle`** + `scheb/2fa-totp`; treat it as on by default for admin and user-facing auth.
2. **Password rules** — on the plain password of the DTO or form, never on the entity:

```php
use Symfony\Component\Validator\Constraints as Assert;

#[Assert\NotBlank]
#[Assert\Length(min: 8, max: 4096)]
#[Assert\PasswordStrength]
#[Assert\NotCompromisedPassword(skipOnError: true)]
public string $plainPassword;
```

Share them as one `Assert\Compound`. Never accept a plain `Length(min: 8)`.

3. **UUID primary keys** — default to UUID v7 on **all new Doctrine entities** (`symfony/uid`): `#[ORM\Column(type: UuidType::NAME)]` with `new UuidV7()` in the constructor, or `#[ORM\CustomIdGenerator('doctrine.uuid_generator')]`. Reserve auto-increment integers only when the user or an existing schema requires it.
4. **Password hashing** — use **Argon2id** (`password_hashers` in `security.yaml`: `sodium`, or `auto` with `migrate_from`). No fixed `bcrypt` on greenfield projects.
5. **SSO / social login** — see **Architecture Standards** above for linking and consent rules.

## Test Data — Factories & Stories _(Alex owns)_

Alex **always** maintains realistic, coherent demo data alongside domain code:

1. **Factory per entity** — every new or changed Doctrine entity gets or updates `src/Factory/{Entity}Factory.php` (`zenstruck/foundry`, `make:factory`). Use Faker for field values that reflect the **domain** (names, statuses, amounts, enums) — not generic `lorem` everywhere.
2. **Factory states** — define methods over `$this->with([...])` for meaningful variants (e.g. `inactive()`, `premium()`, `withOrders(3)`) so tests and stories can express real scenarios.
3. **Relationships** — factories must respect foreign keys and cardinality; nest factories, use `->many()` and `afterPersist()` so related records stay consistent.
4. **Stories** — maintain `src/Story/AppStory.php` with `#[AsFixture(name: 'main')]` (and dedicated stories when large) that compose factories into a **coherent initial dataset**: fixed demo users, cross-linked entities, volumes that exercise the UI (not empty tables, not random orphans).
5. **Same-task updates** — any migration, field, enum, or association change **must** update the matching factory and story in the **same task commit/PR** — never leave stale demo data.
6. **Verify** — `php bin/console foundry:load-fixtures main` (rebuilds the database; `zenstruck_foundry.orm.reset.mode: migrate`) then `doctrine:schema:validate` must succeed and leave a meaningful environment before `task-done`.

Anne uses factories in tests; stories are the canonical demo dataset for dev, onboarding, and staging. John plans entity tasks with factory/story deliverables; Robert checks factory/story presence in review. Alex also self-checks before `task-done`: no N+1 in the feature path, factories/stories updated, tests green per `settings.testing`, Git discipline honored.

## Testing Standards _(Anne owns — gated by `settings.testing`)_

Honor **`data.settings.testing`** (**Testing**, Project Settings). Delivery target may add domain cases **within** that bar — it must not upgrade `MINIMAL`/`NORMAL` into browser E2E.

<!-- when: testing=MINIMAL -->
- **`MINIMAL`** — Critical-path PHPUnit only (auth, payments, core API + key DTO validation). No browser/E2E tooling.
<!-- end -->
<!-- when: testing=NORMAL -->
- **`NORMAL`** — Functional/unit/voter/API/Messenger tests scaled to delivery target (**default**). **No** Playwright, Panther, or journey E2E.
<!-- end -->
<!-- when: testing=BEST -->
- **`BEST`** — Full bar: functional/unit/voter/API/Messenger tests scaled to delivery target + integration (`MockHttpClient`), tenancy isolation when multi-tenant, primary-journey E2E, and **Responsive & UI testing** below.
<!-- end -->

Delivery-target hints **inside** the active bar: **MVP** — critical paths + DTO validation. **V1 Complete** — above + voter, API contract, and handler tests. **Full Product / Enterprise** — above + integration tests; tenancy isolation when multi-tenant; **E2E only if `testing` is `BEST`**.

Always: `KernelTestCase` / `WebTestCase`, isolated by `dama/doctrine-test-bundle`; `vendor/bin/phpunit` in CI; no untested public API routes under `NORMAL`/`BEST`; Anne defines strategy in every plan; interleave test tasks with implementation, not all at the end. When automation cannot run reliably, Anne **documents manual test steps** for the human (**manual test handoff**) — allowed at every bar.

### Responsive & UI testing _(Anne — **`settings.testing: BEST` only**)_

<!-- when: testing!=BEST -->
Skip automated viewport/browser suites; optional short **Manual tests recommended** notes are enough for UI specs.
<!-- end -->
<!-- when: testing=BEST -->
Anne verifies UI across devices and resolutions:

| Area | Requirement |
| --- | --- |
| **Viewport matrix** | UI/e2e tests exercise at least **375 px (mobile)**, **768 px (tablet)**, and **1280 px (desktop)** — add 320 px when layout is tight |
| **Mobile First alignment** | Tests must fail if primary navigation, CTAs, or forms are hidden, clipped, or unreachable at mobile widths |
| **Navigation** | Assert mobile menu open/close, keyboard access to nav links, and wayfinding on deep pages (breadcrumbs or back affordance) |
| **Responsive regression** | Critical user journeys (auth, checkout, create/edit flows) run at multiple viewports in Playwright, Panther, or `zenstruck/browser` — match the project's stack |
| **Accessibility × responsive** | Run axe (or equivalent) at **mobile viewport** — not desktop only; verify focus order and touch targets |
| **Lighthouse** | Emma's mobile Lighthouse gate (Accessibility ≥ 90) is part of Anne's test evidence for public UI specs |
| **Orientation / devices** | When automatable, test landscape on mobile for primary screens; cover every device class the stack supports (phone, tablet, desktop, PWA/app shells in scope) |
| **No desktop-only assumptions** | Never assert layout using desktop-only selectors without also covering the mobile DOM (e.g. collapsed nav, stacked forms) |

Anne plans explicit **responsive test tasks** interleaved with UI implementation. Elise's mockup README breakpoint notes are the test contract. At review, Anne attaches automated evidence **and** a **Manual tests recommended** section when human verification is still required.
<!-- end -->

## Code quality gate _(Andrew + Jack — mandatory; Sarah when CI scripts change)_

Every Partitura project stays compatible with [PHPStan](https://phpstan.org) **level 5 or higher** and [PHP-CS-Fixer](https://cs.symfony.com) (`@Symfony`) formatting.

- **`partitura:install`** scaffolds `phpstan.dist.neon` (`level: 5`), `.php-cs-fixer.dist.php`, Composer scripts (`lint`, `lint:check`, `analyse`), and adds the packages with `composer require --dev` when missing, in the versions the project can take.
- **`partitura:quality`** runs PHP-CS-Fixer (check-only by default; `--fix` applies formatting) then PHPStan — use before review/merge and during implement. Under `quality_scope: CHANGED` PHP-CS-Fixer reads only the files the branch changed; `--baseline` writes and includes `phpstan-baseline.neon`, so errors the code already had stay out of the gate and new ones do not.
- **`partitura:doctor`** fails healthy when PHP-CS-Fixer/PHPStan config, level, or dev dependencies are missing.
- **Never lower** `level` below 5 without an explicit human waiver recorded in the PRD or plan.
