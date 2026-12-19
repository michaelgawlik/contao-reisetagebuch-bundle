<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Media;

/**
 * Liest die Aufnahmezeit von Fotos und Videos – ohne zusätzliche Bibliothek.
 *
 * Fotos: EXIF (PHP-Erweiterung exif), bewusst nur DateTimeOriginal bzw. DateTimeDigitized.
 * „DateTime“ ist der Zeitpunkt der letzten Bearbeitung und würde z. B. ein später
 * nachbearbeitetes Foto ans Ende der Reise schieben.
 *
 * Videos (MP4, M4V, MOV – Handys und die meisten Kameras): Erstellzeit aus dem Kopf der Datei
 * (Atom „mvhd“, Sekunden seit 1904, UTC).
 *
 * Ohne Daten gibt es null – die Sortierung fällt dann auf den Dateinamen zurück.
 */
class CaptureTimeReader
{
    private const SECONDS_1904_TO_1970 = 2082844800;

    public function read(string $path): int|null
    {
        if (!is_file($path)) {
            return null;
        }

        if (preg_match('/\.(mp4|m4v|mov)$/i', $path)) {
            return self::readQuickTime($path);
        }

        if (!\function_exists('exif_read_data') || !preg_match('/\.(jpe?g|tiff?|heic|heif)$/i', $path)) {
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
     * GPS-Position eines Fotos aus EXIF, sonst null.
     *
     * @return array{0: float, 1: float}|null [lat, lng]
     */
    public function readGps(string $path): array|null
    {
        if (!\function_exists('exif_read_data') || !is_file($path) || !preg_match('/\.(jpe?g|tiff?|heic|heif)$/i', $path)) {
            return null;
        }

        $exif = @exif_read_data($path, 'GPS');

        if (!\is_array($exif) || !isset($exif['GPSLatitude'], $exif['GPSLongitude'])) {
            return null;
        }

        $deg = static function (array $parts): float {
            $f = static function (string|int|float $v): float {
                if (\is_string($v) && str_contains($v, '/')) {
                    [$a, $b] = explode('/', $v, 2);

                    return (float) $b ? (float) $a / (float) $b : 0.0;
                }

                return (float) $v;
            };

            return $f($parts[0] ?? 0) + $f($parts[1] ?? 0) / 60 + $f($parts[2] ?? 0) / 3600;
        };

        $lat = $deg((array) $exif['GPSLatitude']) * ('S' === ($exif['GPSLatitudeRef'] ?? 'N') ? -1 : 1);
        $lng = $deg((array) $exif['GPSLongitude']) * ('W' === ($exif['GPSLongitudeRef'] ?? 'E') ? -1 : 1);

        return (0.0 === $lat && 0.0 === $lng) ? null : [round($lat, 7), round($lng, 7)];
    }

    /**
     * Erstellzeit aus dem „mvhd“-Atom innerhalb von „moov“ (ISO-BMFF/QuickTime).
     */
    public static function readQuickTime(string $path): int|null
    {
        $handle = @fopen($path, 'rb');

        if (false === $handle) {
            return null;
        }

        try {
            $moov = self::findAtom($handle, 'moov', 0, (int) filesize($path));

            if (null === $moov) {
                return null;
            }

            $mvhd = self::findAtom($handle, 'mvhd', $moov[0], $moov[1]);

            if (null === $mvhd) {
                return null;
            }

            fseek($handle, $mvhd[0]);
            $head = fread($handle, 12);

            if (false === $head || \strlen($head) < 8) {
                return null;
            }

            $version = \ord($head[0]);
            $seconds = 1 === $version
                ? unpack('J', substr($head, 4, 8))[1]
                : unpack('N', substr($head, 4, 4))[1];

            return $seconds > self::SECONDS_1904_TO_1970 ? $seconds - self::SECONDS_1904_TO_1970 : null;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Sucht ein Atom zwischen $start und $end und liefert [Inhaltsbeginn, Inhaltsende].
     *
     * @param resource $handle
     *
     * @return array{0: int, 1: int}|null
     */
    private static function findAtom($handle, string $type, int $start, int $end): array|null
    {
        $pos = $start;

        while ($pos + 8 <= $end) {
            fseek($handle, $pos);
            $header = fread($handle, 8);

            if (false === $header || \strlen($header) < 8) {
                return null;
            }

            $size = unpack('N', substr($header, 0, 4))[1];
            $name = substr($header, 4, 4);
            $headerSize = 8;

            if (1 === $size) {
                $large = fread($handle, 8);
                $size = false === $large ? 0 : unpack('J', $large)[1];
                $headerSize = 16;
            } elseif (0 === $size) {
                $size = $end - $pos;
            }

            if ($size < $headerSize) {
                return null;
            }

            if ($name === $type) {
                return [$pos + $headerSize, min($pos + $size, $end)];
            }

            $pos += $size;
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
