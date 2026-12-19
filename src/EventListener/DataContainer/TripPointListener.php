<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\EventListener\DataContainer;

use Contao\CoreBundle\DataContainer\RecordLabel;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Contao\Date;
use Contao\StringUtil;
use MichaelGawlik\ReisetagebuchBundle\Trip\TripUpdater;

/**
 * Hält die Reise aktuell, wenn sich ihre Punkte ändern, und beschriftet die Punktliste.
 */
class TripPointListener
{
    public function __construct(private readonly TripUpdater $tripUpdater)
    {
    }

    #[AsCallback(table: 'tl_trip_point', target: 'config.onsubmit')]
    #[AsCallback(table: 'tl_trip_point', target: 'config.ondelete')]
    public function onChange(DataContainer $dc): void
    {
        $this->tripUpdater->markDirty((int) ($dc->getCurrentRecord()['pid'] ?? 0));
        $this->tripUpdater->markCleanupNeeded();
    }

    #[AsCallback(table: 'tl_trip_point', target: 'config.oncut')]
    public function onCut(DataContainer $dc): void
    {
        // Alte und neue Reise sind beide betroffen – die alte kennen wir hier nicht mehr sicher,
        // deshalb vorher (onload) und nachher markieren.
        $this->tripUpdater->markPointDirty((int) $dc->id);
    }

    #[AsCallback(table: 'tl_trip_point', target: 'config.oncopy')]
    public function onCopy(int|string $insertId): void
    {
        $this->tripUpdater->markPointDirty((int) $insertId);
    }

    #[AsCallback(table: 'tl_trip_point', target: 'config.onload')]
    public function onLoad(DataContainer|null $dc = null): void
    {
        // Beim Verschieben (act=cut / cutAll) die Herkunftsreise merken.
        if (null !== $dc && $dc->id && \in_array($_GET['act'] ?? '', ['cut', 'cutAll'], true)) {
            $this->tripUpdater->markPointDirty((int) $dc->id);
        }
    }

    /**
     * Das Ein-/Ausblenden per Auge läuft nicht über onsubmit.
     */
    #[AsCallback(table: 'tl_trip_point', target: 'fields.published.save')]
    public function onSavePublished(mixed $value, DataContainer $dc): mixed
    {
        $this->tripUpdater->markPointDirty((int) $dc->id);

        return $value;
    }

    /**
     * „Fr., 08.02.2019 05:00 · Dallol 🇪🇹 — Dallol – Farben, die es nicht geben dürfte  (Entwurf)“
     */
    #[AsCallback(table: 'tl_trip_point', target: 'list.label.label')]
    public function onLabel(array $row): RecordLabel
    {
        $flag = $row['country'] ? implode('', array_map(static fn (string $c): string => mb_chr(127397 + \ord($c)), str_split(substr((string) $row['country'], 0, 2)))) : '';
        $where = trim(($row['place'] ?: '–').' '.$flag);
        $draft = $row['published'] ? '' : ' <span class="label-info">(Entwurf)</span>';

        return RecordLabel::fromHtml(\sprintf(
            '<span style="color:#999;font-variant-numeric:tabular-nums">%s</span> · %s — <strong>%s</strong>%s',
            Date::parse('D, d.m.Y H:i', (int) $row['date']),
            StringUtil::specialchars(StringUtil::decodeEntities($where)),
            StringUtil::specialchars(StringUtil::decodeEntities($row['title'])),
            $draft,
        ));
    }
}
