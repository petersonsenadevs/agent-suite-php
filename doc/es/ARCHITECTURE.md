# AgentPHP SDK - Documentacion de Arquitectura

## 1. Vision y Objetivos del Proyecto

**AgentPHP** es un SDK completo de PHP para construir agentes conversacionales de IA. Proporciona una interfaz unificada e independiente de framework para interactuar con multiples proveedores LLM mientras ofrece integraciones profundas con frameworks PHP populares.

### Objetivos Principales
- **Simplicidad**: Crear agentes con minimo codigo repetitivo
- **Flexibilidad**: Soportar multiples proveedores LLM y frameworks PHP
- **Extensibilidad**: Facil de agregar nuevos proveedores, herramientas y middleware
- **Listo para Produccion**: Manejo robusto de errores, streaming y soporte de intervencion humana
- **PHP Moderno**: Compatible con PSR-4/PSR-12, PHP 7.4+

## 2. Arquitectura del Sistema

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                              AgentPHP SDK                                    │
├─────────────────────────────────────────────────────────────────────────────┤
│                                                                              │
│  ┌─────────────────────────────────────────────────────────────────────┐    │
│  │                        Capa de Agente                               │    │
│  │  ┌──────────────┐  ┌──────────────┐  ┌──────────────────────────┐  │    │
│  │  │    Agent     │  │  MultiAgent  │  │    AgentBuilder          │  │    │
│  │  │   (Simple)   │  │ Orchestrator │  │    (API Fluent)          │  │    │
│  │  └──────────────┘  └──────────────┘  └──────────────────────────┘  │    │
│  └─────────────────────────────────────────────────────────────────────┘    │
│                                    │                                         │
│  ┌─────────────────────────────────▼───────────────────────────────────┐    │
│  │                     Pipeline de Middleware                          │    │
│  │  ┌─────────┐ ┌─────────┐ ┌─────────┐ ┌─────────┐ ┌─────────────┐   │    │
│  │  │Logging  │→│RateLimit│→│  Retry  │→│  Cache  │→│   Custom    │   │    │
│  │  └─────────┘ └─────────┘ └─────────┘ └─────────┘ └─────────────┘   │    │
│  └─────────────────────────────────────────────────────────────────────┘    │
│                                    │                                         │
│  ┌─────────────────────────────────▼───────────────────────────────────┐    │
│  │                       Capa de Proveedores                           │    │
│  │  ┌──────────────────────────────────────────────────────────────┐   │    │
│  │  │              AbstractProvider (Clase Base)                    │   │    │
│  │  └──────────────────────────────────────────────────────────────┘   │    │
│  │         ▲                    ▲                    ▲                  │    │
│  │  ┌──────┴─────┐       ┌──────┴─────┐       ┌──────┴─────┐          │    │
│  │  │  OpenAI    │       │  Anthropic │       │   Google   │          │    │
│  │  │  Provider  │       │  Provider  │       │  Provider  │          │    │
│  │  └────────────┘       └────────────┘       └────────────┘          │    │
│  └─────────────────────────────────────────────────────────────────────┘    │
│                                    │                                         │
│  ┌─────────────────────────────────▼───────────────────────────────────┐    │
│  │                        Sistema de Herramientas                      │    │
│  │  ┌────────────┐  ┌────────────────┐  ┌──────────────────────────┐  │    │
│  │  │ToolRegistry│  │ ToolValidator  │  │   ToolExecutor           │  │    │
│  │  └────────────┘  └────────────────┘  └──────────────────────────┘  │    │
│  │  ┌────────────────────────────────────────────────────────────────┐│    │
│  │  │                    AbstractTool                                 ││    │
│  │  │    ┌────────────┐ ┌────────────┐ ┌────────────┐               ││    │
│  │  │    │ SearchTool │ │CalculatorT │ │ CustomTool │               ││    │
│  │  │    └────────────┘ └────────────┘ └────────────┘               ││    │
│  │  └────────────────────────────────────────────────────────────────┘│    │
│  └─────────────────────────────────────────────────────────────────────┘    │
│                                                                              │
│  ┌─────────────────────────────────────────────────────────────────────┐    │
│  │                     Sistemas de Soporte                             │    │
│  │  ┌──────────┐ ┌──────────┐ ┌──────────────┐ ┌───────────────────┐  │    │
│  │  │  Memory  │ │ Streaming│ │ Human Loop   │ │  Error Handler    │  │    │
│  │  │  System  │ │  Handler │ │   Handler    │ │                   │  │    │
│  │  └──────────┘ └──────────┘ └──────────────┘ └───────────────────┘  │    │
│  └─────────────────────────────────────────────────────────────────────┘    │
│                                                                              │
│  ┌─────────────────────────────────────────────────────────────────────┐    │
│  │                   Integraciones de Framework                        │    │
│  │  ┌────────────────────┐  ┌────────────────────┐  ┌──────────────┐  │    │
│  │  │ Laravel Provider   │  │ Symfony Bundle     │  │   Vanilla    │  │    │
│  │  │ (ServiceProvider)  │  │ (Extension/DI)     │  │   Adapter    │  │    │
│  │  └────────────────────┘  └────────────────────┘  └──────────────┘  │    │
│  └─────────────────────────────────────────────────────────────────────┘    │
│                                                                              │
└─────────────────────────────────────────────────────────────────────────────┘
```

## 3. Desglose de Componentes

### 3.1 Namespace Core (`AgentPHP\Core`)

| Componente | Responsabilidad |
|------------|-----------------|
| `Agent` | Punto de entrada principal, orquesta conversaciones |
| `AgentBuilder` | Interfaz fluida para configuracion de agentes |
| `AgentConfig` | DTO de configuracion para ajustes del agente |
| `Conversation` | Gestiona estado e historial de conversacion |
| `Message` | Representa un mensaje individual (user/assistant/system) |
| `Response` | Encapsula respuesta del LLM con metadatos |
| `ReActLoop` | Implementa patron ReAct (Razonamiento + Accion) |
| `ReActStep` | Objeto de valor para pasos individuales de razonamiento |

### 3.2 Proveedores (`AgentPHP\Providers`)

| Componente | Responsabilidad |
|------------|-----------------|
| `AbstractProvider` | Clase base con logica comun de proveedor |
| `ProviderInterface` | Contrato para todos los proveedores |
| `OpenAIProvider` | Integracion con OpenAI GPT |
| `AnthropicProvider` | Integracion con Anthropic Claude |
| `GoogleProvider` | Integracion con Google Gemini |
| `ProviderFactory` | Crea instancias de proveedores |

### 3.3 Herramientas (`AgentPHP\Tools`)

| Componente | Responsabilidad |
|------------|-----------------|
| `ToolInterface` | Contrato para todas las herramientas |
| `AbstractTool` | Clase base con logica comun de herramientas |
| `ToolRegistry` | Gestiona herramientas registradas |
| `ToolValidator` | Valida parametros de herramientas |
| `ToolExecutor` | Ejecuta llamadas a herramientas de forma segura |
| `ToolResult` | Encapsula resultado de ejecucion de herramienta |

### 3.4 Middleware (`AgentPHP\Middleware`)

| Componente | Responsabilidad |
|------------|-----------------|
| `MiddlewareInterface` | Contrato para middleware |
| `Pipeline` | Ejecuta cadena de middleware |
| `LoggingMiddleware` | Registra solicitudes/respuestas |
| `RateLimitMiddleware` | Logica de limite de tasa |
| `RetryMiddleware` | Reintento automatico con backoff |
| `CacheMiddleware` | Cache de respuestas |

### 3.5 Memoria (`AgentPHP\Memory`)

| Componente | Responsabilidad |
|------------|-----------------|
| `MemoryInterface` | Contrato para backends de memoria |
| `InMemoryStore` | Memoria simple basada en array |
| `ConversationMemory` | Gestion de historial de conversacion |
| `SlidingWindowMemory` | Ventana deslizante con conocimiento de tokens |

### 3.6 Streaming (`AgentPHP\Streaming`)

| Componente | Responsabilidad |
|------------|-----------------|
| `StreamInterface` | Contrato para streaming |
| `StreamHandler` | Gestiona respuestas de streaming |
| `ChunkProcessor` | Procesa fragmentos entrantes |
| `SSEEmitter` | Salida de Server-Sent Events |

### 3.7 Intervencion Humana (`AgentPHP\HumanLoop`)

| Componente | Responsabilidad |
|------------|-----------------|
| `HumanLoopInterface` | Contrato para intervencion humana |
| `ApprovalRequest` | Representa aprobacion pendiente |
| `ApprovalHandler` | Gestiona flujo de aprobacion |
| `TimeoutHandler` | Maneja timeouts de aprobacion |

### 3.8 Excepciones (`AgentPHP\Exceptions`)

| Componente | Responsabilidad |
|------------|-----------------|
| `AgentException` | Clase base de excepciones |
| `ProviderException` | Errores relacionados con proveedores |
| `ToolException` | Errores de ejecucion de herramientas |
| `ValidationException` | Errores de validacion de entrada |
| `RateLimitException` | Limite de tasa excedido |
| `TimeoutException` | Timeout de operacion |
| `HumanApprovalException` | Aprobacion humana requerida |

### 3.9 Integraciones de Framework

| Componente | Responsabilidad |
|------------|-----------------|
| `Laravel\AgentServiceProvider` | Service provider de Laravel |
| `Laravel\Facades\Agent` | Facade de Laravel |
| `Symfony\AgentBundle` | Bundle de Symfony |
| `Symfony\DependencyInjection` | Extension DI de Symfony |

## 4. Stack Tecnologico

| Tecnologia | Proposito | Justificacion |
|------------|-----------|---------------|
| PHP 7.4+ | Runtime | Amplia adopcion, propiedades tipadas |
| PSR-4 | Autoloading | Autoloading estandar |
| PSR-12 | Estilo de Codigo | Estandar de la industria |
| PSR-3 | Logging | Compatibilidad con interfaz de logger |
| PSR-18 | Cliente HTTP | Abstraccion de cliente HTTP |
| Guzzle | HTTP | Cliente HTTP por defecto |
| PHPUnit | Testing | Framework de testing estandar |

## 5. Flujo de Datos

### 5.1 Flujo de Chat Simple
```
Entrada Usuario
    │
    ▼
