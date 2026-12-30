# 上游与第三方组件

根目录 MIT 许可只覆盖本项目可授权的贡献。第三方源代码、字体、工具和容器镜像保留各自的许可与署名。安装包中的 dependencies.json 由发布提交的 npm 与 Composer 锁文件生成，包含各版本声明、构建依赖与可选平台包，不表示每个包都安装在同一平台。

| 组件 | 许可与来源 |
| --- | --- |
| [AstroPaper](https://github.com/satnaing/astro-paper) | Sat Naing，MIT，保留前台源目录 LICENSE 及发行包内 docs/licenses/astro-paper.txt |
| [Astro](https://github.com/withastro/astro)、[Tailwind CSS](https://github.com/tailwindlabs/tailwindcss)、[Pagefind](https://github.com/CloudCannon/pagefind)、[image-q](https://github.com/ibezkrovnyi/image-quantization) | MIT |
| [Laravel](https://github.com/laravel/framework)、[Filament](https://github.com/filamentphp/filament)、[Livewire](https://github.com/livewire/livewire) | MIT |
| [Google Sans Code](docs/licenses/google-sans-code.txt) 与 [Noto Sans SC](docs/licenses/noto-sans-sc.txt) | SIL Open Font License 1.1，随包保留字体许可 |
| [Satori](https://github.com/vercel/satori) | MPL-2.0，未改动的相关版本源代码见上游和锁文件 |
| [Sharp](https://github.com/lovell/sharp) | Apache-2.0，原生组件如 libvips 遵循其独立许可 |
| [示例内容](https://github.com/Googolwork/googol-blog/tree/feature/v1-release/apps/admin/resources/sample) | 本项目示例文字与 AI 插画，经裁切和 FFmpeg 编码；不含第三方视频、用户数据或音乐 |
| 外部工具及服务 | Docker Engine、Compose、age、FFmpeg、Google Chrome 不在安装压缩包内。外链 Bilibili 由官方播放器提供，未打包视频。 |

镜像内含 PHP、Composer、Node、Nginx 及 Linux 基础发行版各自提供的软件包；完整声明见各镜像系统版权目录、vendor 和 node_modules 内许可证。MariaDB 官方镜像由用户单独拉取。安装目录的 images.lock 可用于识别精确镜像版本。再分发镜像时请核对相应的许可证与源代码提供义务，不能把整套依赖重新声明为 MIT。
