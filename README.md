# GooMaps

**Sistema de gestión de costos de proyectos de software con Mapa del Dinero.**

**Proyecto terminado y funcionando.**

## Qué es GooMaps

GooMaps es una aplicación web para controlar el presupuesto de proyectos de
software. Permite registrar horas, tarifas por rol, gastos, anticipos, facturas y
divisas, y deja un registro auditable de cada movimiento financiero.

Su objetivo es responder una pregunta sencilla: **¿en qué se está gastando el
dinero del proyecto?** Para eso incluye el **Mapa del Dinero**, una gráfica de
flujo que muestra el camino del presupuesto desde el cliente hasta cada destino.

La especificación funcional completa (reglas de negocio, casos de uso,
cronograma e investigación) vive en [`docs/Gooma.md`](docs/Gooma.md).

## Cómo entrar

**Requisitos:** Docker con Docker Compose y Git. Se recomiendan 4 GB de RAM
libres y conexión a internet la primera vez.

1. Clona el repositorio:

   ```bash
   git clone https://github.com/Kfcdoc/Gooma.git goomaps
   cd goomaps
   ```

2. Construye y levanta el sistema:

   ```bash
   docker compose up --build
   ```

3. Abre [http://localhost:5173](http://localhost:5173) en el navegador.

La primera vez tarda unos minutos porque descarga imágenes, instala dependencias
y prepara la base de datos. No hay pasos manuales: el backend crea su
configuración, aplica las migraciones y siembra los datos demo si la base está
vacía. Los siguientes arranques son mucho más rápidos.

## Usuarios de prueba

| Rol | Correo | Contraseña | Qué puede hacer |
|---|---|---|---|
| Administrador | `admin@goomaps.local` | `password` | Ve todo el sistema. Gestiona usuarios, roles, tarifas, clientes, tecnologías y cualquier proyecto. |
| Gestor | `gestor@goomaps.local` | `password` | Administra sus proyectos: equipo, horas, anticipos, facturas, gastos, extras, reportes y enlaces de consulta. |
| Cliente | `cliente@goomaps.local` | `password` | Consulta en solo lectura sus proyectos y su portal. Por defecto no ve tarifas por persona. |

El gestor demo es responsable del proyecto **GOOMAPS-2026** y el cliente demo
está vinculado a **Constructora del Valle**.

## Recorrido por pantallas

### Login

Pantalla dividida: una foto de marca a la izquierda y el formulario a la derecha.
Se entra con correo y contraseña, con opción de mostrar u ocultar la contraseña.

![Login de GooMaps](docs/capturas/login.png)

### Proyectos

El portafolio muestra los proyectos visibles según el rol, con su estado,
cliente, gestor, presupuesto y avance. Desde aquí se abre el detalle o se crea un
proyecto nuevo.

![Portafolio de proyectos](docs/capturas/proyectos.png)

### Detalle del proyecto

Reúne la información del proyecto y su operación diaria: equipo, horas,
anticipos, facturas, gastos y extras configurables. El total se recalcula en vivo
cuando cambian los extras.

![Detalle del proyecto](docs/capturas/detalle-proyecto.png)

### Mapa del Dinero

Es la vista central del sistema. Muestra en tres columnas cómo pasa el dinero del
cliente al proyecto y de ahí a personas, herramientas, impuestos y extras. El
selector de divisa permite ver todo en **MXN**, **USD** o **EUR**.

![Mapa del Dinero en MXN](docs/capturas/mapa-del-dinero.png)

Al pasar el cursor sobre un flujo o un nodo se resalta esa parte y se muestra un
tooltip con el monto, el porcentaje y las horas. La tarifa por hora solo aparece
para quien tiene permiso de verla.

![Mapa del Dinero en USD con tooltip](docs/capturas/mapa-del-dinero-usd.png)

### Reportes y bitácora

La bitácora lista los movimientos financieros con usuario, fecha y valores antes
y después. Desde ahí se descargan reportes en PDF o Excel, filtrados por rango de
fechas y tipo de acción.

### Enlace de consulta y portal del cliente

El gestor puede generar un enlace público para que el cliente consulte el
proyecto sin crear una cuenta. El enlace se puede etiquetar, ponerle vencimiento
y revocar cuando ya no se necesite.

El portal del cliente muestra el resumen y el Mapa del Dinero en solo lectura. Por
defecto las tarifas individuales no se muestran: las personas se agrupan en un
solo nodo de equipo.

![Portal del cliente](docs/capturas/portal-cliente.png)

## Capturas

Todas las imágenes están en [`docs/capturas/`](docs/capturas/).

**Login**

![Login de GooMaps](docs/capturas/login.png)

**Portafolio de proyectos**

![Portafolio de proyectos](docs/capturas/proyectos.png)

**Detalle del proyecto**

![Detalle del proyecto](docs/capturas/detalle-proyecto.png)

**Mapa del Dinero en MXN**

![Mapa del Dinero en MXN](docs/capturas/mapa-del-dinero.png)

**Mapa del Dinero en USD con tooltip**

![Mapa del Dinero en USD con tooltip](docs/capturas/mapa-del-dinero-usd.png)

**Portal del cliente**

![Portal del cliente](docs/capturas/portal-cliente.png)

## Reglas importantes

- **El dinero se guarda en centavos.** Así los totales cuadran sin errores de
  decimales.
- **El tipo de cambio no se modifica.** Cada movimiento guarda la tasa del día en
  que se registró y conserva ese valor para siempre.
- **Las facturas no se editan.** Una factura emitida solo se puede cancelar con un
  motivo; si hace falta corregirla, se crea otra.
- **La bitácora no se puede editar.** Es un registro de solo lectura: no tiene
  operaciones para modificar ni borrar entradas.
- **El cliente no ve tarifas por persona.** Recibe importes agregados y un nodo de
  equipo, salvo que el gestor active explícitamente la vista de tarifas.

---

# Documentación técnica

## Stack

| Capa | Tecnología |
|---|---|
| Backend | Laravel 13 · API REST en `/api/v1` |
| Base de datos | MongoDB 8 como **replica set de un nodo** (transacciones) |
| Driver | `mongodb/laravel-mongodb` + extensión PHP `mongodb` |
| Frontend | React 19 + Vite 8 + TypeScript |
| Autenticación | Laravel Sanctum con tokens Bearer (guardados en MongoDB) |
| Reportes | `barryvdh/laravel-dompdf` + `maatwebsite/excel` |
| Gráfica | d3-sankey (Mapa del Dinero) |
| Ruteo SPA | react-router-dom |
| Orquestación | Docker Compose |

## Arquitectura

```
┌────────────────────┐        /api/v1 (proxy Vite)        ┌─────────────────────┐
│  Navegador         │ ─────────────────────────────────► │  frontend (React)   │
│  localhost:5173    │                                    │  Vite dev server    │
└────────────────────┘                                    └──────────┬──────────┘
                                                                     │ HTTP
                                                          ┌──────────▼──────────┐
                                                          │  backend (Laravel)  │
                                                          │  localhost:8000     │
                                                          └──────────┬──────────┘
                                                                     │ driver mongodb
                                                          ┌──────────▼──────────┐
                                                          │  mongo (rs0)        │
                                                          │  localhost:27019    │
                                                          └─────────────────────┘
```

- El navegador solo habla con Vite; Vite reenvía `/api` al backend, así no hay
  problemas de CORS en desarrollo.
- `mongo-init` inicializa el replica set `rs0` de forma idempotente y termina.
- El backend espera a que el replica set esté listo antes de arrancar.

## Requisitos

Obligatorio:

- Docker Engine 24+ y Docker Compose v2+ (`docker compose version`). En Windows
  y macOS se recomienda Docker Desktop con motor Linux/WSL2.
- 4 GB de RAM libres recomendados para MongoDB, PHP y Vite.
- Puertos libres: `8000` (API), `5173` (frontend) y `27019` (MongoDB). Se pueden
  cambiar en el `.env` de la raíz. El puerto 27019 se usa por defecto para no
  chocar con instalaciones locales de MongoDB; dentro de Docker el servicio
  siempre escucha en 27017.
- Conexión a internet en el primer `up --build` para descargar imágenes, paquetes
  de Composer y módulos de npm. Después el sistema funciona sin internet: si el
  proveedor de divisas no responde, se usan las tasas de respaldo configuradas.

Opcional (no es necesario para correr el proyecto): PHP 8.3+, Composer, Node 22+
y npm para ejecutar herramientas fuera de Docker.

## Instalación con Docker

```bash
# 1. Clona el repositorio
git clone https://github.com/Kfcdoc/Gooma.git goomaps
cd goomaps

# 2. (Opcional) personaliza puertos y variables
cp .env.example .env

# 3. Construye y levanta todo
docker compose up --build
```

La primera ejecución tarda unos minutos: compila la extensión de MongoDB para
PHP e instala dependencias de Composer y npm. Las siguientes son mucho más
rápidas. El entrypoint del backend es idempotente y en cada arranque:

1. crea `backend/.env` a partir de `.env.example` y genera `APP_KEY` si falta;
2. sincroniza las dependencias de Composer;
3. aplica las migraciones e índices de MongoDB;
4. ejecuta `php artisan goomaps:seed-demo`, que solo siembra si la base está
   vacía (catálogo, tres usuarios y proyecto demo);
5. arranca la API en el puerto 8000.

No hay pasos manuales. Si prefieres levantarlo en segundo plano:

```bash
docker compose up --build -d
docker compose ps
```

Para forzar el sembrado (por ejemplo, después de modificar el seeder):

```bash
docker compose exec backend php artisan goomaps:seed-demo --force
# Equivalente al seeder completo:
docker compose exec backend php artisan migrate --seed
```

Si quieres arrancar con la base limpia y sembrar a mano, define
`GOOMAPS_SEED_DEMO=false` en el `.env` de la raíz antes de levantar.

Cuando termine:

| Servicio | URL |
|---|---|
| Frontend | http://localhost:5173 |
| API (salud) | http://localhost:8000/api/v1/health |
| Raíz de la API | http://localhost:8000 |
| MongoDB | `mongodb://localhost:27019/goomaps` |

### Verificar que todo quedó bien

```bash
# 1. Salud de la API + MongoDB (debe decir "status": "ok")
curl -s http://localhost:8000/api/v1/health

# 2. La SPA y su proxy hacia la API
curl -s http://localhost:5173/api/v1/health

# 3. El replica set está activo
docker compose exec mongo mongosh --quiet --eval 'rs.status().set'
# → rs0

# 4. Logs en vivo
docker compose logs -f backend
```

En el navegador, http://localhost:5173 abre la SPA de GooMaps. Inicia sesión con
`gestor@goomaps.local` / `password` para recorrer el portafolio, el detalle del
proyecto demo, el Mapa del Dinero, los reportes y los enlaces de consulta; usa
`cliente@goomaps.local` para ver el portal de solo lectura sin tarifas internas.

### Arranque limpio desde cero

Este es el recorrido usado para validar la entrega de la fase 7. Borra la base y
los volúmenes de dependencias, reconstruye las imágenes y comprueba que todo se
migra y se siembra solo:

```bash
docker compose down -v
docker compose up --build -d
docker compose ps
curl -s http://localhost:8000/api/v1/health
docker compose exec backend php artisan tinker --execute='echo "usuarios=".\App\Models\User::count()." proyectos=".\App\Models\Project::count();'
docker compose exec backend php artisan test --compact
docker compose exec frontend npm run build
docker compose exec frontend npm run lint
```

Resultado esperado: `mongo` y `backend` en estado `healthy`, `frontend` arriba,
health con `"status":"ok"`, `usuarios=3 proyectos=1`, **90 pruebas** verdes y
build de TypeScript/Vite sin errores.

### Comandos útiles

```bash
docker compose up -d              # levantar en segundo plano
docker compose down               # detener (conserva datos)
docker compose down -v            # detener y borrar datos de Mongo y volúmenes
docker compose build --no-cache   # reconstruir imágenes desde cero
docker compose exec backend php artisan ...   # cualquier comando de Laravel
docker compose exec mongo mongosh goomaps     # consola de MongoDB
docker compose exec frontend npm run build    # verificar TypeScript
```

## API v1

La API es stateless: `POST /api/v1/auth/login` devuelve un token Bearer que debe
enviarse en `Authorization: Bearer <token>`. Los tokens se guardan **hasheados**
en la colección `personal_access_tokens` de MongoDB.

| Método | Ruta | Acceso |
|---|---|---|
| `GET` | `/api/v1/health` | Público |
| `POST` | `/api/v1/auth/login` | Público (máx. 6 intentos/minuto) |
| `POST` | `/api/v1/auth/logout` | Autenticado (revoca el token actual) |
| `POST` | `/api/v1/auth/logout-all` | Autenticado (revoca todas las sesiones) |
| `GET` | `/api/v1/auth/me` | Autenticado |
| `GET/POST` | `/api/v1/users` | Solo administrador |
| `GET/PUT/DELETE` | `/api/v1/users/{id}` | Solo administrador |

### Endpoints de la fase 3

Todas las rutas llevan el prefijo `/api/v1` y el token Bearer. Las de lectura
están disponibles para cualquier usuario autenticado, con el alcance de RN-20;
las de escritura están restringidas por rol.

| Método | Ruta | Acceso |
|---|---|---|
| `GET/POST` | `/clients` | Lectura: todos · Escritura: admin/gestor |
| `GET/PUT/DELETE` | `/clients/{id}` | Lectura: todos · Escritura: admin/gestor |
| `GET/POST` | `/projects` | Lectura: todos · Escritura: admin/gestor |
| `GET/PUT/DELETE` | `/projects/{id}` | Según RN-20 (gestor solo los suyos) |
| `GET/POST` | `/projects/{id}/team` | Admin/gestor del proyecto |
| `GET/PUT/DELETE` | `/projects/{id}/team/{memberId}` | Admin/gestor del proyecto |
| `GET/POST` | `/projects/{id}/hours` | Admin/gestor del proyecto |
| `GET/PUT/DELETE` | `/projects/{id}/hours/{entryId}` | Admin/gestor del proyecto |
| `GET/POST` | `/projects/{id}/technologies` | Admin/gestor del proyecto |
| `DELETE` | `/projects/{id}/technologies/{technologyId}` | Admin/gestor del proyecto |
| `GET` | `/roles` · `/roles/{id}` · `/roles/{id}/rates` | Autenticado |
| `POST/PUT/DELETE` | `/roles` · `/roles/{id}` · `/roles/{id}/rates` | Solo administrador |
| `GET` | `/rates/vigente?role=<code>&date=YYYY-MM-DD` | Autenticado |
| `GET` | `/technologies` · `/technologies/{id}` | Autenticado |
| `POST/PUT/DELETE` | `/technologies` · `/technologies/{id}` | Solo administrador |

`GET /projects` acepta los filtros `client_id`, `manager_id` y `status=active|closed`.
Las horas se envían en `hours` (decimales, mínimo `0.25`) y se guardan en
minutos enteros junto al `rate_cents` vigente en `work_date`.

### Endpoints de la fase 4

Las lecturas respetan RN-20/RN-21 (el cliente ve solo importes agregados); las
escrituras requieren admin o gestor del proyecto. Todos los montos viajan como
cadena decimal, se guardan en centavos y las divisas soportadas son `MXN`,
`USD` y `EUR`.

| Método | Ruta | Acceso |
|---|---|---|
| `GET` | `/fx/current?currency=USD&date=YYYY-MM-DD` | Autenticado |
| `GET` | `/fx/convert?from=USD&to=EUR&amount=100.00&date=YYYY-MM-DD` | Autenticado |
| `GET` | `/projects/{id}/summary?currency=USD` | Según RN-20/RN-21 |
| `GET/PUT` | `/projects/{id}/extras` | Lectura: todos · Escritura: admin/gestor |
| `GET/POST` | `/projects/{id}/advances` | Lectura: todos · Escritura: admin/gestor |
| `GET` | `/projects/{id}/advances/{advanceId}` | Según RN-20/RN-21 |
| `GET/POST` | `/projects/{id}/invoices` | Lectura: todos · Escritura: admin/gestor |
| `GET` | `/projects/{id}/invoices/{invoiceId}` | Según RN-20/RN-21 |
| `POST` | `/projects/{id}/invoices/{invoiceId}/cancel` | Admin/gestor del proyecto |
| `GET/POST` | `/projects/{id}/expenses` | Lectura: todos · Escritura: admin/gestor |
| `GET` | `/projects/{id}/expenses/{expenseId}` | Según RN-20/RN-21 |

`GET /projects/{id}` también incluye el resumen financiero en `data.financial`.
La fecha es opcional en `/fx/*` (por defecto, hoy); si el proveedor falla se
usan los respaldos `FX_FALLBACK_*` y la respuesta indica `source: "fallback"`.
Cada movimiento guarda `fx.rates`, `fx.date` y `fx.source`; `display` muestra su
importe en la divisa solicitada con ese snapshot, nunca con la tasa actual.

### Endpoints de la fase 5

La bitácora es de **solo lectura**: no existen `POST`, `PUT` ni `DELETE` sobre
sus entradas y el modelo bloquea cualquier intento de edición o borrado. Cada
anticipo, factura emitida/cancelada, gasto y cambio de extras escribe su entrada
en la **misma transacción de MongoDB** que el movimiento; si la bitácora falla,
la operación completa se revierte. Los reportes respetan el alcance RN-20 y
aplican el rango de fechas sobre la fecha y hora de la entrada en la bitácora.

| Método | Ruta | Acceso |
|---|---|---|
| `GET` | `/projects/{id}/audit?from=YYYY-MM-DD&to=YYYY-MM-DD&action=...&limit=100` | Admin/gestor del proyecto |
| `GET` | `/projects/{id}/reports/audit?format=pdf&from=YYYY-MM-DD&to=YYYY-MM-DD` | Admin/gestor del proyecto |
| `GET` | `/projects/{id}/reports/audit?format=excel&from=YYYY-MM-DD&to=YYYY-MM-DD` | Admin/gestor del proyecto |

`action` acepta `advance.created`, `invoice.issued`, `invoice.cancelled`,
`expense.created` y `extras.updated`. El reporte incluye usuario, acción, valor
anterior, valor nuevo, fecha del movimiento, **divisa, importe, tipo de cambio
del snapshot, fecha y fuente del FX**, importe en divisa base y una columna de
cambio legible. El PDF usa A4 horizontal y el Excel una hoja `Bitácora` con
encabezados y las columnas completas.

```bash
# Bitácora del proyecto (más recientes primero)
curl -s "$API/projects/GOOMAPS_ID/audit?limit=50" \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'

# Solo facturas canceladas en un rango
curl -s "$API/projects/GOOMAPS_ID/audit?action=invoice.cancelled&from=2026-12-01&to=2026-12-31" \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'

# Descargar reporte PDF y Excel
curl -s -OJ "$API/projects/GOOMAPS_ID/reports/audit?format=pdf" \
  -H "Authorization: Bearer $TOKEN"
curl -s -OJ "$API/projects/GOOMAPS_ID/reports/audit?format=excel" \
  -H "Authorization: Bearer $TOKEN"
```

### Endpoints de la fase 6

El **Mapa del Dinero** devuelve nodos y enlaces listos para Sankey: cliente →
proyecto → destinos (personas, herramientas por categoría, impuestos y extras).
Los importes planeados usan la tasa vigente y los gastos conservan el snapshot
de su movimiento (RN-12). El grosor de cada flujo es proporcional a su monto en
la divisa solicitada (RN-23). El portal autenticado y el enlace público comparten
el mismo contrato de solo lectura; si `show_rates_to_client` está desactivado,
las personas se agregan en un nodo «Equipo» y no se envían tarifas individuales
(RN-21).

| Método | Ruta | Acceso |
|---|---|---|
| `GET` | `/projects/{id}/money-map?currency=MXN\|USD\|EUR` | Según RN-20/RN-21 |
| `GET` | `/projects/{id}/portal?currency=MXN\|USD\|EUR` | Cliente del proyecto, gestor o admin |
| `GET` | `/projects/{id}/share-links` | Admin/gestor del proyecto |
| `POST` | `/projects/{id}/share-links` | Admin/gestor del proyecto |
| `DELETE` | `/projects/{id}/share-links/{linkId}` | Admin/gestor del proyecto |
| `GET` | `/shared/{token}?currency=MXN\|USD\|EUR` | Público (máx. 60 req/min) |

`POST /projects/{id}/share-links` acepta `label` (opcional, máx. 120 caracteres)
y `expires_at` (`YYYY-MM-DD`, opcional). La respuesta incluye el token en claro y
la URL del portal **una sola vez**; en MongoDB solo queda su hash SHA-256 y un
prefijo para identificarlo. `DELETE` marca `revoked_at` sin borrar el historial.
Los enlaces revocados, expirados o inexistentes responden `404`.

```bash
TOKEN='<token-del-gestor>'
API=http://localhost:8000/api/v1
PROJECT='<id-del-proyecto>'

# Mapa del Dinero en dólares
curl -s "$API/projects/$PROJECT/money-map?currency=USD" \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'

# Crear un enlace público con vencimiento
curl -s -X POST "$API/projects/$PROJECT/share-links" \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -H 'Accept: application/json' \
  -d '{"label":"Constructora del Valle","expires_at":"2026-12-31"}'

# Consultar el portal público sin token de sesión
curl -s "$API/shared/<token>" -H 'Accept: application/json'
```

La SPA vive en `http://localhost:5173` y consume estos endpoints mediante el
proxy `/api` de Vite.

```bash
# Iniciar sesión
curl -s -X POST http://localhost:8000/api/v1/auth/login \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"email":"admin@goomaps.local","password":"password"}'

# Consultar el perfil con el token recibido
curl -s http://localhost:8000/api/v1/auth/me \
  -H "Authorization: Bearer <token>" -H 'Accept: application/json'
```

Ejemplo rápido de la fase 3 (usa el token del gestor):

```bash
TOKEN='<token>'
API=http://localhost:8000/api/v1

# Proyecto demo y su equipo
curl -s $API/projects -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -s $API/projects/GOOMAPS_ID/team -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'

# Tarifa vigente para el desarrollador backend en una fecha
curl -s "$API/rates/vigente?role=desarrollador_backend&date=2026-12-01" \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'

# Alta de persona y de horas (la tarifa se congela en el movimiento)
curl -s -X POST $API/projects/GOOMAPS_ID/team \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"name":"Ana López","role_id":"ROLE_ID"}'
curl -s -X POST $API/projects/GOOMAPS_ID/hours \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"team_member_id":"MEMBER_ID","work_date":"2026-12-01","hours":2.5}'
```

Ejemplo rápido de la fase 4:

```bash
TOKEN='<token>'
API=http://localhost:8000/api/v1

# Tasa vigente y conversión (tasa MXN por unidad)
curl -s "$API/fx/current?currency=USD" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -s "$API/fx/convert?from=USD&to=EUR&amount=100.00" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'

# Anticipo de 1,000 USD; se aplica al saldo en la divisa base del proyecto
curl -s -X POST $API/projects/GOOMAPS_ID/advances \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"concept":"Anticipo inicial","reference":"DEP-001","amount":"1000.00","currency":"USD","movement_date":"2026-11-25"}'

# Factura, cancelación y saldo facturable
curl -s -X POST $API/projects/GOOMAPS_ID/invoices \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"concept":"Factura de avance","amount":"100000.00","currency":"MXN","movement_date":"2026-11-26"}'
curl -s -X POST $API/projects/GOOMAPS_ID/invoices/INVOICE_ID/cancel \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"reason":"Se facturó un concepto duplicado"}'
curl -s "$API/projects/GOOMAPS_ID/summary?currency=USD" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'

# Gasto y recálculo de extras
curl -s -X POST $API/projects/GOOMAPS_ID/expenses \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"concept":"Licencia de monitoreo","category":"licencias","amount":"500.00","currency":"USD","movement_date":"2026-11-25"}'
curl -s $API/projects/GOOMAPS_ID/extras -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

Las respuestas de recursos usan el envoltorio `data` de Laravel; el login
devuelve directamente `{ token, token_type, user }`. Los errores de validación
llegan con HTTP 422, la falta de sesión con 401 y los permisos insuficientes
con 403.

## Modelo de datos y decisiones

Colecciones de MongoDB (los índices se crean con `migrate`):

| Colección | Contenido |
|---|---|
| `users` | Cuentas con rol de acceso `admin` / `gestor` / `cliente` (RN-19). |
| `clients` | Clientes contratantes; el usuario cliente se vincula por `client_id`. |
| `personal_access_tokens` | Tokens Sanctum hasheados, en MongoDB. |
| `roles` | Catálogo de **roles de trabajo** (RN-03/RN-04), distinto de los roles de acceso. |
| `role_rates` | Tarifa por hora, divisa y vigencia (`effective_from` / `effective_to`). |
| `projects` | `client_id`, `manager_id`, snapshot de `budget_lines`, `extras`, `budget` y `actual_cost_cents`. |
| `team_members` | Personas asignadas a un proyecto con un rol de trabajo (RN-03). |
| `time_entries` | Horas en minutos, tarifa y monto congelados del día del trabajo (RN-04). |
| `technologies` | Catálogo de tecnologías (RN-05). |
| `project_technologies` | Asociación proyecto ↔ tecnología con versión y nota. |
| `advances` | Anticipos aplicados al saldo con importe, divisa y snapshot de FX. |
| `invoices` | Folio consecutivo, estado `emitida`/`cancelada` y snapshot de FX. |
| `expenses` | Gastos con categoría, `iva_creditable=false`, `affects_margin=false` y snapshot de FX. |
| `audit_logs` | Bitácora inmutable: usuario, acción, valores anterior/nuevo, importe, divisa y snapshot de FX. |
| `project_share_links` | Enlaces públicos del portal: hash SHA-256 del token, prefijo, etiqueta, vencimiento y revocación. |

RN-01 se cumple con `projects.manager_id`; `Project::scopeVisibleBy()` y las
políticas aplican RN-20 (administrador ve todo, gestor ve sus proyectos, cliente
ve los suyos). Los clientes, en cambio, se gestionan por CU-04: admin y gestor
ven todos para poder crear proyectos; el usuario cliente solo ve su registro.
Los montos se guardan en centavos enteros (`*_cents`) y las horas en minutos
enteros para que los totales cuadren sin error de coma flotante; las conversiones
y el redondeo usan BCMath. `effective_to` es **exclusivo**: al dar de alta una
tarifa nueva se cierra la anterior en esa misma fecha, sin hueco ni traslape
(RN-04).

### Presupuesto demo (sección 1.7)

| Concepto | Cálculo | MXN |
|---|---|---:|
| Costo base | 600 h × tarifas por rol | 227,000.00 |
| Imprevistos | 10% del costo base, necesario | 22,700.00 |
| Riesgo tecnológico | 5% del costo base, opcional activo | 11,350.00 |
| Margen de ganancia | 15% del costo base, necesario | 34,050.00 |
| Subtotal | Costo base + extras | 295,100.00 |
| IVA | 16% del subtotal, necesario | 47,216.00 |
| **Total** | | **342,316.00** |
| Sin riesgo opcional | Escenario alterno de 6.3.4 | 329,150.00 |

Decisiones registradas e implementadas en la fase 4:

- El margen del 15% es una **línea de extras** sobre el costo base (RN-15), no
  un margen calculado sobre ventas. Los extras necesarios no pueden
  desactivarse ni eliminarse; los opcionales sí.
- Saldo facturable = `total − anticipos aplicados − facturas no canceladas` y
  una factura no puede excederlo (RN-07/RN-08).
- Las horas se registran con una tarifa en la divisa base del proyecto; no se
  mezclan importes de divisas distintas en `actual_cost_cents`. Las divisas
  soportadas son MXN/USD/EUR (RN-10).
- El Mapa del Dinero usa la **tasa vigente**; cada movimiento guarda su propio
  **snapshot completo del tipo de cambio** para reportes (RN-11/RN-12). Ese
  snapshot es inmutable: ni el importe ni la divisa de un movimiento pueden
  reescribirse después.
- Las facturas solo tienen dos estados: `emitida` o `cancelada`. Una factura
  emitida no se edita; se cancela con motivo y se genera otra (RN-09).
- Los gastos no generan IVA acreditable y no afectan el margen.
- RN-21 ya se aplica en la API: el cliente recibe solo montos agregados del
  proyecto; `budget_lines`, extras y horas individuales se ocultan salvo que el
  gestor active `show_rates_to_client`. El portal consume este mismo contrato.

Decisiones e implementación de la fase 5:

- La bitácora registra `advance.created`, `invoice.issued`, `invoice.cancelled`,
  `expense.created` y `extras.updated` con usuario, acción, valor anterior,
  valor nuevo, fecha/hora, importe, divisa y snapshot completo de FX (RN-16).
- El movimiento y su entrada de bitácora se escriben dentro de la misma
  transacción de MongoDB; una prueba fuerza el fallo de la bitácora y verifica
  que el anticipo no queda persistido.
- La bitácora no tiene endpoints de edición ni borrado y el modelo
  `AuditLog` lanza `LogicException` ante `update()` o `delete()` (RN-17).
- Los reportes PDF/Excel se generan bajo demanda y no se guardan en disco. El
  rango `from`/`to` filtra por fecha de la entrada en la bitácora; cada fila
  conserva la divisa original y el tipo de cambio congelado del movimiento, no
  la tasa vigente (RN-11/RN-12/RN-18).

Decisiones e implementación de la fase 6:

- El Mapa del Dinero siempre tiene tres columnas: cliente, proyecto y destinos
  (RN-22). Las personas salen de las horas registradas; si aún no hay horas, se
  usa la planeación por rol del presupuesto. Los gastos se agrupan por categoría
  y se convierten con su snapshot de FX; los impuestos y extras activos son
  destinos separados. El presupuesto no ejercido se muestra como «reserva».
- El grosor de cada enlace es proporcional a su monto en la divisa elegida
  (RN-23) y el tooltip muestra total y horas; la tarifa por hora solo aparece si
  el usuario puede verla (RN-20/RN-21).
- Con `show_rates_to_client` desactivado, el cliente y el enlace público reciben
  un solo nodo «Equipo del proyecto», sin tarifas por persona, y `budget_lines`
  no forma parte del contrato del portal (RN-21).
- Los enlaces públicos (CU-15) se guardan hasheados con SHA-256, se entregan una
  sola vez y se revocan de forma lógica. Un enlace revocado o expirado deja de
  resolver sin afectar movimientos ni bitácora.
- La SPA usa React 19 + TypeScript + react-router-dom. El cliente HTTP guarda el
  token Sanctum en `localStorage`, agrega `Authorization: Bearer` y normaliza los
  errores de validación de Laravel. El tema dorado y el Sankey son componentes
  propios; el frontend no infiere tarifas: solo muestra las que la API expone.

## Variables de entorno

### Raíz (`.env`, opcional)

Todas tienen default en `docker-compose.yml`; el archivo solo sirve para
sobrescribirlas.

| Variable | Default | Descripción |
|---|---|---|
| `BACKEND_PORT` | `8000` | Puerto público de la API |
| `FRONTEND_PORT` | `5173` | Puerto público del frontend |
| `MONGO_PORT` | `27019` | Puerto público de MongoDB |
| `MONGO_DATABASE` | `goomaps` | Base de datos usada por Laravel |
| `GOOMAPS_SEED_DEMO` | `true` | Siembra catálogo/usuarios/proyecto demo solo si la base está vacía |
| `FX_API_URL` | `https://api.frankfurter.app` | Proveedor de tipos de cambio |
| `FX_CACHE_TTL` | `43200` | Segundos de caché del tipo de cambio |
| `FX_FALLBACK_USD` | `17.50` | MXN por USD si la API falla |
| `FX_FALLBACK_EUR` | `19.00` | MXN por EUR si la API falla |

### Backend (`backend/.env`)

Se crea automáticamente a partir de `backend/.env.example` dentro del
contenedor; la `APP_KEY` se genera sola si falta. Las variables más relevantes:

| Variable | Valor en Docker | Notas |
|---|---|---|
| `APP_NAME` | `GooMaps` | Nombre visible |
| `APP_URL` | `http://localhost:8000` | URL de la API |
| `FRONTEND_URL` | `http://localhost:5173` | Usada por CORS y enlaces |
| `APP_TIMEZONE` | `America/Mexico_City` | Fechas de bitácora y reportes |
| `DB_CONNECTION` | `mongodb` | Única base soportada |
| `DB_HOST` / `DB_PORT` | `mongo` / `27017` | Nombre del servicio en Compose |
| `DB_DATABASE` | `goomaps` | Base de datos |
| `DB_DSN` | vacío | Alternativa para Atlas u otro clúster |
| `SESSION_DRIVER` | `file` | La API es stateless (tokens Sanctum) |
| `CACHE_STORE` | `file` | Caché local |
| `QUEUE_CONNECTION` | `sync` | Sin worker en desarrollo |

El `.env` real nunca se versiona. Los archivos `.env.example` de la raíz y del
backend están comentados y no contienen secretos: la `APP_KEY` se genera en el
primer arranque y las cuentas demo solo existen en local. Para producción,
cambia `APP_DEBUG=false`, define una `APP_KEY` propia, sirve todo bajo HTTPS y
desactiva `GOOMAPS_SEED_DEMO`.

## Cuentas demo y sembrado

El primer arranque crea las cuentas automáticamente si la base está vacía. Para
volver a aplicarlas de forma forzada:

```bash
docker compose exec backend php artisan goomaps:seed-demo --force
```

El cliente demo queda vinculado a **Constructora del Valle** y el gestor demo
es el responsable (`manager_id`) del proyecto `GOOMAPS-2026`. El catálogo incluye
6 tecnologías (Laravel, React, TypeScript, MongoDB, MariaDB y Docker), todas
asociadas al proyecto demo. El seeder es idempotente: puede ejecutarse varias
veces sin duplicar cuentas, roles, tarifas, tecnologías ni proyectos, y sin
cambiar contraseñas existentes. El comando `goomaps:seed-demo` omite el sembrado
si ya hay usuarios, para no pisar cambios hechos sobre el proyecto demo.

## Pruebas

```bash
docker compose exec backend php artisan test
```

La fase 7 deja **90 pruebas (744 aserciones)**: login, credenciales inválidas,
usuarios desactivados, `/me`, revocación de tokens, RBAC por rol
(admin/gestor/cliente), validación de usuarios, hash de contraseñas, seeder
idempotente, presupuesto exacto de la sección 1.7, diagnóstico de
infraestructura, CRUD de clientes y proyectos, alcance RN-20/RN-21, equipo,
tecnologías, tarifas vigentes por fecha (RN-04), horas con snapshot y recálculo
del costo real (RN-03), dinero y conversión con BCMath, anticipos, saldo
facturable, límites y cancelación de facturas (RN-06 a RN-09), gastos sin IVA ni
margen, extras opcionales/necesarios (RN-13 a RN-15), tasas con API simulada,
caché y respaldo, inmutabilidad del snapshot de FX (RN-11/RN-12), bitácora con
usuario/antes/después, filtros y permisos de consulta, bloqueo de edición y
borrado (RN-16/RN-17), reversión del movimiento si falla la bitácora, y reportes
PDF/Excel con divisa y tipo de cambio por movimiento (RN-18). La fase 6 agrega
pruebas del Mapa del Dinero (tres columnas, importes proporcionales, divisa y
snapshot de gastos, agregación del cliente y permisos), del portal autenticado y
del enlace público: token hasheado, acceso sin sesión, revocación, vencimiento,
ocultamiento de tarifas y separación estricta entre proyectos. La fase 7 suma
casos límite: facturar exactamente el saldo y rechazar un centavo más (RN-07),
inmutabilidad del snapshot de FX en anticipo, factura y gasto (RN-11), acceso
del administrador al Mapa del Dinero y a los enlaces, cliente de solo lectura y
gestor ajeno bloqueado (RN-20/RN-21), además del sembrado automático que no pisa
datos existentes. Las pruebas usan la base `goomaps_test`, vacían sus colecciones
conservando los índices y jamás tocan `goomaps`.

Para correr solo las pruebas de la fase 7:

```bash
docker compose exec backend php artisan test tests/Feature/Phase7 --compact
```

Para el frontend:

```bash
docker compose exec frontend npm run build   # TypeScript + Vite
docker compose exec frontend npm run lint    # oxlint
```

## Estructura del proyecto

```
goomaps/
├── docker-compose.yml          # mongo + init + backend + frontend
├── .env.example                # variables opcionales de Compose
├── docs/Gooma.md               # especificación y reglas de negocio
├── docs/capturas/              # imágenes del README
├── docker/
│   ├── mongo/init-replica.sh   # inicializa rs0 (idempotente)
│   ├── php/Dockerfile          # PHP 8.4 + ext. mongodb + Composer
│   ├── php/entrypoint.sh       # .env, APP_KEY, dependencias y arranque
│   └── frontend/Dockerfile     # Node 24 + Vite
├── backend/                    # Laravel 13 (API-only)
│   ├── app/
│   │   ├── Console/Commands/   # goomaps:seed-demo (siembra solo si está vacía)
│   │   ├── Domain/Audit/       # AuditLogger y AuditReportService (RN-16 a RN-18)
│   │   ├── Domain/Costs/       # BudgetCalculator (RN-15) y HourCost (RN-03)
│   │   ├── Domain/Finance/     # ProjectFinanceService (RN-06 a RN-15)
│   │   ├── Domain/Money/       # Money, Currency, ExchangeRateSnapshot
│   │   ├── Domain/MoneyMap/    # MoneyMapService (RN-22/RN-23)
│   │   ├── Domain/Portal/      # ClientPortalService (CU-15/CU-16, RN-21)
│   │   ├── Exports/            # AuditReportExport (hoja Excel)
│   │   ├── Http/
│   │   │   ├── Controllers/Api/V1/  # health, auth y recursos fases 3 a 7
│   │   │   ├── Middleware/     # role y active
│   │   │   ├── Requests/       # validación por módulo
│   │   │   └── Resources/      # representación JSON, sensible al rol (RN-21)
│   │   ├── Models/             # User, Client, Project, Role, RoleRate, equipo, horas, tecnologías, movimientos y bitácora (MongoDB)
│   │   ├── Policies/           # ClientPolicy y ProjectPolicy (RN-20)
│   │   └── Services/           # RoleRateService, TimeEntryService y ExchangeRateService
│   ├── config/                 # database.php y finance.php (FX y respaldos)
│   ├── database/
│   │   ├── migrations/         # colecciones e índices de MongoDB
│   │   ├── factories/          # datos falsos para pruebas
│   │   └── seeders/            # CatalogSeeder + DemoSeeder (presupuesto 1.7 y tecnologías)
│   ├── resources/views/reports # plantilla PDF de auditoría
│   ├── routes/api.php          # /api/v1
│   └── tests/                  # Unit + Feature, incluye Phase7 (base goomaps_test)
└── frontend/                   # React + Vite + TypeScript
    └── src/
        ├── auth/               # AuthContext + sesión Sanctum
        ├── components/         # layout, Mapa del Dinero (d3-sankey), portal
        ├── pages/              # login, proyectos, detalle, reportes, portal público
        ├── lib/api.ts          # cliente HTTP y tipos de la API
        ├── lib/budget.ts       # recálculo de extras en vivo (RN-15)
        ├── lib/format.ts       # importes, fechas y horas
        ├── App.tsx             # rutas de la SPA
        └── App.css             # tema dorado
```

## Seguridad y secretos

- `.env`, `backend/.env` y las variantes locales están en `.gitignore`; al
  repositorio solo entran los `.env.example` comentados.
- La `APP_KEY` se genera en cada entorno y no se versiona. Las contraseñas demo
  (`password`) son intencionales y exclusivas para desarrollo local.
- Sanctum guarda los tokens de sesión hasheados y los enlaces públicos guardan
  únicamente el SHA-256 del token, nunca el valor en claro.
- La API aplica RBAC, limita el login a 6 intentos por minuto, limita los
  enlaces públicos a 60 peticiones por minuto y bloquea la edición o el borrado
  de la bitácora.
- Para producción: `APP_DEBUG=false`, HTTPS, `GOOMAPS_SEED_DEMO=false`,
  credenciales propias de MongoDB y una `APP_KEY` distinta.

Revisión rápida antes de publicar:

```bash
# Solo deben aparecer los .env.example
git ls-files | grep -E '(^|/)\.env($|\.)'

# Patrones evidentes de claves o tokens (excluye este README)
git grep -nE 'base64:[A-Za-z0-9+/=]{20,}|ghp_|sk-[A-Za-z0-9]{20,}|AKIA[0-9A-Z]{16}' \
  -- ':!README.md' || echo 'Sin secretos evidentes en el árbol de trabajo'
```

## Solución de problemas

**`port is already allocated`** — cambia `BACKEND_PORT`, `FRONTEND_PORT` o
`MONGO_PORT` en el `.env` de la raíz y vuelve a ejecutar.

**El backend dice que no hay replica set o las transacciones están
deshabilitadas** — revisa `docker compose logs mongo-init`. El backend solo
arranca cuando `mongo-init` termina correctamente; si borraste los volúmenes,
`mongo-init` vuelve a inicializar `rs0` solo.

**No aparecen los usuarios ni el proyecto demo** — revisa el arranque con
`docker compose logs backend`; debe decir «Catálogo, usuarios y proyecto demo
cargados». Si la base ya tenía datos, el sembrado automático se omite para no
pisar cambios: ejecuta `docker compose exec backend php artisan
goomaps:seed-demo --force`. Si definiste `GOOMAPS_SEED_DEMO=false`, vuelve a
ponerlo en `true`.

**Cambié `composer.json` y no se refleja** — `docker compose up --build`. El
entrypoint sincroniza `vendor` con `composer.lock` en cada arranque; si algo
quedó corrupto, `docker compose down -v` y vuelve a levantar.

**Permisos en `storage/`** — el entrypoint ajusta permisos en cada arranque; si
persiste, ejecuta `sudo chown -R $USER:$USER backend/storage backend/bootstrap/cache`.

## Roadmap

- [x] **Fase 1.** Docker base (Mongo replica set, backend, frontend) y repositorio.
- [x] **Fase 2.** Modelo MongoDB (proyectos con `manager_id`, catálogo
  `roles`/`role_rates`), autenticación Sanctum, roles RN-19/20 y seeder exacto
  de la sección 1.7.
- [x] **Fase 3.** Endpoints de clientes, proyectos, equipo, tarifas vigentes por
  fecha, tecnologías y horas con tarifa congelada (RN-03/RN-04).
- [x] **Fase 4.** Anticipos, facturas, gastos, costos extra y divisas con FX
  inmutable por movimiento (RN-06 a RN-15).
- [x] **Fase 5.** Bitácora inmutable (RN-16/RN-17) en la misma transacción del
  movimiento y reportes PDF/Excel con divisa y FX por movimiento (RN-18).
- [x] **Fase 6.** Mapa del Dinero en d3-sankey (RN-22/RN-23), portal de solo
  lectura (CU-16), enlaces públicos revocables (CU-15) y SPA completa en React.
- [x] **Fase 7.** Revisión de reglas críticas y pruebas adicionales, sembrado
  automático idempotente, documentación final, arranque limpio verificado y
  revisión de secretos.

## Equipo

Proyecto final de Ingeniería en Sistemas Computacionales, Instituto Tecnológico
de Milpa Alta II. Integrantes: Gonzalez Gaona Sergio Alfredo, Cruz Hernandez
Isay, Alvarez Cornelio Kevin, De La Rosa Montiel Emanuel y Paredes Muñoz Brayan.
