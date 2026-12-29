# Changelog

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
