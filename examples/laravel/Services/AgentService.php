<?php

declare(strict_types=1);

namespace App\Services;

use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\AgentConfig;
use AgentPHP\Core\Response;
use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Memory\SlidingWindowMemory;
use AgentPHP\Middleware\TodoMiddleware;
use AgentPHP\Middleware\Todo\ArrayOutput;
use AgentPHP\Tools\Todo\TodoWriteTool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

/**
 * AgentService - Servicio para gestionar agentes en Laravel
 *
 * Este servicio encapsula la creación y gestión de agentes,
 * permitiendo diferentes configuraciones según el caso de uso.
 *
 * Uso:
 *   $agent = app(AgentService::class)->createAssistant();
 *   $response = $agent->chat('Hola');
 */
class AgentService
{
    private LoggerInterface $logger;
    private array $defaultTools = [];

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    /**
     * Crea un agente asistente básico
     */
    public function createAssistant(array $options = []): Agent
    {
        return AgentBuilder::create()
            // Proveedor - usa config de Laravel
            ->withOpenAI(
                apiKey: config('services.openai.key'),
                model: $options['model'] ?? config('services.openai.model', 'gpt-4o-mini')
            )

            // Identidad
            ->withName($options['name'] ?? 'Assistant')
            ->withSystemPrompt($options['system_prompt'] ?? $this->getDefaultSystemPrompt())

            // Parámetros del modelo
            ->withTemperature($options['temperature'] ?? 0.7)
            ->withMaxTokens($options['max_tokens'] ?? 1000)

            // Memoria con límite de tokens
            ->withSlidingWindowMemory($options['max_context_tokens'] ?? 4000)

            // Middleware
            ->withRetry(3, 1000, 2.0)
            ->withTimeout(30)

            ->build();
    }

    /**
     * Crea un agente con herramientas
     */
    public function createToolAgent(array $tools, array $options = []): Agent
    {
        $builder = AgentBuilder::create()
            ->withOpenAI(
                apiKey: config('services.openai.key'),
                model: $options['model'] ?? 'gpt-4o-mini'
            )
            ->withName($options['name'] ?? 'ToolAgent')
            ->withSystemPrompt($options['system_prompt'] ?? 'Eres un asistente con herramientas. Úsalas cuando sea necesario.')
            ->withTemperature($options['temperature'] ?? 0.5)
            ->withMaxTokens($options['max_tokens'] ?? 1500)
            ->withTools($tools)
            ->withMaxIterations($options['max_iterations'] ?? 10)
            ->skipApproval();

        // Agregar logging si está en debug
        if (config('app.debug')) {
            $builder->withLogging($this->logger, 'debug');
        }

        return $builder->build();
    }

    /**
     * Crea un agente ReAct (Reasoning + Acting)
     */
    public function createReActAgent(array $tools, array $options = []): Agent
    {
        $agent = AgentBuilder::create()
            ->withOpenAI(
                apiKey: config('services.openai.key'),
                model: $options['model'] ?? 'gpt-4o'  // ReAct funciona mejor con modelos más potentes
            )
            ->withName($options['name'] ?? 'ReActAgent')
            ->withSystemPrompt($options['system_prompt'] ?? $this->getReActSystemPrompt())
            ->withTemperature(0.3)  // Menor temperatura para razonamiento más consistente
            ->withMaxTokens(2000)
            ->withTools($tools)

            // Configuración ReAct
            ->withReActMode(true)
            ->withMaxReasoningSteps($options['max_steps'] ?? 5)
            ->withRequiredThought(true)

            ->withMaxIterations(15)
            ->skipApproval()
            ->build();

        // Logging de pasos de razonamiento
        $this->attachReActLogging($agent);

        return $agent;
    }

