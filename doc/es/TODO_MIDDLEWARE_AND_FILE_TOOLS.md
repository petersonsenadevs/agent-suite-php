# TodoMiddleware y File Tools - Documentacion de Arquitectura

## Vision General

Este documento describe la arquitectura para dos nuevas funcionalidades del AgentPHP SDK:

1. **TodoMiddleware** - Middleware para gestion de listas de tareas (to-do lists)
2. **File Tools** - Herramientas para operaciones de archivos

---

## TodoMiddleware

### Proposito

El TodoMiddleware permite trackear el progreso de tareas durante la ejecucion de un agente. Proporciona retroalimentacion visual sobre:
- Tareas pendientes
- Tareas en progreso
- Tareas completadas

### Arquitectura

```
+------------------+     +------------------+     +------------------+
|   TodoMiddleware |---->|  TodoManager     |---->|  OutputInterface |
|   (Middleware)   |     |  (Estado/Logica) |     |  (Salida)        |
+------------------+     +------------------+     +------------------+
                                                          |
                                    +---------------------+---------------------+
                                    |                     |                     |
                              +----------+          +----------+          +----------+
                              | Console  |          |   Web    |          |   API    |
                              | Output   |          |  Output  |          |  Output  |
                              +----------+          +----------+          +----------+
```

### Componentes

#### 1. TodoItem (Value Object)

```php
namespace AgentPHP\Middleware\Todo;

class TodoItem
{
    const STATUS_PENDING = 'pending';
    const STATUS_IN_PROGRESS = 'in_progress';
    const STATUS_COMPLETED = 'completed';

    private string $id;
    private string $content;
    private string $activeForm;
    private string $status;
    private ?DateTimeInterface $createdAt;
    private ?DateTimeInterface $completedAt;
}
```

#### 2. TodoManager (State Manager)

```php
namespace AgentPHP\Middleware\Todo;

class TodoManager
{
    public function addTodo(string $content, string $activeForm): TodoItem;
    public function startTodo(string $id): void;
    public function completeTodo(string $id): void;
    public function getTodos(): array;
    public function getPending(): array;
    public function getInProgress(): array;
    public function getCompleted(): array;
    public function clear(): void;
}
```

#### 3. OutputInterface (Strategy Pattern)

```php
namespace AgentPHP\Middleware\Todo;

interface TodoOutputInterface
{
    public function onTodoAdded(TodoItem $item): void;
    public function onTodoStarted(TodoItem $item): void;
    public function onTodoCompleted(TodoItem $item): void;
    public function render(array $todos): void;
}
```

#### 4. Implementaciones de Output

- **ConsoleOutput** - Para CLI, usa colores ANSI y actualiza en terminal
- **WebOutput** - Para web, genera HTML/JSON para mostrar en UI
- **NullOutput** - Para tests o cuando no se necesita output

### Flujo de Datos

```
1. Request entra al middleware
2. TodoMiddleware intercepta la request
3. Si hay tool calls relacionados con tareas, actualiza TodoManager
4. TodoManager notifica a OutputInterface
5. OutputInterface renderiza segun el stack (CLI/Web/API)
6. Request continua al siguiente middleware
```

### Integracion con Pipeline

```php
use AgentPHP\Middleware\Pipeline;
use AgentPHP\Middleware\TodoMiddleware;
use AgentPHP\Middleware\Todo\ConsoleOutput;

$pipeline = Pipeline::create()
    ->pipe(new LoggingMiddleware($logger))
    ->pipe(new TodoMiddleware(new ConsoleOutput()))
    ->pipe(new RetryMiddleware())
    ->then($handler);
```

---

## File Tools

### Proposito

Las File Tools permiten a los agentes realizar operaciones de archivos de manera segura y controlada.

### Herramientas

| Tool | Descripcion | requiresApproval |
|------|-------------|------------------|
| FileReadTool | Lee contenido de archivos | `false` |
| FileWriteTool | Escribe/crea archivos | `true` |
| FileEditTool | Edita archivos (buscar/reemplazar) | `true` |
| FileDeleteTool | Elimina archivos | `true` |

### Arquitectura

