# 部署与恢复

[首页](../README.md) · [内容发布](publishing.md) · [验收范围](deployment-googol-work.md)

## 服务边界

| 服务 | 职责 | 主要数据 |
| --- | --- | --- |
| gateway | 唯一对宿主机开放的入口。公开页面直接读静态文件，后台、留言接口和授权媒体请求交给 PHP。 | 只读 releases 和 admin-public |
| admin | Laravel 12、Filament 5、安装向导、审核、定时发布和快照导出。 | data、exchange、admin-public |
| builder | 单实例 Node 24 构建器。按队列运行 Astro 和 Pagefind，检查完成再切换版本。 | 只读 data，写入 exchange 和 releases |

默认使用 SQLite，不需要 Redis 或外部数据库。请勿把存储卷映射到公开 Web 目录。不要让多个 builder 同时写同一个发布卷。

## 配置公网域名

先把域名指向服务器并配置 TLS。首次启动前将根目录的 `.env.example` 复制为 `.env`，例如：

```dotenv
APP_URL=https://blog.example.org
APP_BIND=127.0.0.1
APP_PORT=8080
SESSION_SECURE_COOKIE=true
```

本地纯 HTTP 试用时保留 `SESSION_SECURE_COOKIE=false`。安装向导里的站点地址应当与公开地址一致，包含协议，不带路径。换域名时同步更新根目录配置和后台「站点设置」，重新创建容器并重新发布。检查 canonical、RSS 与站点地图中的域名。

下例用于已配置证书的 **宿主机 Nginx HTTPS server 块**，并非用于另一个容器内。转发整个站点，保持前后台同源：

```nginx
location / {
    proxy_pass http://127.0.0.1:8080;
    proxy_http_version 1.1;
    proxy_set_header Host $http_host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    client_max_body_size 64m;
    proxy_read_timeout 180s;
}
```

反向代理和 CDN 的单次请求上限需要容纳上传请求。上例适用于视频分片和常规图片。大视频请走「视频」中的分片入口，直接上传大文件还受各层请求大小和超时配置影响。不要缓存后台、安装向导、Livewire、API、授权媒体或带会话 Cookie 的响应。HTML 与 Pagefind 索引需要及时重新验证，不能把旧索引长期固定在 CDN。

```sh
docker compose up -d --build
docker compose ps
docker compose logs admin
```

从首次启动日志取一次性安装令牌，访问 `/setup`。管理员创建后安装入口将关闭。令牌不要放进截图、仓库或 Issue。未完成初始化且最初的日志已轮转时，可以在受信任的终端用 `docker compose exec --user www-data admin cat storage/app/setup-token` 查看尚未使用的令牌。

## 可选 MariaDB

仅在全新安装或已做好迁移方案时使用。根目录 `.env` 中提供独立生成的 `DB_PASSWORD` 和 `DB_ROOT_PASSWORD`，不要照抄测试密码。

```sh
docker compose -f compose.yaml -f compose.mariadb.yaml config --quiet
docker compose -f compose.yaml -f compose.mariadb.yaml up -d --build
```

以后也要传入相同的两个 Compose 文件。[安装测试](https://github.com/Googolwork/googol-blog/actions/workflows/ci.yml)使用全新的 MariaDB 11.4 数据卷。**添加覆盖文件不会自动把 SQLite 里的数据转换为 MariaDB。** 以下备份步骤适用于默认 SQLite；MariaDB 需要额外做一致性数据库导出、恢复和验证。

## 停写备份

以下命令适用于 Linux / macOS 的 POSIX shell。确认「发布中心」没有在途任务，使用与部署时相同的项目目录、Compose 项目名和配置。先单独安全保存根目录 `.env` 和代码版本。示例通过服务挂载的卷导出，与目录名无关。

```sh
set -eu
umask 077
backup="$PWD/backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$backup"
docker compose stop admin builder
trap 'docker compose start admin builder' EXIT
docker compose run --rm -T --no-deps --entrypoint tar admin -czf - -C /var/www/html/storage . > "$backup/data.tgz"
docker compose run --rm -T --no-deps --entrypoint tar builder -czf - -C /releases . > "$backup/releases.tgz"
tar -tzf "$backup/data.tgz" > /dev/null
tar -tzf "$backup/releases.tgz" > /dev/null
docker compose start admin builder
trap - EXIT
```

停写期间静态页面仍可访问，后台及留言服务短暂停用。数据卷含 SQLite、私密文件和持久应用密钥；发布卷可能含已撤回的历史公开内容。两者都应加密并异地保管。切勿将备份或 `.env` 提交到 Git。不要用 `docker compose down -v` 升级。

## 在全新项目演练恢复

选择从未使用过的 Compose 项目名和空闲端口，使用备份时相同的代码版本与可信备份。下面的命令只在**新项目**创建卷。不要在生产项目或非空目录中解压。演练环境仅绑定回环地址，正式切换前重新核对域名与安全 Cookie。

```sh
set -eu
export COMPOSE_PROJECT_NAME="blog-restore-$(date +%s)"
export APP_BIND=127.0.0.1 APP_PORT=18080 APP_URL=http://localhost:18080 SESSION_SECURE_COOKIE=false
backup="/absolute/path/to/backup"
docker compose build
docker compose run --rm -T --no-deps --entrypoint tar admin -xzf - -C /var/www/html/storage < "$backup/data.tgz"
docker compose run --rm -T --no-deps --entrypoint tar builder -xzf - -C /releases < "$backup/releases.tgz"
docker compose up -d
docker compose ps
```

访问演练端口，核对登录、文章数量、相册和视频。检查私密条目的公开路径返回 404，再从后台发起一次重建。操作完退出演练用的终端，避免把临时环境变量带回生产操作。

## 升级与排障

1. 完成备份，记录当前 Git 版本和发布中心中的有效静态版本。
2. 检查本地改动，获取目标版本。使用干净工作区时可用 `git pull --ff-only`。
3. 运行 `docker compose up -d --build`。若 admin 被重新创建，执行 `docker compose restart gateway`，让网关重新解析 PHP 服务地址。
4. 在「发布中心」点「重新发布」。仅升级 builder 并不会自动替换已存在的静态版本。
5. 检查 `/`、`/admin/login`、`/rss.xml`、`/sitemap-index.xml` 和站内搜索。回滚发布中心的版本只会切换静态目录，不会恢复数据库或 PHP 代码。

构建没有推进时先看 `docker compose ps` 与 `docker compose logs --tail=80 builder`。手动触发调度使用 `docker compose exec --user www-data admin php artisan blog:tick`，避免让 root 创建调度器无法写入的锁文件。监测磁盘余量，静态历史版本还会占用空间，大量视频尤其需要留意。
