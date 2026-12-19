<?php

declare(strict_types=1);

$GLOBALS['TL_DCA']['tl_module']['palettes']['trip_list'] = '{title_legend},name,headline,type;{config_legend},jumpTo,imgSize;{trip_style_legend},tripBaseCss,tripThemeSwitch;{template_legend:hide},customTpl;{protected_legend:hide},protected;{expert_legend:hide},guests,cssID';
$GLOBALS['TL_DCA']['tl_module']['palettes']['trip_hero'] = '{title_legend},name,headline,type;{config_legend},jumpTo,imgSize;{trip_style_legend},tripBaseCss;{template_legend:hide},customTpl;{protected_legend:hide},protected;{expert_legend:hide},guests,cssID';
$GLOBALS['TL_DCA']['tl_module']['palettes']['trip_reader'] = '{title_legend},name,headline,type;{config_legend},jumpTo,imgSize;{trip_style_legend},tripMapStyle,tripMapStyleDark,tripRelief,tripBaseCss,tripThemeSwitch;{template_legend:hide},customTpl;{protected_legend:hide},protected;{expert_legend:hide},guests,cssID';

$GLOBALS['TL_DCA']['tl_module']['fields']['tripMapStyle'] = [
    'inputType' => 'text',
    'eval' => ['rgxp' => 'url', 'decodeEntities' => true, 'maxlength' => 2048, 'tl_class' => 'w50'],
    'sql' => ['type' => 'string', 'length' => 2048, 'default' => ''],
];
$GLOBALS['TL_DCA']['tl_module']['fields']['tripMapStyleDark'] = [
    'inputType' => 'text',
    'eval' => ['rgxp' => 'url', 'decodeEntities' => true, 'maxlength' => 2048, 'tl_class' => 'w50'],
    'sql' => ['type' => 'string', 'length' => 2048, 'default' => ''],
];
$GLOBALS['TL_DCA']['tl_module']['fields']['tripRelief'] = [
    'inputType' => 'checkbox',
    'eval' => ['tl_class' => 'w50 m12'],
    'sql' => ['type' => 'boolean', 'default' => true],
];
$GLOBALS['TL_DCA']['tl_module']['fields']['tripBaseCss'] = [
    'inputType' => 'checkbox',
    'eval' => ['tl_class' => 'w50'],
    'sql' => ['type' => 'boolean', 'default' => true],
];
$GLOBALS['TL_DCA']['tl_module']['fields']['tripThemeSwitch'] = [
    'inputType' => 'checkbox',
    'eval' => ['tl_class' => 'w50'],
    'sql' => ['type' => 'boolean', 'default' => true],
];