```
+------------------+
|   AbstractTool   |
+--------+---------+
         |
         +--------------------+--------------------+--------------------+
         |                    |                    |                    |
+--------v--------+  +--------v--------+  +--------v--------+  +--------v--------+
|  FileReadTool   |  | FileWriteTool   |  |  FileEditTool   |  | FileDeleteTool  |
| (read-only)     |  | (write/create)  |  | (search/replace)|  | (remove)        |
+-----------------+  +-----------------+  +-----------------+  +-----------------+
```

### 1. FileReadTool

**Proposito:** Lee el contenido de un archivo.

**Schema de Parametros:**
```json
{
    "type": "object",
    "properties": {
        "file_path": {
            "type": "string",
            "description": "Ruta absoluta del archivo a leer"
        },
        "offset": {
            "type": "integer",
            "description": "Linea desde donde empezar a leer (1-based)",
            "minimum": 1
        },
        "limit": {
            "type": "integer",
            "description": "Numero de lineas a leer",
            "minimum": 1
        }
    },
    "required": ["file_path"]
}
```

**Caracteristicas:**
- `requiresApproval = false` (operacion de solo lectura)
- Soporta lectura parcial con offset/limit
- Detecta encoding y lo reporta
- Limite maximo de lineas configurable (default: 2000)
- Trunca lineas largas (> 2000 caracteres)

### 2. FileWriteTool

**Proposito:** Escribe contenido a un archivo (crea o sobrescribe).

**Schema de Parametros:**
```json
{
    "type": "object",
    "properties": {
        "file_path": {
            "type": "string",
            "description": "Ruta absoluta del archivo a escribir"
        },
        "content": {
            "type": "string",
            "description": "Contenido a escribir en el archivo"
        },
        "create_directories": {
            "type": "boolean",
            "description": "Crear directorios padre si no existen",
            "default": false
        }
    },
    "required": ["file_path", "content"]
}
```

**Caracteristicas:**
- `requiresApproval = true` (operacion destructiva)
- Puede crear directorios padre
- Valida permisos de escritura
- Crea backup opcional antes de sobrescribir

### 3. FileEditTool

**Proposito:** Edita un archivo existente reemplazando texto.

**Schema de Parametros:**
```json
{
    "type": "object",
    "properties": {
        "file_path": {
            "type": "string",
            "description": "Ruta absoluta del archivo a editar"
        },
        "old_string": {
            "type": "string",
            "description": "Texto a buscar y reemplazar"
        },
        "new_string": {
            "type": "string",
            "description": "Texto de reemplazo"
        },
        "replace_all": {
            "type": "boolean",
            "description": "Reemplazar todas las ocurrencias",
            "default": false
        }
    },
    "required": ["file_path", "old_string", "new_string"]
}
```

**Caracteristicas:**
- `requiresApproval = true` (operacion destructiva)
- Falla si `old_string` no es unico (a menos que `replace_all = true`)
- Preserva encoding original
- Crea backup antes de editar

### 4. FileDeleteTool

**Proposito:** Elimina un archivo.

**Schema de Parametros:**
```json
{
    "type": "object",
    "properties": {
        "file_path": {
            "type": "string",
            "description": "Ruta absoluta del archivo a eliminar"
        }
    },
    "required": ["file_path"]
}
```

**Caracteristicas:**
- `requiresApproval = true` (operacion destructiva)
- Valida que el archivo existe
- No elimina directorios (solo archivos)

---

## Consideraciones de Seguridad

### File Tools

1. **Validacion de rutas:**
   - Solo rutas absolutas
   - Prevencion de path traversal
   - Validacion de permisos del sistema

2. **Operaciones destructivas:**
   - Requieren aprobacion humana via HumanLoop
   - Backup automatico antes de modificaciones

3. **Limites:**
   - Tamano maximo de archivo para lectura
   - Limite de lineas para lectura
   - Paths no permitidos (ej: /etc, /system)

### TodoMiddleware

1. **Sin acceso a filesystem**
2. **Sin almacenamiento persistente por defecto**
3. **Datos en memoria, limpiados al terminar**

---

## Estructura de Archivos

