<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Media;

/**
 * Liest einen GPX-Track: vereinfachte Linie für die Karte und Höhenprofil.
 */
final class GpxTrack
{
    /**
     * @return array{line: list<array{0: float, 1: float}>, km: float, ascent: int, max: int|null, elevation: list<int>}|null
     */
    public static function read(string $path, int $maxLine = 400, int $samples = 120): array|null
    {
        if (!is_file($path)) {
            return null;
        }

        $xml = @simplexml_load_file($path);

        if (false === $xml) {
            return null;
        }

        $xml->registerXPathNamespace('g', $xml->getNamespaces()[''] ?? 'http://www.topografix.com/GPX/1/1');
        $nodes = $xml->xpath('//g:trkpt') ?: $xml->xpath('//g:rtept') ?: [];
        $pts = [];

        foreach ($nodes as $n) {
            $ele = isset($n->ele) ? (float) $n->ele : null;
            $pts[] = [(float) $n['lon'], (float) $n['lat'], $ele];
        }

        if (\count($pts) < 2) {
            return null;
        }

        $dist = [0.0];
        $ascent = 0.0;

        for ($i = 1, $c = \count($pts); $i < $c; ++$i) {
            $dist[$i] = $dist[$i - 1] + self::haversine($pts[$i - 1], $pts[$i]);

            if (null !== $pts[$i][2] && null !== $pts[$i - 1][2] && $pts[$i][2] > $pts[$i - 1][2]) {
                $ascent += $pts[$i][2] - $pts[$i - 1][2];
            }
        }

        $step = max(1, (int) ceil(\count($pts) / $maxLine));
        $line = [];

        foreach ($pts as $i => $p) {
            if (0 === $i % $step || $i === \count($pts) - 1) {
                $line[] = [round($p[0], 6), round($p[1], 6)];
            }
        }

        $total = end($dist);
        $elevation = [];
        $hasEle = null !== $pts[0][2];

        if ($hasEle && $total > 0) {
            for ($k = 0, $j = 0; $k <= $samples; ++$k) {
                $target = $total * $k / $samples;

                while ($j < \count($dist) - 1 && $dist[$j] < $target) {
                    ++$j;
                }

                $elevation[] = (int) round($pts[$j][2] ?? 0);
            }
        }

        return [
            'line' => $line,
            'km' => round($total, 1),
            'ascent' => (int) round($ascent),
            'max' => $elevation ? max($elevation) : null,
            'elevation' => $elevation,
        ];
    }

    /** Entfernung in km. */
    public static function haversine(array $a, array $b): float
    {
        $r = M_PI / 180;
        $dLat = ($b[1] - $a[1]) * $r;
        $dLng = ($b[0] - $a[0]) * $r;
        $h = sin($dLat / 2) ** 2 + cos($a[1] * $r) * cos($b[1] * $r) * sin($dLng / 2) ** 2;

        return 2 * 6371 * asin(min(1, sqrt($h)));
    }
}
