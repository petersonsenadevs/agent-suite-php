<?php

declare(strict_types=1);

namespace AgentPHP\Framework\Symfony\DependencyInjection;

use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Contracts\MemoryInterface;
use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\AgentConfig;
use AgentPHP\HumanLoop\ApprovalHandler;
use AgentPHP\Memory\ConversationMemory;
use AgentPHP\Memory\SlidingWindowMemory;
use AgentPHP\Providers\AnthropicProvider;
use AgentPHP\Providers\GoogleProvider;
use AgentPHP\Providers\OpenAIProvider;
use AgentPHP\Providers\ProviderConfig;
use AgentPHP\Tools\ToolRegistry;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Symfony DI extension for AgentPHP.
 *
 * Configures AgentPHP services for Symfony's dependency injection container.
 *
 * @package AgentPHP\Framework\Symfony\DependencyInjection
 */
class AgentExtension extends Extension
{
    /**
     * {@inheritdoc}
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        // Store configuration as parameters
        $container->setParameter('agent.provider', $config['provider']);
        $container->setParameter('agent.name', $config['name']);
        $container->setParameter('agent.system_prompt', $config['system_prompt']);

        // Load services
        $loader = new YamlFileLoader(
            $container,
            new FileLocator(__DIR__ . '/../Resources/config')
        );
        $loader->load('services.yaml');

        // Configure provider
        $this->configureProvider($container, $config);

        // Configure memory
        $this->configureMemory($container, $config);

        // Configure agent config
        $this->configureAgentConfig($container, $config);

        // Configure human loop
        $this->configureHumanLoop($container, $config);

        // Configure agent
        $this->configureAgent($container, $config);
    }

    /**
     * Configures the LLM provider.
     *
     * @param ContainerBuilder $container The container
     * @param array            $config    The configuration
     *
     * @return void
     */
    protected function configureProvider(ContainerBuilder $container, array $config): void
    {
        $provider = $config['provider'];
        $providerConfig = $config['providers'][$provider] ?? [];

        $providerConfigDef = new Definition(ProviderConfig::class, [$providerConfig]);
        $container->setDefinition('agent.provider_config', $providerConfigDef);

        $providerClass = match ($provider) {
            'openai' => OpenAIProvider::class,
            'anthropic' => AnthropicProvider::class,
            'google' => GoogleProvider::class,
            default => OpenAIProvider::class,
        };

        $providerDef = new Definition($providerClass, [
            new Reference('agent.provider_config'),
        ]);
        $providerDef->setPublic(true);

        $container->setDefinition(ProviderInterface::class, $providerDef);
        $container->setAlias('agent.provider', ProviderInterface::class);
    }

    /**
     * Configures the memory backend.
     *
     * @param ContainerBuilder $container The container
     * @param array            $config    The configuration
     *
     * @return void
     */
    protected function configureMemory(ContainerBuilder $container, array $config): void
    {
        $memoryConfig = $config['memory'];
        $driver = $memoryConfig['driver'];

        if ($driver === 'sliding_window') {
            $memoryDef = new Definition(SlidingWindowMemory::class, [
                $memoryConfig['max_tokens'],
            ]);
        } else {
            $memoryDef = new Definition(ConversationMemory::class);
        }

        $memoryDef->setPublic(true);
        $container->setDefinition(MemoryInterface::class, $memoryDef);
        $container->setAlias('agent.memory', MemoryInterface::class);
    }

    /**
     * Configures the agent configuration.
     *
     * @param ContainerBuilder $container The container
     * @param array            $config    The configuration
     *
     * @return void
     */
    protected function configureAgentConfig(ContainerBuilder $container, array $config): void
    {
        $agentConfigDef = new Definition(AgentConfig::class);

        $agentConfigDef->addMethodCall('setName', [$config['name']]);

        if (!empty($config['system_prompt'])) {
            $agentConfigDef->addMethodCall('setSystemPrompt', [$config['system_prompt']]);
        }

        if (isset($config['max_iterations'])) {
            $agentConfigDef->addMethodCall('setMaxIterations', [(int) $config['max_iterations']]);
        }

        if (isset($config['temperature'])) {
            $agentConfigDef->addMethodCall('setTemperature', [(float) $config['temperature']]);
        }

        if (isset($config['max_tokens']) && $config['max_tokens'] !== null) {
            $agentConfigDef->addMethodCall('setMaxTokens', [(int) $config['max_tokens']]);
        }

        if (isset($config['timeout'])) {
            $agentConfigDef->addMethodCall('setTimeout', [(int) $config['timeout']]);
        }

        if (isset($config['streaming'])) {
            $agentConfigDef->addMethodCall('setStreaming', [(bool) $config['streaming']]);
        }

        $agentConfigDef->setPublic(true);
        $container->setDefinition(AgentConfig::class, $agentConfigDef);
        $container->setAlias('agent.config', AgentConfig::class);
    }

    /**
     * Configures the human loop handler.
     *
     * @param ContainerBuilder $container The container
     * @param array            $config    The configuration
     *
     * @return void
     */
    protected function configureHumanLoop(ContainerBuilder $container, array $config): void
    {
        $humanLoopConfig = $config['human_loop'];

        if (!empty($humanLoopConfig['enabled'])) {
            $humanLoopDef = new Definition(ApprovalHandler::class);
            $humanLoopDef->setFactory([ApprovalHandler::class, 'create']);
            $humanLoopDef->setPublic(true);

            $container->setDefinition(HumanLoopInterface::class, $humanLoopDef);
            $container->setAlias('agent.human_loop', HumanLoopInterface::class);
        }
    }

    /**
     * Configures the main agent.
     *
     * @param ContainerBuilder $container The container
     * @param array            $config    The configuration
     *
     * @return void
     */
    protected function configureAgent(ContainerBuilder $container, array $config): void
    {
        // Tool registry
        $toolRegistryDef = new Definition(ToolRegistry::class);
        $toolRegistryDef->setPublic(true);
        $container->setDefinition(ToolRegistry::class, $toolRegistryDef);
        $container->setAlias('agent.tools', ToolRegistry::class);

        // Agent definition
        $agentDef = new Definition(Agent::class, [
            new Reference(ProviderInterface::class),
            new Reference(ToolRegistry::class),
            new Reference(MemoryInterface::class),
            null, // Pipeline - will be configured if needed
            new Reference(AgentConfig::class),
            $container->hasDefinition(HumanLoopInterface::class)
                ? new Reference(HumanLoopInterface::class)
                : null,
        ]);

        $agentDef->setPublic(true);
        $container->setDefinition(Agent::class, $agentDef);
        $container->setAlias('agent', Agent::class);

        // Agent builder
        $builderDef = new Definition(AgentBuilder::class);
        $builderDef->setFactory([AgentBuilder::class, 'create']);
        $builderDef->setShared(false); // Not a singleton - new instance each time
        $builderDef->setPublic(true);
        $container->setDefinition(AgentBuilder::class, $builderDef);
        $container->setAlias('agent.builder', AgentBuilder::class);
    }

    /**
     * Gets the alias.
     *
     * @return string
     */
    public function getAlias(): string
    {
        return 'agent';
    }
}
