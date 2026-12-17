<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\CoreBundle\Slug\Slug;
use Contao\DataContainer;
use Contao\Input;
use Doctrine\DBAL\Connection;

/**
 * Erzeugt Aliase aus Titel bzw. Name, eindeutig je Tabelle.
 */
class AliasListener
{
    private const SOURCE_FIELDS = [
        'tl_trip' => 'title',
        'tl_trip_point' => 'title',
        'tl_trip_companion' => 'name',
        'tl_trip_type' => 'title',
    ];

    public function __construct(
        private readonly Slug $slug,
        private readonly Connection $connection,
    ) {
    }

    #[AsCallback(table: 'tl_trip', target: 'fields.alias.save')]
    #[AsCallback(table: 'tl_trip_point', target: 'fields.alias.save')]
    #[AsCallback(table: 'tl_trip_companion', target: 'fields.alias.save')]
    #[AsCallback(table: 'tl_trip_type', target: 'fields.alias.save')]
    public function onSaveAlias(string $value, DataContainer $dc): string
    {
        $table = $dc->table;

        $exists = fn (string $alias): bool => false !== $this->connection->fetchOne(
            "SELECT id FROM $table WHERE alias = ? AND id != ?",
            [$alias, (int) $dc->id],
        );

        if ('' === $value) {
            // Beim ersten Speichern steht der Titel noch nicht in der Datenbank:
            // Contao schreibt alle Felder erst nach den save_callbacks. Also das Formular lesen.
            $field = self::SOURCE_FIELDS[$table];
            $source = (string) (Input::post($field) ?? $dc->getCurrentRecord()[$field] ?? '');

            // Sprache der Backend-Nutzerin, damit z. B. „Äthiopien“ zu „aethiopien“ wird
            $locale = (string) ($GLOBALS['TL_LANGUAGE'] ?? 'en');

            return $this->slug->generate($source, ['locale' => $locale], $exists);
        }

        if (preg_match('/^[1-9]\d*$/', $value)) {
            throw new \RuntimeException(\sprintf($GLOBALS['TL_LANG']['ERR']['aliasNumeric'], $value));
        }

        if ($exists($value)) {
            throw new \RuntimeException(\sprintf($GLOBALS['TL_LANG']['ERR']['aliasExists'], $value));
        }

        return $value;
    }
}
