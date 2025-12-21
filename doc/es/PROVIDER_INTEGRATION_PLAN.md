# Plan de Integracion de Proveedores: Componentes de Formateo Compatibles con SOLID

## 1. Vision General

Este documento describe el plan de integracion para incorporar los nuevos componentes de formateo compatibles con SOLID en las implementaciones de proveedores existentes. El objetivo es reemplazar la logica de formateo inline con componentes dedicados de responsabilidad unica mientras se mantiene total compatibilidad hacia atras.

## 2. Arquitectura Actual

### 2.1 Proveedores Existentes
- `AbstractProvider` - Clase base con logica comun de proveedor
- `OpenAIProvider` - Integracion con OpenAI GPT
- `AnthropicProvider` - Integracion con Anthropic Claude
- `GoogleProvider` - Integracion con Google Gemini

### 2.2 Nuevos Componentes

#### Formateadores de Mensajes (`src/Formatting/Messages/`)
| Clase | Proposito |
|-------|-----------|
| `AbstractMessageFormatter` | Clase base con manejo comun de mensajes |
| `OpenAIMessageFormatter` | Formatea mensajes para la API de OpenAI |
| `AnthropicMessageFormatter` | Formatea mensajes para la API de Anthropic |
| `GoogleMessageFormatter` | Formatea mensajes para la API de Google |

#### Formateadores de Herramientas (`src/Formatting/Tools/`)
| Clase | Proposito |
|-------|-----------|
| `AbstractToolFormatter` | Clase base con manejo comun de herramientas |
| `OpenAIToolFormatter` | Formatea herramientas para llamada a funciones de OpenAI |
| `AnthropicToolFormatter` | Formatea herramientas para uso de herramientas de Anthropic |
| `GoogleToolFormatter` | Formatea herramientas para declaraciones de funciones de Google |

#### Parseadores de Respuestas (`src/Formatting/Response/`)
| Clase | Proposito |
|-------|-----------|
| `AbstractResponseParser` | Clase base con logica comun de parseo |
| `OpenAIResponseParser` | Parsea chat completions de OpenAI |
| `AnthropicResponseParser` | Parsea respuestas de mensajes de Anthropic |
| `GoogleResponseParser` | Parsea respuestas de Gemini de Google |

#### Parseadores de Streams (`src/Streaming/Parsers/`)
| Clase | Proposito |
|-------|-----------|
| `AbstractStreamParser` | Clase base para manejo de streams |
| `OpenAIStreamParser` | Parsea streams SSE de OpenAI |
| `AnthropicStreamParser` | Parsea streams SSE de Anthropic |
| `GoogleStreamParser` | Parsea streams SSE de Google |

## 3. Estrategia de Integracion

### 3.1 Composicion Sobre Herencia

Los proveedores usaran composicion (relacion has-a) con los componentes de formateo en lugar de heredar de ellos. Esto sigue el Principio de Inversion de Dependencias y permite pruebas y personalizacion mas faciles.

```
┌─────────────────────┐
│  AbstractProvider   │
│  ├─ messageFormatter│──────► MessageFormatterInterface
│  ├─ toolFormatter   │──────► ToolFormatterInterface
│  ├─ responseParser  │──────► ResponseParserInterface
│  └─ streamParser    │──────► StreamParserInterface
└─────────────────────┘
```

### 3.2 Estrategia de Compatibilidad hacia Atras

1. **Preservar firmas de metodos publicos** - Sin cambios a APIs publicas
2. **Deprecar metodos internos** - Marcar metodos antiguos como `@deprecated` pero mantenerlos
3. **Delegar a componentes** - Los metodos antiguos internamente llaman a nuevos componentes
4. **Permitir sobrescritura de componentes** - Soportar formateadores personalizados via constructor/setters

## 4. Integracion Paso a Paso

### Paso 1: Modificar AbstractProvider

Agregar propiedades de componentes y metodos de inicializacion:

