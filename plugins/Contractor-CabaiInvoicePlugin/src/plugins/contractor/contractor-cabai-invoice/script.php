<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  Contractor.ContractorCabaiInvoice
 *
 * @copyright   (C) 2026 Xavier Spirlet - Petitpoisson. All rights reserved
 * @license     GNU/GPL 3 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Database\DatabaseInterface;

return new class () implements InstallerScriptInterface {
    public function install(InstallerAdapter $adapter): bool
    {
        $this->ensureTable();
        return true;
    }

    public function update(InstallerAdapter $adapter): bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $this->ensureTable();

        try {
            // Check if the legacy API key exists
            $query = $db->getQuery(true)
                ->select($db->quoteName('value'))
                ->from($db->quoteName('#__ctr_config'))
                ->where($db->quoteName('item') . ' = ' . $db->quote('cci_api_key'));
            $oldValue = $db->setQuery($query)->loadResult();

            if ($oldValue === null) {
                return true;
            }

            // Check if the shared API key already exists
            $query = $db->getQuery(true)
                ->select($db->quoteName('value'))
                ->from($db->quoteName('#__ctr_config'))
                ->where($db->quoteName('item') . ' = ' . $db->quote('cabai_api_key'));
            $newValue = $db->setQuery($query)->loadResult();

            if ($newValue === null) {
                // Rename legacy key to shared key
                $query = $db->getQuery(true)
                    ->update($db->quoteName('#__ctr_config'))
                    ->set($db->quoteName('item') . ' = ' . $db->quote('cabai_api_key'))
                    ->where($db->quoteName('item') . ' = ' . $db->quote('cci_api_key'));
                $db->setQuery($query)->execute();
            } else {
                // If shared key exists but is empty and legacy key has a value, preserve it
                if ($newValue === '' && $oldValue !== '') {
                    $query = $db->getQuery(true)
                        ->update($db->quoteName('#__ctr_config'))
                        ->set($db->quoteName('value') . ' = ' . $db->quote($oldValue))
                        ->where($db->quoteName('item') . ' = ' . $db->quote('cabai_api_key'));
                    $db->setQuery($query)->execute();
                }

                // Remove obsolete legacy key
                $query = $db->getQuery(true)
                    ->delete($db->quoteName('#__ctr_config'))
                    ->where($db->quoteName('item') . ' = ' . $db->quote('cci_api_key'));
                $db->setQuery($query)->execute();
            }
        } catch (\Exception $e) {
            // Fail silently during update
        }

        return true;
    }

    public function uninstall(InstallerAdapter $adapter): bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        // Delete all invoices whose URL matches this plugin's pattern
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__ctr_invoices'))
            ->where($db->quoteName('invdata') . ' LIKE ' . $db->quote('%/index.php?option=com_ajax&plugin=ContractorCabaiInvoice&group=contractor&format=raw&cabai_id=%'));

        try {
            $db->setQuery($query)->execute();
        } catch (\Exception $e) {
            // Need to be silent when uninstalling
        }

        // Remove the shared Cabai API key only if no other contractor-cabai-* plugin remains installed
        try {
            $query = $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('contractor'))
                ->where($db->quoteName('element') . ' LIKE ' . $db->quote('contractor-cabai-%'))
                ->where($db->quoteName('element') . ' != ' . $db->quote('contractor-cabai-invoice'));

            $otherPluginsCount = (int) $db->setQuery($query)->loadResult();

            if ($otherPluginsCount === 0) {
                $query = $db->getQuery(true)
                    ->delete($db->quoteName('#__ctr_config'))
                    ->where($db->quoteName('item') . ' IN (' . $db->quote('cabai_api_key') . ', ' . $db->quote('cci_api_key') . ')');
                $db->setQuery($query)->execute();
            }
        } catch (\Exception $e) {
            // Need to be silent when uninstalling
        }

        // Remove custom table
        try {
            $db->setQuery('DROP TABLE IF EXISTS ' . $db->quoteName('#__ctr_cabai_clients'))->execute();
        } catch (\Exception $e) {
            // Need to be silent when uninstalling
        }

        return true;
    }

    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        return true;
    }

    private function ensureTable(): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $sql = "CREATE TABLE IF NOT EXISTS " . $db->quoteName('#__ctr_cabai_clients') . " (
            `client_id` INT NOT NULL,
            `enabled` TINYINT(1) NOT NULL DEFAULT 0,
            `vat_number` VARCHAR(32) NOT NULL DEFAULT '',
            `cabai_client_id` VARCHAR(64) NOT NULL DEFAULT '',
            PRIMARY KEY (`client_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

        try {
            $db->setQuery($sql)->execute();
        } catch (\Exception $e) {
            // Fail silently
        }
    }
};