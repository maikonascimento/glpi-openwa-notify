# Como usar

Guia completo de instalação e configuração do **GLPI OpenWA Notify**. Todos os dados nas imagens são fictícios.

1. [Preparar o OpenWA](#1-preparar-o-openwa)
2. [Instalar o plugin](#2-instalar-o-plugin)
3. [Configurar a conexão](#3-configurar-a-conexão)
4. [Abertura de chamado](#4-abertura-de-chamado)
5. [Novo acompanhamento](#5-novo-acompanhamento)
6. [Comportamento, teste e fila](#6-comportamento-teste-e-fila)
7. [Cadastro de telefones no GLPI](#7-cadastro-de-telefones-no-glpi)
8. [Tarefa automática (cron)](#8-tarefa-automática-cron)
9. [Atualizar e desinstalar](#9-atualizar-e-desinstalar)
10. [Solução de problemas](#10-solução-de-problemas)

---

## 1. Preparar o OpenWA

O plugin usa o gateway [OpenWA](https://github.com/rmyndharis/OpenWA). No painel do OpenWA:

1. **Crie uma sessão** e anote o **ID** dela. O ID é diferente do nome exibido; ele aparece nos detalhes da sessão e na resposta de `GET /api/sessions`.
2. **Conecte o número**: inicie a sessão e escaneie o QR code pelo WhatsApp do celular que vai enviar as mensagens (*Aparelhos conectados → Conectar um aparelho*). Espere o status ficar `CONNECTED`.
3. **Crie uma API key** com permissão de envio para essa sessão. Se a chave tiver lista de chats permitidos, inclua nela todos os números e grupos que vão receber as mensagens.

Para conferir se tudo está certo, rode no servidor do GLPI (troque a URL e a chave):

```bash
curl --max-time 10 https://wa.exemplo.com.br/api/sessions -H "X-API-Key: SUA_CHAVE"
```

A resposta deve listar a sessão com `"status": "CONNECTED"`.

> **Porta:** a porta padrão do OpenWA é a `2785`. Se ele estiver atrás de um proxy reverso (Nginx, Traefik, Coolify…), use só o domínio, sem a porta: `https://wa.exemplo.com.br`.

## 2. Instalar o plugin

A pasta dentro de `glpi/plugins/` **precisa se chamar `openwanotify`**.

**Com git:**

```bash
cd /var/www/glpi/plugins
git clone https://github.com/maikonascimento/glpi-openwa-notify.git openwanotify
chown -R www-data:www-data openwanotify
```

**Sem git:** baixe o ZIP do repositório (botão *Code → Download ZIP*), descompacte, **renomeie a pasta para `openwanotify`** e copie para `glpi/plugins/`.

Depois, no GLPI, vá em **Configurar → Plug-ins**, clique em **Instalar** e depois em **Ativar**. Para abrir a configuração, clique no nome **OpenWA Notify**.

A instalação cria a tabela `glpi_plugin_openwanotify_queues` e a tarefa automática `sendqueue`.

## 3. Configurar a conexão

![Conexão](img/01-conexao.png)

| Campo | O que colocar |
|---|---|
| **Ativar notificações** | Marque só depois que o **Enviar teste** funcionar. Vem desligado. |
| **URL base do OpenWA** | Endereço do OpenWA, sem barra no final. Ex.: `https://wa.exemplo.com.br` ou `http://192.168.0.10:2785`. |
| **ID da sessão** | O ID da sessão no OpenWA (não o nome exibido). |
| **Caminho do endpoint** | Deixe `/api/sessions/{session}/messages/send-text`. O `{session}` é trocado pelo ID da sessão. |
| **Formato do JSON** | `OpenWA Gateway: {"chatId","text"}`. As outras opções existem para outros gateways. |
| **Nome do header da chave** | `X-API-Key` |
| **Chave da API** | Cole a chave. Depois de salva, o campo aparece vazio: deixar em branco mantém a chave atual. Para removê-la, marque **apagar chave**. |
| **Timeout** | Tempo máximo de espera por envio, em segundos. O padrão é 30: o WhatsApp Web às vezes demora para responder. |
| **Verificar certificado SSL** | Deixe marcado. Desmarque só se o OpenWA usar certificado autoassinado. |
| **DDI padrão** | `55` para o Brasil. É adicionado a números com até 11 dígitos. |

Clique em **Salvar** no fim da página.

## 4. Abertura de chamado

![Abertura de chamado](img/02-abertura-chamado.png)

| Campo | Efeito |
|---|---|
| **Notificar solicitante(s)** | Confirma a abertura para quem pediu o chamado. |
| **Notificar técnicos/grupos atribuídos** | Avisa os técnicos e os membros dos grupos atribuídos. |
| **Destinatários extras** | Números ou grupos do WhatsApp que recebem todo chamado novo, um por linha. |
| **Modelo da mensagem** | Texto enviado. Veja as variáveis na seção 6. |

> **Dica:** na abertura, normalmente ainda não há técnico atribuído, então a opção de atribuídos costuma não encontrar ninguém. A forma mais prática de avisar a equipe é criar um **grupo do WhatsApp com os técnicos** e colocar o ID dele (`120363000000000001@g.us`) em **Destinatários extras**. O número conectado ao OpenWA precisa fazer parte do grupo.

## 5. Novo acompanhamento

![Novo acompanhamento](img/03-acompanhamento.png)

| Campo | Efeito |
|---|---|
| **Notificar solicitante(s)** | O solicitante recebe as respostas do chamado. |
| **Notificar técnicos/grupos atribuídos** | Os técnicos recebem quando o solicitante (ou outro técnico) responde. |
| **Não notificar o autor do acompanhamento** | Quem escreveu não recebe a própria mensagem. |
| **Acompanhamentos privados** | *Só técnicos e extras* (padrão): o solicitante não recebe. *Não notificar*: ninguém recebe. *Notificar todos*: inclusive o solicitante. |
| **Destinatários extras** | Números ou grupos que recebem todo acompanhamento. |
| **Modelo da mensagem** | Texto enviado. |

Só acompanhamentos de **chamados** são notificados (não de problemas ou mudanças).

## 6. Comportamento, teste e fila

![Comportamento, teste e fila](img/04-comportamento-teste-fila.png)

| Campo | Efeito |
|---|---|
| **Enviar na hora** | Envia logo após salvar o chamado. Desmarcado, quem envia é só a tarefa automática (a cada minuto). |
| **Tamanho máximo do conteúdo** | Corta a descrição longa e termina com `…`. `0` = sem limite. |

**Variáveis dos modelos:**

| Variável | Valor |
|---|---|
| `{id}` | Número do chamado |
| `{title}` | Título |
| `{content}` | Descrição do chamado ou texto do acompanhamento, sem HTML |
| `{requester}` | Nome(s) do(s) solicitante(s) |
| `{author}` | Quem abriu o chamado ou escreveu o acompanhamento |
| `{entity}` | Entidade |
| `{priority}` | Prioridade |
| `{status}` | Status |
| `{url}` | Link do chamado (configure a **URL da aplicação** em *Configurar → Geral*) |
| `{private}` | `Privado` ou `Público` (só em acompanhamentos) |

Formatação do WhatsApp funciona nos modelos: `*negrito*`, `_itálico_`, `~riscado~`.

**Teste e fila:**

- **Enviar teste**: digite um número (ex.: `11988887777`) e clique. A mensagem de sucesso ou o erro do OpenWA aparece no topo da página.
- **Fila**: contagem das mensagens em cada estado:

  | Estado | Significado |
  |---|---|
  | **Pendentes** | Ainda não saíram. A tarefa automática tenta de novo a cada minuto, até 5 vezes. |
  | **Enviando** | Um processo está enviando agora. Se ficar preso mais de 10 minutos, volta para pendente. |
  | **Enviadas** | O OpenWA confirmou o envio. |
  | **Incertas** | O OpenWA respondeu que a mensagem **pode ter saído**. Não são reenviadas sozinhas, para não duplicar: confira no WhatsApp. |
  | **Falharam** | Esgotaram as 5 tentativas. |

- **Processar pendentes agora**: força o envio da fila sem esperar a tarefa automática.
- Abaixo do contador aparecem os **últimos erros**, com o destinatário e a resposta do OpenWA.

**Sem mensagens duplicadas:** cada mensagem da fila vai ao OpenWA com um cabeçalho `Idempotency-Key` fixo. Se o plugin tentar de novo uma mensagem que já tinha saído (por exemplo, depois de um tempo esgotado), o OpenWA devolve a resposta do primeiro envio em vez de mandar outra vez. Além disso, cada linha da fila é reservada antes do envio, então o envio imediato, a tarefa automática e o botão **Processar pendentes agora** nunca enviam a mesma mensagem ao mesmo tempo.

## 7. Cadastro de telefones no GLPI

O plugin lê, nesta ordem, os campos **Celular**, **Telefone** e **Telefone 2** do usuário (*Administração → Usuários*). Usuários inativos são ignorados.

Formatos aceitos:

| Cadastrado | Enviado para |
|---|---|
| `(11) 98888-7777` | `5511988887777@c.us` |
| `11988887777` | `5511988887777@c.us` |
| `+55 11 98888-7777` | `5511988887777@c.us` |
| `120363000000000001@g.us` (só em extras) | grupo, sem alteração |

Números com até 11 dígitos recebem o DDI padrão. Números com `+` são usados como estão.

## 8. Tarefa automática (cron)

A tarefa **sendqueue** (*Configurar → Ações automáticas*) roda a cada minuto. Ela reenvia as mensagens pendentes (até 5 tentativas no total), devolve para a fila as que ficaram presas em "enviando" e apaga da fila as mensagens enviadas há mais de 30 dias.

Para ela rodar mesmo sem ninguém usando o GLPI, configure o cron do sistema:

```
* * * * * www-data php /var/www/glpi/front/cron.php
```

e mude o modo da tarefa para **CLI** em *Ações automáticas → sendqueue*.

## 9. Atualizar e desinstalar

**Atualizar:**

```bash
cd /var/www/glpi/plugins/openwanotify
git pull
```

Se o GLPI mostrar o botão **Atualizar** em *Configurar → Plug-ins*, clique nele. A configuração é mantida.

**Desinstalar:** em *Configurar → Plug-ins*, clique em **Desinstalar**. Isso apaga a fila, a configuração e a tarefa automática.

## 10. Solução de problemas

Os registros ficam em `files/_log/openwanotify.log`:

```bash
tail -n 30 /var/www/glpi/files/_log/openwanotify.log
```

Cada chamado ou acompanhamento gera uma linha como `ticket_add Ticket #42: 2 destinatário(s) ...`.

| Sintoma ou erro | Causa provável |
|---|---|
| `HTTP 401: Invalid API key` | Chave errada ou desativada no OpenWA. Cole de novo e salve. |
| `HTTP 403: API key not authorized for this session` | O **ID da sessão** está errado ou a chave não tem acesso a essa sessão. |
| `HTTP 403` em um número específico | A chave tem lista de chats permitidos e o número/grupo não está nela. |
| `HTTP 409: IDEMPOTENCY_OUTCOME_UNKNOWN` (mensagem **incerta**) | O OpenWA teve uma falha depois de entregar a mensagem ao WhatsApp. Confira no chat; o plugin não reenvia sozinho. |
| `Tempo esgotado esperando o OpenWA` | O pedido chegou, mas a resposta demorou mais que o **Timeout**. A nova tentativa não duplica a mensagem. Se acontecer muito, aumente o Timeout. |
| `HTTP 400: Session '...' is not active` | Sessão desconectada, ou foi usado o **nome** da sessão em vez do **ID**. |
| `cURL: Connection timed out` | O servidor do GLPI não alcança a URL. Confira a porta (com proxy reverso, use só o domínio). |
| Teste diz que enviou, mas nada chega | Confira o número. Em alguns DDDs a conta do WhatsApp foi criada sem o 9º dígito; teste também sem ele. |
| Log mostra `0 destinatário(s)` | Ninguém do chamado tem telefone no cadastro, ou nenhuma opção de destinatário está marcada. |
| Log mostra `notificações desativadas` | Marque **Ativar notificações** e salve. |
| Nenhuma linha nova no log | O plugin não está ativado em *Configurar → Plug-ins*. |
| Link `{url}` errado | Ajuste a **URL da aplicação** em *Configurar → Geral*. |
