# Roadmap de Implementación v1.5.0 - v2.0.0

Este documento define las fases de implementación para nuevas funcionalidades del SDK, manteniendo compatibilidad hacia atrás y siguiendo las mejores prácticas establecidas.

---

## Principios de Desarrollo

1. **No romper código existente** - Toda nueva funcionalidad es aditiva
2. **Tests primero** - Cada feature debe tener tests unitarios antes de merge
3. **Ejemplos obligatorios** - Cada feature necesita ejemplo en `examples/legacy/` y `examples/laravel/`
4. **Documentación** - Actualizar CHANGELOG.md y crear docs específicos si es necesario
5. **PHPStan nivel 6** - Todo código debe pasar análisis estático
6. **PSR-12** - Cumplir estándar de código

---

## Fase 1: Integración Completa de Ollama (v1.5.1)

### Objetivo
Completar la integración de OllamaProvider en AgentBuilder y agregar tests/ejemplos.

### Tareas

#### 1.1 AgentBuilder - Método withOllama()
```php
// src/Core/AgentBuilder.php
public function withOllama(
    string $model = 'llama3.1',
    string $baseUrl = 'http://localhost:11434'
): self
```

**Archivos a modificar:**
- `src/Core/AgentBuilder.php` - Agregar método `withOllama()`

#### 1.2 Tests Unitarios
**Archivos a crear:**
- `tests/Unit/Providers/OllamaProviderTest.php`
  - `testCreate()`
  - `testGetName()`
  - `testGetEndpoint()`
  - `testFormatRequest()`
  - `testParseResponse()`
  - `testFormatMessagesForOllama()`
  - `testSupportsTools()`
  - `testListModels()` (mock)
  - `testEmbeddings()` (mock)
  - `testIsAvailable()`

#### 1.3 Tests de Integración
**Archivos a crear:**
- `tests/Integration/Providers/OllamaProviderIntegrationTest.php`
  - Requiere `@group integration` y servidor Ollama local
  - Skip automático si Ollama no está disponible

#### 1.4 Ejemplos Legacy
**Archivos a crear:**
- `examples/legacy/basic/ollama-agent.php` - Uso básico
- `examples/legacy/basic/ollama-with-tools.php` - Con herramientas
- `examples/legacy/basic/ollama-embeddings.php` - Generación de embeddings
- `examples/legacy/basic/ollama-multimodal.php` - Con imágenes (llava)

#### 1.5 Ejemplos Laravel
**Archivos a crear:**
- `examples/laravel/app/Http/Controllers/OllamaController.php`
- `examples/laravel/config/agent.php` - Agregar configuración Ollama

#### 1.6 Documentación
**Archivos a crear:**
- `doc/OLLAMA_PROVIDER.md`

### Criterios de Aceptación
- [ ] `composer test` pasa al 100%
- [ ] `composer analyse` sin errores
- [ ] Ejemplos funcionan con Ollama local
- [ ] Documentación completa

---

## Fase 2: Groq Provider (v1.5.2)

### Objetivo
Agregar soporte para Groq API (inferencia ultra-rápida con Llama, Mixtral).

### Tareas

#### 2.1 Provider Core
**Archivos a crear:**
- `src/Providers/GroqProvider.php`

```php
class GroqProvider extends AbstractProvider
{
    protected string $name = 'groq';
    protected string $baseUrl = 'https://api.groq.com/openai/v1';

    public static function create(string $apiKey, string $model = 'llama-3.1-70b-versatile'): self
}
```

**Modelos soportados:**
- `llama-3.1-70b-versatile`
- `llama-3.1-8b-instant`
- `mixtral-8x7b-32768`
- `gemma2-9b-it`

#### 2.2 AgentBuilder
**Archivos a modificar:**
- `src/Core/AgentBuilder.php` - Agregar `withGroq()`

```php
public function withGroq(string $apiKey, string $model = 'llama-3.1-70b-versatile'): self
```

#### 2.3 Formatters (Reusar OpenAI)
Groq usa formato OpenAI-compatible, reutilizar:
- `OpenAIMessageFormatter`
- `OpenAIToolFormatter`
- `OpenAIResponseParser`
- `OpenAIStreamParser`

#### 2.4 Tests
**Archivos a crear:**
- `tests/Unit/Providers/GroqProviderTest.php`
- `tests/Integration/Providers/GroqProviderIntegrationTest.php`

#### 2.5 Ejemplos
**Archivos a crear:**
- `examples/legacy/basic/groq-agent.php`
- `examples/legacy/basic/groq-streaming.php`
- `examples/legacy/basic/groq-with-tools.php`
- `examples/laravel/app/Http/Controllers/GroqController.php`

