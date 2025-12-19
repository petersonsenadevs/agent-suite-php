<?php

declare(strict_types=1);

namespace AgentPHP\Framework\Symfony\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Symfony configuration definition for AgentPHP.
 *
 * Defines the structure and validation for the bundle configuration.
 *
 * @package AgentPHP\Framework\Symfony\DependencyInjection
 */
class Configuration implements ConfigurationInterface
{
    /**
     * {@inheritdoc}
     */
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('agent');
        $rootNode = $treeBuilder->getRootNode();

        $rootNode
            ->children()
                // Default provider
                ->scalarNode('provider')
                    ->defaultValue('openai')
                    ->info('The default LLM provider to use')
                ->end()

                // Agent name
                ->scalarNode('name')
                    ->defaultValue('AgentPHP')
                    ->info('The name of the agent')
                ->end()

                // System prompt
                ->scalarNode('system_prompt')
                    ->defaultValue('You are a helpful assistant.')
                    ->info('The default system prompt')
                ->end()

                // Agent behavior
                ->integerNode('max_iterations')
                    ->defaultValue(10)
                    ->min(1)
                    ->info('Maximum tool execution iterations')
                ->end()

                ->floatNode('temperature')
                    ->defaultValue(0.7)
                    ->min(0.0)
                    ->max(2.0)
                    ->info('Temperature for response generation')
                ->end()

                ->integerNode('max_tokens')
                    ->defaultNull()
                    ->info('Maximum tokens for response')
                ->end()

                ->integerNode('timeout')
                    ->defaultValue(30)
                    ->min(1)
                    ->info('Request timeout in seconds')
                ->end()

                ->booleanNode('streaming')
                    ->defaultFalse()
                    ->info('Enable streaming responses')
                ->end()

                // Provider configurations
                ->arrayNode('providers')
                    ->addDefaultsIfNotSet()
                    ->children()
                        // OpenAI
                        ->arrayNode('openai')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('api_key')
                                    ->defaultValue('%env(OPENAI_API_KEY)%')
                                    ->info('OpenAI API key')
                                ->end()
                                ->scalarNode('model')
                                    ->defaultValue('gpt-4')
                                    ->info('OpenAI model name')
                                ->end()
                                ->scalarNode('base_url')
                                    ->defaultNull()
                                    ->info('Custom base URL (for Azure, etc.)')
                                ->end()
                                ->scalarNode('organization')
                                    ->defaultNull()
                                    ->info('OpenAI organization ID')
                                ->end()
                                ->integerNode('timeout')
                                    ->defaultValue(30)
                                    ->info('Request timeout')
                                ->end()
                            ->end()
                        ->end()

                        // Anthropic
                        ->arrayNode('anthropic')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('api_key')
                                    ->defaultValue('%env(ANTHROPIC_API_KEY)%')
                                    ->info('Anthropic API key')
                                ->end()
                                ->scalarNode('model')
                                    ->defaultValue('claude-3-sonnet-20240229')
                                    ->info('Anthropic model name')
                                ->end()
                                ->scalarNode('base_url')
                                    ->defaultNull()
                                    ->info('Custom base URL')
                                ->end()
                                ->integerNode('timeout')
                                    ->defaultValue(30)
                                    ->info('Request timeout')
                                ->end()
                            ->end()
                        ->end()

                        // Google
                        ->arrayNode('google')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('api_key')
                                    ->defaultValue('%env(GOOGLE_API_KEY)%')
                                    ->info('Google API key')
                                ->end()
                                ->scalarNode('model')
                                    ->defaultValue('gemini-pro')
                                    ->info('Google model name')
                                ->end()
                                ->scalarNode('base_url')
                                    ->defaultNull()
                                    ->info('Custom base URL')
                                ->end()
                                ->integerNode('timeout')
                                    ->defaultValue(30)
                                    ->info('Request timeout')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()

                // Memory configuration
                ->arrayNode('memory')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->enumNode('driver')
                            ->values(['conversation', 'sliding_window'])
                            ->defaultValue('conversation')
                            ->info('Memory driver to use')
                        ->end()
                        ->integerNode('max_tokens')
                            ->defaultValue(4000)
                            ->min(100)
                            ->info('Maximum tokens for sliding window')
                        ->end()
                    ->end()
                ->end()

                // Human loop configuration
                ->arrayNode('human_loop')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->defaultFalse()
                            ->info('Enable human-in-the-loop')
                        ->end()
                        ->integerNode('timeout')
                            ->defaultValue(300)
                            ->info('Approval timeout in seconds')
                        ->end()
                        ->booleanNode('auto_approve')
                            ->defaultFalse()
                            ->info('Auto-approve all requests')
                        ->end()
                    ->end()
                ->end()

                // Middleware configuration
                ->arrayNode('middleware')
                    ->addDefaultsIfNotSet()
                    ->children()
                        // Logging
                        ->arrayNode('logging')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')
                                    ->defaultFalse()
                                    ->info('Enable logging middleware')
                                ->end()
                                ->scalarNode('level')
                                    ->defaultValue('debug')
                                    ->info('Log level')
                                ->end()
                            ->end()
                        ->end()

                        // Retry
                        ->arrayNode('retry')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')
                                    ->defaultTrue()
                                    ->info('Enable retry middleware')
                                ->end()
                                ->integerNode('max_retries')
                                    ->defaultValue(3)
                                    ->min(0)
                                    ->info('Maximum retry attempts')
                                ->end()
                                ->integerNode('delay')
                                    ->defaultValue(1000)
                                    ->min(0)
                                    ->info('Initial delay in milliseconds')
                                ->end()
                                ->floatNode('multiplier')
                                    ->defaultValue(2.0)
                                    ->min(1.0)
                                    ->info('Backoff multiplier')
                                ->end()
                            ->end()
                        ->end()

                        // Rate limiting
                        ->arrayNode('rate_limit')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')
                                    ->defaultFalse()
                                    ->info('Enable rate limiting')
                                ->end()
                                ->integerNode('max_requests')
                                    ->defaultValue(60)
                                    ->min(1)
                                    ->info('Maximum requests per window')
                                ->end()
                                ->integerNode('window')
                                    ->defaultValue(60)
                                    ->min(1)
                                    ->info('Window size in seconds')
                                ->end()
                            ->end()
                        ->end()

                        // Caching
                        ->arrayNode('cache')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')
                                    ->defaultFalse()
                                    ->info('Enable response caching')
                                ->end()
                                ->integerNode('ttl')
                                    ->defaultValue(3600)
                                    ->min(1)
                                    ->info('Cache TTL in seconds')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()

                // Registered tools
                ->arrayNode('tools')
                    ->scalarPrototype()->end()
                    ->info('List of tool service IDs to register')
                ->end()
            ->end();

        return $treeBuilder;
    }
}
