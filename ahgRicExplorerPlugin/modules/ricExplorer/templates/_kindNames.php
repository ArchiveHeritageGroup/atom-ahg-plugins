<?php
/* The name of each kind of entity in the graphs' keys and lists, as a JavaScript object. */
use_helper('I18N');
echo json_encode([
    'RecordSet' => __('Record set'), 'Record' => __('Record'), 'RecordPart' => __('Record part'), 'Instantiation' => __('Digital or physical copy'),
    'Person' => __('Person'), 'Family' => __('Family'), 'CorporateBody' => __('Organisation'), 'Holder' => __('Holder (repository)'),
    'Place' => __('Place'), 'Date' => __('Date'), 'DateRange' => __('Date'), 'SingleDate' => __('Date'),
    'Activity' => __('Activity'), 'Production' => __('Creation'), 'Accumulation' => __('Accumulation'),
    'Custody' => __('Custody, transfer or publication'), 'Transfer' => __('Custody, transfer or publication'),
    'Publication' => __('Custody, transfer or publication'), 'Reproduction' => __('Custody, transfer or publication'),
    'Rule' => __('Rule'), 'Mechanism' => __('Mechanism'), 'Function' => __('Function'),
    'Concept' => __('Subject or type'), 'Thing' => __('Subject or type'), 'DocumentaryFormType' => __('Subject or type'),
    'CarrierType' => __('Subject or type'), 'ContentType' => __('Subject or type'),
    'Language' => __('Language'), 'RecordState' => __('Record state'), 'Unknown' => __('Other'),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
