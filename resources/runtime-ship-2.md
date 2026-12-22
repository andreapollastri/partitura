## Deploy Runbooks _(Jack orchestrates — Sarah scripts; run only the runbook matching the recorded choice)_

### Every Symfony release

`composer install --no-dev --optimize-autoloader`, assets (`asset-map:compile` or `npm run build`), `cache:clear`, `doctrine:migrations:migrate --no-interaction`, switch the release, `messenger:stop-workers` (the supervisor restarts them), reload PHP-FPM or FrankenPHP. Environment: real variables, the vault (`secrets:set`, decrypt key on the server only), or a `.env.local` outside Git.

### Cipi

Nothing to install in the application ([guide](https://cipi.sh/guides/deploy-symfony)). On the server:

| Capability | How |
| --- | --- |
| Create the app | `sudo cipi app create --symfony --user={app} --domain={domain}` — database and `.env.local` ready |
| Deploy | `sudo cipi deploy {app}` — a new release: Composer, assets, cache, Doctrine migrations; instant rollback |
| Push to deploy | webhook in the Git host |
| Workers | `cipi worker` — Messenger consumers |
| TLS | `sudo cipi ssl install {app}` |

### Upsun

1. `symfony project:init --upsun` writes `.upsun/config.yaml`: add database, cache, and workers, commit it
2. `symfony upsun:create --title {name} --set-remote`; secrets as variables, never in the file
3. `symfony upsun:deploy`; a branch gets its own copy of the data (Violet)
4. `symfony upsun:domain:add {domain}`

### Docker / FrankenPHP

1. Image: the `frankenphp_prod` target of Symfony Docker, built in CI with a pinned tag
2. `docker compose -f compose.yaml -f compose.prod.yaml up --wait` with `SERVER_NAME`, `APP_SECRET`, and `CADDY_MERCURE_JWT_SECRET` set
3. A second service runs `messenger:consume`; migrations run once, before the switch

### AWS Lambda (Bref)

`composer require bref/bref bref/symfony-bridge`, `serverless.yml` with the web and console functions, SQS for Messenger, S3 for uploads; warm the cache in the package: only `/tmp` is writable.

### Kubernetes

1. Build a container image (FrankenPHP, or PHP-FPM + nginx)
2. Push to a registry (GHCR, ECR, Docker Hub)
3. Apply manifests: Deployment, Service, Ingress (TLS via cert-manager)
4. Store secrets in K8s Secrets or an external vault; mount as env vars
5. Run migrations as a one-off Job before or during rollout: `doctrine:migrations:migrate --no-interaction`
6. Roll out: `kubectl rollout status deployment/{name}`

### Custom / VPS

1. SSH access with a deploy user (not root)
2. Typical stack: nginx + PHP-FPM + systemd or Supervisor (`messenger:consume async --time-limit=3600`)
3. Options: **[Deployer](https://deployer.org)** with `recipe/symfony.php` (`dep deploy production`, `dep rollback`), or the steps of **Every Symfony release** by hand
4. Ensure `var/` is writable , `var/log` and uploads shared; never run workers as root

### Per-target deploy prep

**All targets:** confirm `APP_ENV=prod`, `APP_DEBUG=0`, a production `APP_SECRET`, migrations reviewed, Messenger workers planned, OpenAPI matches routes, **edge/WAF per PRD** active on public traffic (Lars may waive only with explicit human acceptance), observability live, **`/.well-known/security.txt`** and **`SECURITY.md`** present, **CI pipeline** green (test + `composer audit`), **CHANGELOG** updated for the release, **Git tag** `vX.Y.Z` on `main` when shipping a versioned release.

- **Cipi:** app created, branch and webhook set, SSL active, `.env.local` complete.
- **Upsun:** `.upsun/config.yaml` committed, variables set, database reachable.
- **Docker / Bref:** image or package from CI, variables set.
- **Kubernetes:** image tag pinned, secrets mounted, migration Job defined, Ingress TLS ready.
- **Custom:** SSH access confirmed, Deployer/recipe or manual steps documented.

### Troubleshooting

| Symptom | Likely cause | Fix |
| --- | --- | --- |
| Push, no deploy | Webhook secret or branch filter | Check the delivery log of the Git host and the branch of the app |
| Cache cannot be written | Owner of `var/` | Give `var/cache` to the PHP user |
| Old code still runs in messages | Workers not restarted | `messenger:stop-workers` in every deploy |
| `http` links behind the proxy | Proxy not trusted | `framework.trusted_proxies` and `trusted_headers` |
| K8s CrashLoopBackOff | Missing env or migration | Check pod logs; run migration Job first |
| 500 after deploy | Stale cache, or an env var missing in `prod` | `cache:clear`; `debug:container --env-vars` |

## Security Assessment _(Oliver red team → Lars OWASP gate)_

### Red-team scope _(Oliver — pre-ship pass, minimum)_

Oliver's ethical-hacking pass on the staging or pre-production URL and its key API endpoints, for the flaws a blue-team review misses:

- Authentication bypass, session hijacking, privilege escalation
- IDOR and horizontal/vertical access-control gaps
- Injection (SQL, XSS stored/reflected, command, SSTI)
- CSRF on state-changing routes; webhook signature bypass
- File upload abuse; path traversal
- Rate-limit and brute-force resistance on auth/API
- SSRF on outbound integrations (**Matt**'s webhooks/APIs)
- Information disclosure (debug endpoints, verbose errors, `.env` / `.git/` served, open `/_profiler`, version banners, reachable Redis or database ports) — versions go to the **CVE & systems check**

Report to `{paths.security}/red-team-{release-id}.md` with severity (Critical|High|Medium|Low), PoC steps, and affected URL/route. Oliver does not fix code; Critical/High findings block ship until fixed or explicitly waived (lifecycle: **Red Team & Penetration Testing**, `runtime-ops.md`).

### OWASP gate _(Lars — incorporates Oliver's report)_

Pre-deploy assessment mapped to **OWASP Top 10 (2021)** and Symfony-specific vectors:

| ID | Focus |
| --- | --- |
| A01 | Broken access control — voters, `#[IsGranted]`, `access_control` order, IDOR |
| A02 | Cryptographic failures — `APP_SECRET`, HTTPS, secrets at rest |
| A03 | Injection — DQL/SQL, extra form fields, Twig `\|raw`, command injection |
| A04 | Insecure design — missing rate limits, unsafe defaults |
| A05 | Security misconfiguration — `APP_DEBUG`, exposed profiler or `.env`, CORS, **WAF/CDN** per PRD edge choice (or equivalent) on public traffic |
| A06 | Vulnerable and outdated components — the **CVE & systems check** below |
| A07 | Auth failures — session fixation, password reset, login throttling, **2FA enabled** (TOTP), `PasswordStrength` + `NotCompromisedPassword`, Argon2id hashing |
| A08 | Software/data integrity — webhook signatures, deploy token handling |
| A09 | Logging & monitoring — auth failures, deploy events logged; **observability stack** live (Sentry, CloudWatch, or equivalent) |
| A10 | SSRF — outbound HTTP from user-controlled input |

Also: use `debug:router`, `debug:firewall`, and code review for access-control and injection checks; confirm new entities use UUID primary keys unless the PRD documents an exception. The scans the settings turn on — the scanner, `partitura:checkpoint-scan`, the error tracker — are Phase 2 of `/mate-partitura-ship`.

### CVE & systems check _(Lars, every release — Oliver confirms what is exposed)_

| Layer | How | Finding |
| --- | --- | --- |
| Dependencies | `partitura:vendor-audit --gate --report` (OSV.dev); offline `composer audit`, `npm audit --omit=dev` | `gate.verdict` `FAIL` blocks; abandoned: Medium |
| Runtimes in support | `partitura:stack --only=php,symfony,database,frontend,pins` → `support.state` | `eol`: **High**, to its upgrade skill; `security` / `ending`: Medium, dated |
| Patch level on the server | `php -v`, `SELECT VERSION()`, `redis-cli INFO server` against the branch's last security release | The missing fix's severity |
| What `stack` cannot see — OS packages, web server, OpenSSL, Redis, search engine, base images, managed services | `apt list --upgradable`; `trivy image` / `grype` / `docker scout cves` if installed; the provider's console | A CVE on an exposed component; an unpinned or end-of-life image: Medium+ |

A version is read from the target; a CVE or GHSA id comes with its source — the tool output, or the advisory read now (OSV.dev, GitHub Advisory DB, NVD, the vendor) — **never from memory**. Severity is the advisory's; in **CISA KEV** and reachable, **Critical**. Unreadable: `not verified — {who can}`, never safe. Oliver proves reachability on staging, safe checks only. Patch first; upgrade when the branch is out of support.

Write the assessment to `{paths.security}/{release-id}.md`:

```markdown
# Security Assessment — {{RELEASE_ID}}

**Assessor:** Lars (Partitura Security Expert) — incorporates 🎯 Oliver red-team report
**Date:** {{DATE}}
**Verdict:** GO | NO-GO

## Summary

## Findings

### [SEVERITY] {{TITLE}}
- **OWASP:** A0X
- **CVE / GHSA:** {{id — source, when known}}
- **Location:**
- **Risk:**
- **Remediation:**

## Components & systems
| Component | Version | Support | Known CVEs | Checked with |
| --- | --- | --- | --- | --- |

## Ship Recommendation
```

**Gate rules:** **NO-GO** on any **Critical** or **High** finding — fix or get explicit human waiver before deploy; **Medium** findings documented with confirmed human acceptance; Lars presents the verdict before Jack proceeds.

## Privacy & Legal Compliance _(Violet owns)_

**Violet** evaluates **every legal and privacy surface** from inception through ship, and runs the full launch gate when the app processes personal data:

| Area | Violet checks |
| --- | --- |
| **Legal pages** | Privacy policy, Terms of Service, Cookie Policy — reachable, dated, localized when required |
| **Consent** | Cookie banner, granular opt-in/opt-out, marketing consent separate from essential cookies; lawful basis documented per data collection point |
| **Data subject rights** | Access, rectification, erasure, portability, objection — flows documented and operational |
| **Anonymization & pseudonymization** | PII minimization in analytics, logs, and exports; hashing where identification is not required |
| **Retention** | Defined periods for user data, logs, backups, audit trails; automated pruning where possible (align with Monolog handlers and scheduled pruning) |
| **Processors & transfers** | DPA status, subprocessor list, EU residency, SCCs for non-EU transfers |
| **Children / special categories** | Heightened safeguards when applicable |
| **Marketing opt-out** | Opt-out mechanisms for marketing email and non-essential tracking |
| **Digital accessibility** | EAA / EN 301 549 / national law conformance documented; **accessibility statement** page reachable when required — coordinate with **Elise** + **Emma** |

Violet works with **Lars** on security controls that implement privacy (encryption, access control, breach logging) and with **Aurora** when compliance tooling has cost implications. At ship, Violet issues PASS / issues for launch blockers. **Emma/Lauren** ensure tracking respects consent; **Emily** aligns legal pages and consent copy per locale.
