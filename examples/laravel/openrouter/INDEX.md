# OpenRouter + AgentPHP - Índice de Ejemplos

Esta carpeta contiene ejemplos completos de cómo integrar **OpenRouter** con **AgentPHP** en Laravel, incluyendo modo normal y ReAct.

## 📋 Archivos y su Propósito

### Documentación

| Archivo | Propósito |
|---------|-----------|
| **README.md** | Documentación completa - Qué es, cómo funciona, características |
| **SETUP.md** | Guía paso a paso de instalación y configuración |
| **EXAMPLES.md** | Ejemplos prácticos de uso con cURL/Postman |
| **INDEX.md** | Este archivo - Guía de navegación |

### Código PHP

| Archivo | Descripción |
|---------|-------------|
| **DynamicSQLReadTool.php** | Herramienta para lectura segura de BD con soporte dinámico |
| **OpenRouterNormalModeController.php** | Controlador para modo chat normal |
| **OpenRouterReActModeController.php** | Controlador para modo ReAct (razonamiento + acción) |

### Configuración

| Archivo | Descripción |
|---------|-------------|
| **routes-api.php** | Definición de rutas API |
| **config-services.php** | Configuración de servicios Laravel |

## 🚀 Inicio Rápido

1. **Primero**: Lee [SETUP.md](SETUP.md) para configurar
2. **Luego**: Lee [README.md](README.md) para entender los conceptos
3. **Después**: Consulta [EXAMPLES.md](EXAMPLES.md) para ejemplos prácticos

## 📁 Estructura de Carpetas (en tu proyecto)

```
your-laravel-project/
├── app/
│   ├── Http/
│   │   └── Controllers/
│   │       ├── OpenRouterNormalModeController.php      ← Copiar aquí
│   │       └── OpenRouterReActModeController.php       ← Copiar aquí
│   └── Tools/
│       └── DynamicSQLReadTool.php                      ← Copiar aquí
├── routes/
│   └── api.php                                         ← Agregar rutas aquí
├── config/
│   └── services.php                                    ← Agregar configuración aquí
└── .env                                                ← Agregar OPENROUTER_API_KEY
```

## 🎯 Flujo de Trabajo

### Para Empezar

```
┌─────────────────────────────────────────────┐
│ 1. Obtener API Key de OpenRouter            │
│    (https://openrouter.ai/keys)             │
└──────────────────┬──────────────────────────┘
                   │
┌──────────────────▼──────────────────────────┐
│ 2. Configurar .env                          │
│    OPENROUTER_API_KEY=sk-or-v1-...         │
│    OPENROUTER_MODEL=meta-llama/...         │
└──────────────────┬──────────────────────────┘
                   │
┌──────────────────▼──────────────────────────┐
│ 3. Copiar archivos PHP                      │
│    - DynamicSQLReadTool.php                │
│    - Controllers (2 archivos)              │
└──────────────────┬──────────────────────────┘
                   │
┌──────────────────▼──────────────────────────┐
│ 4. Agregar rutas en routes/api.php         │
└──────────────────┬──────────────────────────┘
                   │
┌──────────────────▼──────────────────────────┐
│ 5. Probar con curl (ver EXAMPLES.md)       │
└─────────────────────────────────────────────┘
```

## 🔑 Conceptos Principales

### Modo Normal

Chat simple y directo. El agente responde sin mostrar su proceso de razonamiento.

```
Usuario → Mensaje → Agente → Respuesta
```

**Mejor para**: Consultas simples, búsquedas, respuestas rápidas

### Modo ReAct

Reasoning + Acting. El agente muestra su proceso paso a paso.

```
Usuario → Mensaje → PIENSA → ACTÚA → OBSERVA → REPITE → RESPONDE
```

**Mejor para**: Análisis complejos, debugging, decisiones importantes

### DynamicSQLReadTool

Herramienta que permite al agente consultar la BD de forma segura.

```
SELECT FROM ANY TABLE → con validación de seguridad
↓
Operaciones: list, count, find, search, aggregate
```

**Seguro porque**:
- Solo permite READ (SELECT)
- Valida nombres de tabla/columna
- Limita registros por consulta
- Filtra BD permitidas

## 📊 Endpoints Disponibles

### Modo Normal
- `POST /api/openrouter/normal/chat` - Chat simple
- `POST /api/openrouter/normal/database-query` - Consulta a BD
- `POST /api/openrouter/normal/data-analysis` - Análisis rápido

### Modo ReAct
- `POST /api/openrouter/react/database-query` - Consulta con razonamiento
- `POST /api/openrouter/react/analysis` - Análisis complejo
- `POST /api/openrouter/react/reasoning` - Ver proceso completo

## 💡 Ejemplos Rápidos

### Chat Simple (30ms)
```bash
curl -X POST http://localhost:8000/api/openrouter/normal/chat \
  -d '{"message": "Hola, ¿cómo estás?"}'
```

### Consulta BD (100ms)
```bash
curl -X POST http://localhost:8000/api/openrouter/normal/database-query \
  -d '{"message": "¿Cuántos usuarios hay?"}'
```

### Análisis ReAct (500ms+)
```bash
curl -X POST http://localhost:8000/api/openrouter/react/database-query \
  -d '{"message": "¿Cuáles son los top 5 productos?"}'
```

