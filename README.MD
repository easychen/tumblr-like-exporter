# Tumblr Like Exporter

CLI moderno em PHP puro para exportar imagens e vídeos curtidos no Tumblr, sem `robo.phar` e sem dependência do Robo.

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

### Exportar likes de outro blog público

```bash
php index.php export --blog=nome-do-blog
```

Você também pode informar uma URL completa:

```bash
php index.php export --blog=https://www.tumblr.com/blog/one-of-your-blog-name
```

### Continuar uma coleta interrompida

```bash
php index.php export --resume
```

### Incluir vídeos durante a exportação

```bash
php index.php export video
```

### Baixar arquivos exportados

```bash
php index.php download
```

### Gerar uma lista em texto

```bash
php index.php save2txt
```

## Arquivos gerados

- `images.json`: lista consolidada de URLs encontradas
- `download.json`: fila restante de downloads
- `images.txt`: exportação em texto simples
- `next.txt`: URL da próxima página para retomar a coleta
- `photos/`: diretório de arquivos baixados

## Como obter o cookie

- Abra o Tumblr logado no navegador.
- Abra as ferramentas de desenvolvedor.
- Na aba de rede (`Network`), copie o cabeçalho `cookie` de uma requisição autenticada.
- Salve o conteúdo copiado em `cookie.txt`.
