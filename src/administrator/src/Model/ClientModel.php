<?php
/**
 * @package     Joomla.Administrator
 * @subpackage  com_contractor
 *
 * @author      Xavier Spirlet (Petitpoisson) <https://www.petitpoisson.be>
 * @copyright   Copyright (C) 2026 Xavier Spirlet. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 * @link        https://www.petitpoisson.be
 */

namespace XavierSpirlet\Component\Contractor\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Utilities\ArrayHelper;

class ClientModel extends AdminModel
{
    public function getTable($type = 'Client', $prefix = 'Administrator', $config = [])
    {
        return parent::getTable($type, $prefix, $config);
    }

    public function getForm($data = [], $loadData = true)
    {
        return $this->loadForm('com_contractor.client', 'client', ['control' => 'jform', 'load_data' => $loadData]);
    }

    protected function loadFormData()
    {
        $data = $this->getState('client.data', []);
        if (empty($data)) {
            $data = $this->getItem();
        }

        // Fetch multiple tags to populate the fancy-select field correctly
        if (isset($data->id) && $data->id > 0) {
            $db    = $this->getDatabase();
            $query = $db->getQuery(true)
                ->select($db->quoteName('tag_id'))
                ->from($db->quoteName('#__ctr_client_tags'))
                ->where($db->quoteName('client_id') . ' = ' . (int) $data->id);
            $db->setQuery($query);
            $tags = $db->loadColumn();
            
            // Format for the form as an array
            $data->tag_id = !empty($tags) ? $tags : [];
        }

        return $data;
    }

    /**
     * Save function override to add writeLog(), save pivot tags, and force joomla_user_id update
     */
    public function save($data)
    {
        $isNew = empty($data['id']);
        
        // Capture the user ID definitively (convert empty string to 0)
        $joomlaUserId = empty($data['joomla_user_id']) ? 0 : (int) $data['joomla_user_id'];
        
        // Temporarily extract tags to avoid core Joomla save errors on missing column
        $tags = isset($data['tag_id']) ? $data['tag_id'] : [];
        unset($data['tag_id']);

        \Joomla\CMS\Plugin\PluginHelper::importPlugin('contractor');
        $result = parent::save($data);
        $userId = \Joomla\CMS\Factory::getApplication()->getIdentity()->id;

        if ($result) {
            $clientId = (int) $this->getState($this->getName() . '.id');
            
            // --- BULLETPROOF FIX ---
            // Force the joomla_user_id update directly in the database to bypass Joomla Table class ignoring empty strings
            $db = $this->getDatabase();
            $queryUser = $db->getQuery(true)
                ->update($db->quoteName('#__ctr_client'))
                ->set($db->quoteName('joomla_user_id') . ' = ' . $joomlaUserId)
                ->where($db->quoteName('id') . ' = ' . $clientId);
            $db->setQuery($queryUser)->execute();
            // -----------------------

            $action = $isNew ? "created" : "updated";
            $desc   = "Joomla user ({$userId}) {$action} client {$data['client_name']} (id {$clientId})";
            
            \XavierSpirlet\Component\Contractor\Administrator\Helper\ContractorHelper::writeLog($clientId, 0, $desc);

            // Handle pivot table tag saves
            // 1. Delete old tags
            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__ctr_client_tags'))
                ->where($db->quoteName('client_id') . ' = ' . $clientId);
            $db->setQuery($query)->execute();
            
            // 2. Insert new tags
            if (!empty($tags)) {
                $tags = \Joomla\Utilities\ArrayHelper::toInteger((array) $tags);
                $tags = array_filter($tags, function($id) { return $id > 0; });
                
                if (!empty($tags)) {
                    $query = $db->getQuery(true);
                    $query->insert($db->quoteName('#__ctr_client_tags'))
                          ->columns($db->quoteName(['client_id', 'tag_id']));
                    
                    foreach ($tags as $tagId) {
                        $query->values($clientId . ', ' . $tagId);
                    }
                    $db->setQuery($query)->execute();
                }
            }

        } else {
            $clientId = $isNew ? 'NEW' : (int) $data['id'];
            $errorMsg = $this->getError() ?: 'unknown error';
            $clientName = $isNew ? 'NEW client' : "client {$data['client_name']}";
            \XavierSpirlet\Component\Contractor\Administrator\Helper\ContractorHelper::writeLog(null, 2, "Joomla user ({$userId}) tried to save {$clientName} (id {$clientId}) information but it failed: {$errorMsg}");
        }
        
        return $result;
    }