Ver más en [EXAMPLES.md](EXAMPLES.md)

## 🛠️ Customización

### Cambiar Modelo
En `.env`:
```env
# Gratuito pero rápido
OPENROUTER_MODEL=meta-llama/llama-2-70b-chat:free

# Mejor razonamiento
OPENROUTER_MODEL=mistralai/mistral-7b-instruct:free

# Mejor calidad (pagado)
OPENROUTER_MODEL=anthropic/claude-3-sonnet:beta
```

### Cambiar Prompts
En los controladores, modificar:
- `getNormalModeSystemPrompt()`
- `getReActDatabasePrompt()`
- `getReActAnalysisPrompt()`

### Agregar Herramientas
Crear nueva clase que extienda `AbstractTool`:
```php
class MyCustomTool extends AbstractTool
{
    protected string $name = 'my_tool';
    protected string $description = '...';

    public function getParameters(): array { ... }
    protected function handle(array $arguments): mixed { ... }
}
```

## 📈 Performance

| Operación | Velocidad | Tokens | Costo |
|-----------|-----------|--------|-------|
| Chat Normal | ⚡⚡⚡ | Bajo | Menor |
| DB Query Normal | ⚡⚡ | Medio | Bajo |
| DB Query ReAct | ⚡ | Alto | Mayor |
| Analysis ReAct | ⚡ | Muy Alto | Mayor |

## 🔒 Seguridad

### Implementado en DynamicSQLReadTool
- ✅ Solo operaciones SELECT
- ✅ Validación de table/column names
- ✅ Límite de 100 registros por consulta
- ✅ BD permitidas configurables
- ✅ Operadores validados

### En tu aplicación
- 🔐 Proteger rutas con autenticación
- 🔐 Validar entrada del usuario
- 🔐 Registrar acceso a BD
- 🔐 Limitar rate limit

## 🐛 Troubleshooting

### "API key not found"
→ Ver [SETUP.md - Troubleshooting](SETUP.md#troubleshooting)

### "Respuesta lenta"
→ Cambiar a modelo más rápido
→ Usar Normal en lugar de ReAct
→ Reducir max_tokens

### "Model not found"
→ Verificar modelo en [OpenRouter Models](https://openrouter.ai/docs/models)
→ Actualizar OPENROUTER_MODEL en .env

Ver más troubleshooting en [SETUP.md](SETUP.md#troubleshooting)

## 📚 Documentación Relacionada

- [AgentPHP Documentation](../../README.md) - Documentación principal del SDK
- [OpenRouter Docs](https://openrouter.ai/docs) - API de OpenRouter
- [Laravel Documentation](https://laravel.com/docs) - Framework Laravel

## 🔄 Flujo de una Consulta

### Modo Normal
```
1. Usuario envía mensaje
2. Agente entiende la intención
3. Agente ejecuta herramientas si es necesario
4. Agente formula respuesta
5. Respuesta retorna al usuario
```

### Modo ReAct
```
1. Usuario envía mensaje
2. Agente PIENSA qué hacer
3. Agente ACTÚA (ejecuta herramientas)
4. Agente OBSERVA resultados
5. ¿Necesita más info? → Vuelve a paso 2
6. Agente RESPONDE con conclusión final
7. Respuesta retorna al usuario
```

## 💻 Desarrollo Local

### Requisitos
- PHP 8.1+
- Laravel 10+
- Composer
- OpenRouter API Key

### Instalar
```bash
composer install
cp .env.example .env
php artisan key:generate

# Agregar OPENROUTER_API_KEY a .env
```

### Ejecutar
```bash
php artisan serve
# Acceder a http://localhost:8000/api/...
```

### Testing
```bash
# Ver logs
tail -f storage/logs/laravel.log

# Debug una consulta
php artisan tinker
>>> $agent = AgentBuilder::create()->...->build();
>>> $agent->chat('¿Cuántos usuarios?');
```

## 📝 Notas de Implementación

1. **Stateless**: Cada request es independiente (sin sesión)
2. **Async**: Puedes ejecutar en background jobs
3. **Cacheable**: Las consultas se pueden cachear
4. **Loggable**: Registra todas las acciones
5. **Testeable**: Fácil de escribir tests unitarios

## 🎓 Próximos Pasos

1. **Completar configuración** → Seguir [SETUP.md](SETUP.md)
2. **Entender conceptos** → Leer [README.md](README.md)
3. **Ver ejemplos** → Consultar [EXAMPLES.md](EXAMPLES.md)
4. **Probar endpoints** → Usar cURL/Postman
5. **Personalizar** → Modificar prompts y herramientas
6. **Producción** → Agregar auth, logging, monitoring

## 🆘 Necesitas Ayuda?

1. Revisa [SETUP.md - Troubleshooting](SETUP.md#troubleshooting)
2. Consulta [README.md](README.md) para conceptos
3. Mira [EXAMPLES.md](EXAMPLES.md) para casos de uso
4. Revisa logs: `tail -f storage/logs/laravel.log`
5. Prueba en [OpenRouter Playground](https://openrouter.ai)

---

**¡Listo para empezar?** → Abre [SETUP.md](SETUP.md) 🚀
