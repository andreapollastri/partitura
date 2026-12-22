<?php

declare(strict_types=1);

use Partitura\DependencyInjection\ApplicationConfigPass;
use Partitura\EventListener\ApiDoor;
use Partitura\EventListener\DashboardDoor;
use Partitura\EventListener\DoorListener;
use Partitura\Http\RequestResolver;
use Partitura\Mcp\PartituraServer;
use Partitura\Support\ConsoleRunner;
use Partitura\Support\Options;
use Partitura\Support\Runtime;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service_locator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_locator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // What the engine is made of. The folders hold values and helpers too:
    // those are not services, and are named here.
    $services->defaults()->autowire()->autoconfigure()->tag('partitura.service');

    $services->load('Partitura\\Service\\', '../src/Service/')->exclude([
        '../src/Service/**/*Exception.php',
        '../src/Service/{Tracker,Agent}/Drivers/',
        '../src/Service/Errors/Drivers/AbstractErrorDriver.php',
        '../src/Service/Errors/ErrorTrackerDriver.php',
        '../src/Service/Tracker/{RemoteRef,RemoteStory,StoryPayload,TaskPayload,TrackerDriver}.php',
        '../src/Service/Frontend/{AgentRules,ApiClientDetector,CommandResolver,NxGraph,ProjectProfiler,RepoIndex,WorkspaceInspector}.php',
        '../src/Service/Symfony/RecordStore.php',
    ]);

    foreach (['MockupAssetResolver', 'MockupCssProcessor', 'MockupHtmlProcessor'] as $helper) {
        $services->set('Partitura\\Support\\'.$helper);
    }

    $services->defaults()->autowire()->autoconfigure();

    $services->load('Partitura\\Command\\', '../src/Command/');
    $services->load('Partitura\\Controller\\', '../src/Controller/')->tag('controller.service_arguments');

    $services->load('Partitura\\Mcp\\', '../src/Mcp/')->exclude(['../src/Mcp/{Tool,PartituraServer}.php'])->tag('partitura.mcp_tool');
    $services->set(PartituraServer::class)->arg('$tools', tagged_iterator('partitura.mcp_tool'));

    $services->set(ConsoleRunner::class)->arg('$kernel', service('kernel'));
    $services->set(DashboardDoor::class);
    $services->set(ApiDoor::class);
    $services->set(DoorListener::class)->arg('$profiler', service('profiler')->nullOnInvalid());
    $services->set(RequestResolver::class)->tag('controller.argument_value_resolver', ['priority' => 150]);

    $services->set(Options::class)
        ->arg('$projectDir', param('kernel.project_dir'))
        ->arg('$project', param('partitura.options'));

    // What the application configured, for the Symfony page.
    $configuration = [];

    foreach (array_keys(ApplicationConfigPass::PARTS) as $part) {
        $services->set(ApplicationConfigPass::id($part), ArrayObject::class)->args([[]]);
        $configuration['config.'.$part] = service(ApplicationConfigPass::id($part));
    }

    $services->set(Runtime::class)
        ->public()
        ->arg('$services', tagged_locator('partitura.service'))
        ->arg('$options', service(Options::class))
        ->arg('$router', service('router'))
        ->arg('$requests', service('request_stack'))
        ->arg('$cache', service('cache.app'))
        ->arg('$console', service(ConsoleRunner::class))
        ->arg('$projectDir', param('kernel.project_dir'))
        ->arg('$environment', param('kernel.environment'))
        ->arg('$debug', param('kernel.debug'))
        ->arg('$cacheDir', param('kernel.cache_dir'))
        ->arg('$logDir', param('kernel.logs_dir'))
        ->arg('$secret', param('partitura.secret'))
        ->arg('$defaultUri', param('partitura.default_uri'))
        ->arg('$locale', param('kernel.default_locale'))
        // What the application may or may not have.
        ->arg('$application', service_locator([
            'doctrine' => service('doctrine')->ignoreOnInvalid(),
            'doctrine.migrations.configuration' => service('doctrine.migrations.configuration')->ignoreOnInvalid(),
            'http_client' => service('http_client')->ignoreOnInvalid(),
            'mailer' => service('mailer')->ignoreOnInvalid(),
            'messenger.receivers' => service('messenger.receiver_locator')->ignoreOnInvalid(),
            'security.access_map' => service('security.access_map')->ignoreOnInvalid(),
            'security.firewall_map' => service('security.firewall.map')->ignoreOnInvalid(),
            'twig' => service('twig')->ignoreOnInvalid(),
        ] + $configuration))
        ->arg('$schedules', tagged_locator('scheduler.schedule_provider', 'name'));
};
