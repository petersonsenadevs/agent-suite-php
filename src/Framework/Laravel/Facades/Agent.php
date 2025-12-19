<?php

declare(strict_types=1);

namespace AgentPHP\Framework\Laravel\Facades;

use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Contracts\StreamInterface;
use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Core\AgentConfig;
use AgentPHP\Core\Conversation;
use AgentPHP\Core\Message;
use AgentPHP\Core\Response;
use AgentPHP\Memory\ConversationMemory;
use AgentPHP\Middleware\Pipeline;
use AgentPHP\Tools\ToolRegistry;
use AgentPHP\Tools\ToolResult;
use Illuminate\Support\Facades\Facade;

/**
 * Laravel facade for the Agent class.
 *
 * Provides a static interface to the Agent service.
 *
 * @method static Response chat(string $input, array $options = [])
 * @method static StreamInterface chatStream(string $input, array $options = [])
 * @method static \AgentPHP\Core\Agent reset(bool $clearMemory = true)
 * @method static \AgentPHP\Core\Agent setSystemPrompt(string $prompt)
 * @method static string|null getSystemPrompt()
 * @method static \AgentPHP\Core\Agent addTool(ToolInterface $tool)
 * @method static \AgentPHP\Core\Agent addMiddleware(MiddlewareInterface $middleware)
 * @method static ToolResult executeTool(string $toolName, array $arguments = [])
 * @method static Message[] getHistory()
 * @method static Message|null getLastResponse()
 * @method static ToolRegistry getTools()
 * @method static ConversationMemory getMemory()
 * @method static Pipeline getPipeline()
 * @method static Conversation getConversation()
 * @method static AgentConfig getConfig()
 * @method static string|null getName()
 * @method static bool hasTools()
 * @method static \AgentPHP\Core\Agent fork()
 * @method static \AgentPHP\Core\Agent on(string $event, callable $callback)
 * @method static \AgentPHP\Core\Agent beforeChat(callable $callback)
 * @method static \AgentPHP\Core\Agent afterChat(callable $callback)
 * @method static \AgentPHP\Core\Agent beforeTool(callable $callback)
 * @method static \AgentPHP\Core\Agent afterTool(callable $callback)
 * @method static \AgentPHP\Core\Agent onError(callable $callback)
 *
 * @see \AgentPHP\Core\Agent
 *
 * @package AgentPHP\Framework\Laravel\Facades
 */
class Agent extends Facade
{
    /**
     * Gets the registered name of the component.
     *
     * @return string
     */
    protected static function getFacadeAccessor(): string
    {
        return 'agent';
    }
}
