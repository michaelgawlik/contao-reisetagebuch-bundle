/*
 * Upload-Feld „Fotos & Videos“: erzeugt für jedes gewählte Video sofort ein Vorschaubild
 * (Standbild nach ca. 1 s) und hängt es als „<video>-vorschau.jpg“ an die Auswahl an.
 * Der Server legt es neben das Video und trägt es als Vorschaubild ein (MediaUploadStore).
 * Kann der Browser ein Video nicht lesen, geht es ohne Vorschaubild weiter.
 */
(() => {
    const grab = (file) => new Promise((resolve) => {
        const url = URL.createObjectURL(file);
        const video = document.createElement('video');
        const done = (blob) => { URL.revokeObjectURL(url); resolve(blob); };
        const timer = setTimeout(() => done(null), 15000);
        video.muted = true;
        video.playsInline = true;
        video.preload = 'auto';
        video.onerror = () => { clearTimeout(timer); done(null); };
        video.onloadedmetadata = () => {
            const d = Number.isFinite(video.duration) ? video.duration : 0;
            video.currentTime = d > 0 ? Math.min(1, d / 4) : 0;
        };
        video.onseeked = () => {
            clearTimeout(timer);
            const scale = Math.min(1, 1280 / (video.videoWidth || 1280));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(video.videoWidth * scale);
            canvas.height = Math.round(video.videoHeight * scale);
            canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
            canvas.toBlob(done, 'image/jpeg', 0.85);
        };
        video.src = url;
    });

    document.addEventListener('change', async (event) => {
        const input = event.target;
        if (!input.matches?.('input[type=file][data-video-posters]')) return;
        if (input.dataset.busy) return;

        const originals = [...input.files].filter((f) => !/-vorschau\.jpg$/i.test(f.name));
        const videos = originals.filter((f) => f.type.startsWith('video/'));
        if (!videos.length || typeof DataTransfer === 'undefined') return;

        const status = input.parentElement.querySelector('.media-upload-status');
        if (status) status.textContent = input.dataset.creating || '';

        const transfer = new DataTransfer();
        originals.forEach((f) => transfer.items.add(f));

        for (const video of videos) {
            const blob = await grab(video);
            if (blob) {
                const base = video.name.replace(/\.[^.]+$/, '');
                transfer.items.add(new File([blob], `${base}-vorschau.jpg`, { type: 'image/jpeg' }));
            }
        }

        input.dataset.busy = '1';
        input.files = transfer.files;
        delete input.dataset.busy;
        if (status) status.textContent = '';
    });
})();
