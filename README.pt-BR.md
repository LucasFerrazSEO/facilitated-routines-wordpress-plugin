[English](README.md) · **Português (Brasil)** · [Español](README.es.md)

# Facilitated Routines: plugin de WordPress para links quebrados, imagens sem uso, 404 e robôs de IA

[![License: GPL-2.0-or-later](https://img.shields.io/badge/License-GPL--2.0--or--later-blue.svg)](LICENSE) [![CI](https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin/actions/workflows/ci.yml)

O [Facilitated Routines](https://wordpress.org/plugins/facilitated-routines/) é um plugin de WordPress gratuito e de código aberto para manutenção do site e SEO técnico. Ele lê as páginas prontas do site e mostra o que as deixa fora dos buscadores, encontra links e imagens quebrados, lista imagens sem uso na biblioteca de mídia, renomeia imagens destacadas em massa, registra erros 404 e robôs de IA, audita o conteúdo e edita robots.txt, ads.txt e llms.txt. Toda rotina que muda conteúdo, mídia ou banco de dados mostra a lista antes, espera a sua confirmação e guarda o histórico para desfazer. Este repositório traz o código-fonte.

Criado e mantido por Lucas Ferraz, especialista em SEO e Generative Engine Optimization no Brasil, sob a licença GPL-2.0-or-later. Para citar, use **Cite this repository** no GitHub (`CITATION.cff`).

## Resumo rápido

| | |
|---|---|
| O que é | Plugin de WordPress gratuito e de código aberto para manutenção do site e SEO técnico |
| Para quem é | Administradores e desenvolvedores de sites WordPress |
| Problema que resolve | Rotinas de manutenção que mudam conteúdo, mídia ou banco de dados sem uma lista para conferir antes nem forma de desfazer |
| O que inclui | Verificação de SEO das páginas prontas, verificador de links e imagens quebrados, imagens sem uso com quarentena, renomeação de imagens destacadas em massa, registros de 404 e de robôs de IA, auditoria de conteúdo, editores de robots.txt, ads.txt e llms.txt |
| Versão | 2.9.0 |
| Requisitos | WordPress 6.9 e PHP 7.4 ou mais recentes |
| Onde roda | Dentro do WordPress, sem pedidos a outros sites a menos que você inicie ou agende a verificação de links e imagens, nada enviado a terceiros |
| Licença e preço | GPL-2.0-or-later, gratuito, sem versão paga |
| Idiomas | Inglês, espanhol, alemão, japonês, francês, português (Brasil e Portugal), russo e italiano |
| Superfícies relacionadas | ChatGPT, Gemini, Claude, Copilot e Perplexity (relatório de pessoas vindas de sites de IA) |
| Limitações | Não escreve títulos, meta descriptions nem schema, e páginas entregues por cache de página inteira podem não chegar ao registro de IA |
| Interfaces | Painel, REST API, WP-CLI, hooks e abilities só de leitura |
| Onde instalar | [WordPress.org](https://wordpress.org/plugins/facilitated-routines/) |
| Autor | Lucas Ferraz |
| Como citar | Cite this repository (`CITATION.cff`) |

![Simulação da mídia sem uso: cada imagem com o valor anterior, o novo e o motivo, e o campo para confirmar a quantidade](.wordpress-org/screenshot-1.png)

## Sumário

- [Resumo rápido](#resumo-rápido)
- [Requisitos](#requisitos)
- [Instalação](#instalação)
- [Como uma rotina funciona](#como-uma-rotina-funciona)
- [Recursos](#recursos)
- [O que o plugin não faz](#o-que-o-plugin-não-faz)
- [Privacidade](#privacidade)
- [Perguntas e respostas](#perguntas-e-respostas)
- [Documentação](#documentação)
- [Repositório e versões](#repositório-e-versões)
- [Segurança](#segurança)
- [Saiba mais](#saiba-mais)
- [Repositórios relacionados](#repositórios-relacionados)
- [Como contribuir](#como-contribuir)
- [Autor](#autor)
- [Licença](#licença)

## Requisitos

WordPress 6.9 ou mais recente e PHP 7.4 ou mais recente. Os testes da versão 2.9.0 rodaram no WordPress 7.1 e 7.2, com PHP 8.5 e MariaDB 11.8, em site único e em rede multisite, e ao lado de Yoast SEO, Rank Math, All in One SEO, SEOPress e The SEO Framework. A versão 2.8.0 também rodou no WordPress 6.9, com PHP 7.4 e 8.6, MariaDB 10.6 e MySQL 8.4.

## Instalação

Instale pelo painel do WordPress (Plugins > Adicionar novo > "Facilitated Routines") ou pelo [diretório de plugins](https://wordpress.org/plugins/facilitated-routines/). Em instalação nova, todas as opções começam desligadas. Quem vem da 2.6 encontra o que muda no [guia de migração](docs/migration.md), em inglês.

## Como uma rotina funciona

Toda rotina que muda conteúdo, mídia ou banco de dados tem os mesmos quatro passos:

1. **Simular.** A lista do que seria feito. Nada muda.
2. **Conferir.** O valor anterior, o novo e o motivo de cada item. O que é incerto nunca começa marcado.
3. **Confirmar.** Você digita a quantidade de itens marcados. Lista com mais de 30 minutos precisa ser refeita.
4. **Desfazer.** O histórico guarda quem fez, quando e o valor anterior por 30 dias (de 7 a 365).

![Histórico das mudanças, com o usuário, a data, os dias que restam e o botão para desfazer cada uma](.wordpress-org/screenshot-2.png)

## Recursos

### Verificação de SEO das páginas

- Abre páginas do site como um visitante faria e confere o HTML pronto, seja qual for o plugin ou o tema que o escreveu.
- Três níveis: o que impede a página (noindex, robots.txt, nosnippet), o que se contradiz (dois canonicals, noindex que o robots.txt esconde) e o que merece uma olhada (títulos, descrições, imagem de compartilhamento, cabeçalhos, idioma).
- Cada achado traz a prova, a fonte oficial e onde corrigir. Não há nota, e página que não pôde ser lida nunca aparece como aprovada.
- Uma amostra, o que mudou ou o site inteiro, na hora ou agendado, com no máximo 30 páginas por minuto.

### Verificação de links e imagens quebrados
- Links e imagens do conteúdo conferidos em fila, cada endereço uma vez e com limite por domínio.
- Um endereço só entra como quebrado depois de falhar em dois dias diferentes. Resposta duvidosa vai para outra lista.
- Remover um link quebrado mantém o texto. Antes de remover uma imagem quebrada, o endereço é conferido de novo.
- Imagens destacadas quebradas listadas e retiradas dos posts.
- Uma barra com quantos endereços estão em cada situação.

### Imagens sem uso e biblioteca de mídia

- Imagens sem uso, por um índice de conteúdo, campos, opções, tabelas de outros plugins e arquivos do tema. Testado com WooCommerce, Elementor e Advanced Custom Fields.
- Quarentena: as imagens que você escolhe saem da pasta de uploads e voltam idênticas. O plugin nunca apaga um anexo.
- Arquivos WebP e tamanhos que a biblioteca não conhece, listados sem nada marcado.

### Nome, texto e localização GPS das imagens

- Imagens destacadas renomeadas em massa, ou uma vez nos novos envios, com o slug do post. O conteúdo acompanha e os endereços antigos redirecionam (301).
- Texto alternativo salvo na biblioteca de mídia.
- Título, descrição e legenda vazios preenchidos a partir do post publicado.
- Localização GPS apagada de imagens JPEG, WebP e PNG sem comprimir de novo, com cópia que pode ser restaurada.

### Auditoria de conteúdo

- Posts sem imagem destacada, sem links internos ou sem links externos.
- Posts órfãos, que nenhum outro cita com link.
- Imagens sem texto alternativo e títulos de links ausentes ou iguais ao texto.
- Exportação em CSV, protegida contra fórmulas.

### Registro de 404 e de robôs de IA

- Erros 404 por dia, sem dados do visitante, com os últimos 14 dias em gráfico e em tabela.
- Robôs de IA que abrem páginas: 26 conhecidos pelo nome exato, entre eles GPTBot, OAI-SearchBot, ChatGPT-User, ClaudeBot, Claude-SearchBot, PerplexityBot, Applebot, Amazonbot, CCBot e meta-externalagent. Eles são conferidos nos endereços publicados por quem os opera, quando há lista.
- Pessoas vindas do ChatGPT, Gemini, Claude, Copilot, Perplexity e outros sites de IA, em relatório separado.

### Arquivos do site

- Editores de robots.txt, ads.txt e llms.txt, com versões, comparação linha por linha e restauração. O editor de llms.txt sugere um rascunho a partir do conteúdo publicado.
- Opção de bloquear arquivos PHP na pasta de uploads (Apache e LiteSpeed, com as linhas para Nginx) e de remover o readme.html do WordPress.

### Banco de dados e atualizações

- Limpeza de revisões antigas, posts e comentários da lixeira e transients vencidos.
- Status, redirecionamento, título, noindex e canonical de até 60 páginas, comparados antes e depois de uma atualização.

### Ajustes do WordPress

- Ocultar a versão do WordPress e remover o ver= dos endereços de CSS e JS.
- Remover os scripts de emoji, os estilos globais, o shortlink, o link RSD, o cabeçalho X-Pingback e outros links do cabeçalho.
- Desligar XML-RPC, embeds, e Heartbeat e Dashicons nas páginas públicas.
- Bloquear feeds RSS e Atom (410) e a página de cadastro de um multisite.
- Ocultar erros de login e a barra de administração nas páginas públicas, exceto para os papéis escolhidos.
- Desligar o cache de sitemap do Rank Math.
- Acrescentar noreferrer, noopener, external, nofollow ou nova aba aos links externos quando a página é exibida.

### Painel e automação

- Visão geral com o que espera por uma decisão sua, e uma primeira tela para escolher por onde começar.
- Histórico com desfazer por item ou por lote, os dias que restam e um filtro para o que ainda pode ser desfeito.
- Quarentena com a miniatura de cada imagem, fila, agenda e importação e exportação das configurações em JSON.
- Resumo semanal por e-mail, desligado até cada administrador ligar.
- Painel de rede para multisite.
- Testes na Saúde do Site e detecção de outras ferramentas de SEO, cache e CDN, sem pedidos externos.
- Exportação e exclusão de dados pessoais do WordPress.
- Migração da 2.6 em passos, com relatório e caminho de volta.
- Sitemaps (posts, páginas, termos, autores, imagens e notícias), só em sites que já usavam os deste plugin. Eles saem na versão 4.0.

### Para desenvolvedores

Documentação em inglês.

- [REST API](docs/rest-api.md) para configurações, planos, histórico, quarentena, fila, auditoria, verificação das páginas, links, tráfego, arquivos e atualizações.
- [WP-CLI](docs/wp-cli.md), que só simula enquanto você não usar `--apply`.
- Abilities só de leitura para assistentes, pela Abilities API do WordPress.
- [Hooks](docs/hooks.md) para operações, tarefas, lugares onde a imagem pode estar em uso, robôs de IA, resumo e limites.
- Três capacidades: `faciro_view`, `faciro_run` e `faciro_manage`.

A interface está em inglês, espanhol, alemão, japonês, francês, português (Brasil e Portugal), russo e italiano, pode ser usada pelo teclado e funciona sem JavaScript.

## O que o plugin não faz

- Não apaga anexos nem aplica uma lista que ninguém confirmou.
- Não escreve títulos, descrições nem schema, e não promete posição em buscadores.
- Não muda arquivos que não gravou, a menos que você confirme.
- Não faz pedidos a outros sites, a menos que você inicie ou agende a conferência de links e imagens.
- Não tem conta, chave de licença nem rastreamento de uso.

A lista completa, com o pouco que não pode ser desfeito, está em [What the plugin never does](docs/never.md), em inglês.

## Privacidade

- Os registros não guardam endereço IP, navegador, página de origem nem parâmetros do endereço. As partes do caminho que parecem dado pessoal são trocadas por `[hidden]`. Os registros ficam por 90 dias.
- O histórico guarda o usuário que fez cada mudança e participa da exportação e da exclusão de dados pessoais do WordPress.
- O que as versões antigas registraram sobre visitantes é apagado 30 dias depois de um aviso no painel.
- Nada é enviado a terceiros.

## Perguntas e respostas

### Como encontrar imagens sem uso no WordPress?

Abra Facilitated Routines > Mídia e inicie a simulação da mídia sem uso. Você confere a lista, confirma a quantidade, e as imagens escolhidas vão para a quarentena. Nada é apagado.

### Como verificar links quebrados no WordPress?

Abra Facilitated Routines > Conteúdo > Links e imagens e inicie ou agende a conferência. Um link só entra como quebrado depois de falhar em dois dias diferentes.

### Como saber quais robôs de IA visitam o site em WordPress?

Ligue o registro de IA nas configurações e abra Facilitated Routines > Tráfego > Agentes de IA. Páginas entregues por cache de página inteira podem não chegar ao plugin.

### Em quais idiomas o plugin está disponível?

Inglês, espanhol (Espanha), alemão, japonês, francês, português (Brasil e Portugal), russo e italiano. Outras variantes desses idiomas mostram a interface em inglês.

### Como editar o llms.txt no WordPress?

Abra Facilitated Routines > Arquivos. O editor tem rascunho sugerido, versões anteriores e restauração.

### O plugin substitui um plugin de SEO?

Não. Ele não escreve títulos, meta descriptions nem schema. Funciona junto com o seu plugin de SEO.

## Documentação

Em inglês:

- [Atualizar da 2.6 e voltar](docs/migration.md)
- [O que o plugin nunca faz](docs/never.md)
- [Hooks](docs/hooks.md)
- [REST API](docs/rest-api.md)
- [WP-CLI](docs/wp-cli.md)

## Repositório e versões

Os arquivos do plugin neste repositório são os mesmos do diretório do WordPress.org, que continua como canal de instalação. O histórico de mudanças está no [readme.txt](readme.txt), em inglês.

Toda mudança enviada ao repositório passa por conferências automáticas: sintaxe do PHP 7.4 ao 8.5, testes, padrões de código, análise estática, números de versão iguais em todos os arquivos e [Plugin Check](https://wordpress.org/plugins/plugin-check/) sobre o pacote. O pacote é montado a partir dos arquivos do commit, sem os de desenvolvimento.

## Segurança

Não abra uma issue pública para relatar vulnerabilidade. Escreva em particular pela [página de contato](https://lucasferraz.com/contato/). O prazo de resposta e as versões atendidas estão no [SECURITY.md](SECURITY.md), em inglês.

## Saiba mais

Esta página explica o assunto com mais profundidade.

- [O que inclui a manutenção de site e quanto custa](https://lucasferrazseo.com/blog/sites-para-empresas/manutencao-de-site/) (artigo do blog da Lucas Ferraz SEO): o que a manutenção de site inclui e quem responde por manter o site funcionando.

## Repositórios relacionados

Outros repositórios de código aberto do mesmo autor:

- [wordpress-functions](https://github.com/LucasFerrazSEO/wordpress-functions): Funções e recursos para adicionar ao functions.php do tema WordPress.
- [wordpress-security-tips](https://github.com/LucasFerrazSEO/wordpress-security-tips): Trechos de código para proteger um site WordPress: regras de .htaccess, functions.php e regras de WAF do Cloudflare, sem plugin.
- [privacy-policy-disclaimer-without-wordpress-plugin](https://github.com/LucasFerrazSEO/privacy-policy-disclaimer-without-wordpress-plugin): Aviso de privacidade e cookies para WordPress sem plugin.
- [website-seo-geo-checklists](https://github.com/LucasFerrazSEO/website-seo-geo-checklists): 20 checklists verificáveis (307 itens) para criar e manter sites, cada item ligado à documentação primária.

## Como contribuir

Relatos de erro e sugestões são bem-vindos pelas [Issues do GitHub](https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin/issues). Para enviar código, leia o [CONTRIBUTING.md](CONTRIBUTING.md), em inglês. Dúvidas de uso vão para o [fórum de suporte](https://wordpress.org/support/plugin/facilitated-routines/).

## Autor

[Lucas Ferraz](https://lucasferraz.com) é especialista em SEO, criação de sites e Generative Engine Optimization e fundador da [Lucas Ferraz SEO](https://lucasferrazseo.com). ORCID: [0009-0004-1265-7226](https://orcid.org/0009-0004-1265-7226).

## Licença

GPL-2.0-or-later. Veja o arquivo [LICENSE](LICENSE).
