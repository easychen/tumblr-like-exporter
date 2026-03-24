# Tumblr like 图片备份工具

纯 PHP 8+ 命令行工具，用于导出 Tumblr 点赞页或公开博客中的图片 / 视频链接，并批量下载到本地。项目已经移除 `robo.phar` 与 Robo 任务依赖。

## 环境要求

- PHP 8.0+
- Composer
- 终端环境可以正常访问 Tumblr

## 安装

```bash
git clone https://github.com/easychen/tumblr-like-exporter.git
cd tumblr-like-exporter
composer install
```

在项目根目录创建 `cookie.txt`，写入你当前 Tumblr 登录会话的完整 cookie。

## 项目结构

```text
.
├── index.php
├── src/
│   ├── DownloadService.php
│   ├── ExportService.php
│   └── TumblrClient.php
└── composer.json
```

## 用法

### 导出自己账号的点赞内容

```bash
php index.php export
```

### 导出公开博客的点赞内容

```bash
php index.php export --blog=博客名
```

也可以直接传完整 URL：

```bash
php index.php export --blog=https://www.tumblr.com/blog/modomoduo
```

### 从 `next.txt` 继续导出

```bash
php index.php export --resume
```

### 导出时同时包含视频

```bash
php index.php export video
```

### 下载已导出的文件

```bash
php index.php download
```

### 生成纯文本列表

```bash
php index.php save2txt
```

## 运行后生成的文件

- `images.json`：已发现的媒体 URL 列表
- `download.json`：待下载队列
- `images.txt`：纯文本导出结果
- `next.txt`：下一个待抓取页面，用于断点续跑
- `photos/`：下载后的文件目录

## 如何找到 cookie

- 在浏览器中登录 Tumblr。
- 打开开发者工具。
- 在 `Network` 面板中找到一个已登录请求。
- 复制请求头里的 `cookie` 值，并保存到 `cookie.txt`。
