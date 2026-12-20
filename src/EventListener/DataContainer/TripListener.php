<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\EventListener\DataContainer;

use Contao\CoreBundle\DataContainer\DataContainerOperation;
use Contao\CoreBundle\DataContainer\RecordLabel;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\CoreBundle\Intl\Countries;
use Contao\DataContainer;
use Contao\Date;
use Contao\StringUtil;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use MichaelGawlik\ReisetagebuchBundle\Backend\TripStatusAction;
use MichaelGawlik\ReisetagebuchBundle\Trip\TripUpdater;

/**
 * Liste und abgeleitete Felder der Reisen.
 */
class TripListener
{
    public function __construct(
        private readonly TripUpdater $tripUpdater,
        private readonly Countries $countries,
        private readonly Connection $connection,
        private readonly TripStatusAction $statusAction,
    ) {
    }

    /**
     * Status-Punkt in der Liste: Farbe zeigt den Status, Klick schaltet zum nächsten.
     */
    #[AsCallback(table: 'tl_trip', target: 'list.operations.status.button')]
    public function onStatusButton(DataContainerOperation $operation): void
    {
        $row = $operation->getRecord();
        $status = $row['status'] ?? 'planned';
        $next = TripStatusAction::CYCLE[$status] ?? 'planned';
        $names = $GLOBALS['TL_LANG']['tl_trip']['statusOptions'] ?? [];
        $title = \sprintf($GLOBALS['TL_LANG']['tl_trip']['statusSwitch'] ?? 'Status: %s – klicken für „%s“', $names[$status] ?? $status, $names[$next] ?? $next);

        $operation['icon'] = 'bundles/reisetagebuch/icons/status-'.$status.'.svg';
        $operation['label'] = $names[$status] ?? $status;
        $operation['title'] = $title;
        $operation->setUrl($this->statusAction->url((int) $row['id']));
    }

    #[AsCallback(table: 'tl_trip', target: 'config.onsubmit')]
    public function onSubmit(DataContainer $dc): void
    {
        $this->tripUpdater->markDirty((int) $dc->id);
    }

    #[AsCallback(table: 'tl_trip', target: 'config.oncopy')]
    public function onCopy(int|string $insertId): void
    {
        $this->tripUpdater->markDirty((int) $insertId);
    }

    #[AsCallback(table: 'tl_trip', target: 'config.ondelete')]
    public function onDelete(): void
    {
        $this->tripUpdater->markCleanupNeeded();
    }

    /**
     * „Äthiopien  [🇪🇹 Äthiopien · Feb. 2019 · beendet]“
     */
    #[AsCallback(table: 'tl_trip', target: 'list.label.label')]
    public function onLabel(array $row, string $label): RecordLabel
    {
        $info = [];

        if ($countries = $this->formatCountries($row['countries'] ?? null)) {
            $info[] = $countries;
        }

        $info[] = $row['startDate'] ? Date::parse('M Y', (int) $row['startDate']) : 'noch keine Punkte';
        $info[] = $GLOBALS['TL_LANG']['tl_trip']['statusOptions'][$row['status']] ?? $row['status'];

        return RecordLabel::fromHtml(\sprintf('%s <span class="label-info">[%s]</span>', StringUtil::specialchars($row['title']), StringUtil::specialchars(implode(' · ', $info))));
    }

    #[AsCallback(table: 'tl_trip', target: 'fields.countries.input_field')]
    public function showCountries(DataContainer $dc): string
    {
        return $this->readonlyWidget('countries', $this->formatCountries($dc->getCurrentRecord()['countries'] ?? null) ?: '–');
    }

    #[AsCallback(table: 'tl_trip', target: 'fields.startDate.input_field')]
    public function showStartDate(DataContainer $dc): string
    {
        $date = (int) ($dc->getCurrentRecord()['startDate'] ?? 0);

        return $this->readonlyWidget('startDate', $date ? Date::parse('d.m.Y H:i', $date) : '–');
    }

    #[AsCallback(table: 'tl_trip', target: 'fields.filterTypes.input_field')]
    public function showFilterTypes(DataContainer $dc): string
    {
        $ids = array_map(intval(...), StringUtil::deserialize($dc->getCurrentRecord()['filterTypes'] ?? null, true));
        $names = $ids ? $this->connection->fetchFirstColumn('SELECT title FROM tl_trip_type WHERE id IN (?) ORDER BY title', [$ids], [ArrayParameterType::INTEGER]) : [];

        return $this->readonlyWidget('filterTypes', $names ? implode(', ', $names) : '–');
    }

    #[AsCallback(table: 'tl_trip', target: 'fields.filterCompanions.input_field')]
    public function showFilterCompanions(DataContainer $dc): string
    {
        $ids = array_map(intval(...), StringUtil::deserialize($dc->getCurrentRecord()['filterCompanions'] ?? null, true));
        $names = $ids ? $this->connection->fetchFirstColumn('SELECT name FROM tl_trip_companion WHERE id IN (?) ORDER BY name', [$ids], [ArrayParameterType::INTEGER]) : [];

        return $this->readonlyWidget('filterCompanions', $names ? implode(', ', $names) : '–');
    }

    private function formatCountries(mixed $value): string
    {
        $names = $this->countries->getCountries();
        $parts = [];

        foreach (StringUtil::deserialize($value, true) as $code) {
            $flag = implode('', array_map(static fn (string $c): string => mb_chr(127397 + \ord($c)), str_split(substr($code, 0, 2))));
            $parts[] = trim($flag.' '.($names[$code] ?? $code));
        }

        return implode(', ', $parts);
    }

    private function readonlyWidget(string $field, string $value): string
    {
        $label = $GLOBALS['TL_LANG']['tl_trip'][$field] ?? [$field, ''];

        return \sprintf(
            '<div class="widget w50"><h3>%s</h3><p class="tl_text" style="border:0;padding-left:0">%s</p><p class="tl_help tl_tip">%s</p></div>',
            StringUtil::specialchars($label[0]),
            StringUtil::specialchars($value),
            StringUtil::specialchars($label[1] ?? ''),
        );
    }
}
