<?php

declare(strict_types=1);

namespace FernwayDemo;

use App\Kernel;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Fernway with the services of the kit, for the seed and the traffic only: they are not in the app's
 * history, and the app of the pictures boots on its own kernel.
 */
final class DemoKernel extends Kernel
{
    public function getProjectDir(): string
    {
        return FERNWAY_APP;
    }

    public function getCacheDir(): string
    {
        return FERNWAY_KIT_CACHE.'/'.$this->environment;
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        parent::registerContainerConfiguration($loader);

        $loader->load(static function (ContainerBuilder $container): void {
            foreach ([SeedCommand::class, DispatchCommand::class, TeamCommand::class, StoryLogTime::class, DemoMember::class, StripeStub::class] as $class) {
                $container->autowire($class)->setAutoconfigured(true)->setPublic(true);
            }
            $container->getDefinition(StoryLogTime::class)->addTag('monolog.processor');
            // Stripe answers 401 to the customer sync, as it does to a key that is not live yet.
            $container->loadFromExtension('framework', ['http_client' => ['mock_response_factory' => StripeStub::class]]);
        });
    }
}
