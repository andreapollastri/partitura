<?php

declare(strict_types=1);

use Partitura\Controller\AccountController;
use Partitura\Controller\AgentController;
use Partitura\Controller\AnonymizationController;
use Partitura\Controller\ApiController;
use Partitura\Controller\ApiTokenController;
use Partitura\Controller\AuthController;
use Partitura\Controller\DashboardController;
use Partitura\Controller\DatabaseViewerController;
use Partitura\Controller\FileManagerController;
use Partitura\Controller\ForecastController;
use Partitura\Controller\LogViewerController;
use Partitura\Controller\McpController;
use Partitura\Controller\McpServerController;
use Partitura\Controller\MockupAssetsController;
use Partitura\Controller\MockupController;
use Partitura\Controller\PasskeyController;
use Partitura\Controller\RoadmapController;
use Partitura\Controller\SearchController;
use Partitura\Controller\StackController;
use Partitura\Controller\SymfonyViewerController;
use Partitura\Controller\UpdatesController;
use Partitura\Controller\UsersController;
use Partitura\Controller\VersionsController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Every address of Partitura. The project imports this file under a prefix,
 * in config/routes/partitura.yaml. The `_partitura` default of a route is
 * read by the DoorListener: which part of Partitura it belongs to, what lets
 * a visitor in, how many requests a minute it takes (`max,minutes`).
 */
