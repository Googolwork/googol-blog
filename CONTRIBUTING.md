# 参与 GOOGOL Blog

欢迎提 Issue 和小范围的 Pull Request。项目使用中文界面，讨论可以使用中文或英文。

## 从哪里开始

- 阅读[在线演示](https://googol.work/)、[截图](docs/showcase.md)与[部署指南](docs/operations.md)。
- 问题报告请附上复现步骤、预期和实际行为、浏览器版本、CPU 架构、Docker Compose 版本和脱敏后的相关日志。
- 不要上传安装令牌、Cookie、密钥、原始数据库、私人稿件或真实管理员截图。涉及安全与隐私的问题请先联系 [hello@googol.work](mailto:hello@googol.work)。

## 代码位置

| 路径 | 内容 |
| --- | --- |
| [apps/admin/app/Filament](apps/admin/app/Filament) | 内容、媒体、审核、工作台和站点设置 |
| [Publisher.php](apps/admin/app/Services/Publisher.php) | 公开快照和发布状态 |
| [publish.mjs](apps/frontend/scripts/publish.mjs) | 输入校验、媒体导出、预览图、构建和原子切换 |
| [apps/frontend/src](apps/frontend/src) | Astro 页面、组件、主题和交互逻辑 |
| [docker](docker) | PHP、Node 构建器与 Nginx 网关 |

## 本地检查

日常安装使用 [Docker Compose](README.md#本地安装)。下面是开发者直接在宿主机运行的检查，需 Node 24、PHP 8.3、Composer 2 和项目所需 PHP 扩展。在**新的开发副本**里执行，不要在生产目录运行单元测试或替换应用密钥。

```sh
cd apps/frontend
npm ci
npm run lint
npm run build
npm run test:publisher

cd ../admin
composer install
cp .env.example .env
php artisan key:generate
php artisan test
```

PHP 测试使用内存 SQLite。前端独立构建使用仓库样例，不会连接线上站点。需要真正的内容发布流程时，请启动整套 Compose 服务，在本地完成首次向导。

## 维护者验证

- 发行包与源码从不同目录验收。普通 PR 流水线只读，不含推送镜像权限。官方候选镜像任务只接受主仓库指定分支上由维护者发起的候选构建提交，不支持 fork 推送。
- 使用 [隔离用例](.github/tests) 复现问题，禁止对线上实例运行安装向导、试写留言、填充样本或做故障注入。只有用户独立完成的试用可计入 [试用记录](docs/trial.md)。
- 修复涉及工具、控制器或镜像时，发布新候选制品并重新验收，保留前一版摘要，禁止用同名资产覆盖测试结果。

## 提交前

1. 保持修改聚焦。修复行为时，请加能重现问题的测试。
2. 调整展示页面时检查浅色、深色、窄屏、无封面和空栏目。涉及导航的改动需测试首次加载与站内连续跳转。
3. 改发布链路时验证草稿、私密和未来内容不会进入公开快照；包括封面和预览图。构建失败必须保留上一版。
4. 在 PR 里列出实际运行的测试和未验证的条件。保留上游归属和许可证。

提交贡献即表示同意以仓库的 [MIT 许可](LICENSE) 分发该贡献。
