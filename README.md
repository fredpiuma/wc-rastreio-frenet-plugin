# WC Rastreio Frenet

Plugin para WooCommerce que adiciona campo de código de rastreio nos pedidos e envia automaticamente um e-mail ao cliente com o link de acompanhamento via Frenet.

## Funcionalidades

- Metabox "Rastreio Frenet" na tela de edição do pedido no painel administrativo
- Botão de rastreio integrado às páginas de pedidos no front-end (Minha Conta e Shortcode de Rastreamento)
- Detecção automática da transportadora pelo padrão do código de rastreio:
  - **Correios** — formato `AA000000000AA` (ex: `AB123456789BR`) → `https://rastreio.frenet.com.br/COR/`
  - **Loggi** — 8 caracteres alfanuméricos (ex: `NSWC7NR6`) → `https://rastreio.frenet.com.br/LOG/`
  - **J&T Standard** — 15 dígitos numéricos (ex: `888030733163445`) → `https://rastreio.frenet.com.br/JTE/`
- E-mail automático ao cliente quando o código é adicionado ou atualizado
- Formatação automática do código (maiúsculas, remoção de espaços)
- Página de configurações em **WooCommerce → Rastreio Frenet** com o modo de
  rastreio: link externo da Frenet ou embutido no próprio site
- Shortcode `[rastreio_frenet_cpf]` — página de rastreio por CPF
- Compatível com HPOS (High-Performance Order Storage) do WooCommerce

## Requisitos

- WordPress 5.6 ou superior
- PHP 7.4 ou superior
- WooCommerce ativo

## Instalação

**[Baixar o plugin (zip da última versão)](https://github.com/fredpiuma/wc-rastreio-frenet-plugin/releases/latest/download/wc-rastreio-frenet.zip)**

Esse zip tem só os arquivos do plugin. Não use o "Source code (zip)" do GitHub para instalar: ele traz arquivos de desenvolvimento e a pasta fica com o nome errado.

### Pelo painel do WordPress

1. Baixe o zip pelo link acima.
2. Em **Plugins → Adicionar novo → Enviar plugin**, escolha o arquivo e clique em **Instalar agora**.
3. Ative o **WC Rastreio Frenet**.

Para atualizar, envie o zip da versão nova da mesma forma e confirme a substituição da versão instalada.

### Pelo WP-CLI

```bash
wp plugin install https://github.com/fredpiuma/wc-rastreio-frenet-plugin/releases/latest/download/wc-rastreio-frenet.zip --force --activate
```

O mesmo comando instala e atualiza: o `--force` substitui a versão instalada pela última, já que o plugin não tem atualização automática pelo painel.

Requer WordPress 5.6+, PHP 7.4+ e WooCommerce ativo. Histórico de versões no [CHANGELOG](CHANGELOG.md).

## Como usar

1. Acesse um pedido em **WooCommerce → Pedidos**
2. No painel lateral, localize a metabox **Rastreio Frenet**
3. Insira o código de rastreio e salve o pedido
4. O cliente receberá automaticamente um e-mail com o código e o link de rastreamento

O e-mail só é disparado quando o código é inserido pela primeira vez ou alterado.

## Rastreio por CPF (shortcode)

Insira o shortcode `[rastreio_frenet_cpf]` em qualquer página. O cliente informa o
CPF e o plugin busca os pedidos em seu nome dos **últimos 60 dias**, do mais recente
para o mais antigo, consultando o link de rastreio da Frenet de cada um.

O loop para no primeiro pedido já entregue — ou seja, se o pedido mais recente já
foi entregue, apenas ele é exibido; se ainda não, os pedidos seguintes também são
mostrados até encontrar um entregue.

De cada consulta são exibidos apenas os blocos `.tracking-result-header` e
`.tracking-result-timeline` da página da Frenet. O resultado é armazenado em cache
(transient) por 30 minutos.

Pedidos que ainda não têm código de rastreio exibem uma mensagem com o status do
pedido em vez do card de rastreio — por exemplo, "Seu pedido #1234 está aguardando
pagamento." ou "Seu pedido #1234 teve o pagamento confirmado e está em separação
para envio." — e a busca continua pelos pedidos seguintes.

## Configuração

Em **WooCommerce → Rastreio Frenet**:

- **Modo de rastreio** — quando desmarcado, o botão de rastreio abre o link externo
  da Frenet; quando marcado, o andamento da entrega é exibido embutido no site

## Configuração do E-mail

O template do e-mail pode ser configurado em **WooCommerce → Configurações → E-mails → Código de Rastreio Frenet**, onde é possível personalizar assunto, título e formato (HTML, texto simples ou multipart).

## Autor

**Frederico de Castro**
[https://www.fredericodecastro.com.br/links](https://www.fredericodecastro.com.br/links)

## Licença

GPL-2.0-or-later

---

### Precisa de uma solução sob medida para a sua loja?

Desenvolvo plugins, integrações e melhorias para WordPress e WooCommerce, do checkout ao pós-venda. Me conte o que você precisa e vamos encontrar o melhor caminho para o seu projeto.

**Frederico de Castro** · Senior Web Developer & Software Architect

[![Fale comigo no WhatsApp](https://img.shields.io/badge/Fale_comigo_no_WhatsApp-25D366?style=for-the-badge&logo=whatsapp&logoColor=white)](https://wa.me/5511914636944)
[![E-mail](https://img.shields.io/badge/E--mail-D14836?style=for-the-badge&logo=gmail&logoColor=white)](mailto:contato@fredericodecastro.com.br)
[![Site](https://img.shields.io/badge/Site-1F2937?style=for-the-badge&logo=googlechrome&logoColor=white)](https://www.fredericodecastro.com.br/links/)
[![LinkedIn](https://img.shields.io/badge/LinkedIn-0A66C2?style=for-the-badge)](https://www.linkedin.com/in/fredericodecastro/)
[![Telegram](https://img.shields.io/badge/Telegram-2CA5E0?style=for-the-badge&logo=telegram&logoColor=white)](https://t.me/fredericomdecastro)
