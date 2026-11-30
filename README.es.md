[English](README.md) · [Português (Brasil)](README.pt-BR.md) · **Español**

# facilitated-routines-wordpress-plugin

[![License: GPL-2.0-or-later](https://img.shields.io/badge/License-GPL--2.0--or--later-blue.svg)](LICENSE)

Código fuente de [Facilitated Routines](https://wordpress.org/plugins/facilitated-routines/), un plugin gratuito de WordPress con rutinas de SEO técnico, sitemaps, revisión de enlaces e imágenes rotos, informe de medios sin uso, registro de errores 404 y ajustes de WordPress.

## Contenido

- [Requisitos](#requisitos)
- [Instalación](#instalación)
- [Qué hace](#qué-hace)
- [Qué no hace](#qué-no-hace)
- [Repositorio y versiones](#repositorio-y-versiones)
- [Seguridad](#seguridad)
- [Más información](#más-información)
- [Repositorios relacionados](#repositorios-relacionados)
- [Cómo contribuir](#cómo-contribuir)
- [Autor](#autor)
- [Licencia](#licencia)

## Requisitos

WordPress 6.8 o posterior y PHP 7.4 o posterior. La versión 2.6.48 se probó en WordPress 7.1 con PHP 8.5. En PHP 7.4 solo se revisaron la sintaxis y las funciones utilizadas.

## Instalación

Instálalo desde el panel de WordPress (Plugins > Añadir nuevo > "Facilitated Routines") o desde el [directorio de plugins](https://wordpress.org/plugins/facilitated-routines/). En una instalación nueva, todas las opciones empiezan desactivadas.

## Qué hace

- Lista enlaces que responden con error 404, imágenes rotas, entradas sin imagen destacada y páginas sin enlaces internos o externos.
- Lista imágenes sin referencias encontradas en contenido, campos personalizados, widgets o ajustes.
- Renombra el archivo de la imagen destacada y completa título, descripción y leyenda (opcional).
- Genera sitemaps y edita robots.txt, ads.txt y llms.txt.
- Registra errores 404 y visitas cuyo origen o agente de usuario menciona un servicio de IA (ambos opcionales). Los nuevos registros no tienen IP; cada uno dura 90 días y se limita a 5.000 filas.
- Aplica ajustes de WordPress y reglas de .htaccess, con una casilla para cada uno.

## Qué no hace

- No borra medios ni elimina imágenes o enlaces de forma masiva.
- No renombra la imagen cuando encuentra que se usa fuera de la imagen destacada de la entrada.
- No envía datos de visitantes a terceros.

## Repositorio y versiones

Los archivos del plugin en este repositorio son los mismos que los del directorio de WordPress.org, que sigue siendo el canal de instalación. El historial de cambios está en [readme.txt](readme.txt), en inglés.

## Seguridad

No abras una issue pública para informar de una vulnerabilidad. Escribe a través de [lucasferraz.com](https://lucasferraz.com).

## Más información

Estas páginas explican el tema con más detalle. Están escritas en portugués de Brasil.

- [O que inclui a manutenção de site e quanto custa](https://lucasferrazseo.com/blog/sites-para-empresas/manutencao-de-site/) (artículo del blog de Lucas Ferraz SEO): qué incluye el mantenimiento de un sitio web y quién se encarga de mantenerlo funcionando.
- [Plugin de SEO no WordPress basta para aparecer?](https://lucasferrazseo.com/blog/sites-para-empresas/seo-wordpress/) (artículo del blog de Lucas Ferraz SEO): qué completa un plugin de SEO en WordPress y qué no decide.

## Repositorios relacionados

Otros repositorios de código abierto del mismo autor:

- [wordpress-functions](https://github.com/LucasFerrazSEO/wordpress-functions): Funciones y recursos para añadir al functions.php del tema de WordPress.
- [wordpress-security-tips](https://github.com/LucasFerrazSEO/wordpress-security-tips): Fragmentos de código para proteger un sitio WordPress: reglas de .htaccess, functions.php y reglas de WAF de Cloudflare, sin plugin.
- [privacy-policy-disclaimer-without-wordpress-plugin](https://github.com/LucasFerrazSEO/privacy-policy-disclaimer-without-wordpress-plugin): Aviso de privacidad y cookies para WordPress sin plugin.
- [website-seo-geo-checklists](https://github.com/LucasFerrazSEO/website-seo-geo-checklists): 20 checklists verificables (307 ítems) para crear y mantener sitios web, cada ítem enlazado a la documentación primaria.

## Cómo contribuir

Los informes de errores y las sugerencias son bienvenidos a través de [GitHub Issues](https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin/issues).

## Autor

[Lucas Ferraz](https://lucasferraz.com) es especialista en SEO, desarrollo de sitios web y Generative Engine Optimization y fundador de [Lucas Ferraz SEO](https://lucasferrazseo.com). ORCID: [0009-0004-1265-7226](https://orcid.org/0009-0004-1265-7226).

## Licencia

GPL-2.0-or-later. Ver [LICENSE](LICENSE).
