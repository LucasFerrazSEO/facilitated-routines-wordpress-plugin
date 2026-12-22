[English](README.md) · [Português (Brasil)](README.pt-BR.md) · **Español**

# Facilitated Routines: plugin de WordPress para enlaces rotos, imágenes sin uso, 404 y bots de IA

[![License: GPL-2.0-or-later](https://img.shields.io/badge/License-GPL--2.0--or--later-blue.svg)](LICENSE) [![CI](https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin/actions/workflows/ci.yml)

[Facilitated Routines](https://wordpress.org/plugins/facilitated-routines/) es un plugin de WordPress gratuito y de código abierto para el mantenimiento del sitio y el SEO técnico. Lee las páginas terminadas del sitio y muestra lo que las deja fuera de los buscadores, encuentra enlaces e imágenes rotos, lista las imágenes sin uso de la biblioteca de medios, renombra imágenes destacadas de forma masiva, registra errores 404 y bots de IA, audita el contenido y edita robots.txt, ads.txt y llms.txt. Toda rutina que cambia contenido, medios o la base de datos muestra antes la lista, espera tu confirmación y guarda el historial para deshacer. Este repositorio contiene el código fuente.

Creado y mantenido por Lucas Ferraz, especialista en SEO y Generative Engine Optimization en Brasil, bajo la licencia GPL-2.0-or-later. Para citarlo, usa **Cite this repository** en GitHub (`CITATION.cff`).

## De un vistazo

| | |
|---|---|
| Qué es | Plugin de WordPress gratuito y de código abierto para el mantenimiento del sitio y el SEO técnico |
| Para quién es | Administradores y desarrolladores de sitios WordPress |
| Problema que resuelve | Rutinas de mantenimiento que cambian contenido, medios o la base de datos sin una lista para revisar antes ni forma de deshacer |
| Qué incluye | Comprobación de SEO de las páginas terminadas, verificador de enlaces e imágenes rotos, imágenes sin uso con cuarentena, renombrado masivo de imágenes destacadas, registros de 404 y de bots de IA, auditoría de contenido, editores de robots.txt, ads.txt y llms.txt |
| Versión | 2.9.0 |
| Requisitos | WordPress 6.9 y PHP 7.4 o posteriores |
| Dónde se ejecuta | Dentro de WordPress, sin solicitudes a otros sitios salvo que inicies o programes la verificación de enlaces e imágenes, nada enviado a terceros |
| Licencia y precio | GPL-2.0-or-later, gratuito, sin versión de pago |
| Idiomas | Inglés, español, alemán, japonés, francés, portugués (Brasil y Portugal), ruso e italiano |
| Superficies relacionadas | ChatGPT, Gemini, Claude, Copilot y Perplexity (informe de personas que llegan desde sitios de IA) |
| Limitaciones | No escribe títulos, meta descriptions ni schema, y las páginas servidas por una caché de página completa pueden no llegar al registro de IA |
| Interfaces | Panel, REST API, WP-CLI, hooks y abilities de solo lectura |
| Dónde instalarlo | [WordPress.org](https://wordpress.org/plugins/facilitated-routines/) |
| Autor | Lucas Ferraz |
| Cómo citar | Cite this repository (`CITATION.cff`) |

![Simulación de los medios sin uso: cada imagen con el valor anterior, el nuevo y el motivo, y el campo para confirmar la cantidad](.wordpress-org/screenshot-1.png)

## Contenido

- [De un vistazo](#de-un-vistazo)
- [Requisitos](#requisitos)
- [Instalación](#instalación)
- [Cómo funciona una rutina](#cómo-funciona-una-rutina)
- [Funciones](#funciones)
- [Qué no hace](#qué-no-hace)
- [Privacidad](#privacidad)
- [Preguntas y respuestas](#preguntas-y-respuestas)
- [Documentación](#documentación)
- [Repositorio y versiones](#repositorio-y-versiones)
- [Seguridad](#seguridad)
- [Más información](#más-información)
- [Repositorios relacionados](#repositorios-relacionados)
- [Cómo contribuir](#cómo-contribuir)
- [Autor](#autor)
- [Licencia](#licencia)

## Requisitos

WordPress 6.9 o posterior y PHP 7.4 o posterior. Las pruebas de la versión 2.9.0 se ejecutaron en WordPress 7.1 y 7.2, con PHP 8.5 y MariaDB 11.8, en un sitio único y en una red multisitio, y junto a Yoast SEO, Rank Math, All in One SEO, SEOPress y The SEO Framework. La versión 2.8.0 también se ejecutó en WordPress 6.9, con PHP 7.4 y 8.6, MariaDB 10.6 y MySQL 8.4.

## Instalación

Instálalo desde el panel de WordPress (Plugins > Añadir nuevo > "Facilitated Routines") o desde el [directorio de plugins](https://wordpress.org/plugins/facilitated-routines/). En una instalación nueva todas las opciones empiezan desactivadas. Si vienes de la 2.6, lee la [guía de migración](docs/migration.md), en inglés.

## Cómo funciona una rutina

Toda rutina que cambia contenido, medios o la base de datos tiene los mismos cuatro pasos:

1. **Simular.** La lista de lo que se haría. Nada cambia.
2. **Revisar.** El valor anterior, el nuevo y el motivo de cada elemento. Lo incierto nunca empieza seleccionado.
3. **Confirmar.** Escribes la cantidad de elementos seleccionados. Una lista de más de 30 minutos hay que volver a hacerla.
4. **Deshacer.** El historial guarda quién lo hizo, cuándo y el valor anterior durante 30 días (de 7 a 365).

![Historial de cambios, con el usuario, la fecha, los días que quedan y el botón para deshacer cada uno](.wordpress-org/screenshot-2.png)

## Funciones

### Comprobación de SEO de las páginas

- Abre páginas del sitio como lo haría un visitante y comprueba el HTML terminado, lo haya escrito el plugin o el tema que sea.
- Tres niveles: lo que impide la página (noindex, robots.txt, nosnippet), lo que se contradice (dos canonicals, noindex que robots.txt oculta) y lo que merece un vistazo (títulos, descripciones, imagen para compartir, encabezados, idioma).
- Cada hallazgo lleva su prueba, la fuente oficial y dónde corregirlo. No hay puntuación, y una página que no se pudo leer nunca aparece como aprobada.
- Una muestra, lo que cambió o todo el sitio, al momento o programado, con un máximo de 30 páginas por minuto.

### Verificación de enlaces e imágenes rotos
- Enlaces e imágenes del contenido revisados en cola, cada dirección una vez y con límite por dominio.
- Una dirección solo figura como rota después de fallar en dos días distintos. Las respuestas dudosas van a otra lista.
- Quitar un enlace roto conserva su texto. Antes de quitar una imagen rota se vuelve a consultar su dirección.
- Imágenes destacadas rotas listadas y retiradas de sus entradas.
- Una barra con cuántas direcciones hay en cada situación.

### Imágenes sin uso y biblioteca de medios

- Imágenes sin uso, con un índice de contenido, campos, opciones, tablas de otros plugins y archivos del tema. Probado con WooCommerce, Elementor y Advanced Custom Fields.
- Cuarentena: las imágenes que eliges salen de la carpeta de uploads y vuelven idénticas. El plugin nunca borra un adjunto.
- Archivos WebP y tamaños que la biblioteca no conoce, listados sin nada seleccionado.

### Nombre, texto y ubicación GPS de las imágenes

- Imágenes destacadas renombradas de forma masiva, o una vez en las nuevas subidas, con el slug de la entrada. El contenido se actualiza y las direcciones antiguas redirigen (301).
- Texto alternativo guardado en la biblioteca de medios.
- Título, descripción y leyenda vacíos completados a partir de la entrada publicada.
- Ubicación GPS borrada de imágenes JPEG, WebP y PNG sin volver a comprimirlas, con una copia que se puede restaurar.

### Auditoría de contenido

- Entradas sin imagen destacada, sin enlaces internos o sin enlaces externos.
- Entradas huérfanas, que ninguna otra enlaza.
- Imágenes sin texto alternativo y títulos de enlaces ausentes o iguales al texto.
- Exportación en CSV, protegida contra fórmulas.

### Registro de 404 y de bots de IA

- Errores 404 por día, sin datos del visitante, con los últimos 14 días en un gráfico y en una tabla.
- Agentes de IA que abren páginas: 26 conocidos por su nombre exacto, entre ellos GPTBot, OAI-SearchBot, ChatGPT-User, ClaudeBot, Claude-SearchBot, PerplexityBot, Applebot, Amazonbot, CCBot y meta-externalagent. Se comprueban con las direcciones que publican sus operadores, cuando hay lista.
- Personas que llegan desde ChatGPT, Gemini, Claude, Copilot, Perplexity y otros sitios de IA, en un informe separado.

### Archivos del sitio

- Editores de robots.txt, ads.txt y llms.txt, con versiones, comparación línea por línea y restauración. El editor de llms.txt sugiere un borrador a partir del contenido publicado.
- Opción para bloquear archivos PHP en la carpeta de uploads (Apache y LiteSpeed, con las líneas para Nginx) y para quitar el readme.html de WordPress.

### Base de datos y actualizaciones

- Limpieza de revisiones antiguas, entradas y comentarios de la papelera y transients vencidos.
- Estado, redirección, título, noindex y canonical de hasta 60 páginas, comparados antes y después de una actualización.

### Ajustes de WordPress

- Ocultar la versión de WordPress y quitar ver= de las direcciones de CSS y JS.
- Quitar los scripts de emojis, los estilos globales, el shortlink, el enlace RSD, la cabecera X-Pingback y otros enlaces de la cabecera.
- Desactivar XML-RPC, los embeds, y Heartbeat y Dashicons en las páginas públicas.
- Bloquear los feeds RSS y Atom (410) y la página de registro de un multisitio.
- Ocultar los errores de acceso y la barra de administración en las páginas públicas, salvo para los perfiles que elijas.
- Desactivar la caché de sitemap de Rank Math.
- Añadir noreferrer, noopener, external, nofollow o una pestaña nueva a los enlaces externos cuando se muestra la página.

### Panel y automatización

- Vista general con lo que espera tu decisión, y una primera pantalla para elegir por dónde empezar.
- Historial con deshacer por elemento o por lote, los días que quedan y un filtro para lo que todavía se puede deshacer.
- Cuarentena con la miniatura de cada imagen, cola, programación, e importación y exportación de los ajustes en JSON.
- Resumen semanal por correo, desactivado hasta que cada administrador lo active.
- Panel de red para multisitio.
- Pruebas en Salud del sitio y detección de otras herramientas de SEO, caché y CDN, sin solicitudes externas.
- Exportación y borrado de datos personales de WordPress.
- Migración desde la 2.6 por pasos, con informe y camino de vuelta.
- Sitemaps (entradas, páginas, términos, autores, imágenes y noticias), solo en sitios que ya usaban los de este plugin. Salen en la versión 4.0.

### Para desarrolladores

Documentación en inglés.

- [REST API](docs/rest-api.md) para ajustes, planes, historial, cuarentena, cola, auditoría, comprobación de las páginas, enlaces, tráfico, archivos y actualizaciones.
- [WP-CLI](docs/wp-cli.md), que solo simula mientras no uses `--apply`.
- Abilities de solo lectura para asistentes, con la Abilities API de WordPress.
- [Hooks](docs/hooks.md) para operaciones, tareas, lugares donde la imagen puede estar en uso, agentes de IA, resumen y límites.
- Tres capacidades: `faciro_view`, `faciro_run` y `faciro_manage`.

La interfaz está en inglés, español, alemán, japonés, francés, portugués (Brasil y Portugal), ruso e italiano, se puede usar con el teclado y funciona sin JavaScript.

## Qué no hace

- No borra adjuntos ni aplica una lista que nadie confirmó.
- No escribe títulos, descripciones ni schema, y no promete posiciones en los buscadores.
- No cambia archivos que no escribió, salvo que lo confirmes.
- No hace solicitudes a otros sitios, salvo que inicies o programes la revisión de enlaces e imágenes.
- No tiene cuenta, clave de licencia ni seguimiento de uso.

La lista completa, con lo poco que no se puede deshacer, está en [What the plugin never does](docs/never.md), en inglés.

## Privacidad

- Los registros no guardan dirección IP, navegador, página de origen ni parámetros de la dirección. Las partes de la ruta que parecen datos personales se cambian por `[hidden]`. Los registros se conservan 90 días.
- El historial guarda el usuario que hizo cada cambio y forma parte de la exportación y el borrado de datos personales de WordPress.
- Lo que las versiones antiguas registraron sobre los visitantes se borra 30 días después de un aviso en el panel.
- No se envía nada a terceros.

## Preguntas y respuestas

### ¿Cómo encontrar imágenes sin uso en WordPress?

Abre Facilitated Routines > Medios e inicia la simulación de los medios sin uso. Revisas la lista, confirmas la cantidad, y las imágenes elegidas van a la cuarentena. No se borra nada.

### ¿Cómo revisar enlaces rotos en WordPress?

Abre Facilitated Routines > Contenido > Enlaces e imágenes e inicia o programa la revisión. Un enlace solo figura como roto después de fallar en dos días distintos.

### ¿Cómo saber qué bots de IA visitan mi sitio WordPress?

Activa el registro de IA en los ajustes y abre Facilitated Routines > Tráfico > Agentes de IA. Las páginas servidas por una caché de página completa pueden no llegar al plugin.

### ¿En qué idiomas está disponible el plugin?

Inglés, español (España), alemán, japonés, francés, portugués (Brasil y Portugal), ruso e italiano. Otras variantes de estos idiomas muestran la interfaz en inglés.

### ¿Cómo editar llms.txt en WordPress?

Abre Facilitated Routines > Archivos. El editor tiene un borrador sugerido, versiones anteriores y restauración.

### ¿Sustituye a un plugin de SEO?

No. No escribe títulos, meta descriptions ni schema. Funciona junto a tu plugin de SEO.

## Documentación

En inglés:

- [Actualizar desde la 2.6 y volver](docs/migration.md)
- [Lo que el plugin nunca hace](docs/never.md)
- [Hooks](docs/hooks.md)
- [REST API](docs/rest-api.md)
- [WP-CLI](docs/wp-cli.md)

## Repositorio y versiones

Los archivos del plugin en este repositorio son los mismos que los del directorio de WordPress.org, que sigue siendo el canal de instalación. El historial de cambios está en [readme.txt](readme.txt), en inglés.

Cada cambio enviado al repositorio pasa por comprobaciones automáticas: sintaxis de PHP 7.4 a 8.5, pruebas, estándares de código, análisis estático, números de versión iguales en todos los archivos y [Plugin Check](https://wordpress.org/plugins/plugin-check/) sobre el paquete. El paquete se genera a partir de los archivos del commit, sin los de desarrollo.

## Seguridad

No abras una issue pública para informar de una vulnerabilidad. Escribe en privado a través de la [página de contacto](https://lucasferraz.com/contato/). El plazo de respuesta y las versiones con soporte están en [SECURITY.md](SECURITY.md), en inglés.

## Más información

Esta página explica el tema con más detalle. Está escrita en portugués de Brasil.

- [O que inclui a manutenção de site e quanto custa](https://lucasferrazseo.com/blog/sites-para-empresas/manutencao-de-site/) (artículo del blog de Lucas Ferraz SEO): qué incluye el mantenimiento de un sitio web y quién se encarga de mantenerlo funcionando.

## Repositorios relacionados

Otros repositorios de código abierto del mismo autor:

- [wordpress-functions](https://github.com/LucasFerrazSEO/wordpress-functions): Funciones y recursos para añadir al functions.php del tema de WordPress.
- [wordpress-security-tips](https://github.com/LucasFerrazSEO/wordpress-security-tips): Fragmentos de código para proteger un sitio WordPress: reglas de .htaccess, functions.php y reglas de WAF de Cloudflare, sin plugin.
- [privacy-policy-disclaimer-without-wordpress-plugin](https://github.com/LucasFerrazSEO/privacy-policy-disclaimer-without-wordpress-plugin): Aviso de privacidad y cookies para WordPress sin plugin.
- [website-seo-geo-checklists](https://github.com/LucasFerrazSEO/website-seo-geo-checklists): 20 checklists verificables (307 ítems) para crear y mantener sitios web, cada ítem enlazado a la documentación primaria.

## Cómo contribuir

Los informes de errores y las sugerencias son bienvenidos a través de [GitHub Issues](https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin/issues). Para enviar código, lee [CONTRIBUTING.md](CONTRIBUTING.md), en inglés. Las dudas de uso van al [foro de soporte](https://wordpress.org/support/plugin/facilitated-routines/).

## Autor

[Lucas Ferraz](https://lucasferraz.com) es especialista en SEO, desarrollo de sitios web y Generative Engine Optimization y fundador de [Lucas Ferraz SEO](https://lucasferrazseo.com). ORCID: [0009-0004-1265-7226](https://orcid.org/0009-0004-1265-7226).

## Licencia

GPL-2.0-or-later. Ver [LICENSE](LICENSE).
