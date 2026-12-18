<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Media;

/**
 * Liest die Aufnahmezeit eines Fotos aus den EXIF-Daten (PHP-Erweiterung exif).
 *
 * Bewusst nur DateTimeOriginal bzw. DateTimeDigitized: „DateTime“ ist der Zeitpunkt der letzten
 * Bearbeitung und würde z. B. ein später nachbearbeitetes Foto ans Ende der Reise schieben.
 * Ohne exif-Erweiterung oder EXIF-Daten gibt es null – die Sortierung fällt dann auf den Dateinamen zurück.
 */
class CaptureTimeReader
{
    public function read(string $path): int|null
    {
        if (!\function_exists('exif_read_data') || !is_file($path) || !preg_match('/\.(jpe?g|tiff?|heic|heif)$/i', $path)) {
            return null;
        }

        $exif = @exif_read_data($path, 'EXIF');

        if (!\is_array($exif)) {
            return null;
        }

        foreach (['DateTimeOriginal', 'DateTimeDigitized'] as $key) {
            if ($time = self::parse($exif[$key] ?? null)) {
                return $time;
            }
        }

        return null;
    }

    /**
     * EXIF-Format „2019:02:23 07:04:12“ (Ortszeit der Kamera, ohne Zeitzone).
     */
    public static function parse(mixed $value): int|null
    {
        if (!\is_string($value) || !preg_match('/^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})/', trim($value), $m) || '0000' === $m[1]) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', "$m[1]-$m[2]-$m[3] $m[4]:$m[5]:$m[6]");

        return false === $date ? null : $date->getTimestamp();
    }
}
