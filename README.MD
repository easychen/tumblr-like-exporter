# Tumblr Like Exporter

CLI moderno em PHP puro para exportar likes do Tumblr via API com Guzzle, usando cookie de sessão do navegador em vez de OAuth, sem `robo.phar` e sem dependência do Robo.

[中文说明](README_CN.MD)

## Requisitos

- PHP 8.0+
- Composer
- Acesso ao Tumblr no ambiente onde o comando será executado

## Instalação

```bash
git clone https://github.com/easychen/tumblr-like-exporter.git
cd tumblr-like-exporter
composer install
```

Crie um arquivo `cookie.txt` na raiz do projeto com o valor completo do cookie da sua sessão do Tumblr.

## Estrutura do projeto

```text
.
├── index.php
├── src/
│   ├── DownloadService.php
│   ├── ExportService.php
│   └── TumblrClient.php
└── composer.json
```

## Uso

### Exportar likes da sua conta

```bash
php index.php export
```

### Exportar a partir de um offset específico

```bash
php index.php export --offset=40
```

### Continuar uma coleta interrompida

```bash
php index.php export --resume
```

### Baixar imagens dos posts exportados

```bash
php index.php download
```

### Gerar uma lista em texto

```bash
php index.php save2txt
```

## Arquivos gerados

- `storage/data.json`: dados exportados da API de likes, com metadados de paginação
- Em respostas HTTP diferentes de `200`, o cliente escreve o corpo retornado em stderr para depuração básica
- `images.json`: lista consolidada de URLs de mídia encontradas nos likes exportados
- `images.txt`: exportação em texto simples
- `storage/images/`: diretório das imagens baixadas a partir de `storage/data.json`

## Como obter o cookie

- Abra o Tumblr logado no navegador.
- Abra as ferramentas de desenvolvedor.
- Na aba de rede (`Network`), copie o cabeçalho `cookie` de uma requisição autenticada.
- Salve o conteúdo copiado em `cookie.txt`.
