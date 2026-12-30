import { defineAstroPaperConfig } from "./src/types/config";
import siteSettings from "./src/data/site-settings.json";

const settings = siteSettings as {
  title: string;
  description: string;
  author: string;
  profile?: string;
  postsPerIndex?: number;
  url?: string;
  timezone?: string;
  socials?: Array<{ label?: string; url?: string }>;
};

const socialNameMap: Record<string, string> = {
  github: "github",
  twitter: "x",
  x: "x",
  email: "mail",
  mail: "mail",
};

export default defineAstroPaperConfig({
  site: {
    url: settings.url ?? "http://localhost:8080/",
    title: settings.title,
    description: settings.description,
    author: settings.author,
    profile: settings.profile,
    ogImage: "default-og.jpg",
    lang: "zh-CN",
    timezone: settings.timezone ?? "Asia/Shanghai",
  },
  posts: { perPage: 8, perIndex: settings.postsPerIndex ?? 5 },
  features: {
    lightAndDarkMode: true,
    dynamicOgImage: false,
    showArchives: true,
    showBackButton: true,
    editPost: { enabled: false },
    search: "pagefind",
    toc: true,
  },
  socials: (settings.socials ?? [])
    .map(item => {
      const label = item.label ?? "";
      const name = socialNameMap[label.toLowerCase()] ?? label.toLowerCase();
      return name && item.url ? { name, url: item.url, linkTitle: label } : null;
    })
    .filter((item): item is { name: string; url: string; linkTitle: string } => item !== null),
  shareLinks: [],
});