    public function delete(&$pks)
    {
        $userId = \Joomla\CMS\Factory::getApplication()->getIdentity()->id;
        $db     = $this->getDatabase();

        // Fetch client names before deletion to include them in the log
        $pksArray = array_map('intval', (array) $pks);
        $query    = $db->getQuery(true)
                       ->select($db->quoteName(['id', 'client_name']))
                       ->from($db->quoteName('#__ctr_client'))
                       ->where($db->quoteName('id') . ' IN (' . implode(',', $pksArray) . ')');
        
        $clients = $db->setQuery($query)->loadObjectList('id');

        // Note: Pivot table '#__ctr_client_tags' is handled by SQL ON DELETE CASCADE, no need to manually delete here.

        // Import contractor plugins so onContentAfterDelete is triggered
        \Joomla\CMS\Plugin\PluginHelper::importPlugin('contractor');

        // Proceed with standard Joomla deletion
        $result = parent::delete($pks);

        if ($result) {
            foreach ($pksArray as $pk) {
                $name = isset($clients[$pk]) ? $clients[$pk]->client_name : 'Unknown';
                $desc = "Joomla user ({$userId}) deleted client {$name} (id {$pk})";
                \XavierSpirlet\Component\Contractor\Administrator\Helper\ContractorHelper::writeLog(null, 1, $desc);
            }
        }

        return $result;
    }

    public function getItem($pk = null)
    {
        $item = parent::getItem($pk);

        if ($item && $item->id) {
            $db = $this->getDatabase();
            
            $queryContracts = $db->getQuery(true);
            $queryContracts->select('*')->from($db->quoteName('#__ctr_contract'))->where($db->quoteName('client_id') . ' = ' . (int) $item->id);
            $db->setQuery($queryContracts);
            $item->contracts = $db->loadObjectList();

            $queryLogs = $db->getQuery(true);
            $queryLogs->select($db->quoteName(['timedate', 'level', 'description']))->from($db->quoteName('#__ctr_log'))->where($db->quoteName('client_id') . ' = ' . (int) $item->id)->order($db->quoteName('timedate') . ' DESC');
            $db->setQuery($queryLogs);
            $item->logs = $db->loadObjectList();

            // Fetch Invoices
            $queryInvoices = $db->getQuery(true);
            $queryInvoices->select('*')->from($db->quoteName('#__ctr_invoices'))
                          ->where($db->quoteName('client_id') . ' = ' . (int) $item->id)
                          ->order($db->quoteName('invoicedate') . ' DESC, ' . $db->quoteName('id') . ' DESC');
            $db->setQuery($queryInvoices);
            $item->invoices = $db->loadObjectList();
            
        } else {
            $item->contracts = [];
            $item->logs = [];
            $item->invoices = [];
        }

        return $item;
    }

    /**
     * Add an invoice and upload the associated PDF file
     * * @param int    $clientId The client ID
     * @param string $date     The invoice date
     * @param string $ref      The invoice reference
     * @param string $link     An optional external link
     * @param array  $file     The uploaded file array from $app->getInput()->files
     * * @return \stdClass The inserted invoice object
     * @throws \Exception
     */
    public function addInvoice($clientId, $date, $ref, $link, $file)
    {
        $db = $this->getDatabase();

        if (!$clientId || empty($ref)) {
            throw new \Exception('Missing Client ID or Reference');
        }

        $pdfLink = $link;

        // Handle file upload if present using Joomla 5 Filesystem
        if ($file && $file['error'] == 0) {
            $uploadDirRel = 'images/com_contractor/invoices/client_' . $clientId;
            $uploadDirAbs = JPATH_ROOT . '/' . $uploadDirRel;
            
            if (!Folder::exists($uploadDirAbs)) {
                Folder::create($uploadDirAbs);
            }
            
            $ext = strtolower(File::getExt($file['name']));
            if ($ext === 'pdf') {
                $safeName   = File::makeSafe($file['name']);
                $uniqueName = uniqid() . '_' . $safeName;
                $dest       = $uploadDirAbs . '/' . $uniqueName;
                
                if (File::upload($file['tmp_name'], $dest)) {
                    $pdfLink = $uploadDirRel . '/' . $uniqueName;
                } else {
                    throw new \Exception('File upload failed due to server permissions.');
                }
            } else {
                throw new \Exception('Only PDF files are allowed.');
            }
        }

        // Insert into Database
        $obj = new \stdClass();
        $obj->client_id   = $clientId;
        $obj->invoicedate = $date ?: date('Y-m-d');
        $obj->reference   = $ref;
        $obj->invdata    = $pdfLink;

        // --- HOOK : Modify invoice just before saving ---
        \Joomla\CMS\Plugin\PluginHelper::importPlugin('contractor');
        $event = new \Joomla\Event\Event('onContractorBeforeAddInvoice', [
            'invoice' => $obj,
            'file'    => $file,
            'post'    => \Joomla\CMS\Factory::getApplication()->input->post->getArray() // <-- C'est ici !
        ]);
        $event = \Joomla\CMS\Factory::getApplication()->getDispatcher()->dispatch('onContractorBeforeAddInvoice', $event);
        $obj = $event->getArgument('invoice');
        // -------------------------------------------------
        
        $db->insertObject('#__ctr_invoices', $obj, 'id');

        // Log the action
        $userId = \Joomla\CMS\Factory::getApplication()->getIdentity()->id;
        $desc   = "Joomla user ({$userId}) added invoice ({$ref}) for client id {$clientId}";
        \XavierSpirlet\Component\Contractor\Administrator\Helper\ContractorHelper::writeLog($clientId, 0, $desc);

        return $obj;
    }

