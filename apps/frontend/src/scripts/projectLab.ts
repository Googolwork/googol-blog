import type { ImageQuantization } from "image-q";

export function initLab(lab: HTMLElement) {
  const status = lab.querySelector<HTMLElement>("[role=status]")!;
  const copyButton = lab.querySelector<HTMLButtonElement>("[data-copy]");
  const reset = lab.querySelector<HTMLButtonElement>("[data-reset]");
  const value = (name: string) =>
    lab.querySelector<HTMLInputElement | HTMLSelectElement>(`[name="${name}"]`)!
      .value;
  let css = "";
  async function copy(text: string) {
    try {
      await navigator.clipboard.writeText(text);
      status.textContent = text.startsWith("#")
        ? "已复制 " + text
        : "已复制 CSS";
    } catch {
      status.textContent = text;
    }
  }
  copyButton?.addEventListener("click", () => copy(css));
  if (lab.dataset.lab === "typeset") {
    const sample = lab.querySelector("textarea")!;
    const update = () => {
      const font =
        value("font") === "serif"
          ? '"Songti SC", SimSun, serif'
          : '"Noto Sans SC Variable", "Microsoft YaHei", sans-serif';
      const size = value("size");
      const line = value("space");
      lab.querySelector("output[data-size]")!.textContent = size + " px";
      lab.querySelector("output[data-space]")!.textContent = line;
      css = `font-family: ${font};\nfont-size: ${size}px;\nline-height: ${line};`;
      sample.style.cssText = css;
      status.textContent = "";
    };
    lab.addEventListener("input", update);
    reset?.addEventListener("click", () => {
      lab.querySelectorAll("input").forEach(input => {
        input.value = input.defaultValue;
      });
      lab.querySelector("select")!.selectedIndex = 0;
      sample.value = sample.defaultValue;
      update();
    });
    update();
    return;
  }

  const picker = lab.querySelector<HTMLInputElement>("input[type=file]")!;
  const original = lab.querySelector<HTMLImageElement>("[data-original]")!;
  const output = lab.querySelector("canvas");
  const save = lab.querySelector<HTMLButtonElement>("[data-save]");
  const swatches = lab.querySelector<HTMLElement>(".swatches");
  const source = document.createElement("canvas");
  let url: string | undefined;
  let revision = 0;
  async function render() {
    const request = ++revision;
    if (copyButton) copyButton.disabled = true;
    if (save) save.disabled = true;
    status.textContent = "";
    if (!original.getAttribute("src")) return;
    try {
      const [{ buildPaletteSync, applyPaletteSync, utils }] = await Promise.all(
        [import("image-q"), original.decode()]
      );
      if (request !== revision || !lab.isConnected) return;
      const amount = Number(value("amount"));
      const length = output ? amount : 180;
      const scale =
        length / Math.max(original.naturalWidth, original.naturalHeight);
      source.width = Math.max(1, Math.round(original.naturalWidth * scale));
      source.height = Math.max(1, Math.round(original.naturalHeight * scale));
      // CPU readback keeps repeated samples consistent when the source changes.
      const ctx = source.getContext("2d", { willReadFrequently: true })!;
      ctx.fillStyle = "#fff";
      ctx.fillRect(0, 0, source.width, source.height);
      ctx.drawImage(original, 0, 0, source.width, source.height);
      const points = utils.PointContainer.fromHTMLCanvasElement(source);
      if (output && save) {
        const palette = new utils.Palette();
        palette.add(utils.Point.createByRGBA(0, 0, 0, 255));
        palette.add(utils.Point.createByRGBA(255, 255, 255, 255));
        const image = applyPaletteSync(points, palette, {
          imageQuantization: value("pattern") as ImageQuantization,
        });
        output.width = source.width;
        output.height = source.height;
        const context = output.getContext("2d")!;
        const pixels = context.createImageData(output.width, output.height);
        pixels.data.set(image.toUint8Array());
        context.putImageData(pixels, 0, 0);
        save.disabled = false;
      } else if (swatches && copyButton) {
        const palette = buildPaletteSync([points], {
          colors: amount,
          paletteQuantization: "wuquant",
        });
        const colors = palette
          .getPointContainer()
          .getPointArray()
          .map(
            ({ r, g, b }) =>
              "#" +
              [r, g, b]
                .map(n => n.toString(16).padStart(2, "0"))
                .join("")
                .toUpperCase()
          );
        swatches.replaceChildren();
        for (const color of colors) {
          const button = document.createElement("button");
          button.type = "button";
          button.title = "复制 " + color;
          const swatch = document.createElement("span");
          swatch.style.background = color;
          button.append(swatch, color);
          button.addEventListener("click", () => copy(color));
          swatches.append(button);
        }
        css =
          ":root {\n" +
          colors.map((color, i) => `  --color-${i + 1}: ${color};`).join("\n") +
          "\n}";
        copyButton.disabled = false;
      }
    } catch {
      if (request !== revision) return;
      swatches?.replaceChildren();
      if (output) output.width = output.width;
      original.removeAttribute("src");
      status.textContent = "图片处理失败，请更换图片。";
    }
  }
  function load(file?: File) {
    if (
      file &&
      (!["image/jpeg", "image/png", "image/webp"].includes(file.type) ||
        file.size > 12 * 1024 * 1024)
    ) {
      status.textContent = "请选择 12 MiB 以内的 JPG、PNG 或 WebP 图片。";
      return;
    }
    if (url) URL.revokeObjectURL(url);
    url = file ? URL.createObjectURL(file) : undefined;
    const src = url || lab.dataset.example;
    if (!src) return;
    original.src = src;
    render();
  }
  picker.addEventListener("change", () => {
    const file = picker.files?.[0];
    if (file) load(file);
    picker.value = "";
  });
  lab
    .querySelectorAll("select")
    .forEach(input => input.addEventListener("change", render));
  reset?.addEventListener("click", () => load());
  save?.addEventListener("click", () => {
    const link = document.createElement("a");
    link.download = "dither.png";
    link.href = output!.toDataURL("image/png");
    link.click();
  });
  document.addEventListener(
    "astro:before-swap",
    () => {
      if (url) URL.revokeObjectURL(url);
    },
    { once: true }
  );
  load();
}