#### 2.6 Documentación
**Archivos a crear:**
- `doc/GROQ_PROVIDER.md`

### Criterios de Aceptación
- [ ] Tests unitarios completos
- [ ] Streaming funcional
- [ ] Tool calling funcional
- [ ] Ejemplos documentados

---

## Fase 3: Mistral Provider (v1.5.3)

### Objetivo
Agregar soporte nativo para Mistral AI API.

### Tareas

#### 3.1 Provider Core
**Archivos a crear:**
- `src/Providers/MistralProvider.php`

```php
class MistralProvider extends AbstractProvider
{
    protected string $name = 'mistral';
    protected string $baseUrl = 'https://api.mistral.ai/v1';

    public static function create(string $apiKey, string $model = 'mistral-large-latest'): self
}
```

**Modelos soportados:**
- `mistral-large-latest`
- `mistral-medium-latest`
- `mistral-small-latest`
- `codestral-latest`
- `mistral-embed`

#### 3.2 Formatters
**Archivos a crear:**
- `src/Formatting/Messages/MistralMessageFormatter.php`
- `src/Formatting/Tools/MistralToolFormatter.php`
- `src/Formatting/Response/MistralResponseParser.php`
- `src/Streaming/Parsers/MistralStreamParser.php`

#### 3.3 AgentBuilder
```php
public function withMistral(string $apiKey, string $model = 'mistral-large-latest'): self
```

#### 3.4 Embeddings Support
```php
public function embeddings(string|array $input, string $model = 'mistral-embed'): array
```

#### 3.5 Tests
**Archivos a crear:**
- `tests/Unit/Providers/MistralProviderTest.php`
- `tests/Unit/Formatting/Messages/MistralMessageFormatterTest.php`
- `tests/Unit/Formatting/Tools/MistralToolFormatterTest.php`
- `tests/Integration/Providers/MistralProviderIntegrationTest.php`

#### 3.6 Ejemplos
**Archivos a crear:**
- `examples/legacy/basic/mistral-agent.php`
- `examples/legacy/basic/mistral-codestral.php` - Para código
- `examples/legacy/basic/mistral-embeddings.php`
- `examples/laravel/app/Http/Controllers/MistralController.php`

#### 3.7 Documentación
**Archivos a crear:**
- `doc/MISTRAL_PROVIDER.md`

---

## Fase 4: Cohere Provider (v1.6.0)

### Objetivo
Agregar soporte para Cohere API (Command R+, embeddings, rerank).

### Tareas

#### 4.1 Provider Core
**Archivos a crear:**
- `src/Providers/CohereProvider.php`

```php
class CohereProvider extends AbstractProvider
{
    protected string $name = 'cohere';
    protected string $baseUrl = 'https://api.cohere.ai/v1';

    public static function create(string $apiKey, string $model = 'command-r-plus'): self

    // Métodos adicionales
    public function embed(array $texts, string $inputType = 'search_document'): array
    public function rerank(string $query, array $documents, int $topN = 10): array
}
```

#### 4.2 Formatters
**Archivos a crear:**
- `src/Formatting/Messages/CohereMessageFormatter.php`
- `src/Formatting/Tools/CohereToolFormatter.php`
- `src/Formatting/Response/CohereResponseParser.php`
- `src/Streaming/Parsers/CohereStreamParser.php`

#### 4.3 RAG Support
Cohere tiene características especiales para RAG:
- `documents` parameter en chat
- `citation_quality` para referencias
- `connectors` para búsqueda web

#### 4.4 Tests y Ejemplos
Similar a fases anteriores.

---

## Fase 5: Human-in-the-Loop Mejorado (v1.6.1)

### Objetivo
Extender el sistema de aprobación con nuevas capacidades.

### Tareas

#### 5.1 WebSocket Approval Handler
**Archivos a crear:**
- `src/HumanLoop/Handlers/WebSocketApprovalHandler.php`

```php
class WebSocketApprovalHandler implements HumanLoopInterface
{
    public function __construct(string $serverUrl, string $channel)
    public function requestApproval(ApprovalRequest $request): bool
    public function onApprovalReceived(callable $callback): void
}
```

#### 5.2 Slack Approval Handler
**Archivos a crear:**
- `src/HumanLoop/Handlers/SlackApprovalHandler.php`

```php
class SlackApprovalHandler implements HumanLoopInterface
{
    public function __construct(string $webhookUrl, string $channel)
    public function requestApproval(ApprovalRequest $request): bool
}
```

