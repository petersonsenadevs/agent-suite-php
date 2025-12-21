# API de Middleware

## Vision General

El sistema de Middleware proporciona un mecanismo flexible para interceptar y modificar las solicitudes y respuestas en el pipeline de procesamiento. Siguiendo el patron de diseno Chain of Responsibility, permite agregar funcionalidad transversal como logging, cache, rate limiting y reintentos sin modificar la logica principal.

## Indice

1. [MiddlewareInterface](#middlewareinterface)
2. [Pipeline](#pipeline)
3. [RetryMiddleware](#retrymiddleware)
4. [RateLimitMiddleware](#ratelimitmiddleware)
5. [LoggingMiddleware](#loggingmiddleware)
6. [CacheMiddleware](#cachemiddleware)
7. [TimeoutMiddleware](#timeoutmiddleware)
8. [Comparacion de Middlewares](#comparacion-de-middlewares)
9. [Ejemplos Completos](#ejemplos-completos)

---

## MiddlewareInterface

**Ubicacion:** `src/Contracts/MiddlewareInterface.php`

Interfaz base que deben implementar todos los middlewares.

### Firma

```php
interface MiddlewareInterface
{
    public function process($request, callable $next);
}
```

### Metodo process()

```php
public function process($request, callable $next)
```

Procesa una solicitud a traves del middleware.

**Parametros:**

| Parametro | Tipo | Descripcion |
|-----------|------|-------------|
| `$request` | `mixed` | Objeto Request entrante |
| `$next` | `callable` | Siguiente handler en el pipeline |

**Retorna:** `mixed` - Objeto Response

### Ejemplo de Implementacion

```php
<?php

use AgentPHP\Contracts\MiddlewareInterface;

class CustomMiddleware implements MiddlewareInterface
{
    public function process($request, callable $next)
    {
        // Pre-procesamiento
        $this->logger->info('Request iniciado', ['request' => $request]);

        // Llamar al siguiente middleware/handler
        $response = $next($request);

        // Post-procesamiento
        $this->logger->info('Request completado', ['response' => $response]);

        return $response;
    }
}
```

### Patron de Middleware

```
Request -> [Middleware A] -> [Middleware B] -> [Core Handler] -> Response
              ↓   ↑              ↓   ↑
           pre  post          pre  post
```

---

## Pipeline

**Ubicacion:** `src/Middleware/Pipeline.php`

Orquestador del pipeline de middlewares que ejecuta cada middleware en orden.

### Constructor

```php
public function __construct(array $middlewares = [])
```

| Parametro | Tipo | Descripcion |
|-----------|------|-------------|
| `$middlewares` | `MiddlewareInterface[]` | Middlewares iniciales |

### Metodos Factory

#### create()

```php
public static function create(): self
```

Crea una nueva instancia del Pipeline.

```php
$pipeline = Pipeline::create()
    ->pipe(new LoggingMiddleware($logger))
    ->pipe(new RetryMiddleware())
    ->then(fn($request) => $agent->process($request));
```

### Metodos de Configuracion

#### pipe()

```php
public function pipe(MiddlewareInterface $middleware): self
```

Agrega un middleware al final del pipeline.

```php
$pipeline->pipe(new RateLimitMiddleware(100, 60));
```

#### through()

```php
public function through(array $middlewares): self
```

Agrega multiples middlewares de una vez.

```php
$pipeline->through([
    new LoggingMiddleware($logger),
    new RetryMiddleware(3),
    new CacheMiddleware(),
]);
```

#### prepend()

```php
public function prepend(MiddlewareInterface $middleware): self
```

Agrega un middleware al inicio del pipeline.

```php
// Este middleware se ejecutara primero
$pipeline->prepend(new AuthenticationMiddleware());
```

#### then()

```php
public function then(callable $core): self
```

Establece el handler principal que procesa la solicitud final.

```php
$pipeline->then(function ($request) use ($provider) {
    return $provider->chat($request);
});
```

### Metodos de Ejecucion

#### process()

```php
public function process(Request $request): Response
```

Procesa una solicitud a traves del pipeline.

```php
$response = $pipeline->process($request);
```

#### handle()

```php
public function handle(Request $request, callable $handler): Response
```

Procesa con un handler personalizado.

```php
$response = $pipeline->handle($request, function ($req) {
    return $this->customHandler($req);
});
```

### Metodos de Inspeccion

#### getMiddlewares()

```php
public function getMiddlewares(): array
```

Obtiene todos los middlewares del pipeline.

#### count()

```php
public function count(): int
```

Obtiene el numero de middlewares.

#### isEmpty()

```php
public function isEmpty(): bool
```

Verifica si el pipeline esta vacio.

### Metodos de Gestion

#### clear()

```php
public function clear(): self
```

Elimina todos los middlewares del pipeline.

#### copy()

```php
public function copy(): self
```

Crea una copia del pipeline.

```php
// Crear variantes del pipeline base
$basePipeline = Pipeline::create()
    ->pipe(new LoggingMiddleware($logger));

$cachePipeline = $basePipeline->copy()
    ->pipe(new CacheMiddleware());

$retryPipeline = $basePipeline->copy()
    ->pipe(new RetryMiddleware());
```

---

## RetryMiddleware

**Ubicacion:** `src/Middleware/RetryMiddleware.php`

Middleware para reintentos automaticos con backoff exponencial.

### Constructor

```php
public function __construct(
    int $maxRetries = 3,
    int $initialDelayMs = 1000,
    float $multiplier = 2.0,
    int $maxDelayMs = 30000,
    bool $useJitter = true,
    array $retryableExceptions = []
)
```

| Parametro | Tipo | Default | Descripcion |
|-----------|------|---------|-------------|
| `$maxRetries` | `int` | `3` | Numero maximo de reintentos |
| `$initialDelayMs` | `int` | `1000` | Delay inicial en milisegundos |
| `$multiplier` | `float` | `2.0` | Multiplicador para backoff exponencial |
| `$maxDelayMs` | `int` | `30000` | Delay maximo en milisegundos |
| `$useJitter` | `bool` | `true` | Si agregar jitter aleatorio |
| `$retryableExceptions` | `array` | `[]` | Excepciones que disparan reintento |

### Excepciones Retryables por Defecto

- `RateLimitException`
- `TimeoutException`
- `ProviderException`

### Metodos Factory

#### withDefaults()

```php
public static function withDefaults(int $maxRetries = 3): self
```

Crea middleware con configuracion por defecto.

```php
$retry = RetryMiddleware::withDefaults(5);
```

### Metodos de Configuracion

#### onRetry()

```php
public function onRetry(callable $callback): self
```

Establece callback para eventos de reintento.

```php
$retry->onRetry(function ($request, $exception, $attempt, $delay) {
    echo "Reintento {$attempt}, esperando {$delay}ms: {$exception->getMessage()}\n";
});
```

**Parametros del Callback:**

| Parametro | Tipo | Descripcion |
|-----------|------|-------------|
| `$request` | `Request` | La solicitud |
| `$exception` | `Throwable` | Excepcion que disparo el reintento |
| `$attempt` | `int` | Numero de intento actual |
| `$delay` | `int` | Delay en milisegundos antes del reintento |

#### addRetryable()

```php
public function addRetryable(string $exceptionClass): self
```

Agrega una clase de excepcion a la lista de retryables.

```php
$retry->addRetryable(CustomApiException::class);
```

#### removeRetryable()

```php
public function removeRetryable(string $exceptionClass): self
```

Remueve una clase de excepcion de la lista.

```php
$retry->removeRetryable(ProviderException::class);
```

### Metodos de Inspeccion

```php
public function getMaxRetries(): int
public function getInitialDelayMs(): int
public function getMultiplier(): float
```

### Algoritmo de Backoff Exponencial

```
Delay = min(initialDelay * multiplier^(attempt-1), maxDelay)

Con jitter:
Delay = Delay + random(0, Delay * 0.25)
```

**Ejemplo de Delays (con defaults):**

| Intento | Delay Base | Con Jitter (ejemplo) |
|---------|------------|----------------------|
| 1 | 1000ms | 1000-1250ms |
| 2 | 2000ms | 2000-2500ms |
| 3 | 4000ms | 4000-5000ms |

### Integracion con Rate Limit

Si `RateLimitException` incluye header `Retry-After`, el middleware lo respeta:

```php
// El middleware usara el Retry-After del provider si esta disponible
if ($exception instanceof RateLimitException) {
    $retryAfter = $exception->getRetryAfter(); // null o segundos
}
```

---

## RateLimitMiddleware

**Ubicacion:** `src/Middleware/RateLimitMiddleware.php`

Middleware para limitar la tasa de solicitudes usando ventana deslizante.

### Constructor

```php
public function __construct(
    int $maxRequests = 60,
    int $windowSeconds = 60,
    bool $waitOnLimit = false
)
```

| Parametro | Tipo | Default | Descripcion |
|-----------|------|---------|-------------|
| `$maxRequests` | `int` | `60` | Maximo de solicitudes por ventana |
| `$windowSeconds` | `int` | `60` | Tamano de ventana en segundos |
| `$waitOnLimit` | `bool` | `false` | Esperar en lugar de lanzar excepcion |

### Metodos Factory

#### perMinute()

```php
public static function perMinute(int $requestsPerMinute): self
```

Limita solicitudes por minuto.

```php
$rateLimit = RateLimitMiddleware::perMinute(100);
```

#### perSecond()

```php
public static function perSecond(int $requestsPerSecond): self
```

Limita solicitudes por segundo.

```php
$rateLimit = RateLimitMiddleware::perSecond(10);
```

#### perHour()

```php
public static function perHour(int $requestsPerHour): self
```

Limita solicitudes por hora.

```php
$rateLimit = RateLimitMiddleware::perHour(1000);
```

### Metodos de Configuracion

#### setKeyGenerator()

```php
public function setKeyGenerator(callable $generator): self
```

Establece generador de claves personalizado para rate limiting por usuario/api.

```php
// Rate limit por API key
$rateLimit->setKeyGenerator(function ($request) {
    return $request->getOption('api_key') ?? 'default';
});

// Rate limit por IP
$rateLimit->setKeyGenerator(function ($request) {
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
});
```

#### setWaitOnLimit()

```php
public function setWaitOnLimit(bool $wait): self
```

Configura si esperar cuando se alcanza el limite.

```php
// En lugar de lanzar excepcion, espera
$rateLimit->setWaitOnLimit(true);
```

### Metodos de Monitoreo

#### getRemaining()

```php
public function getRemaining(string $key): int
```

Obtiene solicitudes restantes para una clave.

```php
$remaining = $rateLimit->getRemaining('user-123');
echo "Solicitudes restantes: {$remaining}";
```

#### getAllCounts()

```php
public function getAllCounts(): array
```

Obtiene contadores de todas las claves.

```php
$counts = $rateLimit->getAllCounts();
// ['openai:gpt-4' => 45, 'anthropic:claude-3' => 12]
```

### Metodos de Gestion

#### reset()

```php
public function reset(string $key): self
```

Reinicia el rate limit para una clave especifica.

```php
$rateLimit->reset('user-123');
```

#### resetAll()

```php
public function resetAll(): self
```

Reinicia todos los rate limits.

### Metodos de Inspeccion

```php
public function getMaxRequests(): int
public function getWindowSeconds(): int
```

### Clave por Defecto

Por defecto, la clave se genera combinando provider y modelo:

```php
// Formato: {provider}:{model}
// Ejemplo: "openai:gpt-4"
```

---

## LoggingMiddleware

**Ubicacion:** `src/Middleware/LoggingMiddleware.php`

Middleware para logging de solicitudes y respuestas compatible con PSR-3.

### Constructor

```php
public function __construct(
    LoggerInterface $logger,
    string $requestLevel = LogLevel::DEBUG,
    string $responseLevel = LogLevel::DEBUG,
    string $errorLevel = LogLevel::ERROR,
    bool $logContent = true,
    array $sensitiveKeys = ['api_key', 'apiKey', 'authorization', 'password', 'secret', 'token']
)
```

| Parametro | Tipo | Default | Descripcion |
|-----------|------|---------|-------------|
| `$logger` | `LoggerInterface` | - | Logger PSR-3 |
| `$requestLevel` | `string` | `DEBUG` | Nivel para requests |
| `$responseLevel` | `string` | `DEBUG` | Nivel para responses |
| `$errorLevel` | `string` | `ERROR` | Nivel para errores |
| `$logContent` | `bool` | `true` | Si loggear contenido |
| `$sensitiveKeys` | `array` | `[...]` | Claves a sanitizar |

### Metodos de Configuracion

#### setLogContent()

```php
public function setLogContent(bool $logContent): self
```

Activa/desactiva el logging de contenido.

```php
// Solo metadata, sin contenido de mensajes
$logging->setLogContent(false);
```

#### addSensitiveKey()

```php
public function addSensitiveKey(string $key): self
```

Agrega una clave sensible para sanitizar.

```php
$logging->addSensitiveKey('custom_secret');
```

### Estructura de Logs

#### Log de Request

```php
[
    'request_id' => 'a1b2c3d4e5f6g7h8',
    'provider' => 'openai',
    'model' => 'gpt-4',
    'message_count' => 3,
    'has_tools' => true,
    'options' => [...] // sanitizado
]
```

#### Log de Response

```php
[
    'request_id' => 'a1b2c3d4e5f6g7h8',
    'duration_ms' => 1234.56,
    'model' => 'gpt-4',
    'finish_reason' => 'stop',
    'has_tool_calls' => true,
    'tool_call_count' => 2,
    'usage' => [
        'prompt_tokens' => 150,
        'completion_tokens' => 200,
        'total_tokens' => 350
    ],
    'content_length' => 456
]
```

#### Log de Error

```php
[
    'request_id' => 'a1b2c3d4e5f6g7h8',
    'duration_ms' => 5678.90,
    'error_class' => 'RateLimitException',
    'error_message' => 'Rate limit exceeded',
    'error_code' => 429
]
```

### Sanitizacion

Los valores de claves sensibles se reemplazan por `***REDACTED***`:

```php
// Input
['api_key' => 'sk-secret-key', 'model' => 'gpt-4']

// Output en log
['api_key' => '***REDACTED***', 'model' => 'gpt-4']
```

### Ejemplo con Monolog

```php
use Monolog\Logger;
use Monolog\Handler\StreamHandler;
use AgentPHP\Middleware\LoggingMiddleware;

$logger = new Logger('agentphp');
$logger->pushHandler(new StreamHandler('agent.log', Logger::DEBUG));

$logging = new LoggingMiddleware(
    logger: $logger,
    requestLevel: 'info',
    responseLevel: 'info',
    logContent: false  // Solo metadata
);
```

---

## CacheMiddleware

**Ubicacion:** `src/Middleware/CacheMiddleware.php`

Middleware para cachear respuestas y evitar llamadas API redundantes.

### Constructor

```php
public function __construct(
    ?CacheInterface $cache = null,
    int $ttl = 3600,
    string $prefix = 'agentphp:'
)
```

| Parametro | Tipo | Default | Descripcion |
|-----------|------|---------|-------------|
| `$cache` | `CacheInterface\|null` | `null` | Cache PSR-16 (usa memoria si null) |
| `$ttl` | `int` | `3600` | TTL en segundos |
| `$prefix` | `string` | `'agentphp:'` | Prefijo para claves |

### Metodos Factory

#### memory()

```php
public static function memory(int $ttl = 3600): self
```

Crea middleware con cache en memoria.

```php
$cache = CacheMiddleware::memory(600); // 10 minutos
```

### Metodos de Configuracion

#### setKeyGenerator()

```php
public function setKeyGenerator(callable $generator): self
```

Establece generador de claves personalizado.

```php
$cache->setKeyGenerator(function ($request) {
    // Cache solo por el ultimo mensaje
    $messages = $request->getMessages();
    $lastMessage = end($messages);
    return md5($lastMessage['content']);
});
```

#### setTtl()

```php
public function setTtl(int $ttl): self
```

Establece el TTL.

```php
$cache->setTtl(7200); // 2 horas
```

#### enable() / disable()

```php
public function enable(): self
public function disable(): self
```

Activa/desactiva el cache.

```php
// Deshabilitar temporalmente
$cache->disable();

// Procesar sin cache...

$cache->enable();
```

### Metodos de Gestion

#### clear()

```php
public function clear(): self
```

Limpia todo el cache.

```php
$cache->clear();
```

#### isEnabled()

```php
public function isEnabled(): bool
```

Verifica si el cache esta habilitado.

### Metodos de Estadisticas

#### getStats()

```php
public function getStats(): array
```

Obtiene estadisticas del cache.

```php
$stats = $cache->getStats();
// [
//     'hits' => 150,
//     'misses' => 50,
//     'total' => 200,
//     'hit_rate' => 0.75
// ]
```

#### resetStats()

```php
public function resetStats(): self
```

Reinicia las estadisticas.

### Control de Cache

El middleware respeta opciones especiales:

```php
// Evitar cache para esta solicitud
$request->setOption('no_cache', true);

// Cachear incluso con herramientas (no recomendado)
$request->setOption('cache_tools', true);
```

### Reglas de Cache

**No se cachean:**
- Respuestas incompletas
- Respuestas con tool calls
- Solicitudes con herramientas (por defecto)

**Si se cachean:**
- Respuestas completas
- Solicitudes sin herramientas
- Respuestas de texto puro

---

## TimeoutMiddleware

**Ubicacion:** `src/Middleware/TimeoutMiddleware.php`

Middleware para forzar timeouts en solicitudes.

### Constructor

```php
public function __construct(int $timeoutSeconds = 30)
```

| Parametro | Tipo | Default | Descripcion |
|-----------|------|---------|-------------|
| `$timeoutSeconds` | `int` | `30` | Timeout en segundos |

### Metodos Factory

#### seconds()

```php
public static function seconds(int $seconds): self
```

Crea middleware con timeout en segundos.

```php
$timeout = TimeoutMiddleware::seconds(60);
```

#### minutes()

```php
public static function minutes(int $minutes): self
```

Crea middleware con timeout en minutos.

```php
$timeout = TimeoutMiddleware::minutes(5);
```

### Metodos de Configuracion

#### onTimeout()

```php
public function onTimeout(callable $callback): self
```

Establece callback para eventos de timeout.

```php
$timeout->onTimeout(function ($request, $elapsed) {
    error_log("Timeout: {$elapsed}s en {$request->getProvider()}");
});
```

#### setTimeoutSeconds()

```php
public function setTimeoutSeconds(int $seconds): self
```

Modifica el timeout.

```php
$timeout->setTimeoutSeconds(120);
```

### Metodos de Inspeccion

```php
public function getTimeoutSeconds(): int
```

### Implementacion

El middleware usa `pcntl_alarm()` en sistemas Unix para interrumpir operaciones:

```php
// Unix: usa senales SIGALRM
// Windows: verifica tiempo despues de la operacion
```

### Excepcion Lanzada

```php
TimeoutException::class
// Codigo: TimeoutException::CODE_REQUEST
// Contexto: timeout, elapsed, provider, model
```

---

## Comparacion de Middlewares

| Middleware | Proposito | Configuracion Clave | Uso Tipico |
|------------|-----------|---------------------|------------|
| **RetryMiddleware** | Reintentos automaticos | maxRetries, backoff | Siempre |
| **RateLimitMiddleware** | Limitar tasa | maxRequests/window | Produccion |
| **LoggingMiddleware** | Observabilidad | logger, levels | Desarrollo/Prod |
| **CacheMiddleware** | Evitar llamadas | ttl, cache backend | Desarrollo/Demo |
| **TimeoutMiddleware** | Proteccion tiempo | timeoutSeconds | Produccion |

### Orden Recomendado

```php
Pipeline::create()
    ->pipe(new LoggingMiddleware($logger))    // 1. Logging primero
    ->pipe(new TimeoutMiddleware(30))          // 2. Timeout
    ->pipe(new RateLimitMiddleware(100, 60))   // 3. Rate limit
    ->pipe(new RetryMiddleware(3))             // 4. Retry
    ->pipe(new CacheMiddleware())              // 5. Cache ultimo
    ->then($handler);
```

**Razonamiento:**
1. **Logging** - Captura toda la informacion del request
2. **Timeout** - Proteccion de tiempo global
3. **RateLimit** - Previene exceso de solicitudes
4. **Retry** - Reintenta errores transitorios
5. **Cache** - Devuelve respuestas cacheadas antes de llamar al provider

---

## Ejemplos Completos

### Ejemplo 1: Pipeline Basico

```php
<?php

use AgentPHP\Middleware\Pipeline;
use AgentPHP\Middleware\LoggingMiddleware;
use AgentPHP\Middleware\RetryMiddleware;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;

// Configurar logger
$logger = new Logger('agent');
$logger->pushHandler(new StreamHandler('php://stdout'));

// Crear pipeline
$pipeline = Pipeline::create()
    ->pipe(new LoggingMiddleware($logger))
    ->pipe(RetryMiddleware::withDefaults(3))
    ->then(function ($request) use ($agent) {
        return $agent->process($request);
    });

// Ejecutar
$response = $pipeline->process($request);
```

### Ejemplo 2: Pipeline de Produccion

```php
<?php

use AgentPHP\Middleware\{
    Pipeline,
    LoggingMiddleware,
    RetryMiddleware,
    RateLimitMiddleware,
    TimeoutMiddleware
};

class ProductionMiddlewarePipeline
{
    public static function create(
        LoggerInterface $logger,
        int $rateLimit = 100,
        int $timeout = 60
    ): Pipeline {
        return Pipeline::create()
            // Logging con sanitizacion
            ->pipe(new LoggingMiddleware(
                logger: $logger,
                requestLevel: 'info',
                responseLevel: 'info',
                logContent: false
            ))
            // Timeout global
            ->pipe(TimeoutMiddleware::seconds($timeout))
            // Rate limiting
            ->pipe(RateLimitMiddleware::perMinute($rateLimit))
            // Reintentos con backoff
            ->pipe(new RetryMiddleware(
                maxRetries: 3,
                initialDelayMs: 1000,
                multiplier: 2.0,
                useJitter: true
            ));
    }
}

// Uso
$pipeline = ProductionMiddlewarePipeline::create($logger, 100, 60);
```

### Ejemplo 3: Cache con Redis

```php
<?php

use AgentPHP\Middleware\{Pipeline, CacheMiddleware};
use Symfony\Component\Cache\Psr16Cache;
use Symfony\Component\Cache\Adapter\RedisAdapter;

// Configurar Redis cache
$redis = RedisAdapter::createConnection('redis://localhost');
$adapter = new RedisAdapter($redis);
$psr16Cache = new Psr16Cache($adapter);

// Middleware con Redis
$cacheMiddleware = new CacheMiddleware(
    cache: $psr16Cache,
    ttl: 3600,
    prefix: 'llm:'
);

// Pipeline con cache persistente
$pipeline = Pipeline::create()
    ->pipe($cacheMiddleware)
    ->then($handler);

// Verificar estadisticas
$stats = $cacheMiddleware->getStats();
echo "Hit rate: " . ($stats['hit_rate'] * 100) . "%\n";
```

### Ejemplo 4: Rate Limit por Usuario

```php
<?php

use AgentPHP\Middleware\RateLimitMiddleware;

$rateLimit = RateLimitMiddleware::perMinute(20)
    ->setKeyGenerator(function ($request) {
        // Rate limit por usuario
        return 'user:' . ($request->getOption('user_id') ?? 'anonymous');
    })
    ->setWaitOnLimit(false);

// Monitoreo
$remaining = $rateLimit->getRemaining('user:123');
if ($remaining < 5) {
    echo "Advertencia: quedan solo {$remaining} solicitudes\n";
}
```

### Ejemplo 5: Retry con Notificaciones

```php
<?php

use AgentPHP\Middleware\RetryMiddleware;

$retry = new RetryMiddleware(
    maxRetries: 5,
    initialDelayMs: 500,
    multiplier: 2.0
);

$retry->onRetry(function ($request, $exception, $attempt, $delay) use ($alertService) {
    // Notificar en Slack si hay multiples reintentos
    if ($attempt >= 3) {
        $alertService->warning(
            "LLM API reintentos altos",
            [
                'attempt' => $attempt,
                'error' => $exception->getMessage(),
                'provider' => $request->getProvider()
            ]
        );
    }

    // Log local
    error_log(sprintf(
        "[Retry %d/%d] %s - esperando %dms",
        $attempt,
        5,
        $exception->getMessage(),
        $delay
    ));
});
```

### Ejemplo 6: Middleware Personalizado

```php
<?php

use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Core\Request;

class MetricsMiddleware implements MiddlewareInterface
{
    private MetricsCollector $metrics;

    public function __construct(MetricsCollector $metrics)
    {
        $this->metrics = $metrics;
    }

    public function process($request, callable $next)
    {
        $startTime = microtime(true);
        $provider = $request->getProvider();
        $model = $request->getModel();

        $this->metrics->increment("llm.requests.total", [
            'provider' => $provider,
            'model' => $model
        ]);

        try {
            $response = $next($request);

            $duration = microtime(true) - $startTime;

            $this->metrics->timing("llm.request.duration", $duration * 1000, [
                'provider' => $provider,
                'model' => $model
            ]);

            if ($response->getUsage()) {
                $this->metrics->gauge(
                    "llm.tokens.total",
                    $response->getUsage()->getTotalTokens(),
                    ['provider' => $provider]
                );
            }

            return $response;

        } catch (\Throwable $e) {
            $this->metrics->increment("llm.requests.errors", [
                'provider' => $provider,
                'error' => get_class($e)
            ]);

            throw $e;
        }
    }
}
```

### Ejemplo 7: Pipeline Condicional

```php
<?php

use AgentPHP\Middleware\Pipeline;

class ConditionalPipeline
{
    private Pipeline $pipeline;

    public function __construct(string $environment)
    {
        $this->pipeline = Pipeline::create();

        // Siempre agregar logging
        $this->pipeline->pipe(new LoggingMiddleware($this->getLogger()));

        // Solo en produccion
        if ($environment === 'production') {
            $this->pipeline
                ->pipe(new TimeoutMiddleware(30))
                ->pipe(new RateLimitMiddleware(100, 60))
                ->pipe(new RetryMiddleware(3));
        }

        // Solo en desarrollo
        if ($environment === 'development') {
            $this->pipeline->pipe(CacheMiddleware::memory(300));
        }
    }

    public function getPipeline(): Pipeline
    {
        return $this->pipeline;
    }
}
```

---

## Mejores Practicas

### 1. Orden de Middlewares

Siempre considera el orden de ejecucion. El ultimo middleware agregado es el mas cercano al handler core.

### 2. Logging de Produccion

```php
// Evitar loggear contenido sensible
$logging = new LoggingMiddleware($logger, logContent: false);
```

### 3. Rate Limiting Inteligente

```php
// Usar claves especificas para diferentes limites
$rateLimit->setKeyGenerator(function ($request) {
    $tier = $request->getOption('user_tier') ?? 'free';
    return $request->getProvider() . ':' . $tier;
});
```

### 4. Cache Selectivo

```php
// Solo cachear respuestas sin herramientas
// y para prompts especificos
$cache->setKeyGenerator(function ($request) {
    if ($request->hasTools()) {
        return 'nocache-' . uniqid(); // Nunca matcheara
    }
    return $request->getCacheKey();
});
```

### 5. Monitoreo de Estadisticas

```php
// Periodicamente revisar estadisticas
register_shutdown_function(function () use ($cache, $rateLimit) {
    $cacheStats = $cache->getStats();
    $rateCounts = $rateLimit->getAllCounts();

    // Enviar a sistema de metricas
    Metrics::gauge('cache.hit_rate', $cacheStats['hit_rate']);
});
```
