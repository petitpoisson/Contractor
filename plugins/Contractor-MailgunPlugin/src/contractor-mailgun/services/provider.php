<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  Contractor.ContractorMailgun
 *
 * @copyright   (C) 2026 Petitpoisson. <https://www.petitpoisson.be>
 * @license     GNU General Public License version 3 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use XavierSpirlet\Plugin\Contractor\ContractorMailgun\Extension\ContractorMailgun;

return new class () implements ServiceProviderInterface {

    public function register(Container $container)
    {
        $container->set(
            PluginInterface::class,
            function (Container $container) {
                $plugin = new ContractorMailgun(
                    $container->get(DispatcherInterface::class),
                    (array) PluginHelper::getPlugin('contractor', 'contractor-mailgun')
                );
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};