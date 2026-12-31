# 站长操作：备份与恢复演练

以下操作面向单机 Linux 的官方 Compose 配置。在部署目录执行，需要 Bash、Docker Compose v2、GNU tar、gzip、coreutils 和 flock。不要在第三方改写的卷或共享数据库上执行。在源码安装中先从相同提交构建镜像；发行版用同一版本的镜像清单。必须使用可信备份。

## 停写备份

备份 **不是** 发布中心的静态回滚，也不是用来交换 Markdown 的内容包。命令会检查安装和上传状态，短暂暂停管理后台及留言接口，等待队列排空，停止 admin 和 builder，保存后启动原服务。静态文件由原网关继续提供。运行中不要手工启停容器或另开写入任务。建议低峰操作。

```bash
# MariaDB 用户先运行下一行，之后所有命令保持相同配置：
# export COMPOSE_FILE=compose.yaml:compose.mariadb.yaml
umask 077
mkdir -p "$HOME/blog-backups"
archive="$HOME/blog-backups/$(date +%Y%m%d-%H%M%S)"
bash ops/blogctl.sh backup "$archive"
bash ops/blogctl.sh verify "$archive"
```

- 目录内是**私有明文数据**。包括应用密钥、已完成的原始媒体和整个数据库（含管理员密码哈希和留言）。SQLite 先检查完整性与 WAL；MariaDB 使用容器内的 mariadb-dump 逻辑备份。不要向 GitHub、Issue、网站静态目录、公开存储或 CI 发送真实备份。
- 不复制登录会话、未完成上传、缓存、构建临时文件和静态历史。恢复后会重建当前已到发布时间的公开内容；数据库里的发布记录不等于旧版本仍可回滚。
- 另存站点配置、域名、证书、数据库凭据、代码版本与镜像摘要。在受信任的加密存储中保留至少一个异地副本，解密密钥分开保存。SHA256SUMS 用于发现损坏，不证明来源。
- 只有出现 COMPLETE 的目录才可用于恢复。备份失败不应清退旧包。异常断电时先核对数据，再恢复原项目的 admin、builder 并执行 `docker compose exec --user www-data admin php artisan up`。

## 恢复到独立环境

只允许在同数据库驱动、同版本、全新项目名、空卷上演练。不要复用生产数据卷。若同机演练，先确认空间、内存与端口；不要修改线上域名。使用隔离的回环端口；保留与备份匹配的配置，必要时在隔离环境调整 HTTPS 和站点地址后重新发布。

```bash
(
  set -eu
  export COMPOSE_PROJECT_NAME="blog-drill-$(date +%s)"
  export APP_BIND=127.0.0.1 APP_PORT=18088 SESSION_SECURE_COOKIE=false
  # 源码方式：docker compose build
  # 发行镜像方式：docker compose pull
  bash ops/blogctl.sh restore "$archive"
  docker compose ps
)
```

故障时保留失败卷供调查，用另一个空项目重新演练。确认管理员能登录、应用密钥与源文件一致、各类内容与留言数量相符、私密路径无法访问，再尝试修改测试文章并重新发布。回到原站前核对 Compose 项目名。

## 自动化演练

[测试入口](../.github/tests/recovery.sh) 仅在隔离 GitHub Actions 内使用合成样本，覆盖两种架构和数据库、五类内容、定时与私密状态、留言、认证、媒体摘要、损坏包与错版本拒绝、非空目标拒绝、故障解锁和恢复后发布。amd64 增加 1 GiB 未引用媒体；每次实际恢复耗时记录在该次 Actions 摘要。

## 可选：加密异地备份

使用系统包管理器安装 [age](https://github.com/FiloSottile/age)。在另一台可信设备生成密钥对，单独保管并测试私钥。博客机器仅保存每行一个接收公钥的 recipients 文件。先挂载独立的私有备份存储，确认挂载可用并为每个站建立单独空目录。目录必须由执行用户所有，名称不要包含换行符。下例中只有首次初始化时写入项目名标记，不能覆盖已有站点的标记。

```bash
umask 077
vault=/mnt/backup/my-blog
mountpoint -q /mnt/backup || exit 1
mkdir -m 700 "$vault" || exit 1
docker compose config | sed -n 's/^name: //p' > "$vault/.googol-vault"
bash ops/vault.sh daily "$vault" /etc/blog/recipients
bash ops/vault.sh check "$vault"
bash ops/vault.sh plan "$vault"
```

从备份端取一份加密包，在隔离主机上先解密并按上文恢复。**密文校验成功不能替代解密和恢复演练。** 请使用可信来源，核对摘要；在一个新建私有目录中操作。

```bash
set -eo pipefail
umask 077
archive=$(mktemp -d)
age -d -i /path/to/private-identity /path/to/backup.age | tar -xf - -C "$archive"
bash ops/blogctl.sh verify "$archive"
```

日常由站长将 daily 接入已有的主机计划任务，预留停写窗口；使用 upgrade 生成独立升级前副本。check 在最近日备份超过 24 小时或校验失败时返回非零，接入主机告警。plan 预览只保留最近 7 个日包、2 个升级前包的结果，确认目标后再手工运行 `bash ops/vault.sh prune "$vault"`。只识别本工具命名的归档，不清退旧版手工备份。工作目录应使用受保护的加密磁盘，TMPDIR 要能容纳一份明文备份。未配置存储和公钥时不会自动向外传输数据。
