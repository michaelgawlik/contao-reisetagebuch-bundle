<?php

declare(strict_types=1);

$GLOBALS['TL_LANG']['tl_trip']['title_legend'] = 'Trip';
$GLOBALS['TL_LANG']['tl_trip']['teaser_legend'] = 'Preview';
$GLOBALS['TL_LANG']['tl_trip']['type_legend'] = 'Trip type';
$GLOBALS['TL_LANG']['tl_trip']['derived_legend'] = 'Calculated automatically';
$GLOBALS['TL_LANG']['tl_trip']['publish_legend'] = 'Publish';

$GLOBALS['TL_LANG']['tl_trip']['title'] = ['Title', 'The name of the trip.'];
$GLOBALS['TL_LANG']['tl_trip']['alias'] = ['Alias', 'Part of the URL. Generated from the title.'];
$GLOBALS['TL_LANG']['tl_trip']['status'] = ['Status', 'Planned, travelling or finished. New stops go to the trip that is travelling.'];
$GLOBALS['TL_LANG']['tl_trip']['statusOptions'] = ['planned' => 'planned', 'travelling' => 'travelling', 'finished' => 'finished'];
$GLOBALS['TL_LANG']['tl_trip']['teaser'] = ['Teaser', 'One or two sentences about the trip.'];
$GLOBALS['TL_LANG']['tl_trip']['heroImage'] = ['Hero image', 'Empty = first image of the first stop.'];
$GLOBALS['TL_LANG']['tl_trip']['types'] = ['Trip types', 'Single stops may differ. Both count for the filter.'];
$GLOBALS['TL_LANG']['tl_trip']['countries'] = ['Countries', 'Calculated from the published stops.'];
$GLOBALS['TL_LANG']['tl_trip']['startDate'] = ['Start', 'Date of the first stop. Trips are sorted by it.'];
$GLOBALS['TL_LANG']['tl_trip']['filterTypes'] = ['Trip types for filtering', 'Trip types of the trip plus differing types of its stops.'];
$GLOBALS['TL_LANG']['tl_trip']['published'] = ['Publish trip', 'Show the trip on the website.'];

$GLOBALS['TL_LANG']['tl_trip']['companion_legend'] = 'Who was there?';
$GLOBALS['TL_LANG']['tl_trip']['companions'] = ['Companions of the trip', 'Who was there for the whole trip. Single stops may have their own companions. Create new ones via the pencil icon or under Travel journal › Companions.'];
$GLOBALS['TL_LANG']['tl_trip']['filterCompanions'] = ['Companions for filtering', 'Companions of the trip plus those of its published stops.'];
$GLOBALS['TL_LANG']['tl_trip']['statusSwitch'] = 'Status: %s – click for “%s”';
