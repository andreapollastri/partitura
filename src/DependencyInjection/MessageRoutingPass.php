<?php

declare(strict_types=1);

namespace Partitura\DependencyInjection;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Messenger\Attribute\AsMessage;

/**
 * Adds to what the Symfony page knows of Messenger the messages that name
 * their transport themselves, with `#[AsMessage('async')]`, and not in
 * `framework.messenger.routing`. The ones with a handler: Messenger has just
 * listed them, when this runs.
 */
final class MessageRoutingPass implements CompilerPassInterface
{
    /** Beside the configuration of Messenger: the message => its transports. */
    public const KEY = 'partitura_attributes';

    public function process(ContainerBuilder $container): void
    {
        $id = ApplicationConfigPass::id('messenger');

        // The attribute is there since Symfony 7.2.
        if (!$container->hasDefinition($id) || !class_exists(AsMessage::class)) {
            return;
        }

        $routed = [];

        foreach ($container->getDefinitions() as $locator => $definition) {
            if (!str_ends_with((string) $locator, '.messenger.handlers_locator')) {
                continue;
            }

            foreach (array_keys((array) ($definition->getArguments()[0] ?? [])) as $message) {
                if (class_exists((string) $message) && ($transports = $this->transports((string) $message)) !== []) {
                    $routed[$message] = $transports;
                }
            }
        }

        if ($routed !== []) {
            $settings = $container->getDefinition($id);
            $settings->setArgument(0, [self::KEY => $routed] + (array) $settings->getArgument(0));
        }
    }

    /**
     * What Messenger reads when it sends one: the attribute of the class, of
     * its parents, and of its interfaces.
     *
     * @param class-string $message
     *
     * @return list<string>
     */
    private function transports(string $message): array
    {
        $transports = [];

        foreach ([$message, ...array_values(class_parents($message) ?: []), ...array_values(class_implements($message) ?: [])] as $class) {
            foreach ((new \ReflectionClass($class))->getAttributes(AsMessage::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                array_push($transports, ...array_values((array) $attribute->newInstance()->transport));
            }
        }

        return array_values(array_unique($transports));
    }
}
