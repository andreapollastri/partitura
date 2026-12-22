<?php

declare(strict_types=1);

namespace Partitura\Service\Auth;

use Partitura\Service\ConfigService;
use Partitura\Support\App;
use Partitura\Support\Str;

/**
 * Whether the dashboard asks for a sign-in, and who may see what once in.
 *
 * The mode follows `APP_ENV`, and nothing else:
 *   - `local` (and `testing`, the environment of a test run): open — no
 *     sign-in, whoever reaches the dashboard acts as an admin;
 *   - `production`: hidden — the routes are not registered — unless
 *     `PARTITURA_FORCE_IN_PROD=true`; then a sign-in and a second factor
 *     are mandatory for every user;
 *   - anything else (`staging`, `preview`, `qa`, …): sign-in mandatory,
 *     second factor optional, each user chooses.
 *
 * Four roles. `admin` does everything. `dev` sees everything but the
 * users, the API token, the anonymization map, the file manager, and
 * the agent chat, reads no secret, and in
 * production sees the database anonymized only. `pm` sees the Workflow,
 * the Insights, and the Reference, and the logs outside production.
 * `ext` sees the Workflow alone.
 */
final class AccessPolicy
{
    public const MODE_OPEN = 'open';

    public const MODE_AUTH = 'auth';

    public const MODE_PRODUCTION = 'production';

    public const MODE_HIDDEN = 'hidden';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_DEV = 'dev';

    public const ROLE_PM = 'pm';

    public const ROLE_EXT = 'ext';

    public const ROLES = [self::ROLE_ADMIN, self::ROLE_DEV, self::ROLE_PM, self::ROLE_EXT];

    public function __construct(private ConfigService $config)
    {
    }

    public function mode(): string
    {
        if (App::inProduction()) {
            return $this->config->dashboardForcedInProduction() ? self::MODE_PRODUCTION : self::MODE_HIDDEN;
        }

        if (App::onDeveloperMachine()) {
            return self::MODE_OPEN;
        }

        return self::MODE_AUTH;
    }

    public function isOpen(): bool
    {
        return $this->mode() === self::MODE_OPEN;
    }

    public function requiresSignIn(): bool
    {
        return in_array($this->mode(), [self::MODE_AUTH, self::MODE_PRODUCTION], true);
    }

    /**
     * A second factor for every user: production only.
     */
    public function requiresTotp(): bool
    {
        return $this->mode() === self::MODE_PRODUCTION;
    }

    public function inProduction(): bool
    {
        return App::inProduction();
    }

    /**
     * What the mode means, in a sentence, for the pages that explain it.
     */
    public function modeLabel(): string
    {
        return match ($this->mode()) {
            self::MODE_OPEN => 'APP_ENV is '.App::environment().': no sign-in is asked, and whoever reaches the dashboard acts as an admin.',
            self::MODE_PRODUCTION => 'APP_ENV is production and PARTITURA_FORCE_IN_PROD is true: every user signs in with a password and an authenticator.',
            self::MODE_HIDDEN => 'APP_ENV is production and PARTITURA_FORCE_IN_PROD is not true: the dashboard is not served.',
            default => 'APP_ENV is '.App::environment().': every page asks for a user; the authenticator is optional.',
        };
    }

