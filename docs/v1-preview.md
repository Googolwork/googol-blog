# GOOGOL Blog · v1.0.0-rc.4 试装手册

[返回首页](../README.md) · [English](v1-preview.en.md) · [安装](#安装空白站) · [示例与发布](#从示例到自己的文章) · [验收记录](#验收记录) · [原始发行说明](https://github.com/Googolwork/googol-blog/releases/tag/v1.0.0-rc.4)

这是给**独立测试站**的候选包，不是稳定版。想看网站实际外观可以直接逛 [googol.work](https://googol.work/)，它还在运行原版。下面展示的是候选版后台，所有截图来自使用示例数据的 Chrome 测试。

## 安装空白站

**[下载安装包](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/googol-blog-1.0.0-rc.4.tar.gz)** · **[下载 SHA256SUMS](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/SHA256SUMS)** · [镜像清单](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/images.lock) · [系统要求](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/compatibility.md)

准备一台 Linux 主机（amd64 或 ARM64），安装 Docker Engine、Compose 插件 2.24+ 和[常用命令行工具](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/install.md)。试装建议从 2 核、4 GiB 内存起步。**不用安装 Git、PHP 或 Node.js。** 包里是配置、管理脚本和手册，首次启动会从 GHCR 拉取指定镜像，所以包很小。不要选 GitHub 自动生成的 Source code。

**1. 校验文件。** 在新建的空目录里只放安装包和校验文件。核对发行页的 SHA-256，再运行：

```bash
sha256sum -c SHA256SUMS
```

**2. 只在校验成功后解压。** 如果校验失败请停止，不要运行安装脚本。

```bash
tar -xzf googol-blog-1.0.0-rc.4.tar.gz
cd googol-blog-1.0.0-rc.4
umask 077
cp -n .env.example .env
```

编辑新目录里的 `.env`，添加未使用的项目名，例如 `COMPOSE_PROJECT_NAME=my-blog-trial`。默认端口为 8080，绑定本机回环地址，数据库为 SQLite。若要使用 MariaDB 11.4，请**在第一次安装之前**按[对应版本手册](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/install.md)配置。

**3. 启动服务。** 在这个目录的私有终端里依次执行：

```bash
bash ops/blogctl.sh install
bash ops/blogctl.sh token
```

**4. 创建自己的账号。** 访问 [localhost:8080/setup](http://localhost:8080/setup)，输入一次性令牌，填写站名、作者、站点网址、时区和管理员信息。没有默认账号或密码。登录 [管理后台](http://localhost:8080/admin)，等「发布中心」显示首次发布成功，再打开[前台](http://localhost:8080/)。

<details>
<summary>在远程主机上试装，或者遇到端口、镜像问题？</summary>

- 在自己的电脑上用 `ssh -L 8080:127.0.0.1:8080 用户@服务器` 转发，保持连接，再访问上面的网址。不要把安装向导直接暴露在公网。
- 端口被占用时，同时调整 `APP_PORT`、`APP_URL` 与转发端口。确认项目名和数据卷是独立的，不要直接复用现有博客目录。
- 在发行包目录运行 `bash ops/blogctl.sh check` 检查配置，`docker compose ps` 检查服务。拉取失败先确认能访问 GHCR 和 Docker Hub，不要随意改成 `latest`。
- 已有数据请先做[备份与恢复演练](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/recovery.md)，再看[分阶段升级](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/upgrade.md)。不要用安装命令覆盖旧站。

</details>

## 从示例到自己的文章

### 预览，再导入

打开「内容迁移」→「预览示例」。「沿着潮线走」有 3 篇文章、1 个项目、1 篇日记、1 组相册和 1 支短片。可以选择是否一并使用日间和夜间插画。预览不会写入内容，点击「确认导入」后才生效。

[![示例预览：7 条公开内容、12 个附件，可选首页插画](overview/rc4-preview.webp)](overview/rc4-preview.webp)

试着改写其中一篇并保存，再回到「内容迁移」撤销示例。未改动的示例会被移除，修改过的条目和仍被引用的附件会保留。**撤销仅适用于随包示例**，普通 ZIP 不支持同样的撤销操作。

<details>
<summary>查看导出、地址冲突和撤销后的实际界面</summary>

[![导入和导出内容包，默认只导出公开内容](overview/rc4-transfers.webp)](overview/rc4-transfers.webp)

导入同名地址时，可以跳过或给新内容加编号。上传的 ZIP 预览保留 30 分钟。

[![七个地址冲突，默认跳过](overview/rc4-conflicts.webp)](overview/rc4-conflicts.webp)

[![撤销示例后，编辑过的一篇文章保留](overview/rc4-sample-undo.webp)](overview/rc4-sample-undo.webp)

</details>

### 发布自己的内容

1. 在文章编辑器上传[示例 Markdown](../examples/first-post.md)，它显式标为草稿。换一个标题，检查正文与可见性，设置为公开、已发布，并确认已到发布时间。
2. 进入「发布中心」，等新版本成为当前版后，在前台读正文、试搜索。再存一篇私密测试日记，用未登录窗口核对它没有公开。
3. 到「内容迁移」下载 ZIP。默认只导出公开内容，解压后可读 Markdown、JSON 与原始附件。不要把内容包当成整站备份，也不要将自己的私密文件用作试装数据。

| 相册 · 三张图片拖动排序 | 视频 · 分片上传和暂停 |
| :--- | :--- |
| [![相册编辑器的三张图片](overview/rc4-gallery-admin.webp)](overview/rc4-gallery-admin.webp) | [![上传中的本地视频已暂停](overview/rc4-paused.webp)](overview/rc4-paused.webp) |

### 管理版本与备份

[![发布中心：文件用量、共享节省、静态版本、操作记录](overview/rc4-release-history.webp)](overview/rc4-release-history.webp)

[打开手机宽度截图](overview/rc4-release-mobile.webp) · [查看版本与备份页面](overview/rc4-operations.webp) · [下载全部 17 张原图](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/screenshots.zip)

- **发错了页面**：在允许回滚的版本中切换静态页面。它不会改写数据库；下一次构建仍以后台内容为准。
- **撤回内容或改为私密**：候选版会先暂停静态源站访问（HTTP 503），新授权版本生效后再恢复。后台仍可操作。还需检查外部缓存和共享附件的其他公开引用。
- **想换博客或整理稿件**：用[内容包](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/content.md)。它不包含管理员、留言和应用密钥。
- **要恢复整站**：用[私有备份](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/recovery.md)。在同版本、同数据库类型、全新空卷中演练，并核对登录、内容、原件与隐私。

## 验收记录

对应提交 [11139d8](https://github.com/Googolwork/googol-blog/commit/11139d8ab41cd9cab5a5b60f4a457609e7f38dbf) 的[发行验收 14 项](https://github.com/Googolwork/googol-blog/actions/runs/52937745158)与[源码 CI 4 项](https://github.com/Googolwork/googol-blog/actions/runs/52937745043)通过。以下是隔离环境的观测，不是性能承诺，也不替代真人试装。

| 范围 | 如何验证 |
| :--- | :--- |
| 安装与升级 | Linux amd64、ARM64 分别搭配 SQLite 和 MariaDB 11.4。四种组合都实测空站安装、从原版升级、失败回切和开放写入后的保护。 |
| 媒体与浏览器 | [Chrome 桌面与 390 像素触控模拟](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897946004)验证三图排序、键盘与触摸切换，500 MiB MP4 续传、校验与定位播放。不是物理手机测试。 |
| 静态发布 | [20 次真实构建](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897945920)每次修改标题，发布耗时中位数 14 秒。支持同卷硬链接时，一份 120 MiB 公开视频仍占 120 MiB，较每版独立复制少 2280 MiB。不含源文件、页面和备份。 |
| 整站恢复 | amd64 已有镜像的新卷，100 条内容加 1 GiB 随机原件，恢复至复验完成：[SQLite 62 秒](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897945953)，[MariaDB 89 秒](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897945972)。另有[小样本跨架构恢复](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897945967)。 |

[下载验收报告](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/acceptance.md) · [逐轮构建数据](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/evidence.tsv) · [安装终端录屏](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/install.cast)

遇到问题请记录版本、架构、数据库和第一次卡住的步骤。使用[试装记录表](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/trial.md)或[新建 Issue](https://github.com/Googolwork/googol-blog/issues)。安全和隐私问题请发邮件至 [hello@googol.work](mailto:hello@googol.work)。请勿上传令牌、配置、私有备份或完整日志。
