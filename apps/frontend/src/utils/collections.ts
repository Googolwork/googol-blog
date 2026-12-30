import data from "@/data/collections.json";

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
    project_status?: string;
    mood?: string;
    bilibili_url?: string;
  };
};

export const sections = {
  projects: { kind: "project", title: "项目", description: "构建、探索与持续迭代。" },
  diary: { kind: "diary", title: "日记", description: "记录生活中的片刻。" },
  gallery: { kind: "gallery", title: "相册", description: "用影像保留时刻。" },
  videos: { kind: "video", title: "视频", description: "影像与声音的记录。" },
} as const;

export const contents = data as BlogContent[];
export const images = (item: BlogContent) => item.media.filter(file => /\.(png|jpe?g|webp|gif)$/i.test(file));
export const video = (item: BlogContent) => item.media.find(file => /\.(mp4|webm)$/i.test(file));
export const contentUrl = (section: string, item: BlogContent) => `/${section}/${item.slug}/`;
