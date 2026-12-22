<?php

declare(strict_types=1);

namespace Partitura;

use Partitura\DependencyInjection\ApplicationConfigPass;
use Partitura\DependencyInjection\MessageRoutingPass;
use Partitura\Service\Symfony\DumpRecorder;
use Partitura\Support\App;
use Partitura\Support\Options;
use Partitura\Support\Runtime;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class PartituraBundle extends AbstractBundle
{
    public const VERSION = '1.0.0';

    protected string $extensionAlias = 'partitura';

    public function getPath(): string
    {
        return dirname(__DIR__);
    }

    /**
     * The options are the keys of `config/options.php`. Each keeps its own
     * default there, so the tree says only which ones exist: a name that is
     * not one of them is refused, with the closest one that is.
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        $children = $definition->rootNode()->children();

        foreach (Options::defaults('%kernel.project_dir%') as $name => $value) {
            is_array($value)
                ? $children->variableNode($name)->validate()->ifTrue(static fn (mixed $given): bool => !is_array($given))->thenInvalid('"partitura.'.$name.'" is a map of options.')->end()->end()
                : $children->scalarNode($name)->end();
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->setParameter('partitura.options', $config);
        // A project without them still has a container that compiles.
        $builder->setParameter('partitura.secret', $builder->hasParameter('kernel.secret') ? '%kernel.secret%' : '%env(string:default::APP_SECRET)%');
        $builder->setParameter('partitura.default_uri', '%env(string:default::DEFAULT_URI)%');
        $container->import('../config/services.php');
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new ApplicationConfigPass());
        // After the pass of Messenger, which lists the messages.
        $container->addCompilerPass(new MessageRoutingPass(), priority: -50);
    }

    public function boot(): void
    {
        $runtime = $this->container?->get(Runtime::class);
        App::boot($runtime instanceof Runtime ? $runtime : null);
        DumpRecorder::install();
    }

    public function shutdown(): void
    {
        App::boot(null);
    }
}
