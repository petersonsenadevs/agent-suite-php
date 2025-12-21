# API de Excepciones

## Vision General

El sistema de excepciones del SDK proporciona una jerarquia de errores bien estructurada que permite manejar diferentes tipos de fallos de manera granular. Todas las excepciones extienden de `AgentException` y proporcionan contexto adicional para facilitar el debugging y logging.

## Jerarquia de Excepciones

```
AgentException (base)
├── ProviderException      (errores de providers LLM)
├── ToolException          (errores de herramientas)
├── ValidationException    (errores de validacion)
├── RateLimitException     (limites de tasa)
├── TimeoutException       (timeouts)
└── HumanApprovalException (aprobacion humana)
```

## Indice

1. [AgentException](#agentexception)
2. [ProviderException](#providerexception)
3. [ToolException](#toolexception)
4. [ValidationException](#validationexception)
5. [RateLimitException](#ratelimitexception)
6. [TimeoutException](#timeoutexception)
7. [HumanApprovalException](#humanapprovalexception)
8. [Manejo de Excepciones](#manejo-de-excepciones)
9. [Ejemplos Completos](#ejemplos-completos)

---

## AgentException

**Ubicacion:** `src/Exceptions/AgentException.php`

Clase base para todas las excepciones del SDK. Proporciona contexto adicional para debugging.

### Constantes

```php
const CODE_GENERIC = 1000;  // Codigo por defecto
```

### Constructor

```php
public function __construct(
    string $message = '',
    int $code = self::CODE_GENERIC,
    ?Throwable $previous = null,
    array $context = []
)
```

| Parametro | Tipo | Descripcion |
|-----------|------|-------------|
| `$message` | `string` | Mensaje de la excepcion |
| `$code` | `int` | Codigo de error |
| `$previous` | `Throwable\|null` | Excepcion anterior (encadenamiento) |
| `$context` | `array` | Datos de contexto adicional |

### Metodo Factory

#### withContext()

```php
public static function withContext(
    string $message,
    array $context = [],
    ?Throwable $previous = null
): self
```

Crea excepcion con contexto.

```php
throw AgentException::withContext(
    'Error procesando solicitud',
    ['request_id' => $requestId, 'user_id' => $userId]
);
```

### Metodos de Contexto

#### getContext()

```php
public function getContext(): array
```

Obtiene todos los datos de contexto.

```php
try {
    $agent->chat($message);
} catch (AgentException $e) {
    $context = $e->getContext();
    $this->logger->error($e->getMessage(), $context);
}
```

#### setContext()

```php
public function setContext(array $context): self
```

Establece datos de contexto.

#### addContext()

```php
public function addContext(string $key, $value): self
```

Agrega un valor de contexto.

```php
$exception->addContext('attempt', 3);
```

#### hasContext()

```php
public function hasContext(string $key): bool
```

Verifica si existe una clave de contexto.

#### getContextValue()

```php
public function getContextValue(string $key, $default = null)
```

Obtiene un valor especifico del contexto.

```php
$requestId = $e->getContextValue('request_id', 'unknown');
```

### Serializacion

#### toArray()

```php
public function toArray(): array
```

Convierte la excepcion a array para logging/serializacion.

```php
$error = $e->toArray();
// [
//     'type' => 'AgentPHP\Exceptions\AgentException',
//     'message' => 'Error message',
//     'code' => 1000,
//     'file' => '/path/to/file.php',
//     'line' => 42,
//     'context' => ['key' => 'value'],
//     'previous' => [
//         'type' => 'Exception',
//         'message' => 'Previous error',
//         'code' => 0
//     ]
// ]
```

---

## ProviderException

**Ubicacion:** `src/Exceptions/ProviderException.php`

Errores relacionados con providers LLM (OpenAI, Anthropic, Google).

### Constantes

```php
const CODE_PROVIDER = 2000;         // Error generico de provider
const CODE_AUTHENTICATION = 2001;   // Fallo de autenticacion
const CODE_INVALID_RESPONSE = 2002; // Respuesta invalida
const CODE_CONNECTION = 2003;       // Fallo de conexion
const CODE_UNSUPPORTED = 2004;      // Operacion no soportada
```

### Constructor

```php
public function __construct(
    string $message = '',
    int $code = self::CODE_PROVIDER,
    ?Throwable $previous = null,
    array $context = [],
    ?string $providerName = null,
    ?int $statusCode = null
)
```

| Parametro | Tipo | Descripcion |
|-----------|------|-------------|
| `$providerName` | `string\|null` | Nombre del provider |
| `$statusCode` | `int\|null` | Codigo HTTP de respuesta |

### Metodos Factory

#### authenticationFailed()

```php
public static function authenticationFailed(
    string $providerName,
    string $message = '',
    ?Throwable $previous = null
): self
```

Error de autenticacion.

```php
throw ProviderException::authenticationFailed(
    'openai',
    'API key invalida'
);
```

#### invalidResponse()

```php
public static function invalidResponse(
    string $providerName,
    string $message = '',
    array $response = [],
    ?Throwable $previous = null
): self
```

Respuesta invalida del provider.

```php
throw ProviderException::invalidResponse(
    'anthropic',
    'No se pudo parsear la respuesta',
    ['raw' => $rawResponse]
);
```

#### connectionFailed()

```php
public static function connectionFailed(
    string $providerName,
    string $message = '',
    ?Throwable $previous = null
): self
```

Error de conexion.

```php
throw ProviderException::connectionFailed(
    'google',
    'No se puede conectar al servidor',
    $curlException
);
```

#### unsupportedOperation()

```php
public static function unsupportedOperation(
    string $providerName,
    string $operation
): self
```

Operacion no soportada por el provider.

```php
throw ProviderException::unsupportedOperation(
    'openai',
    'vision'
);
```

### Metodos de Acceso

```php
public function getProviderName(): ?string
public function getStatusCode(): ?int
```

```php
try {
    $provider->chat($messages);
} catch (ProviderException $e) {
    if ($e->getStatusCode() === 401) {
        $this->refreshApiKey($e->getProviderName());
    }
}
```

---

## ToolException

**Ubicacion:** `src/Exceptions/ToolException.php`

Errores relacionados con herramientas (tools).

### Constantes

```php
const CODE_TOOL = 3000;              // Error generico de herramienta
const CODE_NOT_FOUND = 3001;         // Herramienta no encontrada
const CODE_EXECUTION = 3002;         // Fallo en ejecucion
const CODE_INVALID_PARAMETERS = 3003; // Parametros invalidos
const CODE_DUPLICATE = 3004;         // Registro duplicado
```

### Constructor

```php
public function __construct(
    string $message = '',
    int $code = self::CODE_TOOL,
    ?Throwable $previous = null,
    array $context = [],
    ?string $toolName = null
)
```

### Metodos Factory

#### notFound()

```php
public static function notFound(string $toolName): self
```

Herramienta no encontrada.

```php
throw ToolException::notFound('unknown_tool');
// Message: "Tool not found: unknown_tool"
```

#### executionFailed()

```php
public static function executionFailed(
    string $toolName,
    string $reason,
    ?Throwable $previous = null
): self
```

Fallo en ejecucion.

```php
throw ToolException::executionFailed(
    'file_write',
    'Permiso denegado',
    $ioException
);
```

#### invalidParameters()

```php
public static function invalidParameters(
    string $toolName,
    array $errors = []
): self
```

Parametros invalidos.

```php
throw ToolException::invalidParameters(
    'send_email',
    [
        'to' => ['Email invalido'],
        'subject' => ['Campo requerido']
    ]
);
```

#### duplicate()

```php
public static function duplicate(string $toolName): self
```

Herramienta ya registrada.

```php
throw ToolException::duplicate('my_tool');
// Message: "Tool already registered: my_tool"
```

### Metodos de Acceso

```php
public function getToolName(): ?string
```

```php
try {
    $executor->execute($toolCall);
} catch (ToolException $e) {
    $failedTool = $e->getToolName();
    $this->logger->error("Herramienta {$failedTool} fallo");
}
```

---

## ValidationException

**Ubicacion:** `src/Exceptions/ValidationException.php`

Errores de validacion de datos.

### Constantes

```php
const CODE_VALIDATION = 4000;    // Error generico de validacion
const CODE_REQUIRED = 4001;      // Campo requerido faltante
const CODE_INVALID_TYPE = 4002;  // Tipo invalido
const CODE_INVALID_FORMAT = 4003; // Formato invalido
const CODE_OUT_OF_RANGE = 4004;  // Valor fuera de rango
```

### Constructor

```php
public function __construct(
    string $message = '',
    int $code = self::CODE_VALIDATION,
    ?Throwable $previous = null,
    array $context = [],
    ?string $field = null,
    array $errors = []
)
```

| Parametro | Tipo | Descripcion |
|-----------|------|-------------|
| `$field` | `string\|null` | Campo que fallo validacion |
| `$errors` | `array` | Mapa de errores por campo |

### Metodos Factory

#### required()

```php
public static function required(string $field): self
```

Campo requerido faltante.

```php
throw ValidationException::required('api_key');
// Message: "Required field is missing: api_key"
```

#### invalidType()

```php
public static function invalidType(
    string $field,
    string $expected,
    string $actual
): self
```

Tipo de dato invalido.

```php
throw ValidationException::invalidType(
    'temperature',
    'float',
    'string'
);
// Message: "Invalid type for field 'temperature': expected float, got string"
```

#### invalidFormat()

```php
public static function invalidFormat(
    string $field,
    string $format
): self
```

Formato invalido.

```php
throw ValidationException::invalidFormat(
    'email',
    'email address'
);
// Message: "Invalid format for field 'email': expected email address"
```

#### outOfRange()

```php
public static function outOfRange(
    string $field,
    $value,
    $min = null,
    $max = null
): self
```

Valor fuera de rango.

```php
throw ValidationException::outOfRange(
    'temperature',
    2.5,
    0.0,
    2.0
);
// Message: "Value for field 'temperature' is out of range: 2.5 (expected 0 to 2)"
```

#### withErrors()

```php
public static function withErrors(array $errors): self
```

Multiples errores de validacion.

```php
throw ValidationException::withErrors([
    'name' => ['El campo es requerido', 'Minimo 3 caracteres'],
    'email' => ['Formato de email invalido'],
    'age' => ['Debe ser mayor de 18']
]);
// Message: "Validation failed for 3 field(s)"
```

### Metodos de Acceso

#### getField()

```php
public function getField(): ?string
```

Obtiene el campo que fallo.

#### getErrors()

```php
public function getErrors(): array
```

Obtiene todos los errores de validacion.

```php
try {
    $validator->validate($data);
} catch (ValidationException $e) {
    $errors = $e->getErrors();
    foreach ($errors as $field => $fieldErrors) {
        echo "{$field}:\n";
        foreach ($fieldErrors as $error) {
            echo "  - {$error}\n";
        }
    }
}
```

---

## RateLimitException

**Ubicacion:** `src/Exceptions/RateLimitException.php`

Errores de limites de tasa (rate limiting).

### Constantes

```php
const CODE_RATE_LIMIT = 5000;    // Error generico de rate limit
const CODE_PROVIDER_LIMIT = 5001; // Limite del provider
const CODE_APP_LIMIT = 5002;     // Limite de aplicacion
const CODE_TOKEN_LIMIT = 5003;   // Limite de tokens
```

### Constructor

```php
public function __construct(
    string $message = '',
    int $code = self::CODE_RATE_LIMIT,
    ?Throwable $previous = null,
    array $context = [],
    ?int $retryAfter = null,
    ?int $limit = null,
    ?int $current = null
)
```

| Parametro | Tipo | Descripcion |
|-----------|------|-------------|
| `$retryAfter` | `int\|null` | Segundos para reintentar |
| `$limit` | `int\|null` | Limite configurado |
| `$current` | `int\|null` | Uso actual |

### Metodos Factory

#### providerLimit()

```php
public static function providerLimit(
    string $providerName,
    ?int $retryAfter = null
): self
```

Rate limit del provider LLM.

```php
throw RateLimitException::providerLimit('openai', 30);
// Message: "Rate limit exceeded for provider: openai. Retry after 30 seconds."
```

#### appLimit()

```php
public static function appLimit(
    int $limit,
    int $current,
    ?int $retryAfter = null
): self
```

Rate limit de aplicacion.

```php
throw RateLimitException::appLimit(100, 105, 60);
// Message: "Application rate limit exceeded: 105/100 requests. Retry after 60 seconds."
```

#### tokenLimit()

```php
public static function tokenLimit(int $limit, int $tokens): self
```

Limite de tokens excedido.

```php
throw RateLimitException::tokenLimit(128000, 150000);
// Message: "Token limit exceeded: 150000 tokens requested, limit is 128000"
```

### Metodos de Acceso

```php
public function getRetryAfter(): ?int
public function getLimit(): ?int
public function getCurrent(): ?int
```

### Metodo de Decision

#### shouldRetry()

```php
public function shouldRetry(): bool
```

Indica si debe reintentarse la operacion.

```php
try {
    $provider->chat($messages);
} catch (RateLimitException $e) {
    if ($e->shouldRetry()) {
        sleep($e->getRetryAfter());
        // Reintentar
    }
}
```

---

## TimeoutException

**Ubicacion:** `src/Exceptions/TimeoutException.php`

Errores de timeout.

### Constantes

```php
const CODE_TIMEOUT = 6000;    // Error generico de timeout
const CODE_REQUEST = 6001;    // Timeout de request HTTP
const CODE_CONNECTION = 6002; // Timeout de conexion
const CODE_TOOL = 6003;       // Timeout de ejecucion de herramienta
const CODE_APPROVAL = 6004;   // Timeout de aprobacion humana
```

### Constructor

```php
public function __construct(
    string $message = '',
    int $code = self::CODE_TIMEOUT,
    ?Throwable $previous = null,
    array $context = [],
    ?int $timeout = null,
    ?string $operation = null
)
```

| Parametro | Tipo | Descripcion |
|-----------|------|-------------|
| `$timeout` | `int\|null` | Duracion del timeout en segundos |
| `$operation` | `string\|null` | Operacion que expiro |

### Metodos Factory

#### requestTimeout()

```php
public static function requestTimeout(
    int $timeout,
    ?string $endpoint = null,
    ?Throwable $previous = null
): self
```

Timeout de request HTTP.

```php
throw TimeoutException::requestTimeout(
    30,
    'https://api.openai.com/v1/chat/completions'
);
// Message: "Request timed out after 30 seconds for endpoint: https://..."
```

#### connectionTimeout()

```php
public static function connectionTimeout(
    int $timeout,
    ?string $host = null,
    ?Throwable $previous = null
): self
```

Timeout de conexion.

```php
throw TimeoutException::connectionTimeout(10, 'api.anthropic.com');
// Message: "Connection timed out after 10 seconds for host: api.anthropic.com"
```

#### toolTimeout()

```php
public static function toolTimeout(
    string $toolName,
    int $timeout,
    ?Throwable $previous = null
): self
```

Timeout de ejecucion de herramienta.

```php
throw TimeoutException::toolTimeout('long_running_task', 60);
// Message: "Tool 'long_running_task' execution timed out after 60 seconds"
```

#### approvalTimeout()

```php
public static function approvalTimeout(
    string $requestId,
    int $timeout
): self
```

Timeout de aprobacion humana.

```php
throw TimeoutException::approvalTimeout('apr_abc123', 300);
// Message: "Approval request 'apr_abc123' timed out after 300 seconds"
```

### Metodos de Acceso

```php
public function getTimeout(): ?int
public function getOperation(): ?string
```

```php
try {
    $response = $agent->chat($message);
} catch (TimeoutException $e) {
    echo "Operacion '{$e->getOperation()}' expiro despues de {$e->getTimeout()}s\n";
}
```

---

## HumanApprovalException

**Ubicacion:** `src/Exceptions/HumanApprovalException.php`

Errores relacionados con aprobacion humana.

### Constantes

```php
const CODE_APPROVAL = 7000;  // Error generico de aprobacion
const CODE_REQUIRED = 7001;  // Aprobacion requerida
const CODE_REJECTED = 7002;  // Aprobacion rechazada
const CODE_PENDING = 7003;   // Aprobacion pendiente
const CODE_EXPIRED = 7004;   // Aprobacion expirada
```

### Constructor

```php
public function __construct(
    string $message = '',
    int $code = self::CODE_APPROVAL,
    ?Throwable $previous = null,
    array $context = [],
    ?string $requestId = null,
    ?string $toolName = null,
    ?string $rejectionReason = null
)
```

| Parametro | Tipo | Descripcion |
|-----------|------|-------------|
| `$requestId` | `string\|null` | ID de la solicitud de aprobacion |
| `$toolName` | `string\|null` | Nombre de la herramienta |
| `$rejectionReason` | `string\|null` | Razon del rechazo |

### Metodos Factory

#### required()

```php
public static function required(
    string $requestId,
    string $toolName,
    array $arguments = []
): self
```

Aprobacion requerida (pausa la ejecucion).

```php
throw HumanApprovalException::required(
    'apr_abc123',
    'delete_file',
    ['path' => '/etc/passwd']
);
// Message: "Human approval required for tool: delete_file"
```

#### rejected()

```php
public static function rejected(
    string $requestId,
    string $toolName,
    ?string $reason = null
): self
```

Aprobacion rechazada.

```php
throw HumanApprovalException::rejected(
    'apr_abc123',
    'send_email',
    'Destinatario no autorizado'
);
// Message: "Human approval rejected for tool: send_email. Reason: Destinatario no autorizado"
```

#### pending()

```php
public static function pending(
    string $requestId,
    string $toolName
): self
```

Aprobacion pendiente (modo no bloqueante).

```php
throw HumanApprovalException::pending('apr_abc123', 'execute_code');
// Message: "Approval pending for tool: execute_code"
```

#### expired()

```php
public static function expired(
    string $requestId,
    string $toolName,
    int $timeout
): self
```

Aprobacion expirada.

```php
throw HumanApprovalException::expired('apr_abc123', 'deploy', 300);
// Message: "Approval request expired for tool: deploy after 300 seconds"
```

### Metodos de Acceso

```php
public function getRequestId(): ?string
public function getToolName(): ?string
public function getRejectionReason(): ?string
```

### Metodos de Estado

#### wasRejected()

```php
public function wasRejected(): bool
```

Verifica si fue rechazada.

#### isPending()

```php
public function isPending(): bool
```

Verifica si esta pendiente.

```php
try {
    $agent->chat($message);
} catch (HumanApprovalException $e) {
    if ($e->isPending()) {
        // Guardar estado para reanudar despues
        $this->saveState($e->getRequestId());
    } elseif ($e->wasRejected()) {
        // Notificar al usuario
        echo "Operacion rechazada: {$e->getRejectionReason()}\n";
    }
}
```

---

## Manejo de Excepciones

### Patron Basico

```php
try {
    $response = $agent->chat($message);
} catch (RateLimitException $e) {
    // Manejar rate limiting
    if ($e->shouldRetry()) {
        sleep($e->getRetryAfter());
        return $this->retry($message);
    }
} catch (TimeoutException $e) {
    // Manejar timeout
    $this->logger->warning("Timeout en {$e->getOperation()}");
} catch (ProviderException $e) {
    // Manejar errores del provider
    if ($e->getCode() === ProviderException::CODE_AUTHENTICATION) {
        $this->refreshCredentials($e->getProviderName());
    }
} catch (ValidationException $e) {
    // Manejar errores de validacion
    foreach ($e->getErrors() as $field => $errors) {
        echo "{$field}: " . implode(', ', $errors) . "\n";
    }
} catch (HumanApprovalException $e) {
    // Manejar aprobacion humana
    if ($e->isPending()) {
        return $this->waitForApproval($e->getRequestId());
    }
} catch (ToolException $e) {
    // Manejar errores de herramientas
    $this->logger->error("Tool {$e->getToolName()} failed");
} catch (AgentException $e) {
    // Catch-all para otras excepciones del SDK
    $this->logger->error($e->getMessage(), $e->getContext());
}
```

### Middleware de Manejo de Errores

```php
<?php

use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Exceptions\{
    AgentException,
    RateLimitException,
    ProviderException,
    TimeoutException
};

class ErrorHandlerMiddleware implements MiddlewareInterface
{
    private LoggerInterface $logger;
    private MetricsCollector $metrics;

    public function process($request, callable $next)
    {
        try {
            return $next($request);
        } catch (RateLimitException $e) {
            $this->metrics->increment('errors.rate_limit');
            $this->logger->warning('Rate limit', $e->toArray());

            if ($e->shouldRetry()) {
                // Podriar reintentar aqui
            }

            throw $e;
        } catch (ProviderException $e) {
            $this->metrics->increment('errors.provider', [
                'provider' => $e->getProviderName()
            ]);
            $this->logger->error('Provider error', $e->toArray());
            throw $e;
        } catch (TimeoutException $e) {
            $this->metrics->increment('errors.timeout', [
                'operation' => $e->getOperation()
            ]);
            $this->logger->warning('Timeout', $e->toArray());
            throw $e;
        } catch (AgentException $e) {
            $this->metrics->increment('errors.agent');
            $this->logger->error('Agent error', $e->toArray());
            throw $e;
        }
    }
}
```

---

## Ejemplos Completos

### Ejemplo 1: Handler de Errores Global

```php
<?php

use AgentPHP\Exceptions\{
    AgentException,
    ProviderException,
    ToolException,
    ValidationException,
    RateLimitException,
    TimeoutException,
    HumanApprovalException
};

class GlobalErrorHandler
{
    private LoggerInterface $logger;
    private NotificationService $notifier;
    private MetricsService $metrics;

    public function handle(AgentException $e): array
    {
        $errorData = $e->toArray();

        // Log de error
        $this->logger->error($e->getMessage(), $errorData);

        // Metricas
        $this->metrics->increment('agent.errors', [
            'type' => basename(str_replace('\\', '/', get_class($e)))
        ]);

        // Manejo especifico por tipo
        return match (true) {
            $e instanceof RateLimitException => $this->handleRateLimit($e),
            $e instanceof ProviderException => $this->handleProvider($e),
            $e instanceof ToolException => $this->handleTool($e),
            $e instanceof ValidationException => $this->handleValidation($e),
            $e instanceof TimeoutException => $this->handleTimeout($e),
            $e instanceof HumanApprovalException => $this->handleApproval($e),
            default => $this->handleGeneric($e)
        };
    }

    private function handleRateLimit(RateLimitException $e): array
    {
        return [
            'error' => 'rate_limit',
            'message' => 'Demasiadas solicitudes',
            'retry_after' => $e->getRetryAfter(),
            'should_retry' => $e->shouldRetry()
        ];
    }

    private function handleProvider(ProviderException $e): array
    {
        if ($e->getCode() === ProviderException::CODE_AUTHENTICATION) {
            $this->notifier->alertOps("Auth failure: {$e->getProviderName()}");
        }

        return [
            'error' => 'provider',
            'provider' => $e->getProviderName(),
            'status_code' => $e->getStatusCode()
        ];
    }

    private function handleTool(ToolException $e): array
    {
        return [
            'error' => 'tool',
            'tool' => $e->getToolName(),
            'recoverable' => $e->getCode() !== ToolException::CODE_NOT_FOUND
        ];
    }

    private function handleValidation(ValidationException $e): array
    {
        return [
            'error' => 'validation',
            'field' => $e->getField(),
            'errors' => $e->getErrors()
        ];
    }

    private function handleTimeout(TimeoutException $e): array
    {
        return [
            'error' => 'timeout',
            'operation' => $e->getOperation(),
            'duration' => $e->getTimeout()
        ];
    }

    private function handleApproval(HumanApprovalException $e): array
    {
        return [
            'error' => 'approval',
            'request_id' => $e->getRequestId(),
            'tool' => $e->getToolName(),
            'status' => $e->isPending() ? 'pending' : ($e->wasRejected() ? 'rejected' : 'required')
        ];
    }

    private function handleGeneric(AgentException $e): array
    {
        return [
            'error' => 'generic',
            'message' => $e->getMessage(),
            'code' => $e->getCode()
        ];
    }
}
```

### Ejemplo 2: Retry con Backoff

```php
<?php

use AgentPHP\Exceptions\{
    RateLimitException,
    TimeoutException,
    ProviderException
};

class RetryableOperation
{
    private int $maxRetries = 3;
    private int $baseDelay = 1000; // ms

    public function execute(callable $operation)
    {
        $lastException = null;

        for ($attempt = 1; $attempt <= $this->maxRetries; $attempt++) {
            try {
                return $operation();
            } catch (RateLimitException $e) {
                $lastException = $e;

                if (!$e->shouldRetry() || $attempt === $this->maxRetries) {
                    throw $e;
                }

                $delay = $e->getRetryAfter() * 1000; // ms
                $this->wait($delay);
            } catch (TimeoutException $e) {
                $lastException = $e;

                if ($attempt === $this->maxRetries) {
                    throw $e;
                }

                // Exponential backoff
                $delay = $this->baseDelay * pow(2, $attempt - 1);
                $this->wait($delay);
            } catch (ProviderException $e) {
                // Solo reintentar errores de conexion
                if ($e->getCode() !== ProviderException::CODE_CONNECTION) {
                    throw $e;
                }

                $lastException = $e;

                if ($attempt === $this->maxRetries) {
                    throw $e;
                }

                $delay = $this->baseDelay * pow(2, $attempt - 1);
                $this->wait($delay);
            }
        }

        throw $lastException;
    }

    private function wait(int $milliseconds): void
    {
        usleep($milliseconds * 1000);
    }
}

// Uso
$retry = new RetryableOperation();
$response = $retry->execute(fn() => $agent->chat($message));
```

### Ejemplo 3: Validacion de Inputs

```php
<?php

use AgentPHP\Exceptions\ValidationException;

class InputValidator
{
    public function validate(array $data): void
    {
        $errors = [];

        // Validar campos requeridos
        if (empty($data['message'])) {
            $errors['message'] = ['El campo mensaje es requerido'];
        }

        // Validar tipo
        if (isset($data['temperature'])) {
            if (!is_numeric($data['temperature'])) {
                $errors['temperature'] = ['Debe ser un numero'];
            } elseif ($data['temperature'] < 0 || $data['temperature'] > 2) {
                $errors['temperature'] = ['Debe estar entre 0 y 2'];
            }
        }

        // Validar formato
        if (isset($data['model'])) {
            if (!preg_match('/^[a-z0-9\-]+$/', $data['model'])) {
                $errors['model'] = ['Formato de modelo invalido'];
            }
        }

        // Lanzar si hay errores
        if (!empty($errors)) {
            throw ValidationException::withErrors($errors);
        }
    }
}

// Uso
try {
    $validator->validate($userInput);
    $agent->chat($userInput['message']);
} catch (ValidationException $e) {
    $response = [
        'success' => false,
        'errors' => $e->getErrors()
    ];
}
```

### Ejemplo 4: Logging Estructurado

```php
<?php

use AgentPHP\Exceptions\AgentException;
use Monolog\Logger;
use Monolog\Handler\JsonHandler;

class StructuredLogger
{
    private Logger $logger;

    public function __construct()
    {
        $this->logger = new Logger('agentphp');
        $this->logger->pushHandler(new JsonHandler('agent-errors.json'));
    }

    public function logException(AgentException $e): void
    {
        $data = $e->toArray();

        // Enriquecer con metadatos
        $data['timestamp'] = (new DateTime())->format(DateTime::ATOM);
        $data['environment'] = getenv('APP_ENV');
        $data['trace_id'] = $this->getTraceId();

        // Determinar nivel de log
        $level = $this->getLogLevel($e);

        $this->logger->log($level, $e->getMessage(), $data);
    }

    private function getLogLevel(AgentException $e): string
    {
        return match (true) {
            $e instanceof RateLimitException => 'warning',
            $e instanceof TimeoutException => 'warning',
            $e instanceof ValidationException => 'info',
            $e instanceof ProviderException => 'error',
            $e instanceof ToolException => 'error',
            $e instanceof HumanApprovalException => 'info',
            default => 'error'
        };
    }

    private function getTraceId(): string
    {
        return $_SERVER['HTTP_X_TRACE_ID'] ?? bin2hex(random_bytes(8));
    }
}
```

---

## Tabla de Codigos de Error

| Excepcion | Codigo | Descripcion |
|-----------|--------|-------------|
| `AgentException::CODE_GENERIC` | 1000 | Error generico |
| `ProviderException::CODE_PROVIDER` | 2000 | Error de provider |
| `ProviderException::CODE_AUTHENTICATION` | 2001 | Autenticacion fallida |
| `ProviderException::CODE_INVALID_RESPONSE` | 2002 | Respuesta invalida |
| `ProviderException::CODE_CONNECTION` | 2003 | Error de conexion |
| `ProviderException::CODE_UNSUPPORTED` | 2004 | Operacion no soportada |
| `ToolException::CODE_TOOL` | 3000 | Error de herramienta |
| `ToolException::CODE_NOT_FOUND` | 3001 | Herramienta no encontrada |
| `ToolException::CODE_EXECUTION` | 3002 | Ejecucion fallida |
| `ToolException::CODE_INVALID_PARAMETERS` | 3003 | Parametros invalidos |
| `ToolException::CODE_DUPLICATE` | 3004 | Registro duplicado |
| `ValidationException::CODE_VALIDATION` | 4000 | Error de validacion |
| `ValidationException::CODE_REQUIRED` | 4001 | Campo requerido |
| `ValidationException::CODE_INVALID_TYPE` | 4002 | Tipo invalido |
| `ValidationException::CODE_INVALID_FORMAT` | 4003 | Formato invalido |
| `ValidationException::CODE_OUT_OF_RANGE` | 4004 | Fuera de rango |
| `RateLimitException::CODE_RATE_LIMIT` | 5000 | Rate limit |
| `RateLimitException::CODE_PROVIDER_LIMIT` | 5001 | Limite de provider |
| `RateLimitException::CODE_APP_LIMIT` | 5002 | Limite de app |
| `RateLimitException::CODE_TOKEN_LIMIT` | 5003 | Limite de tokens |
| `TimeoutException::CODE_TIMEOUT` | 6000 | Timeout generico |
| `TimeoutException::CODE_REQUEST` | 6001 | Timeout de request |
| `TimeoutException::CODE_CONNECTION` | 6002 | Timeout de conexion |
| `TimeoutException::CODE_TOOL` | 6003 | Timeout de herramienta |
| `TimeoutException::CODE_APPROVAL` | 6004 | Timeout de aprobacion |
| `HumanApprovalException::CODE_APPROVAL` | 7000 | Aprobacion humana |
| `HumanApprovalException::CODE_REQUIRED` | 7001 | Aprobacion requerida |
| `HumanApprovalException::CODE_REJECTED` | 7002 | Aprobacion rechazada |
| `HumanApprovalException::CODE_PENDING` | 7003 | Aprobacion pendiente |
| `HumanApprovalException::CODE_EXPIRED` | 7004 | Aprobacion expirada |