#### 5.3 Discord Approval Handler
**Archivos a crear:**
- `src/HumanLoop/Handlers/DiscordApprovalHandler.php`

#### 5.4 Audit Logger
**Archivos a crear:**
- `src/HumanLoop/AuditLogger.php`

```php
class AuditLogger
{
    public function logApprovalRequest(ApprovalRequest $request): void
    public function logApprovalResponse(string $requestId, bool $approved, ?string $approver): void
    public function getAuditTrail(string $agentId, ?DateTimeInterface $from = null): array
}
```

#### 5.5 Auto-Approval con Timeout
**Archivos a modificar:**
- `src/HumanLoop/ApprovalPolicy.php`

```php
public function setAutoApproveAfter(int $seconds): self
public function setAutoApproveForTools(array $tools, int $seconds): self
```

#### 5.6 Tests
**Archivos a crear:**
- `tests/Unit/HumanLoop/Handlers/WebSocketApprovalHandlerTest.php`
- `tests/Unit/HumanLoop/Handlers/SlackApprovalHandlerTest.php`
- `tests/Unit/HumanLoop/AuditLoggerTest.php`

#### 5.7 Ejemplos
**Archivos a crear:**
- `examples/legacy/human-loop/websocket-approval.php`
- `examples/legacy/human-loop/slack-approval.php`
- `examples/legacy/human-loop/audit-logging.php`
- `examples/laravel/app/Http/Controllers/ApprovalWebhookController.php`

#### 5.8 Documentación
**Archivos a crear:**
- `doc/HUMAN_LOOP_ADVANCED.md`

---

## Fase 6: Cloud Providers (v1.7.0)

### Objetivo
Agregar soporte para providers en la nube (AWS Bedrock, Azure OpenAI).

### 6.1 AWS Bedrock Provider
**Archivos a crear:**
- `src/Providers/BedrockProvider.php`

```php
class BedrockProvider extends AbstractProvider
{
    public static function create(
        string $region = 'us-east-1',
        ?string $accessKey = null,  // null = usar credenciales de entorno
        ?string $secretKey = null,
        string $model = 'anthropic.claude-3-sonnet-20240229-v1:0'
    ): self
}
```

**Dependencia opcional:**
```json
{
    "suggest": {
        "aws/aws-sdk-php": "Required for AWS Bedrock provider"
    }
}
```

### 6.2 Azure OpenAI Provider
**Archivos a crear:**
- `src/Providers/AzureOpenAIProvider.php`

```php
class AzureOpenAIProvider extends AbstractProvider
{
    public static function create(
        string $endpoint,      // https://{resource}.openai.azure.com
        string $apiKey,
        string $deploymentId,
        string $apiVersion = '2024-02-15-preview'
    ): self
}
```

---

## Fase 7: Testing Infrastructure (v1.7.1)

### Objetivo
Mejorar la infraestructura de testing.

### Tareas

#### 7.1 Mock Providers
**Archivos a crear:**
- `src/Testing/MockProvider.php`
- `src/Testing/MockResponse.php`
- `src/Testing/Fixtures/` - Respuestas predefinidas

```php
$mockProvider = MockProvider::create()
    ->willReturn('Hello, how can I help?')
    ->willCallTool('weather', ['city' => 'Madrid'])
    ->willStream(['Hello', ', how', ' can', ' I help?']);
```

#### 7.2 Test Helpers
**Archivos a crear:**
- `src/Testing/AgentTestCase.php`
- `src/Testing/Assertions/ResponseAssertions.php`

```php
class MyAgentTest extends AgentTestCase
{
    public function testChat(): void
    {
        $agent = $this->createMockAgent()
            ->withResponse('Test response');

        $response = $agent->chat('Hello');

        $this->assertResponseContains($response, 'Test');
        $this->assertNoToolCalls($response);
    }
}
```

#### 7.3 Integration Test Base
**Archivos a crear:**
- `src/Testing/IntegrationTestCase.php`

```php
abstract class IntegrationTestCase extends TestCase
{
    protected function skipIfNoApiKey(string $provider): void
    protected function skipIfNoOllama(): void
    protected function getApiKey(string $provider): string
}
```

---

## Fase 8: Laravel Package Improvements (v1.8.0)

### Objetivo
Mejorar la integración con Laravel.

### Tareas

#### 8.1 Artisan Commands
**Archivos a crear:**
- `src/Framework/Laravel/Commands/AgentMakeCommand.php`
- `src/Framework/Laravel/Commands/ToolMakeCommand.php`
- `src/Framework/Laravel/Commands/AgentChatCommand.php`

```bash
php artisan make:agent CustomerSupport
php artisan make:tool WeatherLookup
php artisan agent:chat "Hello, what's the weather?"
```