┌─────────┐    ┌────────────┐    ┌──────────┐    ┌──────────┐
│  Agent  │───▶│ Middleware │───▶│ Provider │───▶│   LLM    │
│         │    │  Pipeline  │    │          │    │   API    │
└─────────┘    └────────────┘    └──────────┘    └──────────┘
    ▲                                                  │
    │                                                  │
    └──────────────────────────────────────────────────┘
                        Respuesta
```

### 5.2 Flujo de Llamada a Herramientas
```
Entrada Usuario
    │
    ▼
┌─────────┐         ┌──────────┐         ┌──────────┐
│  Agent  │────────▶│   LLM    │────────▶│ Tool Call│
│         │         │          │         │ Detectado│
└─────────┘         └──────────┘         └────┬─────┘
    ▲                                         │
    │                                         ▼
    │                                   ┌──────────┐
    │                                   │   Tool   │
    │                                   │ Executor │
    │                                   └────┬─────┘
    │                                         │
    │         ┌──────────┐                   │
    └─────────│   LLM    │◀──────────────────┘
              │(c/ result)│       Resultado Herramienta
              └──────────┘
```

### 5.3 Flujo de Intervencion Humana
```
Decision del Agente
    │
    ▼
┌─────────────────┐    ┌──────────────────┐
│ Requiere Aprob. │───▶│ Pausar Ejecucion │
│    Humana?      │    │ Emitir Sol. Aprob│
└─────────────────┘    └────────┬─────────┘
                                │
                                ▼
                       ┌────────────────┐
                       │ Esperar Decision│
                       │    Humana       │
                       └────────┬───────┘
                                │
                    ┌───────────┴───────────┐
                    ▼                       ▼
              ┌──────────┐            ┌──────────┐
              │ Aprobado │            │ Rechazado│
              └────┬─────┘            └────┬─────┘
                   │                       │
                   ▼                       ▼
              Continuar              Abortar/Accion
              Ejecucion               Alternativa
