import data from "@/data/collections.json";
import settings from "@/data/site-settings.json";

export type BlogContent = {
  id: number;
  kind: string;
  slug: string;
  title: string;
  description: string;
  html: string;
  published_at: string;
  tags: string[];
  media: string[];
  metadata: {
    source_url?: string;
    demo_url?: string;
    stack?: string[];
    mood?: string;
    bilibili_url?: string;
    project_status?: "active" | "released" | "archived";
    image_captions?: string;
    demo_tool?: "palette" | "dither" | "typeset";
  };
};

export const sections = {
  projects: {
    kind: "project",
    title: "项目",
    description: "正在做的工具，以及它们背后的想法。",
  },
  diary: {
    kind: "diary",
    title: "日记",
    description: "一些还没长成文章的念头。",
  },
  gallery: {
    kind: "gallery",
    title: "相册",
    description: "按主题整理的视觉笔记。",
  },
  videos: {
    kind: "video",
    title: "视频",
    description: "短片、影像实验与项目演示。",
  },
} as const;

export const contents = data as BlogContent[];
export const images = (item: BlogContent) =>
  item.media.filter(file => /\.(png|jpe?g|webp|gif)$/i.test(file));
export const video = (item: BlogContent) =>
  item.media.find(file => /\.(mp4|webm)$/i.test(file));
export const contentUrl = (section: string, item: BlogContent) =>
  `/${section}/${item.slug}/`;

export const siteMedia = settings as {
  hero_image?: string | null;
  hero_image_dark?: string | null;
  guestbook_image?: string | null;
  contact_email?: string | null;
  footer?: string | null;
};
export const preview = (file: string) =>
  !file.startsWith("media/") ||
  [
    siteMedia.hero_image,
    siteMedia.hero_image_dark,
    siteMedia.guestbook_image,
  ].includes(file)
    ? "/" + file
    : "/media/previews/" + file.slice(6) + ".webp";
export const caption = (item: BlogContent, i = 0) =>
  item.metadata.image_captions?.split(/\r?\n/)[i]?.trim() || "";
export const bySection = (section: keyof typeof sections) =>
  contents.filter(item => item.kind === sections[section].kind);
export const statusLabel = {
  active: "开发中",
  released: "已发布",
  archived: "已归档",
};
