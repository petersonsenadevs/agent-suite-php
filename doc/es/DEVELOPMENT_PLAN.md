# AgentPHP SDK - Plan de Desarrollo

## Vision General

Este documento describe el plan de implementacion por fases para el AgentPHP SDK. El plan sigue un enfoque de abajo hacia arriba, comenzando con componentes fundamentales y construyendo progresivamente abstracciones de nivel superior.

---

## Fases de Implementacion

### Fase 0: Fundacion del Proyecto

**Objetivo**: Establecer estructura del proyecto, herramientas y estandares de desarrollo.

#### Componentes a Implementar

| Prioridad | Componente | Descripcion |
|-----------|------------|-------------|
| P0 | `composer.json` | Configuracion del paquete con dependencias |
| P0 | `phpunit.xml` | Configuracion de PHPUnit |
| P0 | `.php-cs-fixer.php` | Configuracion de estilo de codigo (PSR-12) |
| P0 | Estructura de directorios | Crear todos los directorios de namespace |
| P0 | Pipeline CI/CD | GitHub Actions para tests y linting |

#### Tareas

1. Inicializar proyecto Composer con metadatos
2. Configurar autoloading (PSR-4)
3. Agregar dependencias de desarrollo:
   - `phpunit/phpunit: ^9.5 || ^10.0`
   - `friendsofphp/php-cs-fixer: ^3.0`
   - `phpstan/phpstan: ^1.0`
   - `guzzlehttp/guzzle: ^7.0`
   - `psr/log: ^1.1 || ^2.0 || ^3.0`
   - `psr/http-client: ^1.0`
4. Crear estructura de directorios segun ARCHITECTURE.md
5. Configurar PHPUnit con suites de pruebas (Unit, Integration)
6. Configurar workflow de GitHub Actions

#### Criterios de Aceptacion

- [ ] `composer install` se ejecuta sin errores
- [ ] `composer dump-autoload` genera archivos de autoload correctamente
- [ ] `./vendor/bin/phpunit` se ejecuta (incluso con 0 tests)
- [ ] `./vendor/bin/php-cs-fixer fix --dry-run` valida estilo de codigo
- [ ] Pipeline CI se ejecuta en push/PR
- [ ] Todos los directorios de la arquitectura existen

---

### Fase 1: Contratos y Excepciones

**Objetivo**: Definir todas las interfaces y jerarquia de excepciones.

#### Componentes a Implementar

| Prioridad | Componente | Ubicacion | Descripcion |
|-----------|------------|-----------|-------------|
| P0 | `ProviderInterface` | `Contracts/` | Contrato de proveedor LLM |
| P0 | `ToolInterface` | `Contracts/` | Contrato de definicion de herramienta |
| P0 | `MiddlewareInterface` | `Contracts/` | Contrato de middleware |
| P0 | `MemoryInterface` | `Contracts/` | Contrato de backend de memoria |
| P0 | `StreamInterface` | `Contracts/` | Contrato de streaming |
| P0 | `HumanLoopInterface` | `Contracts/` | Contrato de intervencion humana |
| P0 | `AgentException` | `Exceptions/` | Excepcion base |
| P0 | `ProviderException` | `Exceptions/` | Errores de proveedor |
| P0 | `ToolException` | `Exceptions/` | Errores de herramienta |
| P0 | `ValidationException` | `Exceptions/` | Errores de validacion |
| P0 | `RateLimitException` | `Exceptions/` | Errores de limite de tasa |
| P0 | `TimeoutException` | `Exceptions/` | Errores de timeout |
| P0 | `HumanApprovalException` | `Exceptions/` | Aprobacion requerida |

#### Especificaciones de Interface

```php
// ProviderInterface.php
interface ProviderInterface
{
    public function getName(): string;
    public function chat(array $messages, array $options = []): Response;
    public function chatStream(array $messages, array $options = []): StreamInterface;
    public function supportsTools(): bool;
    public function supportsFunctionCalling(): bool;
}

// ToolInterface.php
interface ToolInterface
{
    public function getName(): string;
    public function getDescription(): string;
    public function getParameters(): array;  // Formato JSON Schema
    public function execute(array $arguments): ToolResult;
    public function requiresApproval(): bool;
}

// MiddlewareInterface.php
interface MiddlewareInterface
{
    public function process(Request $request, callable $next): Response;
}

// MemoryInterface.php
interface MemoryInterface
{
    public function add(Message $message): void;
    public function getMessages(): array;
    public function clear(): void;
    public function getTokenCount(): int;
}
```