return static function (RoutingConfigurator $routes): void {
    $add = static function (string $name, string $path, array|string $to, array $requirements, string $method, array $door) use ($routes): void {
        $routes->add('partitura.'.$name, $path)
            ->controller($to)
            ->methods([$method])
            ->requirements($requirements)
            ->defaults(['_partitura' => array_filter($door, static fn (mixed $value): bool => $value !== null)]);
    };

    // A page of the dashboard, and a form or a script that changes something.
    $page = static fn (string $name, string $path, array|string $to, array $requirements = [], ?string $throttle = null) => $add($name, $path, $to, $requirements, 'GET', ['door' => 'dashboard', 'throttle' => $throttle]);
    $write = static fn (string $name, string $path, array|string $to, array $requirements = [], ?string $throttle = null) => $add($name, $path, $to, $requirements, 'POST', ['door' => 'dashboard', 'throttle' => $throttle]);

    // The same before the sign-in.
    $open = static fn (string $name, string $path, array|string $to, array $requirements = [], ?string $throttle = null) => $add($name, $path, $to, $requirements, 'GET', ['throttle' => $throttle]);
    $openWrite = static fn (string $name, string $path, array|string $to, array $requirements = [], ?string $throttle = null) => $add($name, $path, $to, $requirements, 'POST', ['throttle' => $throttle]);

    // Shown in a frame of the dashboard.
    $framed = static fn (string $name, string $path, array|string $to, array $requirements = [], string $part = 'dashboard') => $add($name, $path, $to, $requirements, 'GET', ['part' => $part, 'door' => 'dashboard', 'surface' => 'embed']);

    // For a program: a token, and no form to protect.
    $api = static fn (string $name, string $path, array|string $to, array $requirements = []) => $add($name, $path, $to, $requirements, 'GET', ['door' => 'api', 'surface' => 'api', 'throttle' => 'api', 'csrf' => false]);

    // The sign-in.
    $open('auth.login', '/login', [AuthController::class, 'showLogin']);
    $openWrite('auth.login.attempt', '/login', [AuthController::class, 'login']);
    $open('auth.two-factor', '/two-factor', [AuthController::class, 'showTwoFactor']);
    $openWrite('auth.two-factor.verify', '/two-factor', [AuthController::class, 'twoFactor']);
    $open('auth.two-factor.setup', '/two-factor/setup', [AuthController::class, 'showSetup']);
    $openWrite('auth.two-factor.setup.confirm', '/two-factor/setup', [AuthController::class, 'setup']);
    $openWrite('auth.logout', '/logout', [AuthController::class, 'logout']);
    $openWrite('auth.passkey.options', '/passkeys/options', [PasskeyController::class, 'loginOptions'], throttle: '30,1');
    $openWrite('auth.passkey.login', '/passkeys/login', [PasskeyController::class, 'login'], throttle: '30,1');

    // The dashboard.
    $page('dashboard.index', '/', [DashboardController::class, 'index']);
    $page('dashboard.account', '/account', [AccountController::class, 'show']);
    $write('dashboard.account.password', '/account/password', [AccountController::class, 'password']);
    $page('dashboard.account.two-factor', '/account/two-factor', [AccountController::class, 'twoFactor']);
    $write('dashboard.account.two-factor.enable', '/account/two-factor', [AccountController::class, 'enableTwoFactor']);
    $write('dashboard.account.two-factor.disable', '/account/two-factor/disable', [AccountController::class, 'disableTwoFactor']);
    $write('dashboard.account.passkeys.options', '/account/passkeys/options', [PasskeyController::class, 'registerOptions'], throttle: '30,1');
    $write('dashboard.account.passkeys', '/account/passkeys', [PasskeyController::class, 'register'], throttle: '30,1');
    $write('dashboard.account.passkeys.rename', '/account/passkeys/{passkey}/rename', [PasskeyController::class, 'rename'], ['passkey' => '[A-Za-z0-9_-]+']);
    $write('dashboard.account.passkeys.delete', '/account/passkeys/{passkey}/delete', [PasskeyController::class, 'destroy'], ['passkey' => '[A-Za-z0-9_-]+']);
    $page('dashboard.users', '/users', [UsersController::class, 'index']);
    $write('dashboard.users.store', '/users', [UsersController::class, 'store']);
    $write('dashboard.users.role', '/users/{user}/role', [UsersController::class, 'role'], ['user' => '[^/]+']);
    $write('dashboard.users.password', '/users/{user}/password', [UsersController::class, 'password'], ['user' => '[^/]+']);
    $write('dashboard.users.rename', '/users/{user}/rename', [UsersController::class, 'rename'], ['user' => '[^/]+']);
    $write('dashboard.users.two-factor.reset', '/users/{user}/two-factor/reset', [UsersController::class, 'resetTwoFactor'], ['user' => '[^/]+']);
    $write('dashboard.users.passkeys.reset', '/users/{user}/passkeys/reset', [UsersController::class, 'resetPasskeys'], ['user' => '[^/]+']);
    $write('dashboard.users.delete', '/users/{user}/delete', [UsersController::class, 'destroy'], ['user' => '[^/]+']);
    $page('dashboard.api-token', '/api-token', [ApiTokenController::class, 'index']);
    $write('dashboard.api-token.issue', '/api-token', [ApiTokenController::class, 'issue']);
    $write('dashboard.api-token.revoke', '/api-token/revoke', [ApiTokenController::class, 'revoke']);
    $page('dashboard.anonymization', '/anonymization', [AnonymizationController::class, 'index']);
    $write('dashboard.anonymization.update', '/anonymization', [AnonymizationController::class, 'update']);
    $write('dashboard.anonymization.locale', '/anonymization/locale', [AnonymizationController::class, 'locale']);
    $page('dashboard.board.download', '/board.md', [DashboardController::class, 'boardDownload']);
    $page('dashboard.board.epics', '/epics.md', [DashboardController::class, 'epicsDownload']);
    $page('dashboard.prd', '/prd', [DashboardController::class, 'prd']);
    $page('dashboard.prd.download', '/prd/prd.md', [DashboardController::class, 'prdDownload']);
    $page('dashboard.prd.summary', '/prd/functional-summary.md', [DashboardController::class, 'functionalSummary']);
    $page('dashboard.settings', '/settings', [DashboardController::class, 'settings']);
    $page('dashboard.inception', '/inception', [DashboardController::class, 'inception']);
    $page('dashboard.docs', '/docs', [DashboardController::class, 'docs']);
    $page('dashboard.skills', '/skills', [DashboardController::class, 'skills']);
    $page('dashboard.skills.guideline', '/skills/guidelines/{id}', [DashboardController::class, 'guideline'], ['id' => '[a-z0-9][a-z0-9-]*']);
    $page('dashboard.skill', '/skills/{name}', [DashboardController::class, 'skill'], ['name' => '[A-Za-z0-9][A-Za-z0-9._-]*']);
    $page('dashboard.skill.download', '/skills/{name}/SKILL.md', [DashboardController::class, 'skillDownload'], ['name' => '[A-Za-z0-9][A-Za-z0-9._-]*']);
    $page('dashboard.git', '/git', [DashboardController::class, 'git']);
    $page('dashboard.mcp', '/mcp-servers', [McpController::class, 'index']);
    $write('dashboard.mcp.store', '/mcp-servers', [McpController::class, 'store']);
    $write('dashboard.mcp.delete', '/mcp-servers/{server}/delete', [McpController::class, 'destroy'], ['server' => '[A-Za-z0-9][A-Za-z0-9_.-]*']);
    $write('dashboard.mcp.check', '/mcp-servers/{server}/check', [McpController::class, 'check'], ['server' => '[A-Za-z0-9][A-Za-z0-9_.-]*'], throttle: '20,1');
    $page('dashboard.plan', '/plan', [DashboardController::class, 'plan']);
    $page('dashboard.plan.download', '/plan/plan.md', [DashboardController::class, 'planDownload']);
    $page('dashboard.roadmap', '/roadmap', [RoadmapController::class, 'index']);
    $write('dashboard.roadmap.regenerate', '/roadmap/regenerate', [RoadmapController::class, 'regenerate']);
    $page('dashboard.versions', '/versions', [VersionsController::class, 'index']);
    $page('dashboard.versions.show', '/versions/{version}', [VersionsController::class, 'show'], ['version' => 'v?\\d+\\.\\d+\\.\\d+(?:-[0-9A-Za-z.-]+)?']);
    $page('dashboard.versions.notes', '/versions/{version}/notes', [VersionsController::class, 'notes'], ['version' => 'v?\\d+\\.\\d+\\.\\d+(?:-[0-9A-Za-z.-]+)?']);
    $page('dashboard.forecast', '/forecast', [ForecastController::class, 'index']);
    $page('dashboard.forecast.report', '/forecast/report.md', [ForecastController::class, 'report']);
    $page('dashboard.usage', '/usage', [DashboardController::class, 'usage']);
    $page('dashboard.usage.report', '/usage/report.md', [DashboardController::class, 'usageReport']);
    $page('dashboard.economics', '/economics', [DashboardController::class, 'economics']);
    $page('dashboard.economics.panel', '/economics/panel', [DashboardController::class, 'economicsPanel']);
    $page('dashboard.economics.quote', '/economics/quote.md', [DashboardController::class, 'economicsQuote']);
    $page('dashboard.economics.report', '/economics/report.md', [DashboardController::class, 'economicsReport']);
    $page('dashboard.security', '/security', [DashboardController::class, 'security']);
    $page('dashboard.security.report', '/security/report.md', [DashboardController::class, 'securityReport']);
    $page('dashboard.security.report.legacy', '/security/aikido.md', [DashboardController::class, 'securityReport']);
    $page('dashboard.security.register', '/security/register.md', [DashboardController::class, 'securityRegister']);
    $write('dashboard.security.repository', '/security/repository', [DashboardController::class, 'chooseSecurityRepository']);
    $page('dashboard.security.checkpoint', '/security/checkpoint', [StackController::class, 'checkpoint']);
    $write('dashboard.security.checkpoint.scan', '/security/checkpoint/scan', [StackController::class, 'runCheckpoint']);
    $page('dashboard.security.checkpoint.report', '/security/checkpoint.md', [StackController::class, 'checkpointReport']);
    $page('dashboard.sbom', '/sbom', [StackController::class, 'sbom']);
    $page('dashboard.sbom.download', '/sbom/sbom.md', [StackController::class, 'sbomMarkdown']);
    $page('dashboard.sbom.cyclonedx', '/sbom/sbom.cdx.json', [StackController::class, 'sbomCyclonedx']);
    $page('dashboard.sbom.report', '/sbom/vendor-audit.md', [StackController::class, 'vendorAuditReport']);
    $write('dashboard.sbom.audit', '/sbom/audit', [StackController::class, 'runVendorAudit']);
    $page('dashboard.about', '/about', [StackController::class, 'about']);
    $page('dashboard.search', '/search', [SearchController::class, 'index']);
    $page('dashboard.search.json', '/search.json', [SearchController::class, 'json'], throttle: '240,1');
    $page('dashboard.document', '/documents/{path}', [SearchController::class, 'document'], ['path' => '(?:docs|research)/.+']);
    $page('dashboard.updates', '/updates', [UpdatesController::class, 'index']);
    $page('dashboard.updates.log', '/updates/log', [UpdatesController::class, 'log']);
    $write('dashboard.updates.check', '/updates/check', [UpdatesController::class, 'check'], throttle: '12,1');
    $write('dashboard.updates.start', '/updates/start', [UpdatesController::class, 'start'], throttle: '6,1');
    $write('dashboard.updates.auto', '/updates/auto', [UpdatesController::class, 'automatic']);
    $page('dashboard.errors', '/errors', [DashboardController::class, 'errors']);
    $page('dashboard.errors.report', '/errors/errors.md', [DashboardController::class, 'errorsReport']);
    $page('dashboard.errors.report.legacy', '/errors/boogle.md', [DashboardController::class, 'errorsReport']);
    $page('dashboard.design', '/design', [DashboardController::class, 'design']);
    $page('dashboard.design.package', '/design/package.zip', [DashboardController::class, 'designPackage']);
    $write('dashboard.design.style', '/design/mockups/{code}/style', [DashboardController::class, 'chooseMockupStyle'], ['code' => '[A-Za-z0-9][A-Za-z0-9._-]*']);
    $page('dashboard.spec', '/specs/{code}', [DashboardController::class, 'spec'], ['code' => '[A-Za-z0-9][A-Za-z0-9._-]*']);
    $page('dashboard.spec.download', '/specs/{code}/spec.md', [DashboardController::class, 'specDownload'], ['code' => '[A-Za-z0-9][A-Za-z0-9._-]*']);
    $page('dashboard.files', '/files', [FileManagerController::class, 'index']);
    $page('dashboard.files.zip', '/files/zip/{root}/{path?}', [FileManagerController::class, 'zip'], ['root' => 'brand|client-materials|design-systems|legacy|skills|project', 'path' => '.*']);
    $page('dashboard.files.raw', '/files/raw/{root}/{path}', [FileManagerController::class, 'raw'], ['root' => 'brand|client-materials|design-systems|legacy|skills|project', 'path' => '.*']);
    $write('dashboard.files.upload', '/files/{root}/upload', [FileManagerController::class, 'upload'], ['root' => 'brand|client-materials|design-systems|legacy|skills']);
    $write('dashboard.files.folder', '/files/{root}/folder', [FileManagerController::class, 'folder'], ['root' => 'brand|client-materials|design-systems|legacy|skills']);
    $write('dashboard.files.rename', '/files/{root}/rename', [FileManagerController::class, 'rename'], ['root' => 'brand|client-materials|design-systems|legacy|skills']);
    $write('dashboard.files.delete', '/files/{root}/delete', [FileManagerController::class, 'destroy'], ['root' => 'brand|client-materials|design-systems|legacy|skills']);
    $page('dashboard.files.browse', '/files/{root}/{path?}', [FileManagerController::class, 'browse'], ['root' => 'brand|client-materials|design-systems|legacy|skills|project', 'path' => '.*']);
    $page('dashboard.agent', '/agent', [AgentController::class, 'index']);
    $page('dashboard.agent.status', '/agent/status', [AgentController::class, 'status'], throttle: '30,1');
    $write('dashboard.agent.account', '/agent/accounts/{agent}', [AgentController::class, 'account'], ['agent' => '[a-z]+'], throttle: '30,1');
    $write('dashboard.agent.login', '/agent/accounts/{agent}/login', [AgentController::class, 'login'], ['agent' => '[a-z]+'], throttle: '12,1');
    $page('dashboard.agent.login.state', '/agent/accounts/{agent}/login', [AgentController::class, 'loginState'], ['agent' => '[a-z]+']);
    $write('dashboard.agent.login.input', '/agent/accounts/{agent}/login/input', [AgentController::class, 'loginInput'], ['agent' => '[a-z]+']);
    $write('dashboard.agent.login.stop', '/agent/accounts/{agent}/login/stop', [AgentController::class, 'loginStop'], ['agent' => '[a-z]+']);
    $page('dashboard.agent.conversations', '/agent/conversations', [AgentController::class, 'conversations']);
    $write('dashboard.agent.create', '/agent/conversations', [AgentController::class, 'create'], throttle: '60,1');
    $page('dashboard.agent.events', '/agent/conversations/{conversation}/events', [AgentController::class, 'events'], ['conversation' => '[a-f0-9]{16}']);
    $write('dashboard.agent.send', '/agent/conversations/{conversation}/send', [AgentController::class, 'send'], ['conversation' => '[a-f0-9]{16}'], throttle: '60,1');
    $write('dashboard.agent.answer', '/agent/conversations/{conversation}/answer', [AgentController::class, 'answer'], ['conversation' => '[a-f0-9]{16}']);
    $write('dashboard.agent.interrupt', '/agent/conversations/{conversation}/interrupt', [AgentController::class, 'interrupt'], ['conversation' => '[a-f0-9]{16}']);
    $write('dashboard.agent.task.stop', '/agent/conversations/{conversation}/task/stop', [AgentController::class, 'stopTask'], ['conversation' => '[a-f0-9]{16}']);
    $write('dashboard.agent.rewind', '/agent/conversations/{conversation}/rewind', [AgentController::class, 'rewind'], ['conversation' => '[a-f0-9]{16}'], throttle: '30,1');
    $page('dashboard.agent.export', '/agent/conversations/{conversation}/export', [AgentController::class, 'export'], ['conversation' => '[a-f0-9]{16}']);
    $page('dashboard.agent.file', '/agent/conversations/{conversation}/files/{name}', [AgentController::class, 'file'], ['conversation' => '[a-f0-9]{16}', 'name' => '[a-f0-9]{12}-[A-Za-z0-9][A-Za-z0-9._-]*']);
    $write('dashboard.agent.upload', '/agent/uploads', [AgentController::class, 'upload'], throttle: '60,1');
    $page('dashboard.agent.files', '/agent/files', [AgentController::class, 'search']);
    $write('dashboard.agent.configure', '/agent/conversations/{conversation}/configure', [AgentController::class, 'configure'], ['conversation' => '[a-f0-9]{16}']);
    $write('dashboard.agent.delete', '/agent/conversations/{conversation}/delete', [AgentController::class, 'destroy'], ['conversation' => '[a-f0-9]{16}']);
    $page('dashboard.database', '/database', [DatabaseViewerController::class, 'index']);
    $page('dashboard.database.dump', '/database-export/sql', [DatabaseViewerController::class, 'dump']);
    $page('dashboard.database.dump.legacy', '/database.sql', [DatabaseViewerController::class, 'dump']);
    $page('dashboard.database.migrations', '/database-export/migrations', [DatabaseViewerController::class, 'migrations']);
    $page('dashboard.database.seeders', '/database-export/seeders', [DatabaseViewerController::class, 'seeders']);
    $page('dashboard.database.diagram', '/database-diagram.pdf', [DatabaseViewerController::class, 'diagram']);
    $page('dashboard.database.table', '/database/{table}', [DatabaseViewerController::class, 'table'], ['table' => '.+']);
    $page('dashboard.logs', '/logs', [LogViewerController::class, 'index']);
    $page('dashboard.logs.file', '/logs/{file}', [LogViewerController::class, 'show'], ['file' => '.+']);
    $page('dashboard.symfony', '/symfony', [SymfonyViewerController::class, 'index']);
    $page('dashboard.symfony.schedule', '/symfony/scheduler', [SymfonyViewerController::class, 'schedule']);
    $page('dashboard.symfony.messenger', '/symfony/messenger', [SymfonyViewerController::class, 'messenger']);
    $page('dashboard.symfony.mail', '/symfony/mail', [SymfonyViewerController::class, 'mail']);
    $write('dashboard.symfony.mail.clear', '/symfony/mail/clear', [SymfonyViewerController::class, 'clearMail']);
    $page('dashboard.symfony.mail.message', '/symfony/mail/{id}', [SymfonyViewerController::class, 'message'], ['id' => '[0-9a-f]{26}']);
    $page('dashboard.symfony.dumps', '/symfony/dumps', [SymfonyViewerController::class, 'dumps']);
    $write('dashboard.symfony.dumps.clear', '/symfony/dumps/clear', [SymfonyViewerController::class, 'clearDumps']);

    // The mockups, framed by the design viewer.
    $framed('mockups.show', '/mockups/{spec}/{path?}', MockupController::class, ['spec' => '[A-Za-z0-9][A-Za-z0-9._-]*', 'path' => '.*'], 'mockups');
    $framed('mockup-assets.design-systems', '/mockup-assets/design-systems/{path}', MockupAssetsController::class, ['path' => '.*'], 'mockup-assets');
    $framed('dashboard.design.presentation', '/design/presentation', [DashboardController::class, 'designPresentation']);

    // The public roadmap, at the address of its token: it answers wherever
    // the application runs, production included.
    $add('roadmap.public', '/roadmap/p/{token}', [RoadmapController::class, 'public'], ['token' => '[A-Za-z0-9]{20,80}'], 'GET', ['part' => 'roadmap', 'throttle' => '60,1']);

    // The JSON API and the MCP server, for programs.
    $api('api.board', '/api/board', [ApiController::class, 'board']);
    $api('api.specs.index', '/api/specs', [ApiController::class, 'specs']);
    $api('api.specs.show', '/api/specs/{code}', [ApiController::class, 'spec'], ['code' => '[A-Za-z0-9][A-Za-z0-9._-]*']);
    $api('api.versions.index', '/api/versions', [ApiController::class, 'versions']);
    $api('api.versions.show', '/api/versions/{version}', [ApiController::class, 'version'], ['version' => 'v?\\d+\\.\\d+\\.\\d+(?:-[0-9A-Za-z.-]+)?']);
    $api('api.prd', '/api/prd', [ApiController::class, 'prd']);
    $api('api.metrics', '/api/metrics', [ApiController::class, 'metricsSnapshot']);
    $api('api.economics', '/api/economics', [ApiController::class, 'economics']);
    $api('api.diagnostics', '/api/diagnostics', [ApiController::class, 'diagnostics']);
    $api('api.backstage', '/api/backstage', [ApiController::class, 'backstage']);
    $api('api.backstage.catalog', '/api/backstage/catalog-info.yaml', [ApiController::class, 'backstageCatalog']);
    $api('api.openapi', '/api/openapi.json', [ApiController::class, 'openapi']);
    $api('api.docs', '/api/docs', [ApiController::class, 'docs']);

    $routes->add('partitura.api.mcp', '/mcp')
        ->controller(McpServerController::class)
        ->defaults(['_partitura' => ['part' => 'mcp', 'door' => 'api', 'surface' => 'api', 'throttle' => 'api', 'csrf' => false]]);
};