```
src/
  Middleware/
    Todo/
      TodoItem.php
      TodoManager.php
      TodoOutputInterface.php
      ConsoleOutput.php
      WebOutput.php
      NullOutput.php
    TodoMiddleware.php
  Tools/
    File/
      FileReadTool.php
      FileWriteTool.php
      FileEditTool.php
      FileDeleteTool.php

tests/
  Unit/
    Middleware/
      Todo/
        TodoItemTest.php
        TodoManagerTest.php
        ConsoleOutputTest.php
      TodoMiddlewareTest.php
    Tools/
      File/
        FileReadToolTest.php
        FileWriteToolTest.php
        FileEditToolTest.php
        FileDeleteToolTest.php

examples/
  legacy/
    middleware/
      todo-middleware.php
    tools/
      file-tools.php
```

---

## Ejemplo de Uso

### TodoMiddleware con CLI

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Middleware\TodoMiddleware;
use AgentPHP\Middleware\Todo\ConsoleOutput;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withMiddleware(new TodoMiddleware(new ConsoleOutput()))
    ->build();

// El agente puede trackear tareas durante su ejecucion
$response = $agent->chat('Create a project with 3 files');
```

### File Tools

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\File\FileReadTool;
use AgentPHP\Tools\File\FileWriteTool;
use AgentPHP\Tools\File\FileEditTool;
use AgentPHP\Tools\File\FileDeleteTool;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([
        new FileReadTool(),
        new FileWriteTool(),
        new FileEditTool(),
        new FileDeleteTool(),
    ])
    ->build();

// El agente puede leer, escribir y editar archivos
$response = $agent->chat('Create a PHP class in /tmp/MyClass.php');
```

---

## Tests

### TodoMiddleware Tests

```php
class TodoMiddlewareTest extends TestCase
{
    public function testProcessPassesRequestThrough(): void;
    public function testAddsTodoOnRequest(): void;
    public function testCompletesTodosOnResponse(): void;
    public function testOutputIsCalledOnStateChange(): void;
}

class TodoManagerTest extends TestCase
{
    public function testAddTodo(): void;
    public function testStartTodo(): void;
    public function testCompleteTodo(): void;
    public function testGetByStatus(): void;
}
```

### File Tools Tests

```php
class FileReadToolTest extends TestCase
{
    public function testReadsExistingFile(): void;
    public function testHandlesNonExistentFile(): void;
    public function testRespectsOffsetAndLimit(): void;
    public function testDoesNotRequireApproval(): void;
}

class FileWriteToolTest extends TestCase
{
    public function testWritesToFile(): void;
    public function testCreatesNewFile(): void;
    public function testRequiresApproval(): void;
    public function testCreatesDirectoriesIfEnabled(): void;
}

class FileEditToolTest extends TestCase
{
    public function testReplacesText(): void;
    public function testFailsOnNonUniqueMatch(): void;
    public function testReplaceAllOption(): void;
    public function testRequiresApproval(): void;
}

class FileDeleteToolTest extends TestCase
{
    public function testDeletesFile(): void;
    public function testFailsOnNonExistentFile(): void;
    public function testRequiresApproval(): void;
}
```

---

## Decisiones de Diseno

### ADR-001: Output Strategy Pattern para TodoMiddleware

**Contexto:** Necesitamos soportar multiples outputs (CLI, Web, API).

**Decision:** Usar Strategy Pattern con TodoOutputInterface.

**Consecuencias:**
- (+) Facil agregar nuevos outputs
- (+) Separation of concerns
- (-) Ligeramente mas complejo

### ADR-002: Approval Required para Operaciones Destructivas

**Contexto:** Las operaciones de escritura/eliminacion son peligrosas.

**Decision:** `requiresApproval = true` para FileWrite, FileEdit, FileDelete.

**Consecuencias:**
- (+) Seguridad por defecto
- (+) Consistente con otras herramientas peligrosas
- (-) Requiere HumanLoop configurado para funcionar

### ADR-003: Path Traversal Prevention

**Contexto:** Agentes podrian intentar acceder a archivos del sistema.

**Decision:** Validar paths y rechazar rutas relativas o con `..`.

**Consecuencias:**
- (+) Seguridad mejorada
- (-) Menos flexibilidad (solo paths absolutos)
