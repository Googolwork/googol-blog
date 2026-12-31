# GOOGOL Blog

**一套自托管的中文个人博客。** 用 Filament 写文章、管理作品和相册，让 AstroPaper 把公开内容生成为静态网站。

[在线体验](https://googol.work/) · [24 秒导览](https://googol.work/videos/studio-tour/) · [截图图册](docs/showcase.md) · [使用 GitHub 模板](https://github.com/Googolwork/googol-blog/generate) · [English](README.en.md)

[![CI](https://github.com/Googolwork/googol-blog/actions/workflows/ci.yml/badge.svg)](https://github.com/Googolwork/googol-blog/actions/workflows/ci.yml) [MIT License](LICENSE) · AstroPaper · Laravel 12 · Filament 5 · Docker Compose

<a href="https://googol.work/">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/night.webp">
    <img src="docs/screenshots/home.webp" alt="GOOGOL Blog 首页：海边的工作台、精选技术文章、项目与生活记录" width="100%">
  </picture>
</a>

## 先逛一逛

| [技术文章](https://googol.work/posts/atomic-publishing/) | [互动项目](https://googol.work/projects/palette-paper/) |
| :--- | :--- |
| [![文章封面、阅读目录与正文](docs/screenshots/article.webp)](https://googol.work/posts/atomic-publishing/) | [![拾色纸从红伞街景中提取五个颜色](docs/screenshots/palette.webp)](https://googol.work/projects/palette-paper/) |
| Markdown、代码块、目录、[归档](https://googol.work/archives/)和[中文搜索](https://googol.work/search/?q=上传)。 | 用一张图[提取色卡](https://googol.work/projects/palette-paper/)、[做黑白网点](https://googol.work/projects/pixel-darkroom/)，或[试排一段正文](https://googol.work/projects/type-specimen/)。 |
| **[相册](https://googol.work/gallery/)** | **[影像](https://googol.work/videos/)** |
| [![海岸线、雨夜、日光三组相册](docs/screenshots/gallery.webp)](https://googol.work/gallery/) | [![海边日落的短片播放器](docs/screenshots/video.webp)](https://googol.work/videos/tide-table/) |
| 多图上传、逐张说明、原比例放大、键盘和触屏切换。 | 本地 MP4 / WebM 分片上传，也能嵌入 Bilibili 官方播放器。 |

[公开日记](https://googol.work/diary/) · [留言板](https://googol.work/guestbook/) · [关于](https://googol.work/about/) · [RSS](https://googol.work/rss.xml) · [完整首页长图](docs/screenshots/full.webp)

演示站内容与安装包分开。新站不会导入演示稿、站主邮箱或账号，也不依赖图片生成 API。

## 候选版试装

在 [Releases 的预发布列表](https://github.com/Googolwork/googol-blog/releases) 找到带 `SHA256SUMS` 的 V1 候选包，按照 [安装手册](docs/install.md) 校验并解压。**不要选 Source code**。服务器只需 Linux 和 Docker Compose，默认 SQLite，也可在首次安装前配置 MariaDB。支持 amd64 和 ARM64。还未看到预发布附件时，表示候选包正在验收，勿把 main 分支当作发行版。

```bash
# 在已解压的新目录中
umask 077
cp -n .env.example .env
# 为 .env 指定独立 COMPOSE_PROJECT_NAME，按需调整绑定端口和域名
bash ops/blogctl.sh install
bash ops/blogctl.sh token
```

在 `/setup` 建立管理员。登录 `/admin` 后可以在工作台预览示例，确认后再导入。新站仍然默认留白。旧站升级请先看 [升级指引](docs/upgrade.md)，不要拿安装命令直接覆盖原站。试用反馈见 [任务记录表](docs/trial.md)。

## 本地安装

以下为贡献者源码构建。

只需 Git 和带 Compose v2 的 Docker，宿主机不用另装 PHP、Node 或数据库。若用模板生成的仓库，需确认已包含候选分支并将克隆地址改为自己的仓库。

```sh
git clone --branch feature/v1-release https://github.com/Googolwork/googol-blog.git
cd googol-blog
cp .env.example .env
docker compose up -d --build --wait
bash ops/blogctl.sh token
```

1. 首次构建需要下载依赖。在私有终端执行上面的 `token` 命令，保管好这段一次性令牌。
2. 打开 [安装向导](http://localhost:8080/setup)，输入令牌、站名、作者、网址、时区和管理员信息。密码至少 12 位，**没有预设账号或密码**。
3. 登录 [管理后台](http://localhost:8080/admin)，在「发布中心」确认首次构建完成，再访问 [首页](http://localhost:8080/)。

默认绑定本机回环地址，数据库为 SQLite。首次在公网部署前，请先看[域名、HTTPS 和可选 MariaDB 配置](docs/operations.md)。

## 打开后台

[![Filament 工作台：公开内容、媒体库、待审核留言、最近构建和最近编辑](docs/screenshots/admin-dashboard.webp)](docs/showcase.md#管理后台)

| 模块 | 可以做什么 |
| :--- | :--- |
| 站点设置 | 配置日夜插画、留言页配图、简介、公开邮箱、社交链接和关于页。公开联系方式与登录邮箱相互独立。 |
| 文章与项目 | 上传 Markdown 或在线编辑；选择封面和精选文章。项目可填技术栈、状态、源码与演示链接，或启用内置工具。 |
| 日记与留言 | 每篇日记可单独设为私密；访客留言先审核，通过后动态显示，无需重建整站。 |
| 相册与视频 | 多图排序、说明和媒体复用。视频每片 8 MiB，支持暂停和同标签页刷新后续传。 |
| 发布中心 | 核对容量、共享媒体、回滚权限与隔离历史；支持锁定版本、手工重建、清理预演。 |
| 内容迁移 | 五类内容导出为 Markdown + JSON + 附件包；导入前预览，默认跳过冲突。示例可撤销。 |
| 版本与备份 | 查看当前产品版本、最近备份校验，按需开启稳定版提醒。 |


**内容保存后会发生什么？** Laravel 只导出已公开、已发布且已到发布时间的内容及其引用的媒体。Astro 构建页面、RSS、站点地图和 Pagefind 索引，检查通过后才切换当前目录。普通构建失败会继续提供上一个版本。

> 私密内容不会进入新的公开快照。撤回或改为私密时，源站先暂停静态访问（503），授权版本生效后再恢复。请检查外部缓存及其他公开引用。回滚静态站不会同时回滚数据库。

## 文档与参与

- [32 张实拍截图](docs/showcase.md) · [写作和媒体指南](docs/publishing.md) · [示例 Markdown](examples/first-post.md)
- [部署、升级与备份恢复](docs/operations.md) · [演示站验收范围](docs/deployment-googol-work.md)
- [开发与贡献](CONTRIBUTING.md) · [问题反馈](https://github.com/Googolwork/googol-blog/issues) · [hello@googol.work](mailto:hello@googol.work)

[更新日志](CHANGELOG.md) · [兼容表](docs/compatibility.md) · [内容包规范](docs/content.md) · [整站恢复](docs/recovery.md) · [安全反馈](SECURITY.md) · [第三方许可](THIRD_PARTY_NOTICES.md)

展示站仍在源码基线上，候选版尚未替代它。演示站运行在 Linux amd64 + SQLite。[安装测试](https://github.com/Googolwork/googol-blog/actions/workflows/ci.yml)在 amd64 和 ARM64 上分别用 SQLite、MariaDB 验证首次安装与发布。详见[验收范围](docs/deployment-googol-work.md)。

## 许可与致谢

项目采用 [MIT](LICENSE)。前台基于 [Sat Naing 的 AstroPaper](https://github.com/satnaing/astro-paper)，保留[上游 MIT 许可](apps/frontend/LICENSE)。感谢 [Laravel](https://github.com/laravel/framework)、[Filament](https://github.com/filamentphp/filament)、[Pagefind](https://pagefind.app/) 和 [image-q](https://github.com/ibezkrovnyi/image-quantization)。
