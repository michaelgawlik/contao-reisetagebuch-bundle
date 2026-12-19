/*
 * <trip-video-posters> – Vorschaubilder der Videos eines Reisepunkts.
 *
 * - Fehlt ein Vorschaubild, wird es automatisch erzeugt (Standbild nach ca. 1 s).
 * - „Ändern“ bietet wie bei YouTube drei Standbilder aus dem Video oder ein eigenes Bild.
 * Das gewählte Bild geht als JPEG an das Backend, liegt neben dem Video und steht in
 * tl_files.tripPoster – dieses Bild nutzt auch das Frontend.
 */
(() => {
    if (customElements.get('trip-video-posters')) return;

    const MAX_WIDTH = 1280;
    const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);

    const toJpeg = (source, w, h) => new Promise((resolve, reject) => {
        const scale = Math.min(1, MAX_WIDTH / w);
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(w * scale);
        canvas.height = Math.round(h * scale);
        canvas.getContext('2d').drawImage(source, 0, 0, canvas.width, canvas.height);
        canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('JPEG'))), 'image/jpeg', 0.85);
    });

    /** Standbilder an den gegebenen Anteilen der Videolänge (0…1). */
    const grabFrames = (url, positions) => new Promise((resolve, reject) => {
        const video = document.createElement('video');
        video.muted = true;
        video.playsInline = true;
        video.preload = 'auto';
        const frames = [];
        const timer = setTimeout(() => reject(new Error('timeout')), 30000);
        const fail = () => { clearTimeout(timer); reject(new Error('Video kann im Browser nicht gelesen werden')); };
        let i = 0;
        const next = () => {
            const d = Number.isFinite(video.duration) ? video.duration : 0;
            video.currentTime = d * positions[i];
        };
        video.addEventListener('error', fail, { once: true });
        video.addEventListener('loadedmetadata', next, { once: true });
        video.addEventListener('seeked', async () => {
            if (!video.videoWidth) { fail(); return; }
            frames.push(await toJpeg(video, video.videoWidth, video.videoHeight));
            if (++i < positions.length) { next(); return; }
            clearTimeout(timer);
            video.removeAttribute('src');
            video.load();
            resolve(frames);
        });
        video.src = url;
    });

    /** Eigenes Bild (beliebiges vom Browser lesbares Format) als JPEG. */
    const imageToJpeg = (file) => new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = async () => { try { resolve(await toJpeg(img, img.naturalWidth, img.naturalHeight)); } catch (e) { reject(e); } URL.revokeObjectURL(url); };
        img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Bild nicht lesbar')); };
        img.src = url;
    });

    class TripVideoPosters extends HTMLElement {
        connectedCallback() {
            if (this.started) return;
            this.started = true;

            this.videos = JSON.parse(this.dataset.videos || '[]');
            const de = (this.dataset.lang || 'de') === 'de';
            this.t = {
                creating: de ? 'Vorschaubild wird erzeugt …' : 'Creating preview …',
                done: de ? 'Vorschaubild gespeichert' : 'Preview saved',
                failed: de ? 'Kein Standbild möglich – eigenes Bild wählen' : 'No frame possible – choose your own image',
                locked: de ? 'Ordner ist nicht öffentlich – in der Dateiverwaltung „Öffentlich“ setzen' : 'Folder is not public – set “public” in the file manager',
                change: de ? 'Ändern' : 'Change',
                own: de ? 'Eigenes Bild …' : 'Own image …',
                pick: de ? 'Standbild wählen oder eigenes Bild hochladen:' : 'Pick a frame or upload your own image:',
                loading: de ? 'Standbilder werden geladen …' : 'Loading frames …',
            };
            if (!this.videos.length) return;

            this.innerHTML = `<ul class="tvp">${this.videos.map((v, i) => `
                <li data-i="${i}">
                    <div class="tvp-row">
                        <span class="tvp-thumb">${v.poster ? `<img src="${esc(v.poster)}" alt="">` : '▶'}</span>
                        <span class="tvp-name">${esc(v.name)}</span>
                        <span class="tvp-state">${v.public ? '' : esc(this.t.locked)}</span>
                        ${v.public ? `<button type="button" class="tl_submit tvp-change">${esc(this.t.change)}</button>` : ''}
                    </div>
                    <div class="tvp-choice" hidden></div>
                </li>`).join('')}</ul>`;

            this.addEventListener('click', (e) => {
                const button = e.target.closest('.tvp-change');
                if (button) this.openChoice(Number(button.closest('li').dataset.i));
            });

            this.autoCreate();
        }

        row(i) { return this.querySelector(`li[data-i="${i}"]`); }

        async autoCreate() {
            for (const [i, v] of this.videos.entries()) {
                if (v.poster || !v.public) continue;
                const state = this.row(i).querySelector('.tvp-state');
                state.textContent = this.t.creating;
                try {
                    const [frame] = await grabFrames(v.url, [0.1]);
                    await this.save(i, frame);
                } catch (e) {
                    state.textContent = this.t.failed;
                }
            }
        }

        async openChoice(i) {
            const box = this.row(i).querySelector('.tvp-choice');
            if (!box.hidden) { box.hidden = true; return; }
            box.hidden = false;
            box.innerHTML = `<p>${esc(this.t.pick)}</p><div class="tvp-frames">${esc(this.t.loading)}</div>
                <label class="tl_submit tvp-own">${esc(this.t.own)}<input type="file" accept="image/*" hidden></label>`;

            box.querySelector('input[type=file]').addEventListener('change', async (e) => {
                const file = e.target.files[0];
                if (!file) return;
                try { await this.save(i, await imageToJpeg(file)); box.hidden = true; } catch (err) { this.row(i).querySelector('.tvp-state').textContent = err.message; }
            });

            const target = box.querySelector('.tvp-frames');
            try {
                const frames = await grabFrames(this.videos[i].url, [0.25, 0.5, 0.75]);
                target.innerHTML = '';
                frames.forEach((blob) => {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'tvp-frame';
                    b.innerHTML = `<img src="${URL.createObjectURL(blob)}" alt="">`;
                    b.addEventListener('click', async () => { await this.save(i, blob); box.hidden = true; });
                    target.append(b);
                });
            } catch (e) {
                target.textContent = this.t.failed;
            }
        }

        async save(i, blob) {
            const row = this.row(i);
            const state = row.querySelector('.tvp-state');
            const body = new FormData();
            body.append('REQUEST_TOKEN', document.querySelector('input[name="REQUEST_TOKEN"]')?.value || '');
            body.append('point', this.dataset.point);
            body.append('video', this.videos[i].uuid);
            body.append('poster', blob, 'poster.jpg');

            const res = await fetch(this.dataset.endpoint, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const json = await res.json().catch(() => ({}));
            if (!res.ok || !json.poster) { state.textContent = json.error || res.statusText; throw new Error(state.textContent); }

            this.videos[i].poster = `/${json.poster}`;
            row.querySelector('.tvp-thumb').innerHTML = `<img src="${esc(this.videos[i].poster)}?v=${Date.now()}" alt="">`;
            state.textContent = this.t.done;
        }
    }

    customElements.define('trip-video-posters', TripVideoPosters);
})();
