/*
 * <trip-video-posters> – erzeugt Vorschaubilder für hochgeladene Videos direkt im Backend.
 *
 * Für jedes Video der Galerie ohne Vorschaubild: Video im Browser laden, ein Bild nach etwa
 * einer Sekunde abgreifen, als JPEG an das Backend senden. Dort wird es neben dem Video
 * gespeichert und in tl_files.tripPoster vermerkt – dieses Bild nutzt auch das Frontend.
 *
 * Nur Web-Standards (video, canvas, fetch). Kann der Browser ein Videoformat nicht abspielen,
 * bleibt das Video ohne Vorschaubild; man kann eines von Hand in der Dateiverwaltung setzen.
 */
(() => {
    if (customElements.get('trip-video-posters')) return;

    const MAX_WIDTH = 1280;

    const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);

    /** Ein Standbild aus dem Video als JPEG-Blob. */
    const grabFrame = (url) => new Promise((resolve, reject) => {
        const video = document.createElement('video');
        video.muted = true;
        video.playsInline = true;
        video.preload = 'auto';
        video.src = url;

        const fail = () => reject(new Error('Video kann im Browser nicht gelesen werden'));
        const timer = setTimeout(fail, 20000);
        video.addEventListener('error', () => { clearTimeout(timer); fail(); }, { once: true });

        video.addEventListener('loadedmetadata', () => {
            // ca. 1 Sekunde, bei kurzen Videos ein Viertel der Länge (das erste Bild ist oft schwarz)
            const d = Number.isFinite(video.duration) ? video.duration : 0;
            video.currentTime = d > 0 ? Math.min(1, d / 4) : 0;
        }, { once: true });

        video.addEventListener('seeked', () => {
            clearTimeout(timer);
            if (!video.videoWidth) { fail(); return; }
            const scale = Math.min(1, MAX_WIDTH / video.videoWidth);
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(video.videoWidth * scale);
            canvas.height = Math.round(video.videoHeight * scale);
            canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
            canvas.toBlob((blob) => (blob ? resolve(blob) : fail()), 'image/jpeg', 0.85);
            video.removeAttribute('src');
            video.load();
        }, { once: true });
    });

    class TripVideoPosters extends HTMLElement {
        async connectedCallback() {
            if (this.started) return;
            this.started = true;

            const videos = JSON.parse(this.dataset.videos || '[]');
            const de = (this.dataset.lang || 'de') === 'de';
            const t = {
                creating: de ? 'Vorschaubild wird erzeugt …' : 'Creating preview …',
                done: de ? 'Vorschaubild erzeugt' : 'Preview created',
                failed: de ? 'Kein Vorschaubild möglich – bitte in der Dateiverwaltung eines setzen' : 'No preview possible – please set one in the file manager',
                locked: de ? 'Ordner ist nicht öffentlich – in der Dateiverwaltung „Öffentlich“ setzen' : 'Folder is not public – set “public” in the file manager',
                has: de ? 'Vorschaubild vorhanden' : 'Preview available',
            };

            if (!videos.length) return;

            this.innerHTML = `<ul class="tvp">${videos.map((v, i) => `
                <li data-i="${i}">
                    <span class="tvp-thumb">${v.poster ? `<img src="${esc(v.poster)}" alt="">` : '▶'}</span>
                    <span class="tvp-name">${esc(v.name)}</span>
                    <span class="tvp-state">${v.poster ? esc(t.has) : (v.public ? '' : esc(t.locked))}</span>
                </li>`).join('')}</ul>`;

            const token = document.querySelector('input[name="REQUEST_TOKEN"]')?.value || '';

            // nacheinander, damit große Videos nicht gleichzeitig geladen werden
            for (const [i, v] of videos.entries()) {
                if (v.poster || !v.public) continue;
                const row = this.querySelector(`li[data-i="${i}"]`);
                const state = row.querySelector('.tvp-state');
                state.textContent = t.creating;

                try {
                    const blob = await grabFrame(v.url);
                    const body = new FormData();
                    body.append('REQUEST_TOKEN', token);
                    body.append('point', this.dataset.point);
                    body.append('video', v.uuid);
                    body.append('poster', blob, 'poster.jpg');

                    const res = await fetch(this.dataset.endpoint, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json' } });
                    const json = await res.json().catch(() => ({}));
                    if (!res.ok || !json.poster) throw new Error(json.error || res.statusText);

                    row.querySelector('.tvp-thumb').innerHTML = `<img src="${esc(`/${json.poster}`)}?v=${Date.now()}" alt="">`;
                    state.textContent = t.done;
                    row.classList.add('is-done');
                } catch (e) {
                    state.textContent = t.failed;
                    row.classList.add('is-failed');
                }
            }
        }
    }

    customElements.define('trip-video-posters', TripVideoPosters);
})();
