window.googolVideoUpload = function ({ state, user }) {
    return {
        state, user, busy: false, pending: false, filename: '', percent: 0, message: '', file: null, xhr: null, uploadId: null,
        async select(file) {
            if (!file) return;
            if (!/\.(mp4|webm)$/i.test(file.name) || file.size > 500 * 1024 * 1024 || file.size === 0) {
                this.message = '请选择不超过 500 MiB 的 MP4 或 WebM 视频。'; return;
            }
            this.file = file; this.filename = file.name; this.percent = 0; this.pending = true;
            await this.start();
        },
        async json(url, options = {}) {
            const response = await fetch(url, { credentials: 'same-origin', ...options, headers: {
                Accept: 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                ...options.headers,
            } });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.message || `请求失败（${response.status}），请刷新或重试。`);
            return data;
        },
        async start() {
            if (!this.file || this.busy) return;
            this.busy = true; this.message = '正在上传…';
            const key = `googol-video:${this.user}:${this.file.name}:${this.file.size}:${this.file.lastModified}`;
            try {
                let info;
                const saved = sessionStorage.getItem(key);
                if (saved) {
                    try { info = await this.json(`/api/admin/video-uploads/${saved}`); }
                    catch { sessionStorage.removeItem(key); }
                }
                if (!info) {
                    info = await this.json('/api/admin/video-uploads', { method: 'POST', body: JSON.stringify({ name: this.file.name, size: this.file.size }) });
                    sessionStorage.setItem(key, info.id);
                }
                this.uploadId = info.id;
                let offset = info.offset;
                this.percent = Math.floor(offset * 100 / this.file.size);
                while (offset < this.file.size && this.busy) {
                    const end = Math.min(offset + info.chunk_bytes, this.file.size);
                    offset = await this.sendChunk(info.id, Math.floor(offset / info.chunk_bytes), this.file.slice(offset, end), offset);
                    this.percent = Math.floor(offset * 100 / this.file.size);
                }
                if (!this.busy) return;
                const result = await this.json(`/api/admin/video-uploads/${info.id}/complete`, { method: 'POST' });
                this.state = result.path; this.percent = 100; this.pending = false; this.message = '已上传，请保存视频条目。';
                sessionStorage.removeItem(key);
            } catch (error) {
                this.percent = Math.min(99, this.percent);
                this.message = error.name === 'AbortError' ? '已暂停，可以继续上传。' : `上传失败：${error.message}`;
            } finally { this.busy = false; this.xhr = null; }
        },
        sendChunk(id, index, blob, offset) {
            return new Promise((resolve, reject) => {
                const xhr = new XMLHttpRequest(); this.xhr = xhr;
                xhr.open('PUT', `/api/admin/video-uploads/${id}/chunks/${index}`);
                xhr.timeout = 120000;
                xhr.setRequestHeader('Content-Type', 'application/octet-stream');
                xhr.setRequestHeader('Accept', 'application/json');
                xhr.setRequestHeader('X-CSRF-TOKEN', document.querySelector('meta[name="csrf-token"]').content);
                xhr.upload.onprogress = event => { this.percent = Math.min(99, Math.floor((offset + event.loaded) * 100 / this.file.size)); };
                xhr.onload = () => {
                    let data = {}; try { data = JSON.parse(xhr.responseText); } catch {}
                    xhr.status >= 200 && xhr.status < 300 ? resolve(data.offset) : reject(new Error(data.message || `请求失败（${xhr.status}）`));
                };
                xhr.onerror = () => reject(new Error('网络中断，请继续 / 重试。'));
                xhr.ontimeout = () => reject(new Error('分片上传超时，请继续 / 重试。'));
                xhr.onabort = () => reject(new DOMException('Paused', 'AbortError'));
                xhr.send(blob);
            });
        },
        pause() { this.busy = false; this.xhr?.abort(); },
        async cancel() {
            this.pause();
            if (this.uploadId) {
                try { await this.json(`/api/admin/video-uploads/${this.uploadId}`, { method: 'DELETE' }); } catch {}
            }
            if (this.file) sessionStorage.removeItem(`googol-video:${this.user}:${this.file.name}:${this.file.size}:${this.file.lastModified}`);
            this.file = null; this.filename = ''; this.percent = 0; this.pending = false; this.message = '已取消上传。';
        },
        destroy() { this.xhr?.abort(); },
    };
};