```

### 5.4 Flujo ReAct (Razonamiento + Accion)
```
Entrada Usuario
    │
    ▼
┌─────────────────────────────────────────────────────────────┐
│                      Bucle ReAct                             │
│  ┌─────────────────────────────────────────────────────┐    │
│  │                                                      │    │
│  │   ┌───────────┐                                     │    │
│  │   │  PENSAR   │  "Necesito buscar X..."             │    │
│  │   │ (Razonar) │                                     │    │
│  │   └─────┬─────┘                                     │    │
│  │         │                                           │    │
│  │         ▼                                           │    │
│  │   ┌───────────┐                                     │    │
│  │   │  ACTUAR   │  Usar SearchTool(query="X")         │    │
│  │   │  (Herram.)│                                     │    │
│  │   └─────┬─────┘                                     │    │
│  │         │                                           │    │
│  │         ▼                                           │    │
│  │   ┌───────────┐       Necesita mas info?            │    │
│  │   │  OBSERVAR │──────────────────────┐              │    │
│  │   │(Resultados)│                      │              │    │
│  │   └─────┬─────┘                      │              │    │
│  │         │                            │              │    │
│  │         │ Si                         │ No           │    │
│  │         │                            │              │    │
│  │         └────────────────────────────┼──────────────┘    │
│  │                    Bucle             │                    │
│  └──────────────────────────────────────┼────────────────────┘
│                                         │                    │
└─────────────────────────────────────────┼────────────────────┘
                                          │
                                          ▼
                                   ┌─────────────┐
                                   │  RESPUESTA  │
                                   │    FINAL    │
                                   └─────────────┘