```php
abstract class AbstractProvider implements ProviderInterface
{
    // Propiedades existentes...

    /** @var MessageFormatterInterface|null Componente formateador de mensajes */
    protected ?MessageFormatterInterface $messageFormatter = null;

    /** @var ToolFormatterInterface|null Componente formateador de herramientas */
    protected ?ToolFormatterInterface $toolFormatter = null;

    /** @var ResponseParserInterface|null Componente parseador de respuestas */
    protected ?ResponseParserInterface $responseParser = null;

    // Nuevo metodo de inicializacion
    protected function initializeComponents(): void
    {
        $components = ProviderComponentFactory::createAll($this->getName());
        $this->messageFormatter = $components['messageFormatter'];
        $this->toolFormatter = $components['toolFormatter'];
        $this->responseParser = $components['responseParser'];
    }

    // Metodos setter para componentes personalizados
    public function setMessageFormatter(MessageFormatterInterface $formatter): self
    {
        $this->messageFormatter = $formatter;
        return $this;
    }

    // ... otros setters
}
```

### Paso 2: Mapa de Delegacion de Metodos

| Metodo del Proveedor | Delegar A | Componente |
|---------------------|-----------|------------|
| `formatMessagesForOpenAI()` | `formatMessages()` | MessageFormatter |
| `formatMessagesForAnthropic()` | `formatMessages()` | MessageFormatter |
| `formatMessage()` (Google) | `formatMessage()` | MessageFormatter |
| `mapRole()` | `mapRole()` | MessageFormatter |
| `formatTools()` | `formatTools()` | ToolFormatter |
| `formatToolChoice()` | `formatToolChoice()` | ToolFormatter |
| `formatToolConfig()` | `formatToolChoice()` | ToolFormatter |
| `parseResponse()` | `parseResponse()` | ResponseParser |
| `parseToolCall()` | `parseToolCall()` | ToolFormatter |
| `mapFinishReason()` | `mapFinishReason()` | ResponseParser |

### Paso 3: Modificar OpenAIProvider

```php
class OpenAIProvider extends AbstractProvider
{
    public function __construct(ProviderConfig $config, ?ClientInterface $httpClient = null)
    {
        parent::__construct($config, $httpClient);
        $this->initializeComponents();
    }

    protected function formatRequest(array $messages, array $options): array
    {
        $payload = [
            'model' => $options['model'] ?? $this->config->getModel(),
            'messages' => $this->messageFormatter->formatMessages($messages),
        ];

        // ... resto del manejo de opciones

        if (!empty($this->tools) || !empty($options['tools'])) {
            $tools = $options['tools'] ?? $this->tools;
            $payload['tools'] = $this->toolFormatter->formatTools($tools);

            if (isset($options['tool_choice'])) {
                $payload['tool_choice'] = $this->toolFormatter->formatToolChoice($options['tool_choice']);
            }
        }

        return $payload;
    }

    protected function parseResponse(array $response): Response
    {
        return $this->responseParser->parseResponse($response, $this->config->getModel());
    }

    // Metodos deprecados mantenidos para compatibilidad hacia atras
    /**
     * @deprecated Usar MessageFormatter::formatMessages() en su lugar
     */
    protected function formatMessagesForOpenAI(array $messages): array
    {
        return $this->messageFormatter->formatMessages($messages);
    }
}
```

### Paso 4: Modificar AnthropicProvider

Cambios similares con manejo especifico de Anthropic:

```php
class AnthropicProvider extends AbstractProvider
{
    protected function formatRequest(array $messages, array $options): array
    {
        // Usar formateador de mensajes para extraccion de mensaje del sistema
        $extracted = $this->messageFormatter->extractSystemMessage($messages);

        $payload = [
            'model' => $options['model'] ?? $this->config->getModel(),
            'messages' => $this->messageFormatter->formatMessages($extracted['messages']),
            'max_tokens' => $options['max_tokens'] ?? 4096,
        ];

        if ($extracted['system'] !== null) {
            $payload['system'] = $extracted['system'];
        }

        // ... resto de la implementacion
    }
}
```

