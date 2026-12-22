# Partitura Runtime — Upgrades, part 2

Read by **`mate-partitura-symfony-upgrade`**, and by **`mate-partitura-php-upgrade`** when a package must move a major. Index: `.partitura/runtime-upgrade.md`.

## Symfony Upgrades

### The ladder

A minor every six months (May, November), a major every two years; the last minor of a major (6.4, 7.4) is the LTS. `partitura:stack` → `symfony.support` says where the project stands; `upgrade-check --symfony=X.Y` lists the steps with the PHP and the guide of each.

| Version | PHP | Bug fixes until | Security fixes until |
| --- | --- | --- | --- |
| 6.4 LTS | 8.1+ | 2026-11-30 | 2027-11-30 |
| 7.4 LTS | 8.2+ | 2028-11-30 | 2029-11-30 |
| 8.1 | 8.4+ | 2027-01-31 | 2027-01-31 |
| 8.2 | 8.4+ | 2027-07-31 | 2027-07-31 |

A minor has the features of the next major with the old code still in it, deprecated. So: go to the last minor (6.4 → 7.4 directly, no stop between), empty the deprecations, then change the major. Read every `UPGRADE-X.Y.md` crossed, item by item, and record which items applied here. The notes below are what most often bites; they do not replace the guides. An application off the LTS upgrades twice a year: ask which rhythm the user wants.

### The Composer step

1. `symfony/*` constraints and `extra.symfony.require` to `X.Y.*`; packages with their own versions (`*-bundle`, `ux-*`, `polyfill-*`, `flex`) stay as they are.
2. `composer update "symfony/*" --with-all-dependencies --dry-run`, read, run.
3. **`composer recipes:update`** — one recipe, read the diff against the project's own configuration, commit, next.
4. Remove `var/cache/*`, then the gates.

### Deprecations

