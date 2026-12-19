# Reisetagebuch-Bundle für Contao 6

Reisen und Reisepunkte (1:n) mit Karte, Fotos, Videos und Mitreisenden.
Leitprinzip im Backend: „Ich bin hier, so war mein Tag.“

- Zielversion: Contao 6 (LTS 6.3), PHP 8.5+
- Karten und Geodienste ausschließlich Open Source (MapLibre, OpenStreetMap)

Status: Alpha – im Einsatz auf einer Seite, Schnittstellen können sich noch ändern.

## Lokale Entwicklung

In eine lokale Contao-6-Installation per Composer-Path-Repository einbinden:

```json
"repositories": {
    "reisetagebuch": { "type": "path", "url": "../bundle", "options": { "symlink": true } }
}
```

```bash
composer require michaelgawlik/contao-reisetagebuch-bundle:@dev
```

Änderungen im Bundle wirken dann sofort.
