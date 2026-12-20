/*
 * Reisetagebuch – „Mitreisen“ im Frontend.
 * Liest nur data-Attribute (data-trip, data-trip-point, data-trip-media, …), damit eigene
 * Templates das Markup frei gestalten können. Ohne JavaScript bleibt das Tagebuch lesbar.
 */
(() => {
    const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const isMobile = () => matchMedia('(max-width: 56.25rem)').matches;
    const de = (document.documentElement.lang || 'de').startsWith('de');
    const L = de
        ? { day: 'Tag', start: 'Start', overview: 'Übersicht', scroll: 'Punkte, scrolle, um mitzureisen', point: 'Punkt', mapError: 'Karte konnte nicht geladen werden.' }
        : { day: 'Day', start: 'Start', overview: 'Overview', scroll: 'stops, scroll to travel along', point: 'Stop', mapError: 'The map could not be loaded.' };

    /* Bogen zwischen zwei Punkten (Karte und SVG gleich) */
    const arc = (a, b, steps = 48, bend = 0.18) => {
        const mx = (a[0] + b[0]) / 2, my = (a[1] + b[1]) / 2, dx = b[0] - a[0], dy = b[1] - a[1];
        const cx = mx - dy * bend, cy = my + dx * bend, out = [];
        for (let i = 0; i <= steps; i++) {
            const t = i / steps, u = 1 - t;
            out.push([u * u * a[0] + 2 * u * t * cx + t * t * b[0], u * u * a[1] + 2 * u * t * cy + t * t * b[1]]);
        }
        return out;
    };

    // Schnittstelle für eine Cookie-/Einwilligungsverwaltung: Karte freigeben
    window.reisetagebuch = Object.assign(window.reisetagebuch || {}, {
        allowMap() { this.mapAllowed = true; document.dispatchEvent(new Event('trip:map-consent')); },
    });

    function init(root) {
        const T = JSON.parse(root.dataset.trip || '{}');
        const P = T.points || [];
        const N = P.length;
        if (!N) return;
        const $ = (s) => root.querySelector(s);
        const dateOf = (p) => new Date(p.iso);
        const fmtShort = new Intl.DateTimeFormat(de ? 'de-DE' : 'en', { weekday: 'short', day: 'numeric', month: 'short' });
        const arts = [...root.querySelectorAll('[data-trip-point]')];
        const goTo = (i) => {
            const art = arts.find((a) => +a.dataset.tripPoint >= i) || arts[arts.length - 1];
            art?.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
        };
        root.addEventListener('click', (e) => {
            const go = e.target.closest('[data-trip-go]');
            if (go) { e.preventDefault(); goTo(+go.dataset.tripGo); }
        });

        /* ---------- Route im Kopf (SVG, zeichnet sich selbst) ---------- */
        const svg = $('[data-trip-route]');
        if (svg && N > 1) {
            const pad = 30, S = 400, ns = 'http://www.w3.org/2000/svg';
            const lngs = P.map((p) => p.lng), lats = P.map((p) => p.lat);
            const minX = Math.min(...lngs), maxX = Math.max(...lngs), minY = Math.min(...lats), maxY = Math.max(...lats);
            const sc = (S - 2 * pad) / Math.max(maxX - minX, maxY - minY, 1e-6);
            const ox = (S - (maxX - minX) * sc) / 2, oy = (S - (maxY - minY) * sc) / 2;
            const xy = (p) => [ox + (p.lng - minX) * sc, S - (oy + (p.lat - minY) * sc)];
            let d = '';
            P.forEach((p, i) => {
                if (i === 0) { d += `M${xy(p).join(',')}`; return; }
                arc(xy(P[i - 1]), xy(p), 20, -0.18).slice(1).forEach((q) => { d += `L${q[0].toFixed(1)},${q[1].toFixed(1)}`; });
            });
            const ghost = document.createElementNS(ns, 'path'); ghost.setAttribute('d', d); ghost.setAttribute('class', 'r-ghost'); svg.append(ghost);
            const path = document.createElementNS(ns, 'path'); path.setAttribute('d', d); path.setAttribute('class', 'r'); svg.append(path);
            const len = path.getTotalLength();
            path.style.strokeDasharray = len; path.style.strokeDashoffset = len;
            const dots = P.map((p, i) => {
                const c = document.createElementNS(ns, 'circle'); const [x, y] = xy(p);
                c.setAttribute('cx', x); c.setAttribute('cy', y); c.setAttribute('r', 4.5);
                c.innerHTML = `<title>${L.day} ${p.day} · ${p.place || p.title}</title>`;
                c.addEventListener('click', () => goTo(i)); svg.append(c); return c;
            });
            const at = dots.map((c) => {
                const x = +c.getAttribute('cx'), y = +c.getAttribute('cy'); let best = 0, bd = 1e9;
                for (let l = 0; l <= len; l += len / 400) { const q = path.getPointAtLength(l); const dd = (q.x - x) ** 2 + (q.y - y) ** 2; if (dd < bd) { bd = dd; best = l; } }
                return best;
            });
            const dur = reduce ? 0 : 3200, t0 = performance.now() + 400;
            (function tick(now) {
                const k = dur ? Math.min(1, Math.max(0, (now - t0) / dur)) : 1;
                const drawn = len * (1 - Math.pow(1 - k, 3));
                path.style.strokeDashoffset = len - drawn;
                dots.forEach((c, i) => c.classList.toggle('on', at[i] <= drawn + 1));
                if (k < 1) requestAnimationFrame(tick);
            })(performance.now());
        }

        /* ---------- Höhenprofile ---------- */
        root.querySelectorAll('[data-trip-elevation]').forEach((el) => {
            const pts = JSON.parse(el.dataset.tripElevation || '[]');
            const s = el.querySelector('svg');
            if (pts.length < 2 || !s) return;
            const lo = Math.min(...pts), hi = Math.max(...pts), W = 600, H = 100, n = pts.length - 1;
            const d = pts.map((v, k) => `${k ? 'L' : 'M'}${((k / n) * W).toFixed(1)},${(H - ((v - lo) / (hi - lo || 1)) * (H - 10) - 4).toFixed(1)}`).join('');
            s.innerHTML = `<path class="area" d="${d}L${W},${H}L0,${H}Z"/><path class="ln" d="${d}"/>`;
        });

        /* ---------- Lightbox: Fotos und Videos der ganzen Reise ---------- */
        const lb = $('[data-trip-lightbox]');
        const figs = [...root.querySelectorAll('[data-trip-media]')];
        let lbI = 0;
        const showLb = (k) => {
            lbI = (k + figs.length) % figs.length;
            const m = JSON.parse(figs[lbI].dataset.tripMedia);
            const art = figs[lbI].closest('[data-trip-point]');
            const p = art ? P[+art.dataset.tripPoint] : null;
            const stage = $('[data-trip-lightbox-stage]');
            stage.innerHTML = m.type === 'video'
                ? `<video controls playsinline autoplay ${m.poster ? `poster="${m.poster}"` : ''}><source src="${m.src}" ${m.mime ? `type="${m.mime}"` : ''}></video>`
                : `<img src="${m.src}" alt="">`;
            $('[data-trip-lightbox-caption]').textContent = p ? `${L.day} ${p.day} · ${p.title}${p.place ? ` · ${p.place}` : ''}` : '';
        };
        if (lb && figs.length) {
            figs.forEach((f, k) => f.addEventListener('click', () => { showLb(k); lb.showModal(); }));
            $('[data-trip-lightbox-close]').onclick = () => lb.close();
            $('[data-trip-lightbox-prev]').onclick = () => showLb(lbI - 1);
            $('[data-trip-lightbox-next]').onclick = () => showLb(lbI + 1);
            lb.addEventListener('close', () => { $('[data-trip-lightbox-stage]').innerHTML = ''; });
            lb.addEventListener('click', (e) => { if (e.target === $('[data-trip-lightbox-stage]')) lb.close(); });
            addEventListener('keydown', (e) => {
                if (!lb.open) return;
                if (e.key === 'ArrowLeft') showLb(lbI - 1);
                if (e.key === 'ArrowRight') showLb(lbI + 1);
            });
        }

        /* ---------- Zeitleiste ---------- */
        const tl = $('[data-trip-timeline]');
        const dayStart = (p) => new Date(p.iso.slice(0, 10) + 'T00:00').getTime();
        const tMin = dayStart(P[0]), tMax = dayStart(P[N - 1]) + 864e5;
        const totalDays = Math.round((tMax - tMin) / 864e5);
        const X0 = 14, X1 = 986, tx = (t) => X0 + ((t - tMin) / (tMax - tMin)) * (X1 - X0);
        if (tl) {
            let h = `<line class="base" x1="${X0}" x2="${X1}" y1="18" y2="18"/><line class="done" data-done x1="${X0}" x2="${X0}" y1="18" y2="18"/>`;
            const every = Math.max(1, Math.ceil(totalDays / 12));
            for (let d = 0; d <= totalDays; d++) {
                const x = tx(tMin + d * 864e5);
                h += `<line class="tick" x1="${x}" x2="${x}" y1="26" y2="30"/>`;
                if (d < totalDays && d % every === 0) h += `<text class="lbl" x="${tx(tMin + (d + 0.5) * 864e5)}" y="46">${L.day} ${d + 1}</text>`;
            }
            P.forEach((p, i) => { h += `<circle class="dot" data-i="${i}" cx="${tx(dateOf(p).getTime())}" cy="18" r="6"><title>${L.day} ${p.day} · ${p.title}</title></circle>`; });
            tl.innerHTML = h;
            tl.addEventListener('click', (e) => { const c = e.target.closest('.dot'); if (c) goTo(+c.dataset.i); });
        }

        /* ---------- Karte ---------- */
        const coords = [], segStart = [];
        P.forEach((p, i) => {
            if (i === 0) { segStart.push(0); coords.push([p.lng, p.lat]); return; }
            // GPX verfeinert die Linie hierher, sonst ein sanfter Bogen
            const leg = p.track && p.track.length > 1 ? [[P[i - 1].lng, P[i - 1].lat], ...p.track, [p.lng, p.lat]] : arc([P[i - 1].lng, P[i - 1].lat], [p.lng, p.lat]);
            leg.slice(1).forEach((q) => coords.push(q));
            segStart.push(coords.length - 1);
        });
        const cum = [0];
        for (let k = 1; k < coords.length; k++) cum.push(cum[k - 1] + Math.hypot(coords[k][0] - coords[k - 1][0], coords[k][1] - coords[k - 1][1]));
        const sliceRoute = (prog) => {
            if (prog <= 0) return { line: [coords[0], coords[0]], head: coords[0] };
            const i = Math.min(Math.floor(prog), N - 1), f = prog - i;
            if (i >= N - 1) return { line: coords, head: coords[coords.length - 1] };
            const a = segStart[i], b = segStart[i + 1], target = cum[a] + f * (cum[b] - cum[a]);
            let k = a; while (k < b && cum[k + 1] < target) k++;
            const seg = cum[k + 1] - cum[k] || 1, t = (target - cum[k]) / seg;
            const head = [coords[k][0] + (coords[k + 1][0] - coords[k][0]) * t, coords[k][1] + (coords[k + 1][1] - coords[k][1]) * t];
            return { line: [...coords.slice(0, k + 1), head], head };
        };

        const mapEl = $('[data-trip-map]');
        const ml = window.maplibregl;
        const markers = [];
        let map = null, mapReady = false, bounds = null;
        const pad = () => (isMobile() ? { top: 30, bottom: 60, left: 30, right: 30 } : { top: 100, bottom: 120, left: 40, right: 40 });

        /* Datenschutz: Die Karte lädt Stil, Kacheln und Schriften von fremden Servern – erst nach Zustimmung.
           Zustimmung: Klick auf „Karte laden“, gemerkt im Cookie consent_map=1 (ein Jahr), oder von außen
           (z. B. eine Cookie-Verwaltung) per window.reisetagebuch.allowMap() bzw. Ereignis „trip:map-consent“. */
        // Cookie statt localStorage, damit eine Datenschutzseite den Status zeigen und ändern kann
        const consentCookie = 'consent_map';
        const remembered = () => document.cookie.split('; ').includes(consentCookie + '=1');
        const remember = (on) => { document.cookie = consentCookie + (on ? '=1; max-age=31536000' : '=; max-age=0') + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : ''); };
        try { if (localStorage.getItem('trip-map-consent') === '1') { remember(true); } localStorage.removeItem('trip-map-consent'); } catch (e) { /* frühere Version: localStorage übernehmen */ }
        const consentEl = $('[data-trip-map-consent]'), revokeEl = $('[data-trip-map-revoke]');
        let mapStarted = false;
        function startMap() {
            if (mapStarted) return;
            mapStarted = true;
            if (consentEl) consentEl.hidden = true;
            if (revokeEl) revokeEl.hidden = !remembered();
            if (mapEl && ml) {
                bounds = coords.reduce((b, c) => b.extend(c), new ml.LngLatBounds(coords[0], coords[0]));
                try {
                    map = new ml.Map({ container: mapEl, style: T.styleDark && getComputedStyle(root).getPropertyValue('--trip-dark').trim() === '1' ? T.styleDark : T.style, bounds, fitBoundsOptions: { padding: pad(), maxZoom: 11 }, attributionControl: { compact: true } });
                } catch (e) {
                    mapEl.innerHTML = `<div class="trip-map__fallback">${L.mapError}</div>`;
                }
            } else if (mapEl) {
                mapEl.innerHTML = `<div class="trip-map__fallback">${L.mapError}</div>`;
            }

            if (map) {
                map.addControl(new ml.NavigationControl({ showCompass: false }), 'top-right');
                map.scrollZoom.disable(); // Scrollen gehört dem Tagebuch
                // Farben kommen aus den CSS-Variablen, damit Tag-/Nachtmodus und eigene Themes greifen
                const css = (name, fallback) => getComputedStyle(root).getPropertyValue(name).trim() || fallback;
                const isDark = () => css('--trip-dark', '0') === '1';
                let styleDark = isDark();
                // Wird bei jedem Stil (auch nach dem Wechsel Tag/Nacht) neu aufgebaut: Beschriftung, Relief, Route
                const decorate = () => {
                    const accent = css('--trip-accent', '#c4502f'), surface = css('--trip-surface', '#fff');
                    map.getStyle().layers.forEach((l) => {
                        if (l.type === 'symbol' && l.layout && l.layout['text-field']) {
                            const key = de ? 'name:de' : 'name:en';
                            map.setLayoutProperty(l.id, 'text-field', ['coalesce', ['get', key], ['get', 'name:latin'], ['get', 'name_int'], ['get', 'name']]);
                        }
                    });
                    if (T.relief) {
                        const firstSymbol = map.getStyle().layers.find((l) => l.type === 'symbol')?.id;
                        map.addSource('trip-dem', { type: 'raster-dem', encoding: 'terrarium', tileSize: 256, maxzoom: 12,
                            tiles: ['https://s3.amazonaws.com/elevation-tiles-prod/terrarium/{z}/{x}/{y}.png'], attribution: 'Mapzen/AWS Terrain Tiles' });
                        map.addLayer({ id: 'trip-relief', type: 'hillshade', source: 'trip-dem', paint: isDark()
                            ? { 'hillshade-shadow-color': '#000', 'hillshade-highlight-color': '#3a3a3a', 'hillshade-exaggeration': 0.45 }
                            : { 'hillshade-shadow-color': '#5b4632', 'hillshade-highlight-color': '#fffaf0', 'hillshade-exaggeration': 0.5 } }, firstSymbol);
                    }
                    const line = (c) => ({ type: 'Feature', geometry: { type: 'LineString', coordinates: c } });
                    map.addSource('trip-all', { type: 'geojson', data: line(coords) });
                    map.addSource('trip-done', { type: 'geojson', data: line([coords[0], coords[0]]) });
                    map.addSource('trip-leg', { type: 'geojson', data: line([coords[0], coords[0]]) });
                    map.addSource('trip-head', { type: 'geojson', data: { type: 'Feature', geometry: { type: 'Point', coordinates: coords[0] } } });
                    const round = { 'line-cap': 'round', 'line-join': 'round' };
                    map.addLayer({ id: 'trip-all', type: 'line', source: 'trip-all', paint: { 'line-color': css('--trip-route', '#a8977f'), 'line-width': 2, 'line-dasharray': [1.5, 2] }, layout: { 'line-cap': 'round' } });
                    map.addLayer({ id: 'trip-done', type: 'line', source: 'trip-done', paint: { 'line-color': accent, 'line-width': 2.5, 'line-opacity': 0.45 }, layout: round });
                    map.addLayer({ id: 'trip-leg-casing', type: 'line', source: 'trip-leg', paint: { 'line-color': surface, 'line-width': 9, 'line-opacity': 0.9 }, layout: round });
                    map.addLayer({ id: 'trip-leg', type: 'line', source: 'trip-leg', paint: { 'line-color': accent, 'line-width': 4.5 }, layout: round });
                    map.addLayer({ id: 'trip-head-halo', type: 'circle', source: 'trip-head', paint: { 'circle-radius': 16, 'circle-color': accent, 'circle-opacity': 0 } });
                    map.addLayer({ id: 'trip-head', type: 'circle', source: 'trip-head', paint: { 'circle-radius': 6, 'circle-color': accent, 'circle-stroke-color': surface, 'circle-stroke-width': 2.5, 'circle-opacity': 0, 'circle-stroke-opacity': 0 } });
                    if (mapReady) drawRoute(cur);
                };
                map.on('style.load', decorate);
                map.on('load', () => {
                    P.forEach((p, i) => {
                        const el = document.createElement('div');
                        el.className = 'trip-marker'; el.textContent = i + 1; el.title = `${L.day} ${p.day} · ${p.title}`;
                        el.addEventListener('click', () => goTo(i));
                        markers.push(el);
                        new ml.Marker({ element: el }).setLngLat([p.lng, p.lat]).addTo(map);
                        (p.markers || []).forEach((m) => {
                            const own = document.createElement('div');
                            own.className = 'trip-own-marker'; own.textContent = '📌'; own.title = m.label || '';
                            const mk = new ml.Marker({ element: own, anchor: 'bottom' }).setLngLat([+m.lng, +m.lat]);
                            if (m.label) mk.setPopup(new ml.Popup({ offset: 18 }).setText(m.label));
                            mk.addTo(map);
                        });
                    });
                    mapReady = true; drawRoute(cur); applyActive(true);
                });
                // Tag-/Nachtmodus: Umschalter (Ereignis trip:theme) oder Geräteeinstellung → passenden Kartenstil laden
                const restyle = () => {
                    const dark = isDark();
                    if (dark === styleDark || !T.styleDark) return;
                    styleDark = dark;
                    map.setStyle(dark ? T.styleDark : T.style);
                };
                document.documentElement.addEventListener('trip:theme', restyle);
                matchMedia('(prefers-color-scheme: dark)').addEventListener('change', restyle);
                map.on('error', (e) => { if (!mapReady && e?.error?.status) mapEl.insertAdjacentHTML('beforeend', `<div class="trip-map__fallback">${L.mapError}</div>`); });
            }
        }
        if (mapEl) {
            if (window.reisetagebuch?.mapAllowed || remembered()) startMap();
            else if (consentEl) consentEl.hidden = false;
            $('[data-trip-map-allow]')?.addEventListener('click', () => {
                if ($('[data-trip-map-remember]')?.checked) remember(true);
                startMap();
            });
            document.addEventListener('trip:map-consent', startMap);
            revokeEl?.addEventListener('click', () => { remember(false); revokeEl.hidden = true; });
        }

        /* ---------- Bezug Bericht/Medien ↔ Karte ---------- */
        // Maus über einem Punkt im Bericht → sein Marker leuchtet auf
        arts.forEach((art) => {
            const i = +art.dataset.tripPoint;
            art.addEventListener('mouseenter', () => markers[i]?.classList.add('is-hover'));
            art.addEventListener('mouseleave', () => markers[i]?.classList.remove('is-hover'));
        });
        // Fotos mit GPS des aktiven Punkts als Bildpunkte auf der Karte
        let photoDots = [];
        function showPhotoDots() {
            photoDots.forEach((d) => { d.marker.remove(); d.fig.removeEventListener('mouseenter', d.on); d.fig.removeEventListener('mouseleave', d.off); });
            photoDots = [];
            if (!mapReady || active < 0) return;
            const art = arts.find((a) => +a.dataset.tripPoint === active);
            art?.querySelectorAll('[data-trip-gps]').forEach((fig) => {
                const [lat, lng] = fig.dataset.tripGps.split(',').map(Number);
                const el = document.createElement('div');
                el.className = 'trip-photo-dot';
                el.addEventListener('click', () => fig.click());
                const marker = new ml.Marker({ element: el }).setLngLat([lng, lat]).addTo(map);
                const dot = { fig, el, marker };
                fig.addEventListener('mouseenter', dot.on = () => { el.classList.add('is-hover'); if (!map.getBounds().contains([lng, lat])) map.panTo([lng, lat]); });
                fig.addEventListener('mouseleave', dot.off = () => el.classList.remove('is-hover'));
                photoDots.push(dot);
            });
        }

        /* ---------- Scrollen steuert die Reise ---------- */
        const bar = $('[data-trip-bar]'), hero = $('[data-trip-hero]'), progress = $('[data-trip-progress]');
        const prevBtn = $('[data-trip-prev]'), nextBtn = $('[data-trip-next]');
        let active = -1, cur = 0, target = 0, cam = '', raf = 0;

        function drawRoute(prog) {
            const i = Math.min(Math.floor(prog), N - 1), f = prog - i;
            const t = i >= N - 1 ? dateOf(P[N - 1]).getTime() : dateOf(P[i]).getTime() + f * (dateOf(P[i + 1]).getTime() - dateOf(P[i]).getTime());
            tl?.querySelector('[data-done]')?.setAttribute('x2', active < 0 && prog <= 0 ? X0 : tx(t));
            if (progress) progress.style.width = `${N > 1 ? (Math.max(0, prog) / (N - 1)) * 100 : 100}%`;
            if (!mapReady || !map.getSource('trip-done')) return; // während eines Stilwechsels
            const { line, head } = sliceRoute(active < 0 ? 0 : prog);
            const feat = (c) => ({ type: 'Feature', geometry: { type: 'LineString', coordinates: c } });
            map.getSource('trip-done').setData(feat(line));
            const legFrom = active < 0 ? 0 : (f > 0.001 ? segStart[i] : segStart[Math.max(i - 1, 0)]);
            const leg = line.slice(legFrom);
            map.getSource('trip-leg').setData(feat(leg.length > 1 ? leg : [line[0], line[0]]));
            map.getSource('trip-head').setData({ type: 'Feature', geometry: { type: 'Point', coordinates: head } });
            const on = active < 0 ? 0 : 1;
            map.setPaintProperty('trip-head', 'circle-opacity', on);
            map.setPaintProperty('trip-head', 'circle-stroke-opacity', on);
            map.setPaintProperty('trip-head-halo', 'circle-opacity', on * 0.18);
        }
        function anchorY() {
            if (!isMobile()) return innerHeight * 0.45;
            const m = innerHeight * 0.25 + 44; return m + (innerHeight - m) * 0.3;
        }
        function measure() {
            const y = anchorY(); let a = -1, k = -1;
            for (let j = 0; j < arts.length; j++) if (arts[j].getBoundingClientRect().top <= y) { k = j; a = +arts[j].dataset.tripPoint; } else break;
            let t = 0, camState = 'overview';
            if (a >= 0) {
                const r = arts[k].getBoundingClientRect();
                const frac = Math.min(1, Math.max(0, (y - r.top) / r.height));
                const travel = a < N - 1 ? Math.min(1, Math.max(0, (frac - 0.72) / 0.28)) : 0;
                t = a + travel;
                camState = travel > 0.02 ? `transit-${a}` : `point-${a}`;
            }
            if (a !== active) { active = a; applyActive(); }
            if (camState !== cam) { cam = camState; moveCamera(); }
            target = t;
            if (!raf) raf = requestAnimationFrame(step);
            if (bar && hero) bar.classList.toggle('is-visible', hero.getBoundingClientRect().bottom < 80);
        }
        function step() {
            raf = 0;
            const d = target - cur;
            cur = reduce || Math.abs(d) < 0.002 ? target : cur + d * 0.14;
            drawRoute(cur);
            if (cur !== target) raf = requestAnimationFrame(step);
        }
        function moveCamera() {
            if (!mapReady) return;
            const opts = { duration: reduce ? 0 : 1800, essential: true };
            if (cam === 'overview') { map.fitBounds(bounds, { padding: pad(), maxZoom: 11, ...opts }); return; }
            const [kind, n] = cam.split('-'), i = +n, p = P[i];
            if (kind === 'point') {
                map.flyTo({ center: [p.lng, p.lat], zoom: 9, offset: isMobile() ? [0, -10] : [0, 0], curve: 1.5, ...opts });
            } else {
                const q = P[i + 1];
                const b = coords.slice(segStart[i], segStart[i + 1] + 1).reduce((bb, c) => bb.extend(c), new ml.LngLatBounds([p.lng, p.lat], [p.lng, p.lat])).extend([q.lng, q.lat]);
                map.fitBounds(b, { padding: pad(), maxZoom: 10, ...opts });
            }
        }
        function applyActive(force) {
            markers.forEach((m, i) => { m.classList.toggle('active', i === active); m.classList.toggle('visited', i < active); });
            arts.forEach((a) => a.classList.toggle('is-active', +a.dataset.tripPoint === active));
            showPhotoDots();
            tl?.querySelectorAll('.dot').forEach((c, i) => { c.classList.toggle('active', i === active); c.classList.toggle('visited', i < active); });
            if (prevBtn) prevBtn.disabled = active <= 0;
            if (nextBtn) nextBtn.disabled = active >= N - 1;
            const day = $('[data-trip-now-day]'), meta = $('[data-trip-now-meta]');
            if (active < 0) {
                if (day) day.textContent = L.start;
                if (meta) meta.innerHTML = `<b>${T.title || ''} – ${L.overview}</b>${N} ${L.scroll}`;
                if (!force) history.replaceState(null, '', location.pathname + location.search);
                return;
            }
            const p = P[active];
            if (day) day.textContent = `${L.day} ${p.day}`;
            if (meta) meta.innerHTML = `<b>${p.place || p.title} ${p.flag || ''}</b>${fmtShort.format(dateOf(p))} · ${L.point} ${active + 1}/${N}`;
            if (!force) history.replaceState(null, '', `${location.pathname}${location.search}#${p.id}`);
        }
        prevBtn?.addEventListener('click', () => goTo(active - 1));
        nextBtn?.addEventListener('click', () => goTo(active + 1));
        // Während des Scrollens Hover-Effekte aussetzen (gegen Flackern)
        let scrollTimer = 0;
        addEventListener('scroll', () => {
            root.classList.add('is-scrolling');
            clearTimeout(scrollTimer);
            scrollTimer = setTimeout(() => root.classList.remove('is-scrolling'), 160);
        }, { passive: true });
        addEventListener('scroll', measure, { passive: true });
        addEventListener('resize', measure);

        const hi = P.findIndex((p) => p.id === location.hash.slice(1));
        if (hi >= 0) requestAnimationFrame(() => { goTo(hi); measure(); cur = target; drawRoute(cur); });
        measure();
    }

    const start = () => document.querySelectorAll('[data-trip]').forEach(init);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
