/*
 * <trip-location-picker> – Orts-Widget für Reisepunkte im Contao-Backend.
 *
 * Fortschreitende Verbesserung: Das Widget schreibt in die normalen Contao-Felder
 * (ctrl_lat, ctrl_lng, ctrl_place, ctrl_address, ctrl_country). Contao speichert sie wie gewohnt.
 *
 * Wege zum Ort: Suche (Nominatim/OSM), Koordinaten oder Google-Maps-Link einfügen,
 * Klick in die Karte, Pin ziehen, „Mein Standort“. Ortsname, Adresse und Land kommen per
 * Rückwärtssuche (Nominatim/OSM). Ein von Hand geändertes Land wird nicht überschrieben.
 *
 * Nur langlebige Dienste: MapLibre (Bibliothek), OpenStreetMap-Standardkarte und Nominatim (beide OSM Foundation).
 */
(() => {
    if (customElements.get('trip-location-picker')) return;

    // MapLibre liegt gepinnt im Bundle (kein CDN) – Pfad relativ zu diesem Skript
    const BASE = document.currentScript?.src || `${location.origin}/bundles/reisetagebuch/location-picker.js`;
    const MAPLIBRE_JS = new URL('vendor/maplibre-gl-5.24.2/maplibre-gl.js', BASE).href;
    const MAPLIBRE_CSS = new URL('vendor/maplibre-gl-5.24.2/maplibre-gl.css', BASE).href;
    // Nur langlebige Dienste: die Standardkarte und die Ortssuche der OpenStreetMap Foundation.
    // Beide sind für geringe Last (ein Backend) ausdrücklich erlaubt; Suche nur auf Enter, nie beim Tippen
    // (Nutzungsregeln von Nominatim).
    const OSM_STYLE = {
        version: 8,
        sources: {
            osm: {
                type: 'raster',
                tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
                tileSize: 256,
                maxzoom: 19,
            },
        },
        layers: [{ id: 'osm', type: 'raster', source: 'osm' }],
    };
    const NOMINATIM = 'https://nominatim.openstreetmap.org';

    // Höchstens eine Anfrage pro Sekunde an Nominatim, auch bei schnellem Klicken
    let nextSlot = 0;
    const nominatim = async (url) => {
        const wait = Math.max(0, nextSlot - Date.now());
        nextSlot = Date.now() + wait + 1100;
        if (wait) await new Promise((resolve) => setTimeout(resolve, wait));
        return fetch(url).then((res) => res.json());
    };

    let maplibreLoading = null;
    const loadMaplibre = () => {
        if (window.maplibregl) return Promise.resolve(window.maplibregl);
        if (maplibreLoading) return maplibreLoading;
        maplibreLoading = new Promise((resolve, reject) => {
            const css = document.createElement('link');
            css.rel = 'stylesheet';
            css.href = MAPLIBRE_CSS;
            document.head.append(css);
            const js = document.createElement('script');
            js.src = MAPLIBRE_JS;
            js.onload = () => resolve(window.maplibregl);
            js.onerror = reject;
            document.head.append(js);
        });
        return maplibreLoading;
    };

    const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
    const flag = (cc) => (cc && /^[A-Z]{2}/.test(cc) ? String.fromCodePoint(...[...cc.slice(0, 2)].map((c) => 127397 + c.charCodeAt(0))) : '');
    // lateinisch geschriebene Namen bevorzugen (sonst z. B. „ላሊበላ“ statt „Lalibela“)
    const isLatin = (s) => !!s && !/[^\u0000-\u024F\u1E00-\u1EFF\s'’\-.,()]/.test(s);
    const pickName = (list) => list.find(isLatin) || list.find(Boolean) || '';
    const regionName = (cc, lang) => {
        try {
            return cc ? new Intl.DisplayNames([lang], { type: 'region' }).of(cc) : '';
        } catch {
            return '';
        }
    };

    /** Erkennt Dezimal-, Grad/Minuten/Sekunden-Koordinaten und Google-Maps-Links. */
    const parseCoords = (input) => {
        const s = input.trim();
        let m = s.match(/@(-?\d+\.\d+),(-?\d+\.\d+)/) || s.match(/[?&](?:q|ll|query)=(-?\d+\.\d+),\s*(-?\d+\.\d+)/);
        if (m) return [+m[1], +m[2]];
        m = s.match(/^(-?\d{1,2}(?:\.\d+)?)\s*[,;\s]\s*(-?\d{1,3}(?:\.\d+)?)$/);
        if (m) return [+m[1], +m[2]];
        m = s.match(/^(-?\d{1,2},\d+)\s+(-?\d{1,3},\d+)$/);
        if (m) return [+m[1].replace(',', '.'), +m[2].replace(',', '.')];
        const dms = [...s.matchAll(/(\d{1,3})[°\s]+(\d{1,2})?['′\s]*(\d{1,2}(?:[.,]\d+)?)?["″\s]*([NSEWO])/gi)];
        if (dms.length === 2) {
            const v = (d) => {
                let x = +d[1] + (+d[2] || 0) / 60 + +(d[3] || '0').replace(',', '.') / 3600;
                if (/[SW]/i.test(d[4])) x = -x;
                return [x, /[NS]/i.test(d[4])];
            };
            const a = v(dms[0]);
            const b = v(dms[1]);
            return a[1] ? [a[0], b[0]] : [b[0], a[0]];
        }
        return null;
    };

    const arc = (a, b, steps = 32, bend = 0.18) => {
        const mx = (a[0] + b[0]) / 2, my = (a[1] + b[1]) / 2, dx = b[0] - a[0], dy = b[1] - a[1];
        const cx = mx - dy * bend, cy = my + dx * bend, out = [];
        for (let i = 0; i <= steps; i++) {
            const t = i / steps, u = 1 - t;
            out.push([u * u * a[0] + 2 * u * t * cx + t * t * b[0], u * u * a[1] + 2 * u * t * cy + t * t * b[1]]);
        }
        return out;
    };

    class TripLocationPicker extends HTMLElement {
        connectedCallback() {
            if (this.ready) return;
            this.ready = true;

            this.points = JSON.parse(this.dataset.points || '[]');   // bisherige Punkte der Reise
            this.countries = JSON.parse(this.dataset.countries || '[]'); // Länder der Reise
            this.lang = this.dataset.lang || 'de';
            this.f = {
                lat: document.getElementById('ctrl_lat'),
                lng: document.getElementById('ctrl_lng'),
                place: document.getElementById('ctrl_place'),
                address: document.getElementById('ctrl_address'),
                country: document.getElementById('ctrl_country'),
                manual: document.getElementById('opt_countryManual_0') || document.querySelector('input[name="countryManual"][type="checkbox"]'),
            };

            this.innerHTML = `
                <div class="tlp">
                    <div class="tlp-map"><div class="tlp-canvas"></div><div class="tlp-hint">${esc(this.t('hint'))}</div><div class="tlp-credit">© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap-Mitwirkende</a></div></div>
                    <div class="tlp-side">
                        <div class="tlp-search">
                            <input type="search" class="tl_text" placeholder="${esc(this.t('search'))}" aria-label="${esc(this.t('search'))}" autocomplete="off">
                            <div class="tlp-results" role="listbox"></div>
                        </div>
                        <button type="button" class="tl_submit tlp-marker" aria-pressed="false">📌 ${esc(this.t('addMarker'))}</button>
                        <button type="button" class="tl_submit tlp-geo" hidden>◎ ${esc(this.t('myLocation'))}</button>
                        <p class="tl_help tl_tip">${esc(this.t('formats'))}</p>
                        <div class="tlp-found" aria-live="polite"></div>
                    </div>
                </div>`;

            this.$ = (sel) => this.querySelector(sel);
            this.bindSearch();
            this.$('.tlp-geo').addEventListener('click', () => this.useMyLocation());
            // Eigene Marker: nächster Klick in die Karte legt eine Zeile in der Marker-Liste an
            this.$('.tlp-marker').addEventListener('click', (e) => {
                this.markerMode = !this.markerMode;
                e.currentTarget.setAttribute('aria-pressed', String(this.markerMode));
                e.currentTarget.classList.toggle('is-active', this.markerMode);
            });
            this.offerMyLocation();

            // Hand-Eingaben in den Contao-Feldern berücksichtigen
            ['lat', 'lng'].forEach((k) => this.f[k]?.addEventListener('change', () => this.fromFields()));
            this.f.country?.addEventListener('change', (e) => {
                if (e.isTrusted && this.f.manual && !this.f.manual.checked) this.f.manual.checked = true;
                this.renderFound();
            });

            this.renderFound();
            this.initMap();
        }

        t(key) {
            const de = {
                hint: 'Klick in die Karte setzt den Ort · Pin ist verschiebbar',
                search: 'Ort, Adresse oder Koordinaten – Enter',
                searching: 'Suche …',
                myLocation: 'Mein Standort',
                addMarker: 'Eigenen Marker setzen',
                formats: 'Auch möglich: 12.03, 39.04 · 12°01′54″N 39°02′28″E · Google-Maps-Link',
                coords: 'Koordinaten übernehmen',
                nothing: 'Nichts gefunden',
                offline: 'Suche gerade nicht erreichbar',
                empty: 'Noch kein Ort gesetzt',
                locating: 'Suche Standort …',
                denied: 'Standort nicht freigegeben – Suche oder Karte nutzen.',
                noCountry: 'kein Land',
                auto: 'automatisch',
                manual: 'von Hand',
                mapError: 'Karte konnte nicht geladen werden – Koordinaten bitte direkt eintragen.',
            };
            const en = {
                hint: 'Click the map to set the place · drag the pin',
                search: 'Place, address or coordinates – Enter',
                searching: 'Searching …',
                myLocation: 'My location',
                addMarker: 'Add own marker',
                formats: 'Also possible: 12.03, 39.04 · 12°01′54″N 39°02′28″E · Google Maps link',
                coords: 'Use coordinates',
                nothing: 'Nothing found',
                offline: 'Search not reachable',
                empty: 'No place set yet',
                locating: 'Locating …',
                denied: 'Location not allowed – use search or map.',
                noCountry: 'no country',
                auto: 'automatic',
                manual: 'manual',
                mapError: 'Map could not be loaded – please enter coordinates directly.',
            };
            return (this.lang === 'de' ? de : en)[key] ?? key;
        }

        current() {
            const lat = parseFloat(this.f.lat?.value);
            const lng = parseFloat(this.f.lng?.value);
            return Number.isFinite(lat) && Number.isFinite(lng) ? { lat, lng } : null;
        }

        bias() {
            return this.current() || this.points[this.points.length - 1] || null;
        }

        async initMap() {
            let ml;
            try {
                ml = await loadMaplibre();
            } catch {
                this.$('.tlp-map').innerHTML = `<p class="tlp-error">${esc(this.t('mapError'))}</p>`;
                return;
            }

            const start = this.current() || this.points[this.points.length - 1] || { lat: 30, lng: 15 };
            const zoom = this.current() ? 11 : this.points.length ? 7 : 1.5;
            this.map = new ml.Map({
                container: this.$('.tlp-canvas'),
                style: OSM_STYLE,
                center: [start.lng, start.lat],
                zoom,
                // Der eingebaute Quellennachweis verträgt sich nicht mit MooTools im Contao-Backend;
                // der Nachweis steht deshalb als eigener Text unter der Karte (siehe .tlp-credit).
                attributionControl: false,
            });
            this.map.addControl(new ml.NavigationControl({ showCompass: false }), 'top-right');

            this.map.on('load', () => {
                // bisherige Punkte der Reise als Kontext
                if (this.points.length) {
                    this.map.addSource('trip', { type: 'geojson', data: { type: 'Feature', geometry: { type: 'LineString', coordinates: this.points.map((p) => [p.lng, p.lat]) } } });
                    this.map.addLayer({ id: 'trip', type: 'line', source: 'trip', paint: { 'line-color': '#c4502f', 'line-width': 2, 'line-opacity': 0.45 } });
                    this.points.forEach((p, i) => {
                        const el = document.createElement('div');
                        el.className = 'tlp-old';
                        el.textContent = i + 1;
                        el.title = p.title || '';
                        new ml.Marker({ element: el }).setLngLat([p.lng, p.lat]).addTo(this.map);
                    });
                }
                this.map.addSource('preview', { type: 'geojson', data: { type: 'Feature', geometry: { type: 'LineString', coordinates: [] } } });
                this.map.addLayer({ id: 'preview', type: 'line', source: 'preview', paint: { 'line-color': '#c4502f', 'line-width': 3, 'line-dasharray': [1.5, 1.5] } });

                this.mapReady = true;
                this.drawOwnMarkers();
                if (this.current()) this.placePin(this.current(), false);
                else if (!this.points.length) this.showTripCountry();
            });

            this.map.on('click', (e) => {
                if (this.markerMode) {
                    this.addOwnMarker(e.lngLat.lat, e.lngLat.lng);
                    this.$('.tlp-marker').click();
                    return;
                }
                this.setLocation(e.lngLat.lat, e.lngLat.lng);
            });
        }

        /** Zeilen der Marker-Liste (Contao rowWizard „markers“). */
        markerRows() {
            const wizard = document.querySelector('[data-contao--row-wizard-name-value="markers"]');
            return wizard ? [...wizard.querySelectorAll('[data-contao--row-wizard-target="row"]')].filter((r) => !r.hidden) : [];
        }

        drawOwnMarkers() {
            if (!this.mapReady) return;
            (this.ownMarkers || []).forEach((m) => m.remove());
            this.ownMarkers = this.markerRows().map((row) => {
                const lat = parseFloat(row.querySelector('input[name$="[lat]"]')?.value);
                const lng = parseFloat(row.querySelector('input[name$="[lng]"]')?.value);
                if (!Number.isFinite(lat) || !Number.isFinite(lng)) return null;
                const el = document.createElement('div');
                el.className = 'tlp-own';
                el.textContent = '📌';
                el.title = row.querySelector('input[name$="[label]"]')?.value || '';
                return new window.maplibregl.Marker({ element: el, anchor: 'bottom' }).setLngLat([lng, lat]).addTo(this.map);
            }).filter(Boolean);
        }

        /** Füllt eine freie Zeile der Marker-Liste oder legt über Contaos eigene Schaltflächen eine neue an. */
        addOwnMarker(lat, lng) {
            const wizard = document.querySelector('[data-contao--row-wizard-name-value="markers"]');
            if (!wizard) return;
            wizard.closest('fieldset')?.classList.remove('collapsed');

            const fill = (row) => {
                row.querySelector('input[name$="[lat]"]').value = lat.toFixed(6);
                row.querySelector('input[name$="[lng]"]').value = lng.toFixed(6);
                const label = row.querySelector('input[name$="[label]"]');
                label.value = '';
                label.focus();
                this.drawOwnMarkers();
            };

            const rows = this.markerRows();
            const free = rows.find((r) => !r.querySelector('input[name$="[lat]"]').value);
            if (free) { fill(free); return; }

            if (rows.length) {
                rows[rows.length - 1].querySelector('[data-contao--row-wizard-target="copy"]')?.click();
            } else {
                wizard.querySelector('[data-action*="row-wizard#add"]')?.click();
            }
            setTimeout(() => { const all = this.markerRows(); if (all.length) fill(all[all.length - 1]); }, 50);
        }

        placePin(pos, fly) {
            if (!this.mapReady) return;
            if (!this.pin) {
                const el = document.createElement('div');
                el.className = 'tlp-pin';
                this.pin = new window.maplibregl.Marker({ element: el, draggable: true, anchor: 'bottom-left', offset: [-3, 3] })
                    .setLngLat([pos.lng, pos.lat]).addTo(this.map);
                this.pin.on('dragend', () => {
                    const p = this.pin.getLngLat();
                    this.setLocation(p.lat, p.lng);
                });
            } else {
                this.pin.setLngLat([pos.lng, pos.lat]);
            }
            if (fly) this.map.flyTo({ center: [pos.lng, pos.lat], zoom: Math.max(this.map.getZoom(), 10), duration: 1000 });

            const last = this.points[this.points.length - 1];
            if (last) {
                this.map.getSource('preview')?.setData({ type: 'Feature', geometry: { type: 'LineString', coordinates: arc([last.lng, last.lat], [pos.lng, pos.lat]) } });
            }
        }

        fromFields() {
            const pos = this.current();
            if (pos) this.placePin(pos, true);
            this.renderFound();
        }

        writeField(field, value) {
            if (!field) return;
            field.value = value;
            field.dispatchEvent(new Event('input', { bubbles: true }));
            field.dispatchEvent(new Event('change', { bubbles: true }));
        }

        async setLocation(lat, lng, known = null, fly = false) {
            lat = Math.round(lat * 1e7) / 1e7;
            lng = Math.round(lng * 1e7) / 1e7;
            this.writeField(this.f.lat, String(lat));
            this.writeField(this.f.lng, String(lng));
            this.placePin({ lat, lng }, fly);

            if (known) {
                this.applyPlace(known);
                return;
            }

            const token = (this.lookup = Symbol('lookup'));
            this.renderFound('…');
            try {
                // Eine Anfrage auf Straßenebene (Nominatim erlaubt höchstens eine pro Sekunde).
                // Reihenfolge: Stadt, Ort, Dorf, Weiler, Flurname, dann Bezirk (große Städte wie Addis Abeba
                // stehen dort), zuletzt Stadtteil und Region.
                const r = await nominatim(`${NOMINATIM}/reverse?format=jsonv2&lat=${lat}&lon=${lng}&zoom=16&accept-language=${this.lang},en`);
                if (token !== this.lookup) return;
                const a = r.address || {};
                this.applyPlace({
                    place: pickName([a.city, a.town, a.village, a.hamlet, a.locality, a.state_district, a.suburb, a.state]),
                    address: [[a.road, a.house_number].filter(Boolean).join(' '), a.postcode, a.state].filter((x) => x && isLatin(x)).join(', '),
                    country: (a.country_code || '').toUpperCase(),
                });
            } catch {
                if (token === this.lookup) this.renderFound();
            }
        }

        applyPlace({ place, address, country }) {
            this.writeField(this.f.place, place || '');
            this.writeField(this.f.address, address || '');
            if (this.f.country && !this.f.manual?.checked) {
                const has = [...this.f.country.options].some((o) => o.value === country);
                this.writeField(this.f.country, has ? country : '');
            }
            this.renderFound();
        }

        renderFound(state) {
            const box = this.$('.tlp-found');
            const pos = this.current();
            if (!pos) {
                box.className = 'tlp-found is-empty';
                box.textContent = this.t('empty');
                return;
            }
            const cc = this.f.country?.value || '';
            const name = cc ? this.f.country.selectedOptions[0]?.textContent : this.t('noCountry');
            const manual = !!this.f.manual?.checked;
            box.className = 'tlp-found';
            box.innerHTML = `
                <strong>${esc(state === '…' ? '…' : this.f.place?.value || '–')}</strong>
                ${this.f.address?.value ? `<span>${esc(this.f.address.value)}</span>` : ''}
                <span class="tlp-coord">${pos.lat.toFixed(5)}, ${pos.lng.toFixed(5)}</span>
                <span class="tlp-country${manual ? ' is-manual' : ''}">${flag(cc)} ${esc(name)} · ${esc(manual ? this.t('manual') : this.t('auto'))}</span>`;
        }

        bindSearch() {
            const input = this.$('.tlp-search input');
            const box = this.$('.tlp-results');
            let results = [];
            let sel = -1;

            const show = () => {
                sel = -1;
                box.innerHTML = results.length
                    ? results.map((r, i) => r.error
                        ? `<div class="tlp-msg">${esc(this.t('offline'))}</div>`
                        : `<button type="button" data-i="${i}">${r.coords ? `📍 ${esc(this.t('coords'))}` : `${flag(r.country)} ${esc(r.name)}`}<small>${esc(r.coords ? `${r.lat.toFixed(5)}, ${r.lng.toFixed(5)}` : r.sub)}</small></button>`).join('')
                    : `<div class="tlp-msg">${esc(this.t('nothing'))}</div>`;
                box.classList.add('is-open');
            };
            const pick = (i) => {
                const r = results[i];
                if (!r || r.error) return;
                box.classList.remove('is-open');
                input.value = '';
                if (r.coords) this.setLocation(r.lat, r.lng, null, true);
                else this.setLocation(r.lat, r.lng, { place: r.name, address: r.address, country: r.country }, true);
            };

            // Koordinaten erkennt das Widget schon beim Tippen (rein im Browser).
            input.addEventListener('input', () => {
                const c = parseCoords(input.value);
                if (c && Math.abs(c[0]) <= 90 && Math.abs(c[1]) <= 180) {
                    results = [{ coords: true, lat: c[0], lng: c[1] }];
                    show();
                } else {
                    box.classList.remove('is-open');
                }
            });

            // Ortssuche nur auf Enter – so verlangen es die Nutzungsregeln von Nominatim.
            const search = async () => {
                const v = input.value.trim();
                if (v.length < 2) return;
                const b = this.bias();
                const base = `${NOMINATIM}/search?q=${encodeURIComponent(v)}&format=jsonv2&addressdetails=1&namedetails=1&limit=8&accept-language=${this.lang},en`;
                // Gegend der Reise bevorzugen (±5°), aber nicht darauf beschränken
                const viewbox = b ? `&viewbox=${b.lng - 5},${b.lat + 5},${b.lng + 5},${b.lat - 5}` : '';

                box.innerHTML = `<div class="tlp-msg">${esc(this.t('searching'))}</div>`;
                box.classList.add('is-open');

                try {
                    // Erst Orte (Stadt, Dorf …), nur ohne Treffer allgemein – nie zwei Anfragen gleichzeitig
                    let rows = await nominatim(`${base}&featureType=settlement${viewbox}`);
                    if (!rows.length) rows = await nominatim(`${base}${viewbox}`);

                    results = rows.map((r) => {
                        const a = r.address || {};
                        const n = r.namedetails || {};
                        const name = pickName([n[`name:${this.lang}`], n['name:en'], r.name, a.city, a.town, a.village]);
                        const country = (a.country_code || '').toUpperCase();
                        return {
                            lat: +r.lat,
                            lng: +r.lon,
                            name,
                            sub: [a.city || a.town || a.village, a.state, regionName(country, this.lang)].filter((x) => x && x !== name && isLatin(x)).join(', '),
                            address: [[a.road, a.house_number].filter(Boolean).join(' '), a.postcode, a.state].filter((x) => x && isLatin(x)).join(', '),
                            country,
                        };
                    });
                } catch {
                    results = [{ error: true }];
                }
                show();
            };

            input.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') e.preventDefault(); // nie das Contao-Formular absenden
                const open = box.classList.contains('is-open') && results.length && box.querySelector('button');
                if (e.key === 'Enter') {
                    if (open) pick(Math.max(sel, 0));
                    else search();
                    return;
                }
                if (!open) return;
                const buttons = [...box.querySelectorAll('button')];
                if (e.key === 'ArrowDown') { sel = Math.min(sel + 1, buttons.length - 1); e.preventDefault(); }
                else if (e.key === 'ArrowUp') { sel = Math.max(sel - 1, 0); e.preventDefault(); }
                else if (e.key === 'Escape') { box.classList.remove('is-open'); return; }
                buttons.forEach((btn, i) => btn.classList.toggle('is-active', i === sel));
            });

            box.addEventListener('click', (e) => {
                const b = e.target.closest('[data-i]');
                if (b) pick(+b.dataset.i);
            });
            document.addEventListener('click', (e) => {
                if (!this.contains(e.target)) box.classList.remove('is-open');
            });
        }

        /**
         * „Mein Standort“ ist ein Extra: Der Knopf erscheint nur, wenn das Gerät Ortung anbietet und
         * sie nicht abgelehnt wurde. Vorausgesetzt wird sie nie.
         */
        async offerMyLocation() {
            if (!navigator.geolocation || !window.isSecureContext) return;
            try {
                const status = await navigator.permissions?.query({ name: 'geolocation' });
                if (status?.state === 'denied') return;
            } catch {
                // Permissions-API nicht vorhanden – Knopf trotzdem anbieten
            }
            this.$('.tlp-geo').hidden = false;
        }

        useMyLocation() {
            const btn = this.$('.tlp-geo');
            const label = btn.textContent;
            btn.textContent = `◎ ${this.t('locating')}`;
            navigator.geolocation.getCurrentPosition(
                (p) => {
                    btn.textContent = label;
                    this.setLocation(p.coords.latitude, p.coords.longitude, null, true);
                },
                () => {
                    // Keine Ortung: still zurück auf die Gegend der Reise, Knopf ausblenden
                    btn.textContent = label;
                    btn.hidden = true;
                    if (!this.current()) this.showTripCountry();
                },
                { enableHighAccuracy: true, timeout: 10000 },
            );
        }

        /**
         * Ausgangsansicht ohne Ort: letzter Punkt der Reise, sonst das (zuletzt bereiste) Land der Reise.
         */
        async showTripCountry() {
            if (!this.mapReady) return;
            const last = this.points[this.points.length - 1];
            if (last) {
                this.map.jumpTo({ center: [last.lng, last.lat], zoom: 7 });
                return;
            }
            const cc = this.countries[this.countries.length - 1];
            if (!cc) return;
            try {
                const [hit] = await nominatim(`${NOMINATIM}/search?country=${encodeURIComponent(cc)}&featureType=country&format=jsonv2&limit=1`);
                if (!hit?.boundingbox || this.current()) return;
                const [south, north, west, east] = hit.boundingbox.map(Number);
                this.map.fitBounds([[west, south], [east, north]], { padding: 20, duration: 0 });
            } catch {
                // ohne Netz bleibt die Weltansicht
            }
        }
    }

    customElements.define('trip-location-picker', TripLocationPicker);
})();
