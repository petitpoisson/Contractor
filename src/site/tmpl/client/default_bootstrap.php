<?php
/**
 * @package     Joomla.Site
 * @subpackage  com_contractor
 *
 * @author      Xavier Spirlet (Petitpoisson) <https://www.petitpoisson.be>
 * @copyright   Copyright (C) 2026 Xavier Spirlet. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 * @link        https://www.petitpoisson.be
 */

// No direct access
\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use XavierSpirlet\Component\Contractor\Administrator\Helper\ContractorHelper;

// Get config and today via Helper
$config   = ContractorHelper::getConfig();
$warnDays = isset($config['warn_days']) ? (int) $config['warn_days'] : 30;
if ($warnDays <= 0) {
    $warnDays = 30;
}
$today = new \DateTime();
$today->setTime(0, 0, 0);

$hasContracts = count($this->contracts) > 0;
$hasInvoices  = count($this->invoices) > 0;

$customTitle = $this->params->get('custom_page_title', '');
$pageTitle   = !empty($customTitle) ? $customTitle : Text::_('COM_CONTRACTOR_CLIENT_DASHBOARD_TITLE');
$pageClass   = $this->params->get('pageclass_sfx', '');

// Fetch custom message parameters
$showCtMsg = $this->params->get('ctmsg', '1');
$ctMsgText = $this->params->get('ctmsgtext', '');
if ($ctMsgText === 'COM_CONTRACTOR_CTMSGTXTDEF') {
    $ctMsgText = Text::_('COM_CONTRACTOR_CTMSGTXTDEF');
}
?>
<div class="com-contractor-client-view mt-4 <?php echo $this->escape($pageClass); ?>">
    <h1 class="mb-4 fw-bold"><?php echo $this->escape($pageTitle); ?></h1>

    <?php if (!$hasContracts && !$hasInvoices): ?>
        <div class="alert alert-secondary shadow-sm border rounded-2">
            <h4 class="alert-heading">
                <span class="fas fa-circle-info me-2" aria-hidden="true"></span>
                <?php echo Text::_('COM_CONTRACTOR_CLIENT_EMPTY_TITLE'); ?>
            </h4>
            <p class="mb-0"><?php echo Text::_('COM_CONTRACTOR_CLIENT_EMPTY_DESC'); ?></p>
        </div>
    <?php else: ?>
        <div class="accordion" id="clientDashboardAccordion">

            <?php foreach ($this->contracts as $contract):
                $headingId     = 'headingContract' . (int) $contract->id;
                $collapseId    = 'collapseContract' . (int) $contract->id;
                $dateCellClass = 'bg-secondary ';
                $statusIcon    = '';

                // Compute date alerts
                if (!empty($contract->valid_thru) && $contract->valid_thru !== '0000-00-00 00:00:00') {
                    $validDate = new \DateTime($contract->valid_thru);
                    $validDate->setTime(0, 0, 0);

                    $daysLeft = (int) $today->diff($validDate)->format('%R%a');

                    if ($daysLeft < 0) {
                        $dateCellClass = 'bg-danger ';
                        $statusIcon    = '<span class="fas fa-circle-exclamation text-danger me-2" title="' . $this->escape(Text::_('COM_CONTRACTOR_CLIENT_EXPIRED')) . '" aria-hidden="true"></span>';
                    } elseif ($daysLeft <= $warnDays) {
                        $dateCellClass = 'bg-warning text-dark ';
                        $statusIcon    = '<span class="fas fa-triangle-exclamation text-warning me-2" title="' . $this->escape(Text::_('COM_CONTRACTOR_CLIENT_EXPSOON')) . '" aria-hidden="true"></span>';
                    }
                }
            ?>

                <div class="accordion-item ctr-card ctr-card-contract rounded-2 mb-4 shadow-sm overflow-hidden">
                    <h2 class="accordion-header" id="<?php echo $headingId; ?>">
                        <button class="accordion-button collapsed custom-accordion-contract-bg py-2 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#<?php echo $collapseId; ?>" aria-expanded="false" aria-controls="<?php echo $collapseId; ?>">
                            <span class="fas fa-chevron-right custom-bs-chevron me-3" aria-hidden="true"></span>
                            <span class="fas fa-file-contract me-2" aria-hidden="true"></span>

                            <strong class="flex-grow-1 text-start pe-3"><?php echo $this->escape($contract->name); ?></strong>

                            <div class="d-flex align-items-center flex-wrap gap-2">
                                <?php echo $statusIcon; ?>
                                <span class="<?php echo $dateCellClass; ?>badge rounded-1 fw-normal ctr-tabular">
                                    <?php echo Text::_('COM_CONTRACTOR_CLIENT_EXPIRES'); ?>
                                    <?php echo Factory::getDate($contract->valid_thru)->format('d/m/Y'); ?>
                                </span>
                                <span class="badge bg-dark rounded-1 fs-6 fw-semibold ctr-tabular">
                                    <?php echo number_format($contract->total_amount / 100, 2, ',', ' '); ?> €
                                </span>
                            </div>
                        </button>
                    </h2>

                    <div id="<?php echo $collapseId; ?>" class="accordion-collapse collapse" aria-labelledby="<?php echo $headingId; ?>">
                        <div class="accordion-body p-0">

                            <?php if (!empty($contract->lines)): ?>
                                <ul class="list-group list-group-flush ctr-striped-list">
                                    <?php foreach ($contract->lines as $line): ?>
                                        <li class="list-group-item d-flex justify-content-between align-items-start gap-3 py-2 px-3">
                                            <div class="d-flex align-items-start gap-2 text-body">
                                                <?php if (!empty($line->icon)): ?>
                                                    <img src="<?php echo $this->escape($line->icon); ?>"
                                                         alt="<?php echo $this->escape($line->icon_alt ?? ''); ?>"
                                                         width="16" height="16"
                                                         class="ctr-item-icon flex-shrink-0 mt-1"
                                                         loading="lazy">
                                                <?php endif; ?>
                                                <span>
                                                    <?php
                                                        $safeDesc = $this->escape($line->description);
                                                        echo str_replace(
                                                            ['&lt;small&gt;', '&lt;/small&gt;', '&lt;strong&gt;', '&lt;/strong&gt;', '&lt;em&gt;', '&lt;/em&gt;', '&lt;br&gt;', '&lt;br /&gt;'],
                                                            ['<small class="text-muted">', '</small>', '<strong>', '</strong>', '<em>', '</em>', '<br>', '<br />'],
                                                            $safeDesc
                                                        );
                                                    ?>
                                                </span>
                                            </div>
                                            <span class="fw-semibold text-dark text-nowrap ctr-tabular">
                                                <?php echo number_format($line->price / 100, 2, ',', ' '); ?> €
                                            </span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <div class="p-3">
                                    <p class="text-muted fst-italic mb-0 small"><?php echo Text::_('COM_CONTRACTOR_CLIENT_NOTHING_DISPLAY'); ?></p>
                                </div>
                            <?php endif; ?>

                            <?php if ($showCtMsg == '1' && !empty($ctMsgText)): ?>
                                <div class="bsc-rem d-flex align-items-start py-2 px-3 bg-light border-top">
                                    <span class="fas fa-circle-info text-secondary me-2 mt-1" aria-hidden="true"></span>
                                    <div class="text-secondary small flex-grow-1">
                                        <?php echo $ctMsgText; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="accordion-item ctr-card ctr-card-invoice rounded-2 mb-4 shadow-sm overflow-hidden">
                <h2 class="accordion-header" id="headingInvoices">
                    <button class="accordion-button collapsed custom-accordion-invoice-bg py-2 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#collapseInvoices" aria-expanded="false" aria-controls="collapseInvoices">
                        <span class="fas fa-chevron-right custom-bs-chevron me-3" aria-hidden="true"></span>
                        <span class="fas fa-file-pdf me-2" aria-hidden="true"></span>
                        <strong class="flex-grow-1 text-start"><?php echo Text::_('COM_CONTRACTOR_CLIENT_INVOICES_TITLE'); ?></strong>
                        <span class="badge bg-dark bg-opacity-75 rounded-1 fw-normal">
                            <?php echo count($this->invoices) . ' ' . Text::_('COM_CONTRACTOR_CLIENT_INVOICES_TITLE'); ?>
                        </span>
                    </button>
                </h2>

                <div id="collapseInvoices" class="accordion-collapse collapse" aria-labelledby="headingInvoices">
                    <div class="accordion-body p-0">
                        <?php if ($hasInvoices): ?>
                            <ul class="list-group list-group-flush ctr-striped-list">
                                <?php foreach ($this->invoices as $invoice): ?>
                                    <li class="list-group-item d-flex align-items-center gap-3 py-2 px-3">
                                        <span class="text-muted small flex-shrink-0 ctr-tabular ctr-invoice-date">
                                            <?php echo $this->escape($invoice->invoicedate); ?>
                                        </span>

                                        <div class="d-flex align-items-start gap-2 flex-grow-1 min-w-0">
                                            <?php if (!empty($invoice->icon)): ?>
                                                <img src="<?php echo $this->escape($invoice->icon); ?>"
                                                     alt="<?php echo $this->escape($invoice->icon_alt ?? ''); ?>"
                                                     width="16" height="16"
                                                     class="ctr-item-icon flex-shrink-0 mt-1"
                                                     loading="lazy">
                                            <?php endif; ?>
                                            <a class="text-dark text-decoration-none fw-medium ctr-invoice-link" href="<?php echo $this->escape($invoice->invdata); ?>" target="_blank" rel="noopener">
                                                <?php echo $this->escape($invoice->reference); ?>
                                            </a>
                                        </div>

                                        <a class="btn btn-sm btn-outline-secondary flex-shrink-0 text-nowrap" href="<?php echo $this->escape($invoice->invdata); ?>" target="_blank" rel="noopener">
                                            <span class="fas fa-download me-1" aria-hidden="true"></span>
                                            <span class="d-none d-sm-inline"><?php echo Text::_('COM_CONTRACTOR_CLIENT_DL'); ?></span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <div class="p-3">
                                <p class="text-muted fst-italic mb-0 small"><?php echo Text::_('COM_CONTRACTOR_CLIENT_NO_INVOICES'); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </div>
    <?php endif; ?>
</div>