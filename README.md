<h1 align="center">
  <a href="https://googol.work/">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="docs/overview/cover-night.webp">
      <img src="docs/overview/cover.webp" alt="GOOGOL Blog" width="100%">
    </picture>
  </a>
</h1>

<p align="center">
  <strong>自托管的中文博客与互动作品集</strong><br>
  写 Markdown，发布静态网页。
</p>

<p align="center">
  <a href="https://googol.work/"><strong>演示站</strong></a> ·
  <a href="docs/v1-preview.md"><strong>试装指南</strong></a> ·
  <a href="#本地安装">源码</a> ·
  <a href="README.en.md">English</a>
</p>

<p align="center">
  <a href="https://github.com/Googolwork/googol-blog/actions/workflows/ci.yml"><img alt="main 分支 CI" src="https://github.com/Googolwork/googol-blog/actions/workflows/ci.yml/badge.svg?branch=main"></a>
  <a href="https://github.com/Googolwork/googol-blog/releases/tag/v1.0.0-rc.4"><img alt="预发布 v1.0.0-rc.4" src="docs/overview/preview.svg"></a>
  <a href="LICENSE"><img alt="MIT 许可" src="docs/overview/mit.svg"></a>
</p>

## 先逛一逛

<p align="center">
  <a href="https://googol.work/posts/atomic-publishing/"><img src="docs/overview/article.webp" alt="阅读技术笔记：让博客在构建失败时也能打开" width="32%"></a>
  <a href="https://googol.work/projects/palette-paper/"><img src="docs/overview/palette.webp" alt="试用拾色纸：从照片提取主色" width="32%"></a>
  <a href="https://googol.work/gallery/coastline/"><img src="docs/overview/album.webp" alt="打开相册：海岸线的四个时刻" width="32%"></a>
</p>