    /**
     * Crea un agente con gestión de tareas
     */
    public function createTaskAgent(array $additionalTools = [], array $options = []): array
    {
        // Crear TodoMiddleware para capturar tareas
        $todoOutput = new ArrayOutput();
        $todoMiddleware = new TodoMiddleware($todoOutput, autoRender: false);
        $todoWriteTool = new TodoWriteTool($todoMiddleware);

        // Combinar tools
        $tools = array_merge([$todoWriteTool], $additionalTools);

        $agent = AgentBuilder::create()
            ->withOpenAI(
                apiKey: config('services.openai.key'),
                model: $options['model'] ?? 'gpt-4o-mini'
            )
            ->withName($options['name'] ?? 'TaskAgent')
            ->withSystemPrompt($options['system_prompt'] ?? $this->getTaskAgentSystemPrompt())
            ->withTemperature(0.5)
            ->withMaxTokens(1500)
            ->withTools($tools)
            ->withMaxIterations(15)
            ->skipApproval()
            ->build();

        // Retornar tanto el agente como el middleware para acceder a las tareas
        return [
            'agent' => $agent,
            'todo_middleware' => $todoMiddleware,
        ];
    }

    /**
     * Crea un agente para un proveedor específico
     */
    public function createForProvider(string $provider, array $options = []): Agent
    {
        $builder = AgentBuilder::create();

        switch ($provider) {
            case 'openai':
                $builder->withOpenAI(
                    apiKey: config('services.openai.key'),
                    model: $options['model'] ?? 'gpt-4o-mini'
                );
                break;

            case 'anthropic':
                $builder->withAnthropic(
                    apiKey: config('services.anthropic.key'),
                    model: $options['model'] ?? 'claude-3-5-sonnet-20241022'
                );
                break;

            case 'google':
                $builder->withGoogle(
                    apiKey: config('services.google.key'),
                    model: $options['model'] ?? 'gemini-1.5-flash'
                );
                break;

            case 'google_interactions':
                $builder->withGoogleInteractions(
                    apiKey: config('services.google.key'),
                    model: $options['model'] ?? 'gemini-2.0-flash'
                );
                break;

            default:
                throw new \InvalidArgumentException("Proveedor no soportado: $provider");
        }

        return $builder
            ->withName($options['name'] ?? ucfirst($provider) . 'Agent')
            ->withSystemPrompt($options['system_prompt'] ?? 'Eres un asistente útil.')
            ->withTemperature($options['temperature'] ?? 0.7)
            ->withMaxTokens($options['max_tokens'] ?? 1000)
            ->build();
    }

    /**
     * Crea un agente con configuración completa desde array
     */
    public function createFromConfig(array $config): Agent
    {
        $builder = AgentBuilder::create();

        // Proveedor (requerido)
        $provider = $config['provider'] ?? 'openai';
        $apiKey = $config['api_key'] ?? config("services.{$provider}.key");
        $model = $config['model'] ?? 'gpt-4o-mini';

        match ($provider) {
            'openai' => $builder->withOpenAI($apiKey, $model),
            'anthropic' => $builder->withAnthropic($apiKey, $model),
            'google' => $builder->withGoogle($apiKey, $model),
            default => throw new \InvalidArgumentException("Provider: $provider"),
        };

        // Configuración básica
        if (isset($config['name'])) {
            $builder->withName($config['name']);
        }
        if (isset($config['system_prompt'])) {
            $builder->withSystemPrompt($config['system_prompt']);
        }
        if (isset($config['temperature'])) {
            $builder->withTemperature($config['temperature']);
        }
        if (isset($config['max_tokens'])) {
            $builder->withMaxTokens($config['max_tokens']);
        }

        // Memoria
        if (isset($config['memory'])) {
            if ($config['memory'] === 'sliding') {
                $builder->withSlidingWindowMemory($config['memory_tokens'] ?? 4000);
            } else {
                $builder->withConversationMemory();
            }
        }

        // Middleware
        if ($config['retry'] ?? false) {
            $builder->withRetry(
                $config['retry_attempts'] ?? 3,
                $config['retry_delay'] ?? 1000,
                $config['retry_multiplier'] ?? 2.0
            );
        }
        if (isset($config['timeout'])) {
            $builder->withTimeout($config['timeout']);
        }
        if (isset($config['rate_limit'])) {
            $builder->withRateLimit(
                $config['rate_limit']['requests'],
                $config['rate_limit']['window']
            );
        }

        // ReAct
        if ($config['react'] ?? false) {
            $builder->withReActMode(true);
            if (isset($config['react_steps'])) {
                $builder->withMaxReasoningSteps($config['react_steps']);
            }
        }

        // Tools
        if (isset($config['tools']) && is_array($config['tools'])) {
            $builder->withTools($config['tools']);
            $builder->withMaxIterations($config['max_iterations'] ?? 10);
        }

        // Aprobación
        if ($config['skip_approval'] ?? true) {
            $builder->skipApproval();
        }

        // Debug
        if ($config['verbose'] ?? false) {
            $builder->withVerbose(true, $config['verbose_level'] ?? 2);
        }

        return $builder->build();
    }

