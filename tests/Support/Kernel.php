<?php

declare(strict_types=1);

namespace Partitura\Tests\Support;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Partitura\PartituraBundle;
use Partitura\Tests\Support\Shop\OrderHandler;
use Partitura\Tests\Support\Shop\Tasks;
use Symfony\Bundle\DebugBundle\DebugBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\MonologBundle\MonologBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * The application the suite works in: the framework, Doctrine on SQLite,
 * and the bundle, in the scratch project of this process.
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $partitura the configuration of the bundle
     * @param array<string, array<string, mixed>> $application what the application configures beside it
     */
    public function __construct(string $environment, private readonly array $partitura = [], private readonly array $application = [])
    {
        parent::__construct($environment, isset($application['debug']));
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();

        foreach (['monolog' => MonologBundle::class, 'twig' => TwigBundle::class, 'debug' => DebugBundle::class] as $extension => $bundle) {
            if (isset($this->application[$extension])) {
                yield new $bundle();
            }
        }

        yield new PartituraBundle();
    }

    public function getProjectDir(): string
    {
        return ScratchProject::path();
    }

    public function getCacheDir(): string
    {
        return ScratchProject::cache().'/'.$this->environment.'-'.substr(md5(serialize([$this->partitura, $this->application])), 0, 8);
    }

    public function getBuildDir(): string
    {
        return $this->getCacheDir();
    }

    public function getLogDir(): string
    {
        return $this->getProjectDir().'/var/log';
    }

    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        $container->setParameter('kernel.secret', str_repeat('a', 32));
        $container->loadFromExtension('framework', [
            'secret' => str_repeat('a', 32),
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => false],
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file', 'cookie_secure' => 'auto', 'cookie_samesite' => 'lax'],
            'router' => ['utf8' => true],
            'mailer' => ['dsn' => 'null://null'],
            'messenger' => ['transports' => ['async' => 'in-memory://'], 'routing' => []],
            'cache' => ['app' => 'cache.adapter.filesystem', 'directory' => '%kernel.project_dir%/var/cache/pools'],
        ]);
        $container->setParameter('partitura.test_database', 'sqlite:///'.$this->getProjectDir().'/var/database.sqlite');
        $container->loadFromExtension('doctrine', [
            'dbal' => ['url' => '%env(string:default:partitura.test_database:DATABASE_URL)%'],
        ]);
        $container->loadFromExtension('partitura', $this->partitura);

        // Asked for by name: the component is there, and has something to do.
        if (isset($this->application['framework']['scheduler'])) {
            $container->register(Tasks::class)->setAutoconfigured(true)->setAutowired(true);
        }

        if (isset($this->application['framework']['messenger'])) {
            $container->register(OrderHandler::class)->setAutoconfigured(true);
        }

        foreach ($this->application as $extension => $configuration) {
            $container->loadFromExtension($extension, $configuration);
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(dirname(__DIR__, 2).'/config/routes.php')->prefix('/partitura', false);
    }
}
