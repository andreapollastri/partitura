<?php

declare(strict_types=1);

namespace Partitura\Service;

use Partitura\PartituraBundle;
use Partitura\Support\App;
use Symfony\Bundle\SecurityBundle\Security\FirewallMap;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\AccessMapInterface;

/**
 * What the application has to say of the bundle for its pages to answer:
 * the routes, and a firewall that lets a visitor reach the door Partitura
 * keeps itself.
 */
class SetupService
{
    public const ROUTES = 'config/routes/partitura.yaml';

    public const PREFIX = '/partitura';

    public function __construct(protected ConfigService $config)
    {
    }

    /**
     * The environments the bundle is on in, `all` among them, as
     * `config/bundles.php` says.
     *
     * @return list<string>
     */
    public function environments(): array
    {
        $file = $this->root().'/config/bundles.php';
        $bundles = is_file($file) ? (static fn (): mixed => require $file)() : [];
        $on = is_array($bundles) && is_array($bundles[PartituraBundle::class] ?? null) ? $bundles[PartituraBundle::class] : [];

        return array_map('strval', array_keys(array_filter($on)));
    }

    /**
     * Writes the import of the routes, unless a file already has one.
     *
     * @return string|null the file written, or null when there was nothing to do
     */
    public function installRoutes(): ?string
    {
        if ($this->hasRoutes()) {
            return null;
        }

        $path = $this->root().'/'.self::ROUTES;

        if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0775, true) && !is_dir(dirname($path))) {
            return null;
        }

        return file_put_contents($path, $this->routes($this->environments())) === false ? null : self::ROUTES;
    }

    /**
     * The routes answer only where the bundle is on: a file that named them
     * everywhere would break the router of the other environments.
     *
     * @param list<string> $environments
     */
    public function routes(array $environments): string
    {
        $import = [
            'partitura:',
            "    resource: '@PartituraBundle/config/routes.php'",
            '    prefix: '.self::PREFIX,
            '    trailing_slash_on_root: false',
        ];
        $text = "# The dashboard, the mockups, the JSON API, and the MCP server of Partitura.\n";

        if ($environments === [] || in_array('all', $environments, true)) {
            return $text.implode("\n", $import)."\n";
        }

        foreach ($environments as $environment) {
            $text .= 'when@'.$environment.":\n".implode("\n", array_map(static fn (string $line): string => '    '.$line, $import))."\n\n";
        }

        return rtrim($text)."\n";
    }

    public function hasRoutes(): bool
    {
        if (App::runtime()->router->getRouteCollection()->get('partitura.dashboard.index') !== null) {
            return true;
        }

        // Written a moment ago, and not read yet.
        return is_file($this->root().'/'.self::ROUTES);
    }

    /**
     * What stands between a visitor and the dashboard, or null when nothing
     * does: a rule of `access_control` that covers every address. Partitura
     * has users of its own, and a page of the application cannot sign them
     * in.
     *
     * @return array{message: string, hint: string}|null
     */
    public function firewall(): ?array
    {
        $firewalls = App::runtime()->optional('security.firewall_map');
        $rules = App::runtime()->optional('security.access_map');

        if (!$firewalls instanceof FirewallMap || !$rules instanceof AccessMapInterface) {
            return null;
        }

        $request = Request::create(self::PREFIX);
        $firewall = $firewalls->getFirewallConfig($request);

        if ($firewall === null || !$firewall->isSecurityEnabled()) {
            return null;
        }

        $asked = array_diff((array) ($rules->getPatterns($request)[0] ?? []), ['PUBLIC_ACCESS']);

        if ($asked === []) {
            return null;
        }

        return [
            'message' => 'The access control of the application asks for '.implode(', ', array_map(static fn (mixed $role): string => is_string($role) ? $role : 'a condition', $asked)).' on '.self::PREFIX.': the dashboard sends to the sign-in page of the application, not to its own.',
            'hint' => 'In config/packages/security.yaml, before the `'.$firewall->getName().'` firewall, add: partitura: { pattern: ^'.self::PREFIX.', security: false }',
        ];
    }

    protected function root(): string
    {
        return rtrim(str_replace('\\', '/', $this->config->projectRoot()), '/');
    }
}