---

### Fase 2: Objetos de Valor Core

**Objetivo**: Implementar objetos de valor fundamentales que transportan datos a traves del sistema.

#### Componentes a Implementar

| Prioridad | Componente | Ubicacion | Descripcion |
|-----------|------------|-----------|-------------|
| P0 | `Message` | `Core/` | Representacion de mensaje individual |
| P0 | `Response` | `Core/` | Wrapper de respuesta LLM |
| P0 | `ToolResult` | `Tools/` | Resultado de ejecucion de herramienta |
| P0 | `ToolCall` | `Tools/` | Solicitud de llamada a herramienta del LLM |
| P0 | `ApprovalRequest` | `HumanLoop/` | Solicitud de aprobacion humana |
| P1 | `Usage` | `Core/` | Estadisticas de uso de tokens |
| P1 | `Metadata` | `Core/` | Metadatos de respuesta |

#### Detalles de Implementacion

```php
// Message.php
class Message
{
    public const ROLE_USER = 'user';
    public const ROLE_ASSISTANT = 'assistant';
    public const ROLE_SYSTEM = 'system';
    public const ROLE_TOOL = 'tool';

    private string $role;
    private string $content;
    private ?string $name;
    private ?string $toolCallId;
    private array $metadata;

    // Constructor, getters, toArray(), fromArray()
}

// Response.php
class Response
{
    private Message $message;
    private ?Usage $usage;
    private array $toolCalls;
    private string $finishReason;
    private ?string $model;
    private array $metadata;

    public function hasToolCalls(): bool;
    public function getToolCalls(): array;
    public function isComplete(): bool;
}

// ToolResult.php
class ToolResult
{
    private string $toolName;
    private mixed $result;
    private bool $success;
    private ?string $error;

    public static function success(string $toolName, $result): self;
    public static function failure(string $toolName, string $error): self;
}
```

---

### Fase 3: Sistema de Herramientas

**Objetivo**: Implementar el sistema completo de herramientas incluyendo validacion, registro y ejecucion.

#### Componentes a Implementar

| Prioridad | Componente | Ubicacion | Descripcion |
|-----------|------------|-----------|-------------|
| P0 | `AbstractTool` | `Tools/` | Clase base de herramienta |
| P0 | `ToolRegistry` | `Tools/` | Registro y busqueda de herramientas |
| P0 | `ToolValidator` | `Tools/` | Validacion de parametros |
| P0 | `ToolExecutor` | `Tools/` | Ejecucion segura de herramientas |
| P1 | `ToolSchemaBuilder` | `Tools/` | Constructor fluido de schema |

#### Detalles de Implementacion

```php
// AbstractTool.php
abstract class AbstractTool implements ToolInterface
{
    protected string $name;
    protected string $description;
    protected array $parameters = [];
    protected bool $requiresApproval = false;

    abstract public function handle(array $arguments): mixed;

    public function execute(array $arguments): ToolResult
    {
        try {
            $result = $this->handle($arguments);
            return ToolResult::success($this->name, $result);
        } catch (\Throwable $e) {
            return ToolResult::failure($this->name, $e->getMessage());
        }
    }

    public function toFunctionDefinition(): array; // Formato OpenAI
    public function toToolDefinition(): array;     // Formato Anthropic
}

// ToolRegistry.php
class ToolRegistry
{
    private array $tools = [];

    public function register(ToolInterface $tool): self;
    public function registerMany(array $tools): self;
    public function get(string $name): ToolInterface;
    public function has(string $name): bool;
    public function all(): array;
    public function toDefinitions(string $format = 'openai'): array;
}

// ToolExecutor.php
class ToolExecutor
{
    private ToolRegistry $registry;
    private ToolValidator $validator;
    private ?HumanLoopInterface $humanLoop;

    public function execute(ToolCall $toolCall): ToolResult;
    public function executeMany(array $toolCalls): array;
}
```

