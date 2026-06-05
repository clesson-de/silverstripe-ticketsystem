<?php

declare(strict_types=1);

use SilverStripe\Forms\HTMLEditor\HTMLEditorConfig;

// Ticket_Description_EditorConfig — used for the ticket description HTMLEditorField.
$ticketDescriptionConfig = HTMLEditorConfig::get('Ticket_Description_EditorConfig');
$ticketDescriptionConfig->setOptions([
    'friendly_name'            => 'Ticket Description',
    'body_class'               => 'typography',
    'contextmenu'              => false,
    'use_native_spellchecker'  => true,
]);
$ticketDescriptionConfig->setOption('importcss_append', true);
$ticketDescriptionConfig->enablePlugins(['lists', 'table', 'link', 'autolink']);
$ticketDescriptionConfig->setButtonsForLine(1, [
    'bold', 'italic', 'underline', 'strikethrough', '|',
    'bullist', 'numlist', '|',
    'table', '|',
    'sslink', 'unlink', '|',
    'removeformat',
]);
$ticketDescriptionConfig->setButtonsForLine(2, []);
$ticketDescriptionConfig->setButtonsForLine(3, []);