    /**
     * The areas of the dashboard, the roles that see each, and the routes
     * that make it up. An area with `production_roles` narrows down in
     * production. A route that matches no area is for admins only.
     *
     * @return array<string, array{label: string, roles: list<string>, production_roles?: list<string>, routes: list<string>}>
     */
    public static function areas(): array
    {
        $everyone = self::ROLES;
        $team = [self::ROLE_ADMIN, self::ROLE_DEV, self::ROLE_PM];
        $builders = [self::ROLE_ADMIN, self::ROLE_DEV];
        $admin = [self::ROLE_ADMIN];

        return [
            // Workflow — what the product is: for every role, the external stakeholder included.
            'board' => ['label' => 'Board', 'roles' => $everyone, 'routes' => ['partitura.dashboard.index', 'partitura.dashboard.board.*', 'partitura.dashboard.spec', 'partitura.dashboard.spec.*']],
            'prd' => ['label' => 'PRD', 'roles' => $everyone, 'routes' => ['partitura.dashboard.prd', 'partitura.dashboard.prd.*']],
            'inception' => ['label' => 'Inception', 'roles' => $everyone, 'routes' => ['partitura.dashboard.inception']],
            'plan' => ['label' => 'Plan', 'roles' => $everyone, 'routes' => ['partitura.dashboard.plan', 'partitura.dashboard.plan.*']],
            'versions' => ['label' => 'Versions', 'roles' => $everyone, 'routes' => ['partitura.dashboard.versions', 'partitura.dashboard.versions.*']],
            'roadmap' => ['label' => 'Roadmap', 'roles' => $everyone, 'routes' => ['partitura.dashboard.roadmap', 'partitura.dashboard.roadmap.*', 'partitura.roadmap.public']],
            'design' => ['label' => 'Design', 'roles' => $everyone, 'routes' => ['partitura.dashboard.design', 'partitura.dashboard.design.*', 'partitura.mockups.*', 'partitura.mockup-assets.*']],
            // Workspace — the project and the machine it runs on: the people who build it.
            'about' => ['label' => 'About', 'roles' => $builders, 'routes' => ['partitura.dashboard.about']],
            'settings' => ['label' => 'Settings', 'roles' => $builders, 'routes' => ['partitura.dashboard.settings']],
            'skills' => ['label' => 'Skills', 'roles' => $builders, 'routes' => ['partitura.dashboard.skills', 'partitura.dashboard.skills.*', 'partitura.dashboard.skill', 'partitura.dashboard.skill.*']],
            'mcp' => ['label' => 'MCP servers', 'roles' => $builders, 'routes' => ['partitura.dashboard.mcp', 'partitura.dashboard.mcp.*']],
            'files' => ['label' => 'File manager', 'roles' => $admin, 'routes' => ['partitura.dashboard.files', 'partitura.dashboard.files.*']],
            'database' => ['label' => 'Database', 'roles' => $builders, 'routes' => ['partitura.dashboard.database', 'partitura.dashboard.database.*']],
            'anonymization' => ['label' => 'Anonymization', 'roles' => $admin, 'routes' => ['partitura.dashboard.anonymization', 'partitura.dashboard.anonymization.*']],
            'logs' => ['label' => 'Logs', 'roles' => $team, 'production_roles' => $builders, 'routes' => ['partitura.dashboard.logs', 'partitura.dashboard.logs.*']],
            'symfony' => ['label' => 'Symfony', 'roles' => $builders, 'routes' => ['partitura.dashboard.symfony', 'partitura.dashboard.symfony.*']],
            'git' => ['label' => 'Git', 'roles' => $builders, 'routes' => ['partitura.dashboard.git']],
            // The agent chat runs a coding agent on this machine, with what its account pays for: admins.
            'agent' => ['label' => 'Agent', 'roles' => $admin, 'routes' => ['partitura.dashboard.agent', 'partitura.dashboard.agent.*']],
            // Insights — how the work goes: the team, not the outside.
            'forecast' => ['label' => 'Forecast', 'roles' => $team, 'routes' => ['partitura.dashboard.forecast', 'partitura.dashboard.forecast.*']],
            'usage' => ['label' => 'Usage', 'roles' => $team, 'routes' => ['partitura.dashboard.usage', 'partitura.dashboard.usage.*']],
            'economics' => ['label' => 'Economics', 'roles' => $team, 'routes' => ['partitura.dashboard.economics', 'partitura.dashboard.economics.*']],
            'security' => ['label' => 'Security', 'roles' => $team, 'routes' => ['partitura.dashboard.security', 'partitura.dashboard.security.*']],
            'sbom' => ['label' => 'SBOM', 'roles' => $team, 'routes' => ['partitura.dashboard.sbom', 'partitura.dashboard.sbom.*']],
            'errors' => ['label' => 'Errors', 'roles' => $team, 'routes' => ['partitura.dashboard.errors', 'partitura.dashboard.errors.*']],
            // Reference.
            'api' => ['label' => 'API', 'roles' => $team, 'routes' => ['partitura.api.*']],
            'docs' => ['label' => 'Docs', 'roles' => $team, 'routes' => ['partitura.dashboard.docs']],
            // Search: every role; each result is left out unless its own area is open to the role.
            'search' => ['label' => 'Search', 'roles' => $everyone, 'routes' => ['partitura.dashboard.search', 'partitura.dashboard.search.*']],
            // The documents under .partitura/docs and .partitura/research: reviews, security and upgrade reports, domain docs.
            'documents' => ['label' => 'Documents', 'roles' => $team, 'routes' => ['partitura.dashboard.document']],
            // Access — the users and the token: admins. The account is one's own.
            'account' => ['label' => 'Account', 'roles' => $everyone, 'routes' => ['partitura.dashboard.account', 'partitura.dashboard.account.*']],
            'users' => ['label' => 'Users', 'roles' => $admin, 'routes' => ['partitura.dashboard.users', 'partitura.dashboard.users.*']],
            'api-token' => ['label' => 'API token', 'roles' => $admin, 'routes' => ['partitura.dashboard.api-token', 'partitura.dashboard.api-token.*']],
            'updates' => ['label' => 'Updates', 'roles' => $admin, 'routes' => ['partitura.dashboard.updates', 'partitura.dashboard.updates.*']],
        ];
    }

    public function allows(string $role, string $area): bool
    {
        $areas = self::areas();

        if (!isset($areas[$area])) {
            return $role === self::ROLE_ADMIN;
        }

        $roles = $this->inProduction() && isset($areas[$area]['production_roles'])
            ? $areas[$area]['production_roles']
            : $areas[$area]['roles'];

        return in_array($role, $roles, true);
    }

    /**
     * The area a named route belongs to; null for a route no area claims.
     */
    public function areaOfRoute(?string $route): ?string
    {
        if ($route === null || $route === '') {
            return null;
        }

        foreach (self::areas() as $key => $area) {
            foreach ($area['routes'] as $pattern) {
                if (Str::is($pattern, $route)) {
                    return $key;
                }
            }
        }

        return null;
    }

    /**
     * The areas a role sees, in the current mode.
     *
     * @return list<string>
     */
    public function areasFor(string $role): array
    {
        return array_values(array_filter(array_keys(self::areas()), fn (string $area): bool => $this->allows($role, $area)));
    }

    public static function isRole(string $role): bool
    {
        return in_array($role, self::ROLES, true);
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            self::ROLE_ADMIN => 'Admin',
            self::ROLE_DEV => 'Developer',
            self::ROLE_PM => 'Product manager',
            self::ROLE_EXT => 'External',
            default => ucfirst($role),
        };
    }

    public static function roleDescription(string $role): string
    {
        return match ($role) {
            self::ROLE_ADMIN => 'Everything: every page, the users, the API token, the anonymization map, passwords and secrets where the environment allows them.',
            self::ROLE_DEV => 'Every page but the users, the API token, the anonymization map, the file manager, and the agent chat; no secret of the environment; in production, the database anonymized only.',
            self::ROLE_PM => 'The Workflow, the Insights, and the Reference — not the Workspace; the logs outside production.',
            self::ROLE_EXT => 'The Workflow alone: the board, the PRD, the inception, the plan, the roadmap, the design and its mockups.',
            default => '',
        };
    }
}