### Paso 5: Modificar GoogleProvider

Consideraciones especificas de Google:

```php
class GoogleProvider extends AbstractProvider
{
    public function __construct(ProviderConfig $config, ?ClientInterface $httpClient = null)
    {
        parent::__construct($config, $httpClient);

        // Configurar formateador de mensajes para soporte de instruccion del sistema
        $supportsSystemInstruction = $this->supportsSystemInstruction();
        $this->messageFormatter = ProviderComponentFactory::createMessageFormatter(
            'google',
            ['supportsSystemInstruction' => $supportsSystemInstruction]
        );

        $this->toolFormatter = ProviderComponentFactory::createToolFormatter('google');
        $this->responseParser = ProviderComponentFactory::createResponseParser('google');
    }
}
```

## 5. Estrategia de Pruebas

### 5.1 Pruebas Existentes
Todas las 1369 pruebas existentes deben seguir pasando. La integracion debe ser transparente al codigo externo.

### 5.2 Nuevas Pruebas de Integracion
Agregar pruebas para verificar la integracion de componentes:

```php
class ProviderIntegrationTest extends TestCase
{
    public function testOpenAIProviderUsesMessageFormatter(): void
    {
        $provider = OpenAIProvider::create('sk-test', 'gpt-4');
        // Verificar que el formateador esta correctamente inicializado
        $this->assertNotNull($provider->getMessageFormatter());
    }

    public function testCustomFormatterCanBeInjected(): void
    {
        $customFormatter = new CustomMessageFormatter();
        $provider = OpenAIProvider::create('sk-test', 'gpt-4');
        $provider->setMessageFormatter($customFormatter);
        // Verificar que el formateador personalizado se usa
    }
}
```

## 6. Evaluacion de Riesgos

| Riesgo | Mitigacion |
|--------|-----------|
| Romper pruebas existentes | Mantener metodos deprecados, ejecutar pruebas despues de cada cambio |
| Orden de inicializacion de componentes | Inicializar en constructor antes de cualquier llamada a metodo |
| Sobrecarga de rendimiento | Los componentes son ligeros, cachear en factory |
| Compatibilidad de tipos | Usar tipos de interfaz para flexibilidad |

## 7. Plan de Despliegue

1. **Fase 1: AbstractProvider** - Agregar propiedades y metodos de inicializacion
2. **Fase 2: OpenAIProvider** - Integrar componentes, verificar pruebas
3. **Fase 3: AnthropicProvider** - Integrar componentes, verificar pruebas
4. **Fase 4: GoogleProvider** - Integrar componentes, verificar pruebas
5. **Fase 5: Ejemplos** - Actualizar ejemplos, agregar ejemplo de formateador personalizado
6. **Fase 6: Pruebas Finales** - Ejecutar suite completa de pruebas, verificar cobertura

## 8. Resumen de Cambios de Codigo

### Archivos a Modificar
- `src/Providers/AbstractProvider.php`
- `src/Providers/OpenAIProvider.php`
- `src/Providers/AnthropicProvider.php`
- `src/Providers/GoogleProvider.php`

### Archivos a Crear
- `examples/legacy/formatting/custom-formatter.php`

### Archivos Sin Cambios
- Todos los archivos en `src/Formatting/` (ya completos)
- Todos los archivos en `src/Contracts/Formatting/` (ya completos)
- Todas las pruebas existentes (deben pasar sin modificacion)

## 9. Criterios de Aceptacion

- [ ] Todas las 1369 pruebas existentes pasan
- [ ] Los componentes estan correctamente inicializados en todos los proveedores
- [ ] Los formateadores personalizados se pueden inyectar
- [ ] Los metodos deprecados permanecen funcionales
- [ ] El nuevo ejemplo demuestra uso de formateador personalizado
- [ ] Sin cambios en firmas de API publica
