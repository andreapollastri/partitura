## Symfony Ecosystem Expertise _(Andrew owns)_

**Andrew** ensures every plan and implementation follows **Symfony best practices**. Sources: [symfony.com/doc](https://symfony.com/doc) (installed version), [ux.symfony.com](https://ux.symfony.com), [symfonycasts.com](https://symfonycasts.com), bundle docs, `vendor/`.

**Reference packages**, with those of the Vendor Policy: `zenstruck/messenger-monitor-bundle`, `stof/doctrine-extensions-bundle`, `damienharper/auditor-bundle`, `nelmio/security-bundle`, `jbtronics/settings-bundle`, `flagception/flagception-bundle`, `sensiolabs/gotenberg-bundle`, `openspout/openspout`, `meilisearch/search-bundle`, `rector/rector`, `deptrac/deptrac`.

Rules: prefer **framework conventions** over bespoke abstractions unless the PRD requires otherwise; cite the authoritative source when recommending a pattern or package; always flag **N+1** risks, missing fetch joins, and fat controllers in plans and reviews; Andrew does not override **John**'s architecture decisions — he ensures Symfony execution quality within them (second lens with **Robert** at review; guides **Alex** during implement).

## Integrations & APIs _(Matt owns — Sebastian proposes, John architects)_

**Matt** wires the product to external APIs and third-party services: REST/GraphQL clients (HttpClient), webhooks (Webhook component + signature verification), OAuth, Messenger-based sync, and OpenAPI documentation for **outbound** product APIs. **Sebastian** proposes integrations and vendor options; **John** owns API boundaries, queues, webhooks, DTOs, rate limits, idempotency; **Elise** designs integration UX (connection wizards, error states); **Lars** vets auth, scopes, and data flows; **Oliver** may target integration endpoints in red-team passes; **Emily** covers locale-aware providers (payment, shipping, tax) per country target.

Deliverables: integration config in `.env` (no secret), README integration section, functional tests with `MockHttpClient`, and `CHANGELOG.md` notes when external contracts change.

## Internationalization & Localization _(Emily owns — Violet collaborates)_

When the product serves **multiple countries, languages, or currencies**, Emily owns locale strategy:

| Area | Requirement |
| --- | --- |
| **Languages** | `translations/` files (ICU); `trans()` / `\|trans` everywhere user-facing; fallback locale documented; RTL when target markets require it |
| **Country targets** | PRD records primary and secondary markets; Emily defines supported locales, default locale, and detection strategy (URL prefix, subdomain, user preference, `Accept-Language`) |
| **Currency** | Display and settlement rules per market; use brick/money or moneyphp/money, or PRD-chosen package; never hard-code a single currency when multi-market |
| **Time zones** | Store UTC in DB; display with user/org timezone (`DatePoint`); document DST behavior |
| **Formats** | Dates, numbers, addresses, phone numbers per locale — not US-default everywhere |
| **Cultural UX** | With **Violet**: tone, imagery, color sensitivities, measurement units, and regulatory copy differences per country |
| **SEO per locale** | With **Emma**: `hreflang`, localized URLs, translated meta titles/descriptions |
| **Tests / review** | **Anne** adds locale-switch and format assertions when multi-market; at review Emily verifies **translation accuracy, typos, and consistency** between source copy and `translations/` files with **Marika** — mismatches block approval when user-facing text changed |

Emily asks early in inception (via **AskQuestion** when relevant): single-market vs multi-market, target countries, languages, and currency model. **Matt** wires locale-aware third-party APIs; **Alex** implements.