Sources: the suite (`symfony/phpunit-bridge` with `SYMFONY_DEPRECATIONS_HELPER`, or PHPUnit's `--display-deprecations`), `debug:container --deprecations`, the profiler's Logs panel. **Direct** ones are the project's: zero before a major. **Indirect** ones belong to a bundle: update it.

### 6.4 → 7.4

- **Annotations are gone**: attributes for routes, constraints, mapping, serializer.
- `#[AsCommand]` for `$defaultName`; `#[AsMessageHandler]` for `MessageHandlerInterface`; `#[AsDoctrineListener]` for Doctrine subscribers; no `ContainerAwareInterface`; `render()` for `renderForm()`; `translation:extract` for `translation:update`.
- **Native return types** on overridden methods. Date form fields default to `single_text`.
- **Changed defaults** when `framework.yaml` does not say otherwise: `handle_all_throwables`, `session.cookie_secure: auto`, `cookie_samesite: lax`, UUID v7, HTML5 e-mail validation. The recipes write them out: accept that part of the diff knowingly.
- `Request::getContentType()` → `getContentTypeFormat()`; type-hint `NormalizerInterface`, not `ObjectNormalizer`.

### 7.4 → 8.0

- **PHP 8.4.** Run `/mate-partitura-php-upgrade` first.
- **XML configuration** of services and routes and the fluent PHP builders are removed: YAML or PHP arrays. `Request::get()` is removed: `query`, `request`, or `attributes`.
- `#[AutowireIterator]` / `#[AutowireLocator]` for `#[TaggedIterator]` / `#[TaggedLocator]`; `#[MapEntity]` where Doctrine guessed the entity; `eraseCredentials()` → `__serialize()`; voters take a `$vote` argument; `hide_user_not_found` → `expose_security_errors`; constraint options are named arguments.
- `UrlType` adds no protocol by itself; the OIDC handler takes `algorithms` and `keyset`; the remember-me cookie changed: test a session that outlives the deploy; the `errors.xml` and `webhook.xml` routing imports end in `.php`.
- Third-party bundles that still load XML services fail at container build: `composer why-not` does not see it, `cache:clear` does.

### 8.0 → 8.2

- A missing AssetMapper import throws in debug; workers exit with 143 on SIGTERM (`SuccessExitStatus=143` in systemd); bundle options that shape the container read their env vars at compile time.

### Tools

- **`composer why-not symfony/framework-bundle X.Y`** names what blocks; **`composer outdated --direct`** and `composer recipes --outdated` show how far behind.
- **Rector** — `->withComposerBased(symfony: true, doctrine: true, twig: true, phpunit: true)` and `->withAttributesSets()`. Dry run, read the diff, commit it alone as `refactor:`.

## Package Playbooks

A dependency that moves a major is a small upgrade of its own: read its guide, apply it inside the same step, and name it in the commit. The verdicts of `upgrade-check` say which ones move: `bump` (a new constraint — often a major), `update` (fits the constraint), `blocker`, `abandoned`, `private`.

### Admin panels

- **EasyAdmin** — `UPGRADE.md` of its repository. 4 → 5: `#[AdminDashboard]` and `#[AdminRoute]` pretty URLs, no global `ea` variable in Twig, `<twig:ea:*>` components: check every overridden template and custom field.
- **Sonata** — `UPGRADE-4.x.md`; the admin, Doctrine, block, form, and Twig bundles move **together**. Overridden templates break first.

### Frontend stacks

- **Symfony UX** — every `symfony/ux-*` and `stimulus-bundle` on the **same version**. 2 → 3 needs PHP 8.4 and Symfony 7.4: `twig_component.defaults` is mandatory, `render_map()` → `ux_map()`, LazyImage, Swup, and TogglePassword are removed. Then `importmap:update`, or the npm packages.
- **Assets** — Webpack Encore gets fixes only: a move to AssetMapper or Symfony Reprise (Vite, Rsbuild), like a Tailwind CSS major, is a change of its own, not part of a Symfony upgrade unless the user asks.
- **The frontend companion** — when the upgrade changes what the API answers (resource shape, pagination, auth), the external frontend must know: under handoff mode write a brief (`partitura:frontend-brief`), otherwise plan the frontend task (**Frontend Companion**, `frontend.md`).

### Doctrine and the ecosystem

- **DoctrineBundle 2 → 3** — PHP 8.4, ORM 3, DBAL 4. **ORM 2 → 3**: no `merge()`, no `flush($entity)`, no partial objects, no annotations or YAML mapping. **DBAL 3 → 4**: no `array`/`object` types, `ArrayParameterType` for `PARAM_*_ARRAY`, `BIGINT` hydrated as `int`, identity columns on PostgreSQL. Then `doctrine:migrations:diff`: read what it wants to change before accepting it.
- **API Platform** — its upgrade guide per major; compare `api:openapi:export` before and after.
- `scheb/2fa`, Lexik JWT, Vich, Liip, Nelmio, Stof: an `UPGRADE` or `CHANGELOG` file each. Tenancy code (filters, connection switching) touches every request: run the tenant-aware tests twice.

### Tests and quality

- PHPUnit follows PHP: let the dry run say which. Foundry, DAMA, Panther, and `zenstruck/browser` follow it.
- PHPStan extensions (`phpstan-symfony`, `phpstan-doctrine`) move with PHPStan: regenerate the baseline only for errors the upgrade introduced, and say so in the report.

### Abandoned and private packages

- **Abandoned** — the lock records it (`upgrade-check` → `abandoned`, `partitura:sbom` → `abandoned`): `sensio/framework-extra-bundle`, `swiftmailer`, `doctrine/annotations`. Move to the replacement inside the upgrade when it is a drop-in; otherwise it is a follow-up spec.
- **Private** — not on Packagist (a company Satis, a vendor's repository): the check cannot see their releases. Ask the user, or read the vendor's release notes; never guess compatibility.