---

### Fase 4: Sistema de Memoria

**Objetivo**: Implementar memoria de conversacion con diferentes estrategias.

#### Componentes a Implementar

| Prioridad | Componente | Ubicacion | Descripcion |
|-----------|------------|-----------|-------------|
| P0 | `InMemoryStore` | `Memory/` | Almacenamiento simple basado en array |
| P0 | `ConversationMemory` | `Memory/` | Historial completo de conversacion |
| P0 | `SlidingWindowMemory` | `Memory/` | Ventana con conocimiento de tokens |
| P1 | `SummaryMemory` | `Memory/` | Historial resumido |
| P2 | `TokenCounter` | `Memory/` | Utilidad de conteo de tokens |

#### Detalles de Implementacion

```php
// ConversationMemory.php
class ConversationMemory implements MemoryInterface
{
    private array $messages = [];
    private ?Message $systemMessage = null;

    public function setSystemMessage(Message $message): void;
    public function add(Message $message): void;
    public function getMessages(): array;
    public function getMessagesWithSystem(): array;
    public function clear(): void;
    public function getTokenCount(): int;
    public function getLastN(int $n): array;
}

// SlidingWindowMemory.php
class SlidingWindowMemory implements MemoryInterface
{
    private ConversationMemory $memory;
    private TokenCounter $tokenCounter;
    private int $maxTokens;

    public function add(Message $message): void;
    public function getMessages(): array; // Retorna mensajes dentro del limite de tokens
    public function setMaxTokens(int $tokens): void;
}
```

---

### Fase 5: Capa de Proveedores

**Objetivo**: Implementar integraciones de proveedores LLM con soporte completo de caracteristicas.

#### Componentes a Implementar

| Prioridad | Componente | Ubicacion | Descripcion |
|-----------|------------|-----------|-------------|
| P0 | `AbstractProvider` | `Providers/` | Clase base de proveedor |
| P0 | `OpenAIProvider` | `Providers/` | Integracion con OpenAI GPT |
| P0 | `AnthropicProvider` | `Providers/` | Integracion con Anthropic Claude |
| P0 | `GoogleProvider` | `Providers/` | Integracion con Google Gemini |
| P0 | `ProviderFactory` | `Providers/` | Instanciacion de proveedores |
| P1 | `ProviderConfig` | `Providers/` | DTO de configuracion de proveedor |

#### Notas de Implementacion Especificas por Proveedor

**Proveedor OpenAI:**
- Endpoint: `https://api.openai.com/v1/chat/completions`
- Modelos: gpt-4, gpt-4-turbo, gpt-3.5-turbo
- Formato de herramientas: Array `functions` con JSON Schema
- Streaming: SSE con prefijo `data:`

**Proveedor Anthropic:**
- Endpoint: `https://api.anthropic.com/v1/messages`
- Modelos: claude-3-opus, claude-3-sonnet, claude-3-haiku
- Formato de herramientas: Array `tools` con input_schema
- Streaming: SSE con tipos de evento
- Header: `anthropic-version`, `x-api-key`

**Proveedor Google:**
- Endpoint: `https://generativelanguage.googleapis.com/v1/models/{model}:generateContent`
- Modelos: gemini-pro, gemini-pro-vision
- Formato de herramientas: `functionDeclarations`
- Auth: API key en query string u OAuth

---

### Fase 6: Pipeline de Middleware

**Objetivo**: Implementar el sistema de middleware para procesamiento de solicitud/respuesta.

#### Componentes a Implementar

| Prioridad | Componente | Ubicacion | Descripcion |
|-----------|------------|-----------|-------------|
| P0 | `Pipeline` | `Middleware/` | Ejecutor de cadena de middleware |
| P0 | `LoggingMiddleware` | `Middleware/` | Logging de solicitud/respuesta |
| P0 | `RetryMiddleware` | `Middleware/` | Reintento automatico con backoff |
| P0 | `RateLimitMiddleware` | `Middleware/` | Limitacion de tasa |
| P1 | `CacheMiddleware` | `Middleware/` | Cache de respuestas |
| P1 | `TimeoutMiddleware` | `Middleware/` | Timeout de solicitud |