- **读一篇[技术笔记](https://googol.work/posts/atomic-publishing/)。** 看看代码、目录和阅读进度，再用[中文搜索](https://googol.work/search/?q=上传)找出提到“上传”的文章。
- **带一张照片来[拾色纸](https://googol.work/projects/palette-paper/)。** 选几种主色，复制成 CSS 变量；也可以试试[像素暗房](https://googol.work/projects/pixel-darkroom/)。图片只在你的浏览器里处理。
- **翻一组[海岸相册](https://googol.work/gallery/coastline/)。** 点开看原图比例，左右滑动切换。还有[日记](https://googol.work/diary/)、[短片](https://googol.work/videos/tide-table/)和[留言板](https://googol.work/guestbook/)。

[24 秒导览](https://googol.work/videos/studio-tour/) · [32 张前后台截图](docs/showcase.md) · [时间归档](https://googol.work/archives/) · [RSS](https://googol.work/rss.xml)

<details>
<summary>展开桌面版首页，看看白天和夜晚的同一扇窗</summary>

| [日间首页](docs/screenshots/home.webp) | [夜间首页](docs/screenshots/night.webp) |
| :--- | :--- |
| [![日间模式：海边工作台与三篇精选文章](docs/screenshots/home.webp)](docs/screenshots/home.webp) | [![夜间模式：窗外的灯塔与暗色阅读界面](docs/screenshots/night.webp)](docs/screenshots/night.webp) |

[查看完整首页长图](docs/screenshots/full.webp) · [在后台更换插画](docs/publishing.md#先设置身份与画面)

</details>

## 试装 v1.0.0-rc.4

**[下载 Linux 安装包](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/googol-blog-1.0.0-rc.4.tar.gz)** · [SHA256SUMS](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/SHA256SUMS) · [分步安装与截图](docs/v1-preview.md) · [发行说明](https://github.com/Googolwork/googol-blog/releases/tag/v1.0.0-rc.4)

这是供**独立测试站**使用的预发布版。单机 Linux（amd64 / ARM64）和 Docker Compose 2.24+ 即可试装，首次启动联网拉取镜像。默认 SQLite，也可在安装前选 MariaDB 11.4。请勿覆盖旧站。

新站默认留白。可以先预览「沿着潮线走」的 7 条示例，试着改写一篇，再撤销示例：你改过的文章会留下。也可以将自己的内容连同 Markdown 和原始附件一起导出。

| 实测 | 结果与记录 |
| :--- | :--- |
| 上传 | [500 MiB MP4 暂停后续传](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897946004)，校验原件并定位播放。 |
| 发布 | [连续构建 20 次](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897945920)，各版本通过硬链接共享同一份 120 MiB 公开视频。 |
| 恢复 | 在新卷上恢复 100 条内容和 1 GiB 原件，含复验：[SQLite 62 秒](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897945953)，[MariaDB 89 秒](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897945972)。 |

[测试条件和限制](docs/v1-preview.md#验收记录) · [14 项发行验收](https://github.com/Googolwork/googol-blog/actions/runs/52937745158)

**下面是 `main` 的源码构建步骤。** [演示站](https://googol.work/)仍运行原版。已下载候选包的用户请按[试装指南](docs/v1-preview.md#安装空白站)操作。

演示站内容与安装包分开。新站不会导入演示稿、站主邮箱或账号，也不依赖图片生成 API。

## 本地安装

只需 Git 和带 Compose v2 的 Docker，宿主机不用另装 PHP、Node 或数据库。也可以先[从模板创建自己的仓库](https://github.com/Googolwork/googol-blog/generate)，再把第一行替换成你的仓库地址。

```sh
git clone https://github.com/Googolwork/googol-blog.git
cd googol-blog
cp .env.example .env
docker compose up -d --build
docker compose logs admin
```

1. 首次构建需要下载依赖。等日志出现 `GOOGOL Blog installation token`，保管好这段一次性令牌。
2. 打开 [安装向导](http://localhost:8080/setup)，输入令牌、站名、作者、网址、时区和管理员信息。密码至少 12 位，**没有预设账号或密码**。
3. 登录 [管理后台](http://localhost:8080/admin)，在「发布中心」确认首次构建完成，再访问 [首页](http://localhost:8080/)。

默认绑定本机回环地址，数据库为 SQLite。首次在公网部署前，请先看[域名、HTTPS 和可选 MariaDB 配置](docs/operations.md)。

## 打开后台

从一篇[示例 Markdown](examples/first-post.md) 开始：在工作台点「写文章」，上传文件。它会作为草稿导入。选好封面、标签和可见性，改成「已发布」，再到「发布中心」确认构建成功。

[![Filament 工作台：公开内容、媒体库、待审核留言、最近构建和最近编辑](docs/screenshots/admin-dashboard.webp)](docs/showcase.md#管理后台)

[导入文章](docs/screenshots/admin-create.webp) · [管理媒体](docs/screenshots/admin-media.webp) · [自定义站点](docs/screenshots/admin-site-settings.webp) · [写作和媒体指南](docs/publishing.md)

| 模块 | 可以做什么 |
| :--- | :--- |
| 站点设置 | 配置日夜插画、留言页配图、简介、公开邮箱、社交链接和关于页。公开联系方式与登录邮箱相互独立。 |
| 文章与项目 | 上传 Markdown 或在线编辑；选择封面和精选文章。项目可填技术栈、状态、源码与演示链接，或启用内置工具。 |
| 日记与留言 | 每篇日记可单独设为私密；访客留言先审核，通过后动态显示，无需重建整站。 |
| 相册与视频 | 多图排序、说明和媒体复用。视频每片 8 MiB，支持暂停和同标签页刷新后续传。 |
| 发布中心 | 查看构建状态和日志，重新发布或切回保留的静态版本。 |

**内容保存后会发生什么？** Laravel 只导出已公开、已发布且已到发布时间的内容及其引用的媒体。Astro 构建页面、RSS、站点地图和 Pagefind 索引，检查通过后才切换当前目录。构建失败会继续提供上一个版本。

> 私密内容不会进入新的公开快照。将已公开的内容转为私密后，需要等新版本生效，并处理旧版本、外部缓存及其他公开引用。回滚静态站不会同时回滚数据库。

## 文档与参与

<details>
<summary>只用 GitHub Pages 能运行吗？</summary>

不能运行整套系统。GitHub 模板会复制源码，不会创建运行环境。公开页面是静态的，但写作后台、媒体上传、构建任务和留言审核需要常驻服务。官方安装方式是 Docker Compose。

</details>

<details>
<summary>已经有一批 Markdown 和图片，怎么迁入？</summary>

可以在文章、项目或日记编辑器里[导入单篇 Markdown](docs/publishing.md#第一篇文章)。独立的 Markdown 文件不会带入本机图片，请另外上传到媒体库。两个候选版站点之间可以用[内容包](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/content.md)连同原始附件一起迁移。

</details>

- **试装候选版**：[上手指南](docs/v1-preview.md) · [内容迁移](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/content.md) · [试用反馈表](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/trial.md)
- [部署、升级与备份恢复](docs/operations.md) · [演示站验收范围](docs/deployment-googol-work.md)
- [开发与贡献](CONTRIBUTING.md) · [问题反馈](https://github.com/Googolwork/googol-blog/issues) · [hello@googol.work](mailto:hello@googol.work)

当前提供 Docker Compose 源码构建。演示站运行在 Linux amd64 + SQLite。[安装测试](https://github.com/Googolwork/googol-blog/actions/workflows/ci.yml)在 amd64 和 ARM64 上分别用 SQLite、MariaDB 验证首次安装与发布。详见[验收范围](docs/deployment-googol-work.md)。

公开反馈请附上版本、操作步骤、预期与实际结果。涉及安全或隐私请直接发邮件，勿公开安装令牌、配置文件或备份。

## 许可与致谢

项目采用 [MIT](LICENSE)。前台基于 [Sat Naing 的 AstroPaper](https://github.com/satnaing/astro-paper)，保留[上游 MIT 许可](apps/frontend/LICENSE)。感谢 [Laravel](https://github.com/laravel/framework)、[Filament](https://github.com/filamentphp/filament)、[Pagefind](https://pagefind.app/) 和 [image-q](https://github.com/ibezkrovnyi/image-quantization)。
