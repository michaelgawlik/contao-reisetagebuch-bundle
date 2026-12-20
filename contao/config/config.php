<?php

declare(strict_types=1);

use Contao\ArrayUtil;
use MichaelGawlik\ReisetagebuchBundle\Model\TripCompanionModel;
use MichaelGawlik\ReisetagebuchBundle\Model\TripModel;
use MichaelGawlik\ReisetagebuchBundle\Model\TripPointModel;
use MichaelGawlik\ReisetagebuchBundle\Model\TripTypeModel;
use MichaelGawlik\ReisetagebuchBundle\Widget\MediaUploadWidget;

// Backend: eigene Gruppe ganz oben – das Reisetagebuch ist der Kern der Seite
ArrayUtil::arrayInsert($GLOBALS['BE_MOD'], 0, [
    'travel_journal' => [
        'trips' => ['tables' => ['tl_trip', 'tl_trip_point', 'tl_content'], 'stylesheet' => 'bundles/reisetagebuch/backend.css', 'split' => [MichaelGawlik\ReisetagebuchBundle\Backend\SplitPointAction::class, 'run'], 'status' => [MichaelGawlik\ReisetagebuchBundle\Backend\TripStatusAction::class, 'run']],
        'trip_companions' => ['tables' => ['tl_trip_companion'], 'stylesheet' => 'bundles/reisetagebuch/backend.css'],
        'trip_types' => ['tables' => ['tl_trip_type']],
    ],
]);

// Rechte: welche Reisen eine Nutzerin bearbeiten darf
$GLOBALS['TL_PERMISSIONS'][] = 'trips';

// Modelle
$GLOBALS['TL_MODELS']['tl_trip'] = TripModel::class;
$GLOBALS['TL_MODELS']['tl_trip_point'] = TripPointModel::class;
$GLOBALS['TL_MODELS']['tl_trip_companion'] = TripCompanionModel::class;
$GLOBALS['TL_MODELS']['tl_trip_type'] = TripTypeModel::class;

// Backend-Widget: Fotos & Videos hochladen (abgeleitet von Contaos Upload-Widget)
$GLOBALS['BE_FFL']['tripMediaUpload'] = MediaUploadWidget::class;
