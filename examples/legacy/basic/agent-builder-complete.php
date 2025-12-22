<?php

declare(strict_types=1);

/**
 * AgentBuilder Complete Reference
 *
 * Este ejemplo muestra TODOS los métodos disponibles en AgentBuilder
 * con explicaciones detalladas de cada uno.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\AgentConfig;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Memory\ConversationMemory;
use AgentPHP\Memory\SlidingWindowMemory;
use AgentPHP\HumanLoop\ApprovalHandler;
use AgentPHP\Middleware\TodoMiddleware;
use AgentPHP\Middleware\Todo\ConsoleOutput;

echo "╔══════════════════════════════════════════════════════════════╗\n";
echo "║          AgentBuilder - Referencia Completa                  ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n\n";

$apiKey = $_ENV['OPENAI_API_KEY'];

// ============================================================================
// EJEMPLO 1: Configuración Mínima
// ============================================================================
echo "--- 1. Configuración Mínima ---\n";

$minimalAgent = AgentBuilder::create()
    ->withOpenAI($apiKey)                    // Solo requiere API key
    ->build();

echo "Agente mínimo creado (usa defaults)\n\n";

// ============================================================================
// EJEMPLO 2: Configuración Básica
// ============================================================================
echo "--- 2. Configuración Básica ---\n";

$basicAgent = AgentBuilder::create()
    // Proveedor
    ->withOpenAI($apiKey, 'gpt-4o-mini')

    // Identidad
    ->withName('Asistente')                  // Nombre del agente
    ->withSystemPrompt('Eres un asistente útil. Responde de forma concisa.')

    // Parámetros del modelo
    ->withTemperature(0.7)                   // Creatividad (0.0 - 2.0)
    ->withMaxTokens(1000)                    // Máximo tokens de respuesta

    ->build();

echo "Agente básico: " . $basicAgent->getName() . "\n\n";

// ============================================================================
// EJEMPLO 3: Con Middleware Stack Completo
// ============================================================================
echo "--- 3. Middleware Stack Completo ---\n";

$middlewareAgent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('Asistente con middleware completo.')

    // Middleware de reintentos
    ->withRetry(
        maxRetries: 3,                       // Máximo 3 reintentos
        delayMs: 1000,                       // 1 segundo inicial
        multiplier: 2.0                      // Exponential backoff (2x)
    )

    // Middleware de rate limiting
    ->withRateLimit(
        maxRequests: 60,                     // 60 requests
        windowSecs: 60,                      // por 60 segundos
        waitOnLimit: false                   // No esperar, lanzar excepción
    )

    // Middleware de timeout
    ->withTimeout(30)                        // 30 segundos máximo

    // Middleware de caché (requiere PSR-16 CacheInterface)
    // ->withCache($cache, 3600)             // Caché por 1 hora

    // Middleware de logging (requiere PSR-3 LoggerInterface)
    // ->withLogging($logger, 'debug')       // Log nivel debug

    ->build();

echo "Agente con middleware: retry(3), rateLimit(60/60), timeout(30s)\n\n";

// ============================================================================
// EJEMPLO 4: Con Memoria
// ============================================================================
echo "--- 4. Tipos de Memoria ---\n";

// Memoria de conversación completa (default)
$memoryAgent1 = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withConversationMemory()               // Guarda todo el historial
    ->build();

// Memoria con ventana deslizante (limita tokens)
$memoryAgent2 = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSlidingWindowMemory(4000)          // Máximo 4000 tokens
    ->build();

// Memoria personalizada
$memoryAgent3 = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withMemory(new ConversationMemory())   // Instancia personalizada
    ->build();

echo "Memorias: ConversationMemory, SlidingWindowMemory(4000)\n\n";

// ============================================================================
// EJEMPLO 5: Con Tools
// ============================================================================
echo "--- 5. Con Herramientas ---\n";

// Tool de ejemplo
class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Realiza cálculos matemáticos simples';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'expression' => [
                'type' => 'string',
                'description' => 'Expresión matemática (ej: 2+2)',
            ],
        ],
        'required' => ['expression'],
    ];

    protected function handle(array $arguments): array
    {
        $expr = $arguments['expression'];
        // Evaluación segura solo con números y operadores básicos
        if (preg_match('/^[\d\s\+\-\*\/\.\(\)]+$/', $expr)) {
            $result = eval("return $expr;");
            return ['result' => $result, 'expression' => $expr];
        }
        return ['error' => 'Expresión inválida'];
    }
}

class DateTimeTool extends AbstractTool
{
    protected string $name = 'datetime';
    protected string $description = 'Obtiene la fecha y hora actual';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'format' => [
                'type' => 'string',
                'description' => 'Formato de fecha (default: Y-m-d H:i:s)',
            ],
        ],
    ];

    protected function handle(array $arguments): array
    {
        $format = $arguments['format'] ?? 'Y-m-d H:i:s';
        return ['datetime' => date($format), 'timezone' => date_default_timezone_get()];
    }
}

$toolsAgent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('Usa las herramientas disponibles para ayudar al usuario.')

    // Una herramienta
    ->withTool(new CalculatorTool())

    // Múltiples herramientas
    ->withTools([
        new DateTimeTool(),
        // más tools...
    ])

    // Control de ejecución de tools
    ->withMaxIterations(10)                  // Máximo 10 ciclos de tools
    ->skipApproval()                         // Auto-aprobar tools (sin human-in-the-loop)
    // ->withoutToolValidation()             // Desactivar validación de argumentos
    // ->withoutAutoToolExecution()          // No ejecutar tools automáticamente

    ->build();

echo "Agente con tools: calculator, datetime\n";
echo "MaxIterations: 10, skipApproval: true\n\n";

// ============================================================================
// EJEMPLO 6: Modo ReAct
// ============================================================================
echo "--- 6. Modo ReAct (Reasoning + Acting) ---\n";

$reactAgent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('Eres un agente analítico que razona paso a paso.')
    ->withTools([new CalculatorTool(), new DateTimeTool()])

    // Activar ReAct
    ->withReActMode(true)                    // Habilitar razonamiento explícito
    ->withMaxReasoningSteps(5)               // Máximo 5 ciclos de razonamiento
    ->withRequiredThought(true)              // Requiere pensamiento antes de actuar

    // Prompt personalizado para guiar el razonamiento
    ->withThoughtPrompt('Antes de actuar, analiza qué información necesitas.')

    ->skipApproval()
    ->build();

echo "Agente ReAct: maxSteps=5, requiredThought=true\n\n";

// ============================================================================
// EJEMPLO 7: Modo Verbose/Debug
// ============================================================================
echo "--- 7. Modo Verbose/Debug ---\n";

$verboseAgent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('Agente con logging detallado.')

    // Modo verbose
    ->withVerbose(true, 2)                   // Nivel 2 = normal
    // ->withVerbose(true, 1)                // Nivel 1 = mínimo
    // ->withVerbose(true, 3)                // Nivel 3 = detallado

    // O usar debug mode (alias para verbose nivel 3)
    // ->withDebugMode(true)

    ->build();

echo "Agente verbose: nivel 2\n\n";

// ============================================================================
// EJEMPLO 8: Human-in-the-Loop
// ============================================================================
echo "--- 8. Human-in-the-Loop ---\n";

// Auto-aprobar todo
$autoApproveAgent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withAutoApproval()                     // Aprueba todo automáticamente
    ->build();

// Skip approval (diferente - configura en AgentConfig)
$skipAgent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->skipApproval()                         // Salta el check de aprobación
    ->build();

// Con handler personalizado
$customHandler = ApprovalHandler::create(timeout: 60);
$customApprovalAgent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withHumanApproval($customHandler)      // Handler personalizado
    ->build();

echo "Modos: autoApproval(), skipApproval(), withHumanApproval(handler)\n\n";

// ============================================================================
// EJEMPLO 9: Streaming
// ============================================================================
echo "--- 9. Streaming ---\n";

$streamAgent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withStreaming(true)                    // Habilitar streaming por defecto
    ->build();

echo "Agente con streaming habilitado\n\n";

// ============================================================================
// EJEMPLO 10: Opciones y Metadata
// ============================================================================
echo "--- 10. Opciones Adicionales ---\n";

$optionsAgent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')

    // Opciones del proveedor
    ->withOption('presence_penalty', 0.5)    // Penalización de presencia
    ->withOption('frequency_penalty', 0.5)   // Penalización de frecuencia
    ->withOptions([                          // Múltiples opciones
        'top_p' => 0.9,
        'stop' => ['\n\n'],
    ])

    // Metadata personalizada
    ->withMetadata('user_id', 'user_123')
    ->withMetadata('session_id', 'sess_456')

    // Control de errores
    ->throwOnError(true)                     // Lanzar excepciones en errores

    ->build();

echo "Opciones: presence_penalty, frequency_penalty, top_p, stop\n";
echo "Metadata: user_id, session_id\n\n";

// ============================================================================
// EJEMPLO 11: Configuración Completa desde AgentConfig
// ============================================================================
echo "--- 11. Usando AgentConfig ---\n";

$config = new AgentConfig();
$config->setName('ConfiguredAgent');
$config->setSystemPrompt('Configurado via AgentConfig');
$config->setTemperature(0.5);
$config->setMaxTokens(500);
$config->setMaxIterations(5);
$config->setReActMode(true);
$config->setMaxReasoningSteps(3);

$configuredAgent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withConfig($config)                    // Usar config existente
    ->build();

echo "Agente configurado via AgentConfig\n\n";

// ============================================================================
// EJEMPLO 12: Clonar Builder
// ============================================================================
echo "--- 12. Clonar Builder ---\n";

$baseBuilder = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('Base prompt')
    ->withTemperature(0.7);

// Clonar y modificar
$variant1 = $baseBuilder->copy()
    ->withSystemPrompt('Variant 1: Formal')
    ->build();

$variant2 = $baseBuilder->copy()
    ->withSystemPrompt('Variant 2: Casual')
    ->withTemperature(0.9)
    ->build();

echo "Builder clonado en 2 variantes\n\n";

// ============================================================================
// RESUMEN DE MÉTODOS
// ============================================================================
echo "╔══════════════════════════════════════════════════════════════╗\n";
echo "║                    RESUMEN DE MÉTODOS                        ║\n";
echo "╠══════════════════════════════════════════════════════════════╣\n";
echo "║ PROVEEDORES:                                                 ║\n";
echo "║   withOpenAI(apiKey, model, baseUrl)                         ║\n";
echo "║   withAnthropic(apiKey, model, baseUrl)                      ║\n";
echo "║   withGoogle(apiKey, model, baseUrl)                         ║\n";
echo "║   withGoogleInteractions(apiKey, model)                      ║\n";
echo "║   withProvider(name, config)                                 ║\n";
echo "║   withCustomProvider(provider)                               ║\n";
echo "╠══════════════════════════════════════════════════════════════╣\n";
echo "║ CONFIGURACIÓN:                                               ║\n";
echo "║   withName(name)                                             ║\n";
echo "║   withSystemPrompt(prompt)                                   ║\n";
echo "║   withTemperature(0.0-2.0)                                   ║\n";
echo "║   withMaxTokens(tokens)                                      ║\n";
echo "║   withMaxIterations(max)                                     ║\n";
echo "║   withStreaming(bool)                                        ║\n";
echo "║   withConfig(AgentConfig)                                    ║\n";
echo "╠══════════════════════════════════════════════════════════════╣\n";
echo "║ HERRAMIENTAS:                                                ║\n";
echo "║   withTool(tool)                                             ║\n";
echo "║   withTools([tools])                                         ║\n";
echo "║   withoutToolValidation()                                    ║\n";
echo "║   withoutAutoToolExecution()                                 ║\n";
echo "╠══════════════════════════════════════════════════════════════╣\n";
echo "║ MIDDLEWARE:                                                  ║\n";
echo "║   withMiddleware(middleware)                                 ║\n";
echo "║   withMiddlewares([middlewares])                             ║\n";
echo "║   withLogging(logger, level)                                 ║\n";
echo "║   withRetry(maxRetries, delayMs, multiplier)                 ║\n";
echo "║   withRateLimit(maxRequests, windowSecs, waitOnLimit)        ║\n";
echo "║   withCache(cache, ttl)                                      ║\n";
echo "║   withTimeout(seconds)                                       ║\n";
echo "╠══════════════════════════════════════════════════════════════╣\n";
echo "║ MEMORIA:                                                     ║\n";
echo "║   withMemory(memory)                                         ║\n";
echo "║   withConversationMemory()                                   ║\n";
echo "║   withSlidingWindowMemory(maxTokens)                         ║\n";
echo "╠══════════════════════════════════════════════════════════════╣\n";
echo "║ REACT MODE:                                                  ║\n";
echo "║   withReActMode(bool)                                        ║\n";
echo "║   withMaxReasoningSteps(steps)                               ║\n";
echo "║   withThoughtPrompt(prompt)                                  ║\n";
echo "║   withRequiredThought(bool)                                  ║\n";
echo "╠══════════════════════════════════════════════════════════════╣\n";
echo "║ DEBUG:                                                       ║\n";
echo "║   withVerbose(bool, level)                                   ║\n";
echo "║   withDebugMode(bool)                                        ║\n";
echo "╠══════════════════════════════════════════════════════════════╣\n";
echo "║ APROBACIÓN:                                                  ║\n";
echo "║   withHumanApproval(handler)                                 ║\n";
echo "║   withAutoApproval()                                         ║\n";
echo "║   skipApproval()                                             ║\n";
echo "╠══════════════════════════════════════════════════════════════╣\n";
echo "║ OTROS:                                                       ║\n";
echo "║   withOption(key, value)                                     ║\n";
echo "║   withOptions([options])                                     ║\n";
echo "║   withMetadata(key, value)                                   ║\n";
echo "║   throwOnError(bool)                                         ║\n";
echo "║   copy()                                                     ║\n";
echo "║   build()                                                    ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n";
