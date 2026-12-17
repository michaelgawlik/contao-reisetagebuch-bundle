<?php

declare(strict_types=1);

use Contao\CoreBundle\DataContainer\PaletteManipulator;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;

PaletteManipulator::create()
    ->addLegend('trip_legend', 'amg_legend', PaletteManipulator::POSITION_BEFORE)
    ->addField('trips', 'trip_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('default', 'tl_user_group')
;

$GLOBALS['TL_DCA']['tl_user_group']['fields']['trips'] = [
    'label' => &$GLOBALS['TL_LANG']['tl_user']['trips'],
    'inputType' => 'checkbox',
    'foreignKey' => 'tl_trip.title',
    'eval' => ['multiple' => true],
    'sql' => ['type' => 'blob', 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_BLOB, 'notnull' => false],
    'relation' => ['type' => 'hasMany', 'load' => 'lazy'],
];
