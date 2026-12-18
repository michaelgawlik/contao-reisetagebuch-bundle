<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Widget;

use Contao\Config;
use Contao\StringUtil;
use Contao\System;
use Contao\Upload;

/**
 * Contaos Upload-Widget, angepasst für das Formular eines Reisepunkts:
 * - kein Pflichtfeld (Contaos Original ist für reine Upload-Seiten gebaut)
 * - accept="image/*,video/*": das Smartphone bietet Fotos, Videos und Kamera an
 * - ohne gewählte Datei passiert nichts (keine Fehlermeldung)
 * Hochladen, Prüfen von Typ und Größe übernimmt unverändert Contaos FileUpload.
 */
class MediaUploadWidget extends Upload
{
    protected function validator($varInput)
    {
        $files = $_FILES[$this->strName] ?? null;
        $names = array_filter((array) ($files['name'] ?? []), static fn ($n) => '' !== (string) $n);

        if (!$names) {
            return [];
        }

        return parent::validator($varInput);
    }

    public function generate(): string
    {
        // Maßgeblich ist Contaos Einstellung „Maximale Dateigröße“ (System › Einstellungen)
        $maxSize = System::getReadableSize((int) Config::get('maxFileSize'));

        return \sprintf(
            // Das versteckte Feld sorgt dafür, dass Contao das Widget beim Speichern prüft:
            // Dateien selbst kommen nicht über POST, sondern über $_FILES.
            '<input type="hidden" name="%s" value=""><div><input type="file" name="%s[]" id="ctrl_%s" class="tl_upload_field" accept="image/*,video/*" multiple data-action="focus->contao--scroll-offset#store"></div><p class="tl_help tl_tip">%s</p>',
            $this->strName,
            $this->strName,
            $this->strId,
            StringUtil::specialchars(\sprintf($GLOBALS['TL_LANG']['tl_trip_point']['mediaUploadLimit'] ?? 'Max. %s pro Datei.', $maxSize)),
        );
    }
}
