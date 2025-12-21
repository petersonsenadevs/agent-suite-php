# API de Human-in-the-Loop (HumanLoop)

## Vision General

El modulo HumanLoop proporciona un sistema completo para integrar aprobacion humana en flujos de agentes autonomos. Permite pausar la ejecucion de herramientas peligrosas o sensibles hasta que un humano las apruebe, implementando patrones de "human-in-the-loop" esenciales para sistemas de IA seguros.

## Indice

1. [HumanLoopInterface](#humanloopinterface)
2. [ApprovalRequest](#approvalrequest)
3. [ApprovalHandler](#approvalhandler)
4. [ApprovalPolicy](#approvalpolicy)
5. [ApprovalMiddleware](#approvalmiddleware)
6. [CallbackApprovalHandler](#callbackapprovalhandler)
7. [ApprovalStoreInterface](#approvalstoreinterface)
8. [InMemoryApprovalStore](#inmemoryapprovalstore)
9. [TimeoutHandler](#timeouthandler)
10. [Flujo de Aprobacion](#flujo-de-aprobacion)
11. [Ejemplos Completos](#ejemplos-completos)

---

## HumanLoopInterface

**Ubicacion:** `src/Contracts/HumanLoopInterface.php`

Interfaz base para todos los handlers de aprobacion humana.

### Firma

```php
interface HumanLoopInterface
{
    public function requestApproval($request): bool;
    public function onApproval(callable $callback): void;
    public function onRejection(callable $callback): void;
    public function setTimeout(int $seconds): void;
}
```

### Metodo requestApproval()

```php
public function requestApproval($request): bool
```

Solicita aprobacion humana para una operacion.

**Parametros:**

| Parametro | Tipo | Descripcion |
|-----------|------|-------------|
| `$request` | `ApprovalRequest` | Objeto de solicitud de aprobacion |

**Retorna:** `bool` - `true` si aprobado, `false` si rechazado

**Excepciones:**
- `TimeoutException` - Si la aprobacion expira
- `HumanApprovalException` - Si el proceso de aprobacion falla

### Metodo onApproval()

```php
public function onApproval(callable $callback): void
```

Registra callback para eventos de aprobacion.

```php
$handler->onApproval(function (ApprovalRequest $request) {
    $this->logger->info('Aprobado', ['request' => $request]);
});
```

### Metodo onRejection()

```php
public function onRejection(callable $callback): void
```

Registra callback para eventos de rechazo.

```php
$handler->onRejection(function (ApprovalRequest $request, ?string $reason) {
    $this->logger->warning('Rechazado', [
        'request' => $request,
        'reason' => $reason
    ]);
});
```

### Metodo setTimeout()

```php
public function setTimeout(int $seconds): void
```

Establece el timeout para solicitudes de aprobacion.

---

## ApprovalRequest

**Ubicacion:** `src/HumanLoop/ApprovalRequest.php`

Value object que encapsula toda la informacion necesaria para una solicitud de aprobacion.

### Constantes de Tipo

```php
const TYPE_TOOL_EXECUTION = 'tool_execution';  // Ejecucion de herramienta
const TYPE_MESSAGE_SEND = 'message_send';      // Envio de mensaje
const TYPE_DATA_ACCESS = 'data_access';        // Acceso a datos
const TYPE_EXTERNAL_API = 'external_api';      // Llamada a API externa
const TYPE_CUSTOM = 'custom';                  // Personalizado
```

### Constantes de Estado

```php
const STATUS_PENDING = 'pending';    // Pendiente
const STATUS_APPROVED = 'approved';  // Aprobado
const STATUS_REJECTED = 'rejected';  // Rechazado
const STATUS_TIMEOUT = 'timeout';    // Expirado
```

### Constructor

```php
public function __construct(
    string $id,
    string $type,
    string $description,
    ?ToolCall $toolCall = null,
    ?Message $context = null,
    array $metadata = [],
    int $timeout = 300
)
```

| Parametro | Tipo | Descripcion |
|-----------|------|-------------|
| `$id` | `string` | Identificador unico |
| `$type` | `string` | Tipo de solicitud |
| `$description` | `string` | Descripcion de la solicitud |
| `$toolCall` | `ToolCall\|null` | Llamada a herramienta (si aplica) |
| `$context` | `Message\|null` | Mensaje de contexto |
| `$metadata` | `array` | Metadata adicional |
| `$timeout` | `int` | Timeout en segundos |

### Metodos Factory

#### forToolExecution()

```php
public static function forToolExecution(
    ToolCall $toolCall,
    ?Message $context = null,
    int $timeout = 300,
    array $metadata = []
): self
```

Crea solicitud para ejecucion de herramienta.

```php
$request = ApprovalRequest::forToolExecution(
    $toolCall,
    $contextMessage,
    timeout: 60,
    metadata: ['priority' => 'high']
);
```

#### forMessageSend()

```php
public static function forMessageSend(
    Message $message,
    int $timeout = 300,
    array $metadata = []
): self
```

Crea solicitud para envio de mensaje.

```php
$request = ApprovalRequest::forMessageSend(
    $outgoingMessage,
    timeout: 120
);
```

#### custom()

```php
public static function custom(
    string $description,
    array $metadata = [],
    int $timeout = 300,
    ?Message $context = null
): self
```

Crea solicitud personalizada.

```php
$request = ApprovalRequest::custom(
    'Aprobar transferencia de $5000',
    ['amount' => 5000, 'recipient' => 'user@email.com'],
    timeout: 180
);
```

#### fromArray()

```php
public static function fromArray(array $data): self
```

Reconstruye desde array (para persistencia).

### Metodos de Estado

#### isPending()

```php
public function isPending(): bool
```

Verifica si la solicitud esta pendiente.

#### isApproved()

```php
public function isApproved(): bool
```

Verifica si fue aprobada.

#### isRejected()

```php
public function isRejected(): bool
```

Verifica si fue rechazada.

#### isTimedOut()

```php
public function isTimedOut(): bool
```

Verifica si expiro.

#### isExpired()

```php
public function isExpired(): bool
```

Verifica si el tiempo de espera ha pasado.

```php
$expiresAt = $createdAt->getTimestamp() + $timeout;
return time() > $expiresAt;
```

### Metodos de Tiempo

#### getRemainingTime()

```php
public function getRemainingTime(): int
```

Obtiene segundos restantes antes de expirar.

```php
$remaining = $request->getRemainingTime();
echo "Quedan {$remaining} segundos";
```

#### getExpiresAt()

```php
public function getExpiresAt(): DateTimeImmutable
```

Obtiene fecha/hora de expiracion.

### Metodos Inmutables

#### approve()

```php
public function approve(): self
```

Crea copia con estado aprobado.

```php
$approved = $request->approve();
// $request->getStatus() === 'pending'
// $approved->getStatus() === 'approved'
```

#### reject()

```php
public function reject(): self
```

Crea copia con estado rechazado.

#### timeout()

```php
public function timeout(): self
```

Crea copia con estado timeout.

#### withMetadata()

```php
public function withMetadata(array $metadata): self
```

Crea copia con metadata adicional.

```php
$updated = $request->withMetadata([
    'rejected_by' => 'admin@company.com',
    'rejection_reason' => 'Monto excesivo'
]);
```

### Metodos de Acceso

```php
public function getId(): string
public function getType(): string
public function getDescription(): string
public function getToolCall(): ?ToolCall
public function hasToolCall(): bool
public function getContext(): ?Message
public function hasContext(): bool
public function getMetadata(): array
public function getMetadataValue(string $key, $default = null)
public function getTimeout(): int
public function getCreatedAt(): DateTimeImmutable
public function getStatus(): string
```

### Serializacion

```php
public function toArray(): array
public function jsonSerialize(): array
```

```php
$data = $request->toArray();
// [
//     'id' => 'apr_a1b2c3_1703088000',
//     'type' => 'tool_execution',
//     'description' => 'Approval required to execute tool: delete_file',
//     'status' => 'pending',
//     'timeout' => 300,
//     'created_at' => '2024-12-20T15:00:00+00:00',
//     'expires_at' => '2024-12-20T15:05:00+00:00',
//     'tool_call' => [...],
//     'metadata' => [...]
// ]
```

---

## ApprovalHandler

**Ubicacion:** `src/HumanLoop/ApprovalHandler.php`

Implementacion principal del handler de aprobaciones.

### Constructor

```php
public function __construct(
    ?ApprovalStoreInterface $store = null,
    int $timeout = 300
)
```

| Parametro | Tipo | Descripcion |
|-----------|------|-------------|
| `$store` | `ApprovalStoreInterface\|null` | Backend de almacenamiento |
| `$timeout` | `int` | Timeout por defecto en segundos |

### Metodos Factory

#### create()

```php
public static function create(int $timeout = 300): self
```

Crea handler con almacenamiento en memoria.

```php
$handler = ApprovalHandler::create(60);
```

#### autoApprove()

```php
public static function autoApprove(): self
```

Crea handler que aprueba automaticamente (para testing).

```php
$handler = ApprovalHandler::autoApprove();
// Todas las solicitudes se aprueban inmediatamente
```

#### autoReject()

```php
public static function autoReject(): self
```

Crea handler que rechaza automaticamente (para testing).

```php
$handler = ApprovalHandler::autoReject();
// Todas las solicitudes se rechazan inmediatamente
```

### Metodos de Aprobacion

#### approve()

```php
public function approve(string $requestId): ?ApprovalRequest
```

Aprueba una solicitud pendiente por ID.

```php
$approved = $handler->approve('apr_a1b2c3_1703088000');
if ($approved !== null) {
    echo "Solicitud aprobada";
}
```

#### reject()

```php
public function reject(string $requestId, ?string $reason = null): ?ApprovalRequest
```

Rechaza una solicitud pendiente por ID.

```php
$rejected = $handler->reject(
    'apr_a1b2c3_1703088000',
    'Operacion no autorizada'
);
```

### Metodos de Configuracion

#### setApprovalResolver()

```php
public function setApprovalResolver(callable $resolver): self
```

Establece un resolver personalizado.

```php
$handler->setApprovalResolver(function (ApprovalRequest $request) {
    // Logica personalizada de aprobacion
    if ($request->getType() === ApprovalRequest::TYPE_DATA_ACCESS) {
        return true; // Auto-aprobar acceso a datos
    }
    return null; // Continuar esperando
});
```

**Valores de retorno del resolver:**
- `true` - Aprobar
- `false` - Rechazar
- `null` - Continuar esperando

#### setTimeout()

```php
public function setTimeout(int $seconds): void
```

Establece el timeout por defecto.

#### setStore()

```php
public function setStore(ApprovalStoreInterface $store): self
```

Establece el backend de almacenamiento.

### Metodos de Callbacks

```php
public function onApproval(callable $callback): void
public function onRejection(callable $callback): void
public function onTimeout(callable $callback): void
```

### Metodos de Consulta

#### getPendingRequests()

```php
public function getPendingRequests(): array
```

Obtiene todas las solicitudes pendientes.

```php
$pending = $handler->getPendingRequests();
foreach ($pending as $request) {
    echo "{$request->getId()}: {$request->getDescription()}\n";
    echo "Expira en: {$request->getRemainingTime()}s\n";
}
```

#### getPendingRequest()

```php
public function getPendingRequest(string $requestId): ?ApprovalRequest
```

Obtiene una solicitud pendiente especifica.

#### hasPendingRequest()

```php
public function hasPendingRequest(string $requestId): bool
```

Verifica si existe una solicitud pendiente.

#### getPendingCount()

```php
public function getPendingCount(): int
```

Obtiene cantidad de solicitudes pendientes.

### Metodos de Gestion

#### processExpired()

```php
public function processExpired(): int
```

Procesa solicitudes expiradas.

```php
// Ejecutar periodicamente
$expired = $handler->processExpired();
echo "Procesadas {$expired} solicitudes expiradas";
```

#### clearPending()

```php
public function clearPending(): self
```

Elimina todas las solicitudes pendientes.

---

## ApprovalPolicy

**Ubicacion:** `src/HumanLoop/ApprovalPolicy.php`

Define politicas para determinar que operaciones requieren aprobacion.

### Constantes de Modo

```php
const MODE_ALLOWLIST = 'allowlist';  // Solo herramientas en lista no requieren aprobacion
const MODE_BLOCKLIST = 'blocklist';  // Solo herramientas en lista requieren aprobacion
const MODE_ALL = 'all';              // Todo requiere aprobacion
const MODE_NONE = 'none';            // Nada requiere aprobacion
```

### Constructor

```php
public function __construct(string $mode = self::MODE_BLOCKLIST)
```

### Metodos Factory

#### requireAll()

```php
public static function requireAll(): self
```

Todas las operaciones requieren aprobacion.

```php
$policy = ApprovalPolicy::requireAll();
```

#### requireNone()

```php
public static function requireNone(): self
```

Ninguna operacion requiere aprobacion.

```php
$policy = ApprovalPolicy::requireNone();
```

#### blocklist()

```php
public static function blocklist(array $tools): self
```

Solo las herramientas especificadas requieren aprobacion.

```php
$policy = ApprovalPolicy::blocklist([
    'delete_file',
    'send_email',
    'execute_code'
]);
```

#### allowlist()

```php
public static function allowlist(array $tools): self
```

Solo las herramientas especificadas NO requieren aprobacion.

```php
$policy = ApprovalPolicy::allowlist([
    'read_file',
    'search',
    'get_time'
]);
```

### Metodo Principal

#### requiresApproval()

```php
public function requiresApproval(ToolCall $toolCall): bool
```

Determina si una llamada a herramienta requiere aprobacion.

```php
if ($policy->requiresApproval($toolCall)) {
    $handler->requestApproval($request);
}
```

#### requiresApprovalForTool()

```php
public function requiresApprovalForTool(string $toolName, array $arguments = []): bool
```

Verifica por nombre de herramienta.

```php
if ($policy->requiresApprovalForTool('delete_file', ['path' => '/etc/passwd'])) {
    // Requiere aprobacion
}
```

### Metodos de Blocklist

#### block()

```php
public function block(string $toolName): self
```

Agrega herramienta a blocklist.

```php
$policy->block('dangerous_tool');
```

#### blockMany()

```php
public function blockMany(array $toolNames): self
```

Agrega multiples herramientas.

```php
$policy->blockMany(['tool1', 'tool2', 'tool3']);
```

#### unblock()

```php
public function unblock(string $toolName): self
```

Remueve de blocklist.

### Metodos de Allowlist

```php
public function allow(string $toolName): self
public function allowMany(array $toolNames): self
public function disallow(string $toolName): self
```

### Reglas Personalizadas

#### addRule()

```php
public function addRule(callable $rule): self
```

Agrega regla personalizada.

```php
$policy->addRule(function (ToolCall $toolCall) {
    // Requerir aprobacion si argumentos contienen rutas sensibles
    $args = $toolCall->getArguments();

    if (isset($args['path']) && str_starts_with($args['path'], '/etc/')) {
        return true; // Requiere aprobacion
    }

    if (isset($args['amount']) && $args['amount'] > 1000) {
        return true; // Requiere aprobacion para montos altos
    }

    return null; // Continuar con logica normal
});
```

**Valores de retorno de regla:**
- `true` - Requiere aprobacion
- `false` - No requiere aprobacion
- `null` - Continuar con siguiente regla/modo

#### setCustomChecker()

```php
public function setCustomChecker(callable $checker): self
```

Reemplaza toda la logica con checker personalizado.

```php
$policy->setCustomChecker(function (ToolCall $toolCall) {
    return $this->aclService->requiresApproval(
        $toolCall->getName(),
        $this->currentUser
    );
});
```

### Timeouts por Herramienta

#### setToolTimeout()

```php
public function setToolTimeout(string $toolName, int $seconds): self
```

Establece timeout especifico para una herramienta.

```php
$policy->setToolTimeout('send_email', 60);  // 1 minuto
$policy->setToolTimeout('deploy', 600);     // 10 minutos
```

#### getTimeoutForTool()

```php
public function getTimeoutForTool(string $toolName): int
```

Obtiene timeout para herramienta.

### Patrones Wildcard

La policy soporta wildcards en nombres de herramientas:

```php
$policy->block('file_*');        // Bloquea file_read, file_write, file_delete
$policy->block('*_dangerous');   // Bloquea all_dangerous, very_dangerous
$policy->allow('safe_*');        // Permite safe_read, safe_write
```

### Crear ApprovalRequest

#### createApprovalRequest()

```php
public function createApprovalRequest(ToolCall $toolCall, array $metadata = []): ApprovalRequest
```

Crea solicitud con timeout apropiado.

```php
$request = $policy->createApprovalRequest($toolCall, [
    'user_id' => $currentUserId,
    'session_id' => $sessionId
]);
```

---

## ApprovalMiddleware

**Ubicacion:** `src/HumanLoop/ApprovalMiddleware.php`

Middleware para integrar aprobacion humana en el pipeline de requests.

### Constructor

```php
public function __construct(
    HumanLoopInterface $handler,
    ApprovalPolicy $policy
)
```

### Metodos Factory

#### create()

```php
public static function create(array $blockedTools = []): self
```

Crea middleware con configuracion basica.

```php
$middleware = ApprovalMiddleware::create([
    'delete_file',
    'execute_command',
    'send_email'
]);
```

#### requireAll()

```php
public static function requireAll(): self
```

Crea middleware que requiere aprobacion para todo.

```php
$middleware = ApprovalMiddleware::requireAll();
```

#### testing()

```php
public static function testing(): self
```

Crea middleware para testing (auto-aprueba).

```php
$middleware = ApprovalMiddleware::testing();
```

### Callbacks

#### beforeApproval()

```php
public function beforeApproval(callable $callback): self
```

Callback antes de solicitar aprobacion.

```php
$middleware->beforeApproval(function (ApprovalRequest $request, ToolCall $toolCall) {
    $this->notificationService->notify(
        "Aprobacion requerida: {$toolCall->getName()}"
    );
});
```

#### afterApproval()

```php
public function afterApproval(callable $callback): self
```

Callback despues de recibir aprobacion/rechazo.

```php
$middleware->afterApproval(function (ApprovalRequest $request, bool $approved) {
    $this->auditLog->log(
        $approved ? 'approved' : 'rejected',
        $request->toArray()
    );
});
```

#### onRejection()

```php
public function onRejection(callable $callback): self
```

Callback cuando se rechaza.

```php
$middleware->onRejection(function (ToolCall $toolCall) {
    $this->metrics->increment('tool.rejected', [
        'tool' => $toolCall->getName()
    ]);
});
```

### Configuracion

#### setThrowOnRejection()

```php
public function setThrowOnRejection(bool $throw): self
```

Configura si lanzar excepcion al rechazar.

```php
$middleware->setThrowOnRejection(false);
// No lanza excepcion, solo omite la herramienta rechazada
```

#### enable() / disable()

```php
public function enable(): self
public function disable(): self
```

Activa/desactiva el middleware.

```php
// Deshabilitar temporalmente
$middleware->disable();
```

### Atajos de Policy

```php
public function block(string $toolName): self
public function allow(string $toolName): self
```

```php
$middleware
    ->block('dangerous_tool')
    ->allow('safe_tool');
```

---

## CallbackApprovalHandler

**Ubicacion:** `src/HumanLoop/CallbackApprovalHandler.php`

Handler basado en callbacks para flujos asincronos.

### Constructor

```php
public function __construct(
    ?ApprovalStoreInterface $store = null,
    ?TimeoutHandler $timeoutHandler = null,
    int $timeout = 300
)
```

### Metodos Factory

#### nonBlocking()

```php
public static function nonBlocking(callable $onRequest): self
```

Crea handler no bloqueante.

```php
$handler = CallbackApprovalHandler::nonBlocking(function (ApprovalRequest $request) {
    // Enviar notificacion push, email, webhook, etc.
    $this->notificationService->sendApprovalRequest($request);
});
```

#### withResolver()

```php
public static function withResolver(callable $resolver): self
```

Crea handler con resolver personalizado.

```php
$handler = CallbackApprovalHandler::withResolver(function (ApprovalRequest $request) {
    // Consultar base de datos o cache para ver si ya fue resuelto
    return $this->approvalCache->getResult($request->getId());
    // Retorna true, false, o null (aun pendiente)
});
```

### Metodos de Resolucion Externa

#### resolveApproved()

```php
public function resolveApproved(string $requestId): bool
```

Resuelve solicitud como aprobada (desde webhook, API, etc.).

```php
// En un controlador de webhook
public function handleApprovalWebhook(Request $request): Response
{
    $requestId = $request->input('request_id');
    $approved = $request->input('approved');

    if ($approved) {
        $this->handler->resolveApproved($requestId);
    } else {
        $this->handler->resolveRejected($requestId, $request->input('reason'));
    }

    return new Response('OK');
}
```

#### resolveRejected()

```php
public function resolveRejected(string $requestId, ?string $reason = null): bool
```

Resuelve solicitud como rechazada.

### Metodos de Consulta

#### getResult()

```php
public function getResult(string $requestId): ?bool
```

Obtiene resultado de solicitud resuelta.

```php
$result = $handler->getResult($requestId);
if ($result === true) echo "Aprobada";
if ($result === false) echo "Rechazada";
if ($result === null) echo "Pendiente o no encontrada";
```

#### isResolved()

```php
public function isResolved(string $requestId): bool
```

Verifica si solicitud fue resuelta.

### Configuracion

#### setBlocking()

```php
public function setBlocking(bool $blocking): self
```

Configura modo bloqueante/no bloqueante.

#### setPollInterval()

```php
public function setPollInterval(int $milliseconds): self
```

Configura intervalo de polling (modo bloqueante).

```php
$handler->setPollInterval(500); // 500ms
```

---

## ApprovalStoreInterface

**Ubicacion:** `src/HumanLoop/ApprovalStoreInterface.php`

Interfaz para persistencia de solicitudes de aprobacion.

### Firma

```php
interface ApprovalStoreInterface
{
    public function save(ApprovalRequest $request): void;
    public function get(string $requestId): ?ApprovalRequest;
    public function remove(string $requestId): bool;
    public function has(string $requestId): bool;
    public function all(): array;
    public function getExpired(): array;
    public function count(): int;
    public function clear(): void;
}
```

### Implementaciones

- `InMemoryApprovalStore` - Almacenamiento en memoria (incluido)
- Puedes crear implementaciones para Redis, Base de datos, etc.

---

## InMemoryApprovalStore

**Ubicacion:** `src/HumanLoop/InMemoryApprovalStore.php`

Implementacion en memoria del ApprovalStoreInterface.

### Metodos Adicionales

#### getByType()

```php
public function getByType(string $type): array
```

Obtiene solicitudes por tipo.

```php
$toolRequests = $store->getByType(ApprovalRequest::TYPE_TOOL_EXECUTION);
```

#### getByStatus()

```php
public function getByStatus(string $status): array
```

Obtiene solicitudes por estado.

```php
$pending = $store->getByStatus(ApprovalRequest::STATUS_PENDING);
```

#### getPending()

```php
public function getPending(): array
```

Obtiene solicitudes pendientes no expiradas.

```php
$activePending = $store->getPending();
```

---

## TimeoutHandler

**Ubicacion:** `src/HumanLoop/TimeoutHandler.php`

Maneja timeouts de solicitudes de aprobacion.

### Constantes de Accion

```php
const ACTION_REJECT = 'reject';    // Rechazar en timeout
const ACTION_APPROVE = 'approve';  // Aprobar en timeout
const ACTION_THROW = 'throw';      // Lanzar excepcion
const ACTION_CALLBACK = 'callback'; // Ejecutar callback
```

### Constructor

```php
public function __construct(string $defaultAction = self::ACTION_THROW)
```

### Metodos Factory

#### rejectOnTimeout()

```php
public static function rejectOnTimeout(): self
```

Rechaza automaticamente al expirar.

```php
$timeoutHandler = TimeoutHandler::rejectOnTimeout();
```

#### approveOnTimeout()

```php
public static function approveOnTimeout(): self
```

Aprueba automaticamente al expirar (usar con cuidado).

```php
// Util para operaciones de bajo riesgo
$timeoutHandler = TimeoutHandler::approveOnTimeout();
```

#### throwOnTimeout()

```php
public static function throwOnTimeout(): self
```

Lanza excepcion al expirar.

```php
$timeoutHandler = TimeoutHandler::throwOnTimeout();
```

### Metodos de Configuracion

#### setDefaultAction()

```php
public function setDefaultAction(string $action): self
```

Establece accion por defecto.

#### setActionForType()

```php
public function setActionForType(string $type, string $action): self
```

Establece accion para tipo especifico.

```php
$timeoutHandler
    ->setActionForType(ApprovalRequest::TYPE_DATA_ACCESS, TimeoutHandler::ACTION_APPROVE)
    ->setActionForType(ApprovalRequest::TYPE_EXTERNAL_API, TimeoutHandler::ACTION_REJECT);
```

#### onTimeout()

```php
public function onTimeout(callable $callback): self
```

Callback cuando ocurre timeout.

```php
$timeoutHandler->onTimeout(function (ApprovalRequest $request) {
    $this->alertService->send(
        "Timeout de aprobacion: {$request->getId()}"
    );
});
```

#### setCustomHandler()

```php
public function setCustomHandler(callable $handler): self
```

Handler personalizado para timeout.

```php
$timeoutHandler->setCustomHandler(function (ApprovalRequest $request) {
    // Logica personalizada
    if ($request->getMetadataValue('auto_approve_on_timeout')) {
        return $request->approve();
    }
    return $request->reject();
});
```

### Metodos de Procesamiento

#### handleTimeout()

```php
public function handleTimeout(ApprovalRequest $request): ApprovalRequest
```

Procesa timeout de una solicitud.

#### processExpiredRequests()

```php
public function processExpiredRequests(ApprovalStoreInterface $store): array
```

Procesa todas las solicitudes expiradas en un store.

```php
// Ejecutar periodicamente (cron, worker, etc.)
$results = $timeoutHandler->processExpiredRequests($store);

foreach ($results as $result) {
    echo "{$result['request']->getId()}: {$result['action']}\n";
}
```

---

## Flujo de Aprobacion

### Diagrama de Flujo

```
                    ┌─────────────┐
                    │   Agente    │
                    │  ejecuta    │
                    │ herramienta │
                    └──────┬──────┘
                           │
                           ▼
                    ┌─────────────┐
                    │   Policy    │
                    │  evalua si  │
                    │  requiere   │
                    │  aprobacion │
                    └──────┬──────┘
                           │
              ┌────────────┼────────────┐
              │ No requiere│  Requiere  │
              ▼            │     ▼      │
    ┌─────────────┐        │ ┌─────────────┐
    │   Ejecutar  │        │ │   Crear    │
    │ herramienta │        │ │  Request   │
    └─────────────┘        │ └──────┬──────┘
                           │        │
                           │        ▼
                           │ ┌─────────────┐
                           │ │   Guardar   │
                           │ │   en Store  │
                           │ └──────┬──────┘
                           │        │
                           │        ▼
                           │ ┌─────────────┐
                           │ │  Notificar  │
                           │ │   humano    │
                           │ └──────┬──────┘
                           │        │
                           │   ┌────┴────┐
                           │   │ Esperar │
                           │   │decision │
                           │   └────┬────┘
                           │        │
                    ┌──────┼────────┼──────┐
                    │      │        │      │
               Aprobado Rechazado Timeout  │
                    │      │        │      │
                    ▼      ▼        ▼      │
            ┌───────┐ ┌────────┐ ┌────────┐│
            │Ejecutar│ │ Error  │ │Handler ││
            │  tool  │ │HumanApr│ │Timeout ││
            └───────┘ └────────┘ └────────┘│
```

---

## Ejemplos Completos

### Ejemplo 1: Integracion Basica

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\HumanLoop\{
    ApprovalHandler,
    ApprovalPolicy,
    ApprovalMiddleware
};

// Crear handler y policy
$handler = ApprovalHandler::create(timeout: 60);
$policy = ApprovalPolicy::blocklist([
    'delete_file',
    'execute_command',
    'send_money'
]);

// Crear middleware
$middleware = new ApprovalMiddleware($handler, $policy);

// Configurar callbacks
$handler->onApproval(function ($request) {
    echo "Aprobado: {$request->getDescription()}\n";
});

$handler->onRejection(function ($request, $reason) {
    echo "Rechazado: {$reason}\n";
});

// Aprobar desde otro proceso/thread
// $handler->approve($requestId);
```

### Ejemplo 2: Flujo Asincrono con Webhooks

```php
<?php

use AgentPHP\HumanLoop\{
    CallbackApprovalHandler,
    ApprovalRequest
};

// Handler no bloqueante
$handler = CallbackApprovalHandler::nonBlocking(function (ApprovalRequest $request) {
    // Enviar a servicio de notificaciones
    $this->slackNotifier->send([
        'channel' => '#approvals',
        'text' => "Nueva aprobacion requerida",
        'attachments' => [
            [
                'title' => $request->getDescription(),
                'fields' => [
                    ['title' => 'ID', 'value' => $request->getId()],
                    ['title' => 'Tipo', 'value' => $request->getType()],
                    ['title' => 'Expira', 'value' => $request->getExpiresAt()->format('H:i:s')]
                ],
                'actions' => [
                    ['type' => 'button', 'text' => 'Aprobar', 'value' => 'approve'],
                    ['type' => 'button', 'text' => 'Rechazar', 'value' => 'reject']
                ]
            ]
        ]
    ]);
});

// Controlador de webhook de Slack
class SlackWebhookController
{
    public function handleAction(Request $request): Response
    {
        $payload = json_decode($request->input('payload'), true);
        $requestId = $payload['callback_id'];
        $action = $payload['actions'][0]['value'];

        if ($action === 'approve') {
            $this->handler->resolveApproved($requestId);
        } else {
            $this->handler->resolveRejected($requestId, 'Rechazado via Slack');
        }

        return new Response(['text' => 'Procesado']);
    }
}
```

### Ejemplo 3: Policy con Reglas Complejas

```php
<?php

use AgentPHP\HumanLoop\ApprovalPolicy;
use AgentPHP\Tools\ToolCall;

$policy = new ApprovalPolicy(ApprovalPolicy::MODE_BLOCKLIST);

// Regla 1: Operaciones de archivo en /etc requieren aprobacion
$policy->addRule(function (ToolCall $toolCall) {
    if (str_starts_with($toolCall->getName(), 'file_')) {
        $path = $toolCall->getArguments()['path'] ?? '';
        if (str_starts_with($path, '/etc/') || str_starts_with($path, '/var/log/')) {
            return true;
        }
    }
    return null;
});

// Regla 2: Transferencias sobre $500 requieren aprobacion
$policy->addRule(function (ToolCall $toolCall) {
    if ($toolCall->getName() === 'transfer_money') {
        $amount = $toolCall->getArguments()['amount'] ?? 0;
        return $amount > 500;
    }
    return null;
});

// Regla 3: Emails a dominios externos requieren aprobacion
$policy->addRule(function (ToolCall $toolCall) {
    if ($toolCall->getName() === 'send_email') {
        $to = $toolCall->getArguments()['to'] ?? '';
        if (!str_ends_with($to, '@mycompany.com')) {
            return true;
        }
    }
    return null;
});

// Timeouts personalizados
$policy->setToolTimeout('deploy_production', 600);  // 10 min para deploys
$policy->setToolTimeout('delete_user', 300);        // 5 min para eliminaciones
```

### Ejemplo 4: Store Persistente con Redis

```php
<?php

use AgentPHP\HumanLoop\{
    ApprovalStoreInterface,
    ApprovalRequest
};
use Predis\Client as RedisClient;

class RedisApprovalStore implements ApprovalStoreInterface
{
    private RedisClient $redis;
    private string $prefix = 'approval:';
    private int $ttl = 3600;

    public function __construct(RedisClient $redis)
    {
        $this->redis = $redis;
    }

    public function save(ApprovalRequest $request): void
    {
        $key = $this->prefix . $request->getId();
        $this->redis->setex($key, $this->ttl, json_encode($request->toArray()));
    }

    public function get(string $requestId): ?ApprovalRequest
    {
        $data = $this->redis->get($this->prefix . $requestId);
        if ($data === null) {
            return null;
        }
        return ApprovalRequest::fromArray(json_decode($data, true));
    }

    public function remove(string $requestId): bool
    {
        return $this->redis->del($this->prefix . $requestId) > 0;
    }

    public function has(string $requestId): bool
    {
        return $this->redis->exists($this->prefix . $requestId);
    }

    public function all(): array
    {
        $keys = $this->redis->keys($this->prefix . '*');
        $requests = [];

        foreach ($keys as $key) {
            $data = $this->redis->get($key);
            if ($data !== null) {
                $requests[] = ApprovalRequest::fromArray(json_decode($data, true));
            }
        }

        return $requests;
    }

    public function getExpired(): array
    {
        return array_filter($this->all(), fn($r) => $r->isExpired());
    }

    public function count(): int
    {
        return count($this->redis->keys($this->prefix . '*'));
    }

    public function clear(): void
    {
        $keys = $this->redis->keys($this->prefix . '*');
        if (!empty($keys)) {
            $this->redis->del($keys);
        }
    }
}

// Uso
$redisStore = new RedisApprovalStore(new RedisClient('tcp://127.0.0.1:6379'));
$handler = new ApprovalHandler($redisStore, timeout: 300);
```

### Ejemplo 5: Dashboard de Aprobaciones

```php
<?php

// Controlador para dashboard de aprobaciones
class ApprovalDashboardController
{
    private ApprovalHandler $handler;

    public function __construct(ApprovalHandler $handler)
    {
        $this->handler = $handler;
    }

    public function index(): View
    {
        $pending = $this->handler->getPendingRequests();

        return view('approvals.index', [
            'pending' => array_map(function ($request) {
                return [
                    'id' => $request->getId(),
                    'type' => $request->getType(),
                    'description' => $request->getDescription(),
                    'created_at' => $request->getCreatedAt()->format('Y-m-d H:i:s'),
                    'remaining' => $request->getRemainingTime(),
                    'tool_name' => $request->hasToolCall()
                        ? $request->getToolCall()->getName()
                        : null,
                    'arguments' => $request->hasToolCall()
                        ? $request->getToolCall()->getArguments()
                        : null,
                    'metadata' => $request->getMetadata()
                ];
            }, $pending),
            'count' => count($pending)
        ]);
    }

    public function approve(string $id): Response
    {
        $request = $this->handler->approve($id);

        if ($request === null) {
            return response()->json(['error' => 'Request not found'], 404);
        }

        return response()->json(['success' => true, 'request' => $request->toArray()]);
    }

    public function reject(string $id, Request $httpRequest): Response
    {
        $reason = $httpRequest->input('reason');
        $request = $this->handler->reject($id, $reason);

        if ($request === null) {
            return response()->json(['error' => 'Request not found'], 404);
        }

        return response()->json(['success' => true, 'request' => $request->toArray()]);
    }
}
```

---

## Mejores Practicas

### 1. Configurar Timeouts Apropiados

```php
// Operaciones criticas: timeouts cortos
$policy->setToolTimeout('emergency_stop', 30);

// Operaciones que requieren revision: timeouts largos
$policy->setToolTimeout('contract_signature', 86400); // 24 horas
```

### 2. Usar Store Persistente en Produccion

```php
// Desarrollo
$handler = ApprovalHandler::create();

// Produccion
$handler = new ApprovalHandler(
    new RedisApprovalStore($redis),
    timeout: 300
);
```

### 3. Procesar Expirados Periodicamente

```php
// En un cron job o worker
while (true) {
    $expired = $handler->processExpired();

    foreach ($expired as $requestId) {
        $this->logger->info("Solicitud expirada: {$requestId}");
    }

    sleep(60); // Cada minuto
}
```

### 4. Logging y Auditoria

```php
$handler->onApproval(function ($request) {
    $this->auditLog->log('approval.approved', [
        'request_id' => $request->getId(),
        'tool' => $request->getToolCall()?->getName(),
        'approved_at' => time()
    ]);
});

$handler->onRejection(function ($request, $reason) {
    $this->auditLog->log('approval.rejected', [
        'request_id' => $request->getId(),
        'tool' => $request->getToolCall()?->getName(),
        'reason' => $reason,
        'rejected_at' => time()
    ]);
});
```

### 5. Notificaciones Multi-canal

```php
$handler = CallbackApprovalHandler::nonBlocking(function ($request) {
    // Email
    $this->mailer->send($request);

    // Slack
    $this->slack->notify($request);

    // SMS para urgentes
    if ($request->getMetadataValue('priority') === 'urgent') {
        $this->sms->send($request);
    }
});
```
