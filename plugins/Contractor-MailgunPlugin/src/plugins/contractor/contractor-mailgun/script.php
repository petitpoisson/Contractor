<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  Contractor.ContractorMailgun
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
        return true;
    }

    public function update(InstallerAdapter $adapter): bool
    {
        $this->ensureNoteColumn();
        return true;
    }

    public function uninstall(InstallerAdapter $adapter): bool
    {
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

    private function ensureNoteColumn(): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        try {
            $columns = $db->getTableColumns('#__ctr_contract_mailgun', false);
            if (!isset($columns['mg_note'])) {
                $db->setQuery(
                    'ALTER TABLE ' . $db->quoteName('#__ctr_contract_mailgun')
                    . ' ADD COLUMN ' . $db->quoteName('mg_note') . ' VARCHAR(500) DEFAULT NULL AFTER ' . $db->quoteName('mg_cost')
                )->execute();
            }
        } catch (\Throwable $e) {
            // Fail silently during update
        }
    }
};