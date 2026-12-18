<?php

declare(strict_types=1);

/*
 * Vorschaubild (Poster) für Videodateien – wie „posterSRC“ beim Contao-Player-Element,
 * aber an der Datei selbst, damit es überall gilt, wo das Video gezeigt wird.
 * Wird im Backend automatisch erzeugt und kann hier von Hand ersetzt werden.
 * Sichtbar nur beim Bearbeiten von Videodateien (siehe VideoPosterListener).
 */
$GLOBALS['TL_DCA']['tl_files']['fields']['tripPoster'] = [
    'inputType' => 'fileTree',
    'eval' => ['filesOnly' => true, 'fieldType' => 'radio', 'extensions' => '%contao.image.valid_extensions%', 'tl_class' => 'clr'],
    'sql' => ['type' => 'binary', 'length' => 16, 'fixed' => true, 'notnull' => false],
];
