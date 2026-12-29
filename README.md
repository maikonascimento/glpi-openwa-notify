# GLPI OpenWA Notify

Plugin para o [GLPI](https://glpi-project.org/) que envia notificações por **WhatsApp** usando o [OpenWA](https://github.com/rmyndharis/OpenWA), um gateway de API do WhatsApp auto-hospedado.

- 🆕 **Chamado aberto**: avisa o solicitante, os técnicos e grupos atribuídos e destinatários extras (inclusive grupos do WhatsApp).
- 💬 **Novo acompanhamento**: avisa as mesmas pessoas, sem mandar para quem escreveu e sem expor acompanhamentos privados ao solicitante.

Software livre, sob a licença **GPLv3 ou posterior**. Use, modifique e distribua à vontade.

![Tela de configuração](docs/img/00-visao-geral.png)

## Recursos

- Telefone obtido do cadastro do usuário no GLPI (Celular, Telefone ou Telefone 2), com DDI automático.
- Destinatários extras: números fixos ou grupos do WhatsApp (`...@g.us`).
- Modelos de mensagem editáveis, com variáveis (`{id}`, `{title}`, `{url}` etc.) e formatação do WhatsApp (`*negrito*`).
- **Fila com novas tentativas**: se o OpenWA estiver fora do ar, o chamado é aberto normalmente e a tarefa automática reenvia depois (até 5 tentativas), **sem duplicar mensagens**: cada envio leva uma `Idempotency-Key`.
- Chave da API guardada **criptografada** com a chave do GLPI.
- Botão de **envio de teste**, contador da fila e últimos erros na própria tela de configuração.
- Log em `files/_log/openwanotify.log`.

## Requisitos

| | Versão |
|---|---|
| GLPI | 10.0.x (testado no 10.0.20) |
| PHP | 8.0 ou superior, com a extensão `curl` |
| OpenWA | Gateway [rmyndharis/OpenWA](https://github.com/rmyndharis/OpenWA) (testado com a API da v0.40.0) |

O GLPI 11 está na faixa de versões aceitas, mas ainda não foi testado.

## Instalação rápida

A pasta do plugin dentro do GLPI **precisa se chamar `openwanotify`**.

```bash
cd /var/www/glpi/plugins
git clone https://github.com/maikonascimento/glpi-openwa-notify.git openwanotify
chown -R www-data:www-data openwanotify
```

Depois, em **Configurar → Plug-ins**, clique em **Instalar**, depois em **Ativar**, e abra a configuração clicando no nome do plugin.

O passo a passo completo, com prints de cada seção, está em **[docs/COMO-USAR.md](docs/COMO-USAR.md)**.

## Exemplo de mensagem

```
🆕 *Novo chamado #42*
*Título:* Impressora do RH não imprime
*Solicitante:* Ana Souza
*Entidade:* Entidade raiz
*Prioridade:* Média

A impressora parou depois da troca do toner.

🔗 https://glpi.exemplo.com.br/front/ticket.form.php?id=42
```

## Estrutura

| Arquivo | Função |
|---|---|
| `setup.php` | Identificação do plugin e registro dos hooks |
| `hook.php` | Instalação e desinstalação (tabela da fila, tarefa automática) |
| `inc/config.class.php` | Valores padrão e leitura da configuração |
| `inc/notifier.class.php` | Destinatários, mensagem, fila e envio |
| `front/config.form.php` | Tela de configuração |

## Aviso

O OpenWA usa o WhatsApp Web, que não é uma API oficial. O WhatsApp pode bloquear números usados para envio automatizado em massa. Use com bom senso: este plugin envia apenas mensagens de serviço para pessoas envolvidas nos chamados.

Este projeto não tem vínculo com o GLPI, o OpenWA ou o WhatsApp.

## Contribuindo

Issues e pull requests são bem-vindos.

## Licença

[GNU General Public License v3.0 ou posterior](LICENSE).
