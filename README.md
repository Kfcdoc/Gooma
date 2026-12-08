# GooMaps

**Sistema de gestión de costos de proyectos de software con Mapa del Dinero.**

**Proyecto terminado y funcionando.**

## Qué es GooMaps

GooMaps es una aplicación web para controlar el presupuesto de proyectos de software: horas, tarifas por rol, gastos, anticipos, facturas y divisas.

Resuelve una pregunta sencilla: **¿en qué se está gastando el dinero?** El **Mapa del Dinero** muestra el recorrido del presupuesto, desde el cliente hasta cada destino.

## Requisitos

- Docker con Docker Compose.
- Git.

## Cómo entrar

1. Clona el repositorio: `git clone https://github.com/Kfcdoc/Gooma.git goomaps`
2. Entra a la carpeta: `cd goomaps`
3. Levanta el sistema: `docker compose up --build`
4. Abre [http://localhost:5173](http://localhost:5173).

La primera vez tarda unos minutos porque descarga imágenes e instala dependencias. Después arranca más rápido y los datos demo se crean solos.

## Usuarios de prueba

| Rol | Correo | Contraseña | Qué hace |
|---|---|---|---|
| Administrador | `admin@goomaps.local` | `password` | Gestiona todo el sistema y cualquier proyecto. |
| Gestor | `gestor@goomaps.local` | `password` | Administra sus proyectos, equipo y finanzas. |
| Cliente | `cliente@goomaps.local` | `password` | Consulta sus proyectos en solo lectura, sin tarifas por persona. |

## Recorrido rápido

- **Login:** correo, contraseña y opción de mostrar u ocultar la contraseña.
  ![Login de GooMaps](docs/capturas/login.png)
- **Proyectos:** portafolio con estado, cliente, gestor y presupuesto.
- **Detalle del proyecto:** horas, anticipos, facturas, gastos y extras con total en vivo.
- **Mapa del Dinero:** flujo del presupuesto en MXN, USD o EUR, con tooltip por nodo.
  ![Mapa del Dinero](docs/capturas/mapa-del-dinero.png)
- **Portal del cliente:** resumen y Mapa del Dinero en solo lectura.
  ![Portal del cliente](docs/capturas/portal-cliente.png)

Para el detalle técnico, consulta [`docs/DOCUMENTACION-TECNICA.md`](docs/DOCUMENTACION-TECNICA.md).

## Equipo

Proyecto final de Ingeniería en Sistemas Computacionales, Instituto Tecnológico de Milpa Alta II. Integrantes: Gonzalez Gaona Sergio Alfredo, Cruz Hernandez Isay, Alvarez Cornelio Kevin, De La Rosa Montiel Emanuel y Paredes Muñoz Brayan.
