# 部署与恢复

[首页](../README.md) · [内容发布](publishing.md) · [验收范围](deployment-googol-work.md)

V1 站长请从[安装包](install.md)开始。以下 Compose 构建命令仅供使用候选分支的源码贡献者。已有站点先读[升级流程](upgrade.md)，不能直接用新版镜像启动旧卷。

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
    proxy_set_header X-Forwarded-For $remote_addr;
    proxy_set_header X-Forwarded-Proto $scheme;
    client_max_body_size 520m;
    proxy_read_timeout 300s;
}
```

反向代理和 CDN 的单次请求上限需要容纳上传请求。上例适用于视频分片和常规图片。大视频请走「视频」中的分片入口，直接上传大文件还受各层请求大小和超时配置影响。不要缓存后台、安装向导、Livewire、API、授权媒体或带会话 Cookie 的响应。HTML 与 Pagefind 索引需要及时重新验证，不能把旧索引长期固定在 CDN。

```sh
docker compose up -d --build --wait
docker compose ps
bash ops/blogctl.sh token
```

在私有终端取一次性安装令牌，访问 `/setup`。管理员创建后安装入口将关闭。令牌不要放进截图、仓库或 Issue。未完成初始化时可再次执行 `bash ops/blogctl.sh token`，令牌不再输出到服务日志。

## 可选 MariaDB

仅在全新安装或已做好迁移方案时使用。根目录 `.env` 中提供独立生成的 `DB_PASSWORD` 和 `DB_ROOT_PASSWORD`，不要照抄测试密码。

```sh
docker compose -f compose.yaml -f compose.mariadb.yaml config --quiet
docker compose -f compose.yaml -f compose.mariadb.yaml up -d --build --wait
```

可以在 `.env` 中设置 `COMPOSE_FILE=compose.yaml:compose.mariadb.yaml`，让后续管理工具也始终使用同一数据库。不要在既有 SQLite 站点上直接添加覆盖文件，这不会转换数据库。

## 停写、备份与恢复

- [整站恢复手册](recovery.md)：SQLite 停写检查与 MariaDB 逻辑导出均由 `bash ops/blogctl.sh backup` 统一处理。先在新项目名和独立卷中验证同版本恢复。
- [升级手册](upgrade.md)：在旧站目录使用新包内的工具，必须有 24 小时内已校验的同项目备份，升级失败保持只读，核对通过后由操作者确认放行。不要直接把新容器挂到旧卷，或执行 `docker compose down -v`。
- [迁移内容](content.md) 只处理文章、相册等内容与媒体。它不含账号、留言和密钥，不代替整站备份。

## 发布与排障

1. 构建没有推进时先看 `docker compose ps` 与 `docker compose logs --tail=80 builder`。在私有终端排查，分享前脱敏。手动触发调度：`docker compose exec --user www-data admin php artisan blog:tick`。
2. 普通构建失败保留原静态站；撤回、删除或转为私密时，源站优先暂停静态访问。核对原件、磁盘和发布中心后重新发布，勿手动删除撤回标记。
3. 默认保留当前和最近四个其他成功版本。每小时检查是否需要清理，锁定、排队目标和旧格式不自动删除。过期版本至少隔离 24 小时，复查引用后再清理。媒体统计不含旧格式目录、私有原件、数据库、HTML、备份与镜像。
4. 静态回滚只允许未隔离、校验通过、公开范围仍匹配的已上线版本。回滚授权有效期 15 分钟。锁定不绕过隐私校验；回滚不会还原数据库，下一次发布仍以当前后台内容为准。
