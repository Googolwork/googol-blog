# GOOGOL Blog · 候选版安装

仅用于新建测试站。请使用 GitHub Releases 附带的 `googol-blog-<版本>.tar.gz` 与 `SHA256SUMS`，不要选 GitHub 自动生成的 Source code。支持单机 Linux x86_64 / aarch64、Docker Engine 与 Compose 插件 2.24 以上，需 Bash、GNU coreutils、tar、gzip、flock。无需 PHP、Node、Git 或 GitHub 账号。

## 新建站点

在只放这两个下载文件的空目录中操作。先比对发布页摘要，再执行：

```bash
sha256sum -c SHA256SUMS
tar -xzf googol-blog-*.tar.gz
cd googol-blog-*/
umask 077
cp -n .env.example .env
```

编辑 `.env`，增加固定、独立的项目名，例如 `COMPOSE_PROJECT_NAME=my-blog`。本机体验默认用 SQLite，回环地址为 `http://localhost:8080`。使用远程主机时，先从个人电脑运行 `ssh -L 8080:127.0.0.1:8080 用户@服务器` 再在本机打开。如果端口已用，调整 APP_PORT、APP_URL 和转发端口。不要把后台直接暴露到公网。

- 正式域名须先配 HTTPS 反向代理。将 APP_URL 改成不含路径的完整 HTTPS 地址，SESSION_SECURE_COOKIE 改成 true，反代传递 Host 与 X-Forwarded-Proto，指向本机 APP_PORT，删除访客伪造的代理头。保留 APP_BIND=127.0.0.1。代理允许 520 MiB 请求体，超时时间至少 300 秒。
- 可选 MariaDB：在**首次启动前**给 `.env` 增加 `COMPOSE_FILE=compose.yaml:compose.mariadb.yaml`，用两次 `openssl rand -hex 32` 的独立输出分别设置 DB_PASSWORD、DB_ROOT_PASSWORD。不支持给运行中的 SQLite 实例直接换库。

```bash
bash ops/blogctl.sh install
bash ops/blogctl.sh token
```

第一条命令包含检查、按摘要拉取和启动。第二条只在可信终端内显示一次性安装令牌，不要截屏或转发。访问 [安装向导](http://localhost:8080/setup)（已配域名时用自己的地址），设置站名、作者、时区与管理员。没有预设账号或密码，成功后令牌立即失效。进入 [/admin](http://localhost:8080/admin)，在发布中心等待首次发布完成。空白站可从工作台预览并导入示例。

## 常见问题

- 检查配置：`bash ops/blogctl.sh check`。查看服务：`docker compose ps`。已有站点不要反复运行 install；曾中途退出先核对项目名、数据卷与日志。停机重启用 `docker compose stop` 和 `docker compose start`，勿用 `down -v`。
- 权限问题：在有本机 Docker 权限的可信管理员终端运行。不要随意给 Web 进程挂载 Docker 接口。
- 拿不到镜像：确认主机能访问 ghcr.io 和 Docker Hub，勿替换为 latest 或来路不明的镜像。保存本版安装包、.env 和经过验证的私有备份。
- [内容包](docs/content.md) · [备份与恢复](docs/recovery.md) · [升级与退回](docs/upgrade.md) · [试用记录](docs/trial.md)
- [项目仓库](https://github.com/Googolwork/googol-blog) · [发行页面](https://github.com/Googolwork/googol-blog/releases) · hello@googol.work