#### 8.2 Blade Components
**Archivos a crear:**
- `src/Framework/Laravel/Views/Components/ChatMessage.php`
- `src/Framework/Laravel/Views/Components/ToolResult.php`
- `resources/views/components/chat-message.blade.php`
- `resources/views/components/tool-result.blade.php`

```blade
<x-agent-chat-message :message="$message" />
<x-agent-tool-result :result="$result" />
```

#### 8.3 Queue Integration
**Archivos a crear:**
- `src/Framework/Laravel/Jobs/AgentChatJob.php`
- `src/Framework/Laravel/Events/AgentResponseReceived.php`

```php
AgentChatJob::dispatch($agentName, $message, $userId)
    ->onQueue('agents');
```

#### 8.4 Livewire Component
**Archivos a crear:**
- `src/Framework/Laravel/Livewire/ChatComponent.php`

---

## Fase 9: Symfony Bundle Improvements (v1.8.1)

### Objetivo
Mejorar la integración con Symfony.

### Tareas

#### 9.1 Console Commands
**Archivos a crear:**
- `src/Framework/Symfony/Command/AgentChatCommand.php`
- `src/Framework/Symfony/Command/MakeAgentCommand.php`
- `src/Framework/Symfony/Command/MakeToolCommand.php`

#### 9.2 Messenger Integration
**Archivos a crear:**
- `src/Framework/Symfony/Messenger/AgentChatMessage.php`
- `src/Framework/Symfony/Messenger/AgentChatHandler.php`

#### 9.3 Twig Components
**Archivos a crear:**
- `src/Framework/Symfony/Twig/AgentExtension.php`

---

## Fase 10: v2.0.0 - Breaking Changes (Opcional)

### Cambios que rompen compatibilidad (solo si es necesario)

1. **PHP 8.2 mínimo** - Usar readonly classes, DNF types
2. **Strict typing everywhere** - `declare(strict_types=1)` obligatorio
3. **Enums para constantes** - Reemplazar constantes de clase por enums
4. **Named arguments** - Refactorizar constructores largos

```php
// Antes
$agent = AgentBuilder::create()
    ->withOpenAI($key, 'gpt-4', 0.7, 4000)
    ->build();

// Después (v2.0)
$agent = AgentBuilder::create()
    ->withOpenAI(
        apiKey: $key,
        model: Model::GPT4,
        temperature: 0.7,
        maxTokens: 4000
    )
    ->build();
```

---

## Calendario Sugerido

| Fase | Versión | Descripción | Prioridad |
|------|---------|-------------|-----------|
| 1 | v1.5.1 | Ollama completo | 🔴 Alta |
| 2 | v1.5.2 | Groq Provider | 🔴 Alta |
| 3 | v1.5.3 | Mistral Provider | 🟡 Media |
| 4 | v1.6.0 | Cohere Provider | 🟡 Media |
| 5 | v1.6.1 | Human Loop mejorado | 🟡 Media |
| 6 | v1.7.0 | Cloud Providers | 🟢 Baja |
| 7 | v1.7.1 | Testing Infrastructure | 🟡 Media |
| 8 | v1.8.0 | Laravel Package | 🟢 Baja |
| 9 | v1.8.1 | Symfony Bundle | 🟢 Baja |
| 10 | v2.0.0 | Breaking Changes | 🟢 Futura |

---

## Checklist por Feature

```markdown
### Feature: [Nombre]

#### Implementación
- [ ] Código principal implementado
- [ ] Métodos en AgentBuilder (si aplica)
- [ ] Formatters creados (si es provider)

#### Testing
- [ ] Tests unitarios (mínimo 80% coverage)
- [ ] Tests de integración (si aplica)
- [ ] `composer test` pasa
- [ ] `composer analyse` sin errores

#### Ejemplos
- [ ] Ejemplo en `examples/legacy/`
- [ ] Ejemplo en `examples/laravel/` (si aplica)
- [ ] Ejemplos ejecutables y documentados

#### Documentación
- [ ] CHANGELOG.md actualizado
- [ ] Doc específico creado (si es feature grande)
- [ ] PHPDoc en todas las clases/métodos públicos

#### Review
- [ ] Code review completado
- [ ] PR aprobado
- [ ] Merged a main
```

---

## Comandos Útiles

```bash
# Verificar antes de commit
composer cs:fix && composer analyse && composer test

# Solo tests unitarios (rápido)
composer test:unit

# Tests con coverage
composer test:coverage

# Ejecutar ejemplo específico
php examples/legacy/basic/ollama-agent.php
```
