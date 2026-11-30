[English](README.md) · **Português (Brasil)** · [Español](README.es.md)

# facilitated-routines-wordpress-plugin

[![License: GPL-2.0-or-later](https://img.shields.io/badge/License-GPL--2.0--or--later-blue.svg)](LICENSE)

Código-fonte do [Facilitated Routines](https://wordpress.org/plugins/facilitated-routines/), plugin gratuito de WordPress com rotinas de SEO técnico, sitemaps, verificação de links e imagens quebradas, relatório de mídia sem uso, registro de erros 404 e ajustes do WordPress.

## Sumário

- [Requisitos](#requisitos)
- [Instalação](#instalação)
- [O que o plugin faz](#o-que-o-plugin-faz)
- [O que o plugin não faz](#o-que-o-plugin-não-faz)
- [Repositório e versões](#repositório-e-versões)
- [Segurança](#segurança)
- [Saiba mais](#saiba-mais)
- [Repositórios relacionados](#repositórios-relacionados)
- [Como contribuir](#como-contribuir)
- [Autor](#autor)
- [Licença](#licença)

## Requisitos

WordPress 6.8 ou mais recente e PHP 7.4 ou mais recente. A versão 2.6.48 foi testada no WordPress 7.1 com PHP 8.5. No PHP 7.4, só a sintaxe e as funções usadas foram conferidas.

## Instalação

Instale pelo painel do WordPress (Plugins > Adicionar novo > "Facilitated Routines") ou pelo [diretório de plugins](https://wordpress.org/plugins/facilitated-routines/). Em instalação nova, todas as opções começam desligadas.

## O que o plugin faz

- Lista links que respondem com erro 404, imagens quebradas, posts sem imagem destacada e páginas sem links internos ou externos.
- Lista imagens sem referência encontrada em conteúdo, campos personalizados, widgets ou configurações.
- Renomeia o arquivo da imagem destacada e preenche título, descrição e legenda (opcional).
- Gera sitemaps e edita robots.txt, ads.txt e llms.txt.
- Registra erros 404 e visitas cuja origem ou agente de usuário cita um serviço de IA (os dois opcionais). Os novos registros não têm IP; cada um dura 90 dias e para em 5.000 linhas.
- Aplica ajustes do WordPress e regras de .htaccess, uma caixa de seleção para cada.

## O que o plugin não faz

- Não apaga mídia nem remove imagens ou links em massa.
- Não renomeia a imagem quando encontra uso dela além da imagem destacada do post.
- Não envia dados de visitantes a terceiros.

## Repositório e versões

Os arquivos do plugin neste repositório são os mesmos do diretório do WordPress.org, que continua como canal de instalação. O histórico de mudanças está no [readme.txt](readme.txt), em inglês.

## Segurança

Não abra uma issue pública para relatar vulnerabilidade. Entre em contato por [lucasferraz.com](https://lucasferraz.com).

## Saiba mais

Estas páginas explicam o assunto com mais profundidade.

- [O que inclui a manutenção de site e quanto custa](https://lucasferrazseo.com/blog/sites-para-empresas/manutencao-de-site/) (artigo do blog da Lucas Ferraz SEO): o que a manutenção de site inclui e quem responde por manter o site funcionando.
- [Plugin de SEO no WordPress basta para aparecer?](https://lucasferrazseo.com/blog/sites-para-empresas/seo-wordpress/) (artigo do blog da Lucas Ferraz SEO): o que o plugin de SEO preenche no WordPress e o que ele não decide.

## Repositórios relacionados

Outros repositórios de código aberto do mesmo autor:

- [wordpress-functions](https://github.com/LucasFerrazSEO/wordpress-functions): Funções e recursos para adicionar ao functions.php do tema WordPress.
- [wordpress-security-tips](https://github.com/LucasFerrazSEO/wordpress-security-tips): Trechos de código para proteger um site WordPress: regras de .htaccess, functions.php e regras de WAF do Cloudflare, sem plugin.
- [privacy-policy-disclaimer-without-wordpress-plugin](https://github.com/LucasFerrazSEO/privacy-policy-disclaimer-without-wordpress-plugin): Aviso de privacidade e cookies para WordPress sem plugin.
- [website-seo-geo-checklists](https://github.com/LucasFerrazSEO/website-seo-geo-checklists): 20 checklists verificáveis (307 itens) para criar e manter sites, cada item ligado à documentação primária.

## Como contribuir

Relatos de erro e sugestões são bem-vindos pelas [Issues do GitHub](https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin/issues).

## Autor

[Lucas Ferraz](https://lucasferraz.com) é especialista em SEO, criação de sites e Generative Engine Optimization e fundador da [Lucas Ferraz SEO](https://lucasferrazseo.com). ORCID: [0009-0004-1265-7226](https://orcid.org/0009-0004-1265-7226).

## Licença

GPL-2.0-or-later. Veja o arquivo [LICENSE](LICENSE).