    /**
     * Delete an invoice and its associated file
     * * @param int $id The ID of the invoice to delete
     * @return boolean
     * @throws \Exception
     */
    public function deleteInvoice($id)
    {
        $db = $this->getDatabase();
        $id = (int) $id;

        if (!$id) {
            throw new \Exception('Invalid Invoice ID.');
        }

        $query  = $db->getQuery(true)
                     ->select(['client_id', 'reference', 'invdata'])
                     ->from('#__ctr_invoices')
                     ->where('id = ' . $id);
        $oldInv = $db->setQuery($query)->loadObject();
        
        if ($oldInv && strpos($oldInv->invdata, 'images/com_contractor/invoices/') === 0) {
            $filePath = JPATH_ROOT . '/' . ltrim($oldInv->invdata, '/');
            if (File::exists($filePath)) {
                File::delete($filePath);
            }
        }

        // Delete from Database
        $query = $db->getQuery(true)->delete('#__ctr_invoices')->where('id = ' . $id);
        $db->setQuery($query)->execute();

        if ($oldInv) {
            $userId = \Joomla\CMS\Factory::getApplication()->getIdentity()->id;
            $desc   = "Joomla user ({$userId}) deleted invoice ({$oldInv->reference}) for client id {$oldInv->client_id}";
            \XavierSpirlet\Component\Contractor\Administrator\Helper\ContractorHelper::writeLog($oldInv->client_id, 1, $desc);
        }

        return true;
    }
    /**
     * Update a specific field of an invoice
     * 
     * @param int    $id    The invoice ID
     * @param string $field The field name (invoicedate or reference)
     * @param string $value The new value
     * @return boolean
     */
    public function updateInvoiceField($id, $field, $value)
    {
        $db = $this->getDatabase();
        $id = (int) $id;

        $query = $db->getQuery(true)
                    ->update($db->quoteName('#__ctr_invoices'))
                    ->set($db->quoteName($field) . ' = ' . $db->quote($value))
                    ->where($db->quoteName('id') . ' = ' . $id);
        $db->setQuery($query)->execute();
        
        // Fetch invoice details for the log
        $query = $db->getQuery(true)
                    ->select($db->quoteName(['client_id', 'reference']))
                    ->from($db->quoteName('#__ctr_invoices'))
                    ->where($db->quoteName('id') . ' = ' . $id);
        $inv = $db->setQuery($query)->loadObject();

        if ($inv) {
            $userId = \Joomla\CMS\Factory::getApplication()->getIdentity()->id;
            $desc   = "Joomla user ({$userId}) updated invoice ({$inv->reference}) field {$field} to '{$value}'";
            \XavierSpirlet\Component\Contractor\Administrator\Helper\ContractorHelper::writeLog($inv->client_id, 0, $desc);
        }

        return true;
    }
    /**
     * Surcharging validation to check for deleted users and prevent linking to an already used Joomla user ID
     */
    public function validate($form, $data, $group = null)
    {
        // 1. Native validation
        $validData = parent::validate($form, $data, $group);
        if ($validData === false) {
            return false;
        }

        $joomlaUserId = empty($validData['joomla_user_id']) ? 0 : (int) $validData['joomla_user_id'];
        $clientId     = (int) ($validData['id'] ?? 0);
        $app          = \Joomla\CMS\Factory::getApplication();
        $db           = $this->getDatabase();

        if ($joomlaUserId > 0) {
            // 2. Check if Joomla user still exists in the core database
            $queryUser = $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__users'))
                ->where($db->quoteName('id') . ' = :userId')
                ->bind(':userId', $joomlaUserId, \Joomla\Database\ParameterType::INTEGER);
            
            $db->setQuery($queryUser);
            $userExists = $db->loadResult() > 0;

            if (!$userExists) {
                // User doesn't exist anymore: alert the user and explicitly reset the value in the array
                // SO THAT the save() method receives '0' instead of the ghost ID.
                $validData['joomla_user_id'] = 0;
                $joomlaUserId = 0; 
                
                $app->enqueueMessage(\Joomla\CMS\Language\Text::_('COM_CONTRACTOR_WARN_USER_DELETED_RESET'), 'warning');
            }
        }

        // 3. Check if joomla_user_id is already linked to another client
        if ($joomlaUserId > 0) {
            $queryConflict = $db->getQuery(true)
                ->select($db->quoteName('client_name'))
                ->from($db->quoteName('#__ctr_client'))
                ->where($db->quoteName('joomla_user_id') . ' = :userId')
                ->where($db->quoteName('id') . ' != :clientId')
                ->bind(':userId', $joomlaUserId, \Joomla\Database\ParameterType::INTEGER)
                ->bind(':clientId', $clientId, \Joomla\Database\ParameterType::INTEGER);

            $db->setQuery($queryConflict);
            $conflictName = $db->loadResult();

            if ($conflictName) {
                // Account already in use: abort save
                $this->setError(\Joomla\CMS\Language\Text::sprintf('COM_CONTRACTOR_ERR_USER_ALREADY_LINKED', $conflictName));
                return false;
            }
        }

        return $validData;
    }
}