#### Detalles de Implementacion

```php
// Pipeline.php
class Pipeline
{
    private array $middlewares = [];
    private $core;

    public function pipe(MiddlewareInterface $middleware): self;
    public function through(array $middlewares): self;
    public function then(callable $core): self;

    public function process(Request $request): Response
    {
        $pipeline = array_reduce(
            array_reverse($this->middlewares),
            fn ($next, $middleware) => fn ($req) => $middleware->process($req, $next),
            $this->core
        );

        return $pipeline($request);
    }
}

// RetryMiddleware.php
class RetryMiddleware implements MiddlewareInterface
{
    private int $maxRetries;
    private int $delayMs;
    private float $multiplier;
    private array $retryableExceptions;

    public function process(Request $request, callable $next): Response
    {
        $attempt = 0;
        while (true) {
            try {
                return $next($request);
            } catch (\Throwable $e) {
                if (!$this->shouldRetry($e, ++$attempt)) {
                    throw $e;
                }
                $this->delay($attempt);
            }
        }
    }
}
```

---

### Fase 7: Sistema de Streaming

**Objetivo**: Implementar manejo de respuestas de streaming en tiempo real.

#### Componentes a Implementar

| Prioridad | Componente | Ubicacion | Descripcion |
|-----------|------------|-----------|-------------|
| P0 | `StreamHandler` | `Streaming/` | Gestiona respuestas de streaming |
| P0 | `ChunkProcessor` | `Streaming/` | Procesa fragmentos entrantes |
| P0 | `SSEEmitter` | `Streaming/` | Salida de Server-Sent Events |
| P1 | `StreamBuffer` | `Streaming/` | Buffer de tokens parciales |
| P1 | `StreamingResponse` | `Streaming/` | Wrapper de respuesta de streaming |

---

### Fase 8: Intervencion Humana

**Objetivo**: Implementar flujos de aprobacion humana para operaciones sensibles.

#### Componentes a Implementar

| Prioridad | Componente | Ubicacion | Descripcion |
|-----------|------------|-----------|-------------|
| P0 | `ApprovalHandler` | `HumanLoop/` | Gestiona flujo de aprobacion |
| P0 | `TimeoutHandler` | `HumanLoop/` | Maneja timeouts de aprobacion |
| P0 | `ApprovalStorage` | `HumanLoop/` | Almacena aprobaciones pendientes |
| P1 | `WebhookNotifier` | `HumanLoop/` | Envia notificaciones webhook |
| P1 | `ApprovalMiddleware` | `HumanLoop/` | Integracion de middleware |

---

### Fase 9: Core del Agente

**Objetivo**: Implementar la clase Agent principal y builder, integrando todos los componentes anteriores.

#### Componentes a Implementar

| Prioridad | Componente | Ubicacion | Descripcion |
|-----------|------------|-----------|-------------|
| P0 | `Agent` | `Core/` | Orquestador principal del agente |
| P0 | `AgentBuilder` | `Core/` | API de configuracion fluida |
| P0 | `Conversation` | `Core/` | Gestor de estado de conversacion |
| P1 | `AgentConfig` | `Core/` | DTO de configuracion del agente |
| P1 | `MultiAgentOrchestrator` | `Core/` | Coordinacion multi-agente |

#### Ejemplo de API Fluida

```php
$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4')
    ->withSystemPrompt('Eres un asistente util.')
    ->withTool(new SearchTool())
    ->withTool(new CalculatorTool())
    ->withLogging($logger)
    ->withRetry(3)
    ->withSlidingWindowMemory(8000)
    ->build();

$response = $agent->chat('Cual es la capital de Francia?');
```

---

### Fase 10: Integraciones de Framework

**Objetivo**: Implementar integraciones con Laravel y Symfony.

#### Componentes a Implementar

