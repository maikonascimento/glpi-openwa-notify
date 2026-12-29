# Changelog

## 1.3.0 — 2026-12-29
- **Corrige mensagens enviadas que ficavam como pendentes e eram reenviadas.** Um tempo esgotado ou uma resposta de erro do OpenWA depois da entrega deixava a mensagem pendente, e o "Processar pendentes" ou a tarefa automática mandava de novo.
- Cada envio leva um cabeçalho `Idempotency-Key` fixo por mensagem: uma nova tentativa recebe a resposta do primeiro envio em vez de enviar outra vez.
- Cada linha da fila é reservada antes do envio, então envio imediato, tarefa automática e botão não enviam a mesma mensagem ao mesmo tempo. Linhas presas em "enviando" por mais de 10 minutos voltam para a fila.
- Novo estado **Incerta**: quando o OpenWA diz que a mensagem pode ter saído (`409 IDEMPOTENCY_OUTCOME_UNKNOWN`), ela não é reenviada automaticamente.
- Timeout padrão passa de 10 para 30 segundos (instalações com 10 são atualizadas).

## 1.2.0 — 2026-12-29
- Primeira versão pública.
- Licença GPLv3+, documentação e prints da configuração.

## 1.1.2
- Corrige gravação na fila no GLPI 10 quando o texto tem apóstrofo (`'`).
- Log de cada disparo em `files/_log/openwanotify.log`.

## 1.1.1
- Corrige o envio da chave da API ainda criptografada (erro HTTP 401).

## 1.1.0
- Suporte ao OpenWA Gateway (rmyndharis/OpenWA): sessão, `X-API-Key`, `{"chatId","text"}`.
- Aceita IDs `@lid`.

## 1.0.0
- Notificação de abertura de chamado e de novo acompanhamento, com fila e tarefa automática.
