# 内容迁移

## 单篇 Markdown

在文章、项目或日记编辑器中选择 UTF-8 的 `.md` 文件（最多 2 MiB），核对标题、正文、状态和可见性后保存。没有 YAML 时取第一个一级标题、首段和站点当天日期；新建条目默认公开发布。单篇文档不会自动带入本机图片或视频。

```markdown
---
title: 一次夜间散步
date: 2026-09-02
visibility: private
status: draft
---
## 经过桥下

水面还有一点灯光。
```

`visibility` 支持 `public`、`private`，`status` 支持 `draft`、`published`。也可以用布尔值 `private: true` 或 `draft: true`。无法识别的状态或可见性按私密草稿处理；导入不会自动把已有私密条目改成公开。私密日记即使标为已发布，也只在后台可见。

## 内容包 v1

从「内容迁移」预览示例或上传 ZIP。默认只下载当前公开内容。包含草稿、私密及定时内容须单独勾选并确认；敏感包放在私有磁盘上。不会导出账号、留言、应用密钥、登录会话或站点身份设置。**正文和原图可能自己包含敏感信息、位置或 EXIF，请在转交前自行检查。**

- manifest.json：格式名 googol-blog-content、独立 version=1、exported_at、timezone、文件路径、字节数及 SHA-256。
- content/类型/地址.md：UTF-8 正文。相邻同名 JSON 存标题、摘要、发布时间（ISO 8601）、排序、标签、状态、项目、心情、图片说明、媒体顺序与视频字段。Bilibili 仅保存链接。
- media/：所选内容和展示设置引用的原件。site.json 为可选的首页文章数和三处插画。导入时可选择是否覆盖对应配置。
- 不识别的发布状态、可见性、未注明发布时间的已发布记录一律改为私密草稿。首次预览只读，不直接发布；确认后按原公开范围处理。相同包重复提交不会再新增；同地址默认跳过，可选添加编号。普通导入不删除站内原有内容，不提供一键撤销。

浏览器导入上限 512 MiB，预览 30 分钟有效；单包最多 2000 条、12000 文件、正文与元数据合计 32 MiB、单文本 4 MiB、图片 12 MiB、视频 500 MiB、展开总计 8 GiB。更大的 ZIP 可在以下上限内通过命令行处理。CLI 仅在私有目录 storage/app/private/packages 操作，示例文件名可改，禁止绝对路径。

```bash
docker compose exec --user www-data admin php artisan blog:transfer export journal.zip --display
docker compose cp admin:/var/www/html/storage/app/private/packages/journal.zip ./journal.zip
# 在目标站
docker compose exec --user www-data admin mkdir -p storage/app/private/packages
docker compose cp ./journal.zip admin:/var/www/html/storage/app/private/packages/journal.zip
docker compose exec admin chown www-data:www-data storage/app/private/packages/journal.zip
docker compose exec --user www-data admin php artisan blog:transfer preview journal.zip
# 认真核对预览，把以下值替换为本次输出的 fingerprint
docker compose exec --user www-data admin php artisan blog:transfer import journal.zip --confirm=本次指纹
```

导出默认公开；确实需要所有内容才同时增加 `--include-nonpublic --confirm-private`。导入默认跳过同名、保留原站设置，`--rename` 可改名，`--display` 可应用展示配置。核对完毕后自行安全移除 CLI 中转包。不要把内容包当整站备份。
