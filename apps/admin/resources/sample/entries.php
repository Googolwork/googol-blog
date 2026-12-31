<?php

// A small, deterministic journal. No accounts, URLs or production exports.
return [
    [
        'kind'=>'article', 'slug'=>'a-readable-measure', 'title'=>'一行里，放多少个字才舒服？',
        'description'=>'在同一块屏幕上试了三种行宽，最后把决定权交给了换行时的眼睛。',
        'body'=><<<'MD'
拿起一本喜欢的书，随手数一数一行能放下多少字。我的这本是三十二个。换成电脑，浏览器把一行拉到七十多个字，眼睛从行尾跳回下一行时，常常要找一会儿。

## 把纸页放到屏幕上

我把同一段文字排成三份：每行约 24、36、52 个汉字。第一份读起来像诗，第三份适合查资料，第二份最容易一口气读完。

```css
.essay {
  max-inline-size: 36em;
  margin-inline: auto;
  line-height: 1.85;
  overflow-wrap: anywhere;
}
```

**36 不是标准答案。** 文本里要是有许多日期、英文和链接，可以把行宽再放开一点。手机上则让屏幕决定行宽，给两侧留一点握持的余地。

> 最有用的测试，是把自己的文章从头到尾读一遍。

最后我又复制了一次正文，换成深色背景，调大一级字号。只要这时仍然能找到下一行，就算通过。
MD,
        'tags'=>['排版','CSS'], 'featured'=>true, 'sort_order'=>1, 'media'=>['media/journal-craft-1.webp'],
        'metadata'=>['image_captions'=>'桌面上的排版样张与铅笔'],
        'status'=>'published', 'visibility'=>'public', 'published_at'=>'2026-04-18T01:00:00+00:00',
    ],
    [
        'kind'=>'article', 'slug'=>'four-frames-of-coast', 'title'=>'用四张图剪出一段海风',
        'description'=>'静态相册也有节拍。试着把四张图按抵达、停留、转场和告别重新排列。',
        'body'=><<<'MD'
把照片排在桌上，第一次我按拍摄时间来排。顺序是对的，故事却不太顺。后来换了个方法，每张只留一个动作。

1. **走近**。沿着台阶往下看，海面只占画面的一小半。
2. **停下**。远处的灯塔把目光留住。
3. **经过**。一辆电车从左向右穿过，带出画面之外的空间。
4. **告别**。船帆越来越小，最后只剩下一片橙色。

## 哪张适合做封面

我把第一张缩成一枚邮票大小。如果最先看见的仍然是通向海边的路，就用它。

还有一个小练习：删掉其中一张，再看一次。如果节奏反而更好，那就让它留在相册之外。
MD,
        'tags'=>['摄影','叙事'], 'featured'=>false, 'sort_order'=>2, 'media'=>['media/journal-craft-2.webp'],
        'metadata'=>['image_captions'=>'相机和两张帆船照片'],
        'status'=>'published', 'visibility'=>'public', 'published_at'=>'2026-04-12T08:00:00+00:00',
    ],
    [
        'kind'=>'article', 'slug'=>'readable-archives', 'title'=>'给写过的东西留一条退路',
        'description'=>'一次离线整理：不用原来的应用，能不能在五分钟里重新找到一篇文章？',
        'body'=><<<'MD'
在离线的电脑上打开一份旧文件，只有一串数字和一个陌生的扩展名。那天之后，我给自己的作品定了三条归档习惯。

- 文件名有意义，用稳定的短地址，避免用“最终版 3”。
- 正文写成 Markdown，图片和视频另存原件。
- 元数据里记录时区和图片顺序，别指望半年后还能记清。

## 试一次恢复

每个季度，挑一篇最早的文章，断开网络，把归档打开。找到标题，读到最后一段，再数一数图片。整个过程如果依赖某个已经失效的在线服务，就在笔记里标记下来。

能写出来很重要，日后还能读到也一样。
MD,
        'tags'=>['写作','归档'], 'featured'=>false, 'sort_order'=>3, 'media'=>['media/journal-stories-4.webp'],
        'metadata'=>['image_captions'=>'收着照片和软盘的档案盒'],
        'status'=>'published', 'visibility'=>'public', 'published_at'=>'2026-04-05T00:00:00+00:00',
    ],
    [
        'kind'=>'project', 'slug'=>'paper-swatches', 'title'=>'拾色纸', 'description'=>'从一张照片中找出适合一起使用的颜色。',
        'body'=>"## 从海边的电车开始\n\n想把车身的黄和窗外的蓝带回网页里，就做了这张小小的拾色纸。\n\n选一张自己喜欢的图，观察主色、背景色和画面里只出现一次的点缀色。用其中两种颜色搭一张海报，再看看文字是否还清楚。",
        'metadata'=>['demo_tool'=>'palette','project_status'=>'released','stack'=>['Canvas','TypeScript'],'image_captions'=>'从暖橘到深蓝的纸色卡'],
        'tags'=>['颜色'], 'media'=>['media/journal-tools-2.webp'],
        'status'=>'published', 'visibility'=>'public', 'published_at'=>'2026-04-16T09:15:00+00:00',
    ],
    [
        'kind'=>'diary', 'slug'=>'after-the-rain', 'title'=>'雨停之后的十分钟', 'description'=>'我把耳机摘了下来。',
        'body'=>'车站的雨棚还在滴水。末班车迟到了十分钟，等车的人站成一排，安静地听水滴撞在空罐子上。车来了，我还是没把耳机戴回去。',
        'metadata'=>['mood'=>'松弛'], 'tags'=>['散步'], 'status'=>'published', 'visibility'=>'public',
        'published_at'=>'2026-04-15T14:00:00+00:00',
    ],
    [
        'kind'=>'gallery','slug'=>'between-tides','title'=>'沿着潮线走', 'description'=>'从一段石阶，到海上的最后一缕光。',
        'body'=>'让这四个片刻沿着同一条海岸线连起来。','tags'=>['海岸'],
        'media'=>['media/journal-coast-1.webp','media/journal-coast-2.webp','media/journal-coast-3.webp','media/journal-coast-4.webp'],
        'metadata'=>['image_captions'=>"花丛间的石阶一路向海\n白塔立在岬角上\n沿海而行的黄色电车\n帆船驶进橙红的落日"],
        'status'=>'published', 'visibility'=>'public', 'published_at'=>'2026-04-10T08:30:00+00:00',
    ],
    [
        'kind'=>'video','slug'=>'night-bus','title'=>'雨夜末班车', 'description'=>'21 秒无声短片，从车窗里看雨落下。',
        'body'=>'灯光在雨点里散开，街角的洗衣店还亮着。', 'tags'=>['短片'],
        'media'=>['media/journal-rain-1.webp'], 'metadata'=>['video_file'=>'media/journal-rain.mp4', 'image_captions'=>'隔着车窗看雨夜'],
        'status'=>'published', 'visibility'=>'public', 'published_at'=>'2026-04-13T14:00:00+00:00',
    ],
];
