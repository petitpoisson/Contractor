<?php

/* 
HOOKS for contractor plugins
*/



// File beginnig (fetch appropriate namespaces)

use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Event\Event;
use Joomla\CMS\Factory;




// HOOK ------------

PluginHelper::importPlugin('contractor');
$eventSettings = new Event('onContractorMonActionSpecifique', [
    'paramString' => 'value',
    'paramObject' => $myObject,
    'htmlOutput'  => [] // catches plugin HTML output
]);

// Dispatch event
$event = Factory::getApplication()->getDispatcher()->dispatch('onContractorMyPluginAction', $eventSettings);

// Get modified variables
$myObjectModif   = $event->getArgument('paramObject');
$htmlAdd         = $event->getArgument('htmlOutput', []); // 2nd param is just a fallback