```

**ReAct vs Agente Normal:**
| Aspecto | Agente Normal | Agente ReAct |
|---------|---------------|--------------|
| Ejecucion de Herramientas | Implicita | Razonamiento explicito primero |
| Observabilidad | Limitada | Visibilidad paso a paso completa |
| Callbacks | `before_tool`, `after_tool` | `onThought`, `onAction`, `onObservation`, `onFinal` |
| Caso de Uso | Tareas simples | Razonamiento complejo multi-paso |

## 6. Puntos de Integracion

### 6.1 APIs de Proveedores LLM
- OpenAI: `https://api.openai.com/v1/`
- Anthropic: `https://api.anthropic.com/v1/`
- Google: `https://generativelanguage.googleapis.com/v1/`

### 6.2 Puntos de Integracion de Frameworks

**Laravel:**
- Registro de Service Provider
- Publicacion de configuracion
- Binding de Facade
- Comandos Artisan

**Symfony:**
- Registro de Bundle
- Configuracion de servicios (YAML/XML)
- Tags de inyeccion de dependencias
- Comandos de consola

## 7. Consideraciones de Escalabilidad

- **Diseno Sin Estado**: Los agentes no mantienen estado del servidor entre solicitudes
- **Adaptadores de Memoria**: Backends de memoria intercambiables (Redis, Base de datos, etc.)
- **Soporte Asincrono**: Preparado para operaciones asincronas con Promises
- **Pool de Conexiones**: Reutilizacion de cliente HTTP

## 8. Consideraciones de Seguridad

- **Gestion de API Keys**: Manejo seguro de credenciales
- **Sanitizacion de Entrada**: Todas las entradas de usuario validadas
- **Sandbox de Herramientas**: Herramientas ejecutadas en contexto controlado
- **Limite de Tasa**: Soporte de limite de tasa incorporado
- **Logging de Auditoria**: Logging opcional de solicitudes/respuestas

## 9. Estructura de Directorios

```
agent-php-sdk/
├── doc/
│   ├── ARCHITECTURE.md
│   ├── DECISIONS.md
│   ├── DEVELOPMENT_PLAN.md
│   └── REACT_AGENTS.md
├── src/
│   ├── Core/
│   │   ├── Agent.php
│   │   ├── AgentBuilder.php
│   │   ├── AgentConfig.php
│   │   ├── Conversation.php
│   │   ├── Message.php
│   │   ├── ReActLoop.php
│   │   ├── ReActStep.php
│   │   └── Response.php
│   ├── Contracts/
│   │   ├── ProviderInterface.php
│   │   ├── ToolInterface.php
│   │   ├── MiddlewareInterface.php
│   │   ├── MemoryInterface.php
│   │   ├── StreamInterface.php
│   │   └── HumanLoopInterface.php
│   ├── Providers/
│   │   ├── AbstractProvider.php
│   │   ├── ProviderFactory.php
│   │   ├── OpenAIProvider.php
│   │   ├── AnthropicProvider.php
│   │   └── GoogleProvider.php
│   ├── Tools/
│   │   ├── AbstractTool.php
│   │   ├── ToolRegistry.php
│   │   ├── ToolValidator.php
│   │   ├── ToolExecutor.php
│   │   └── ToolResult.php
│   ├── Middleware/
│   │   ├── Pipeline.php
│   │   ├── LoggingMiddleware.php
│   │   ├── RateLimitMiddleware.php
│   │   ├── RetryMiddleware.php
│   │   └── CacheMiddleware.php
│   ├── Memory/
│   │   ├── InMemoryStore.php
│   │   ├── ConversationMemory.php
│   │   └── SlidingWindowMemory.php
│   ├── Streaming/
│   │   ├── StreamHandler.php
│   │   ├── ChunkProcessor.php
│   │   └── SSEEmitter.php
│   ├── HumanLoop/
│   │   ├── ApprovalRequest.php
│   │   ├── ApprovalHandler.php
│   │   └── TimeoutHandler.php
│   ├── Exceptions/
│   │   ├── AgentException.php
│   │   ├── ProviderException.php
│   │   ├── ToolException.php
│   │   ├── ValidationException.php
│   │   ├── RateLimitException.php
│   │   ├── TimeoutException.php
│   │   └── HumanApprovalException.php
│   └── Framework/
│       ├── Laravel/
│       │   ├── AgentServiceProvider.php
│       │   ├── Facades/
│       │   │   └── Agent.php
│       │   └── config/
│       │       └── agent.php
│       └── Symfony/
│           ├── AgentBundle.php
│           ├── DependencyInjection/
│           │   ├── AgentExtension.php
│           │   └── Configuration.php
│           └── Resources/
│               └── config/
│                   └── services.yaml
├── tests/
│   ├── Unit/
│   └── Integration/
├── examples/
│   ├── basic-chat.php
│   ├── with-tools.php
│   ├── streaming.php
│   └── multi-agent.php
├── composer.json
├── phpunit.xml
└── README.md
```