    /**
     * Ejecuta un chat y retorna respuesta formateada
     */
    public function chat(Agent $agent, string $message): array
    {
        $startTime = microtime(true);

        try {
            $response = $agent->chat($message);
            $duration = round((microtime(true) - $startTime) * 1000);

            return [
                'success' => true,
                'content' => $response->getContent(),
                'model' => $response->getModel(),
                'finish_reason' => $response->getFinishReason(),
                'usage' => [
                    'input_tokens' => $response->getUsage()?->getInputTokens(),
                    'output_tokens' => $response->getUsage()?->getOutputTokens(),
                    'total_tokens' => $response->getUsage()?->getTotalTokens(),
                ],
                'duration_ms' => $duration,
            ];
        } catch (\Throwable $e) {
            $this->logger->error('Agent chat error', [
                'message' => $e->getMessage(),
                'input' => $message,
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'error_type' => get_class($e),
            ];
        }
    }

    /**
     * Adjunta logging a los eventos de ReAct
     */
    private function attachReActLogging(Agent $agent): void
    {
        $agent->onThought(function (int $step, ?string $thought) {
            if ($thought) {
                Log::debug("ReAct Step $step - Thought", ['thought' => $thought]);
            }
        });

        $agent->onAction(function (int $step, Response $response) {
            $tools = array_map(fn($t) => $t->getName(), $response->getToolCalls());
            Log::debug("ReAct Step $step - Action", ['tools' => $tools]);
        });

        $agent->onObservation(function (int $step, array $results) {
            $count = count($results);
            Log::debug("ReAct Step $step - Observation", ['results_count' => $count]);
        });
    }

    private function getDefaultSystemPrompt(): string
    {
        return <<<PROMPT
Eres un asistente útil y profesional.

Directrices:
- Responde de forma clara y concisa
- Si no sabes algo, dilo honestamente
- Usa español a menos que se indique otro idioma
- Sé cortés y profesional
PROMPT;
    }

    private function getReActSystemPrompt(): string
    {
        return <<<PROMPT
Eres un agente analítico que sigue el patrón ReAct (Reasoning + Acting).

Para cada tarea:
1. PIENSA: Analiza qué información necesitas y qué herramientas usar
2. ACTÚA: Usa las herramientas disponibles
3. OBSERVA: Analiza los resultados obtenidos
4. REPITE: Si necesitas más información, vuelve a pensar y actuar
5. RESPONDE: Cuando tengas suficiente información, da una respuesta completa

Sé metódico y explica tu razonamiento en cada paso.
PROMPT;
    }

    private function getTaskAgentSystemPrompt(): string
    {
        return <<<PROMPT
Eres un asistente que gestiona tareas de forma sistemática.

Cuando recibas una tarea compleja:
1. Usa TodoWrite para crear una lista de subtareas
2. Actualiza el estado de cada tarea mientras trabajas:
   - "pending": tarea por hacer
   - "in_progress": trabajando en ella
   - "completed": terminada
3. Solo una tarea debe estar "in_progress" a la vez
4. Marca las tareas como "completed" inmediatamente al terminarlas

Para cada todo item incluye:
- content: descripción imperativa ("Crear archivo")
- activeForm: forma continua ("Creando archivo")
- status: estado actual
PROMPT;
    }
}