| Prioridad | Componente | Ubicacion | Descripcion |
|-----------|------------|-----------|-------------|
| P0 | `AgentServiceProvider` | `Framework/Laravel/` | Service provider de Laravel |
| P0 | `Agent` Facade | `Framework/Laravel/Facades/` | Facade de Laravel |
| P0 | `agent.php` config | `Framework/Laravel/config/` | Archivo de config de Laravel |
| P0 | `AgentBundle` | `Framework/Symfony/` | Bundle de Symfony |
| P0 | `AgentExtension` | `Framework/Symfony/DI/` | Extension DI de Symfony |
| P1 | Comandos Artisan | `Framework/Laravel/Commands/` | Comandos CLI de Laravel |
| P1 | Comandos de Consola | `Framework/Symfony/Command/` | Comandos CLI de Symfony |

---

## Matriz de Dependencias

```
Fase 0: Fundacion
    │
    ▼
Fase 1: Contratos & Excepciones ──────────────────┐
    │                                              │
    ▼                                              │
Fase 2: Objetos de Valor ◄────────────────────────┤
    │                                              │
    ├──────────────┬──────────────┬───────────────┤
    ▼              ▼              ▼               │
Fase 3:        Fase 4:        Fase 5:            │
Sistema Herram. Memoria        Proveedores       │
    │              │              │               │
    └──────────────┴──────────────┘               │
                   │                              │
                   ▼                              │
              Fase 6: Middleware ◄────────────────┤
                   │                              │
                   ▼                              │
              Fase 7: Streaming ◄─────────────────┤
                   │                              │
                   ▼                              │
              Fase 8: Human Loop ◄────────────────┘
                   │
                   ▼
              Fase 9: Agent Core
                   │
                   ▼
              Fase 10: Framework Integrations
```

---

## Estrategia de Testing

### Piramide de Tests

```
                    ╱╲
                   ╱  ╲
                  ╱ E2E╲          (5%)  - Tests de flujo completo con APIs reales
                 ╱──────╲
                ╱        ╲
               ╱Integration╲      (25%) - Tests de interaccion de componentes
              ╱────────────╲
             ╱              ╲
            ╱   Unit Tests   ╲    (70%) - Tests de componentes individuales
           ╱──────────────────╲
```

---

## Hitos y Entregables

### Hito 1: Fundacion Completa
- Estructura del proyecto establecida
- Todos los contratos definidos
- Todas las excepciones implementadas
- Objetos de valor core funcionando
- Infraestructura basica de tests en su lugar

### Hito 2: Sistema de Herramientas Completo
- Ciclo de vida completo de herramientas funcionando
- Validacion de herramientas funcional
- Ejecucion de herramientas con manejo de errores
- Definiciones de herramientas exportables

### Hito 3: Integracion de Proveedores
- Los tres proveedores funcionando
- Sistema de memoria integrado
- Funcionalidad basica de chat completa
- Pipeline de middleware funcional

### Hito 4: Caracteristicas Avanzadas
- Streaming completamente funcional
- Intervencion humana funcionando
- Todos los tipos de middleware implementados

### Hito 5: Listo para Produccion
- Clase Agent completa
- API Builder finalizada
- Cobertura de tests completa
- Documentacion completa

### Hito 6: Integraciones de Framework
- Integracion con Laravel completa
- Integracion con Symfony completa
- Aplicaciones de ejemplo
- Publicado en Packagist

---

## Metricas de Exito

- **Cobertura de Codigo**: Minimo 80% general, 90% para componentes core
- **Analisis Estatico**: PHPStan nivel 6 minimo
- **Documentacion**: Documentacion de API completa
- **Rendimiento**: < 100ms de sobrecarga para operaciones no-API
- **Compatibilidad**: PHP 7.4+ y versiones principales de frameworks

---

## Roadmap Post-Lanzamiento

### v1.1
- Proveedores adicionales (Cohere, Mistral)
- Backends de memoria Redis/base de datos
- Integraciones webhook para intervencion humana

### v1.2
- Orquestacion multi-agente
- Comunicacion agente-a-agente
- Patrones de supervisor

### v2.0
- Soporte asincrono con Fibers (PHP 8.1+)
- Integraciones de observabilidad (OpenTelemetry)
- Constructor visual de agentes (paquete separado)
