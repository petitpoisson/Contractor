<?php
/**
 * @package     Joomla.Site
 * @subpackage  mod_contractor_client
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

// Warning logic for dates
$warnDays = isset($config['warn_days']) ? (int) $config['warn_days'] : 30;
if ($warnDays <= 0) {
    $warnDays = 30;
}
$today = new \DateTime();
$today->setTime(0, 0, 0);

// Module specific switches
$showContractsSw = $params->get('show_contracts', '1') == '1';
$showInvoicesSw  = $params->get('show_invoices', '1') == '1';

if (!$is_guest) {
    $hasContracts = count($contracts) > 0;
    $hasInvoices  = count($invoices) > 0;
}
$moduleClass = $params->get('moduleclass_sfx', '');

$showCtMsg = $params->get('ctmsg', '1');
$ctMsgText = $params->get('ctmsgtext', '');
if ($ctMsgText === 'COM_CONTRACTOR_CTMSGTXTDEF') {
    $ctMsgText = Text::_('COM_CONTRACTOR_CTMSGTXTDEF');
}
?>
<div class="mod-contractor-client com-contractor-client-view mt-4 <?php echo htmlspecialchars($moduleClass, ENT_QUOTES, 'UTF-8'); ?>">
    <?php if ($is_guest): ?>
        <div class="alert alert-secondary shadow-sm border rounded-2 d-flex align-items-center justify-content-between gap-3 px-3 py-2">
            <p class="mb-0">
                <span class="fas fa-user-lock me-2" aria-hidden="true"></span>
                <?php echo Text::_('JGLOBAL_YOU_MUST_LOGIN_FIRST'); ?>
            </p>
            <a href="<?php echo htmlspecialchars($login_url, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-dark rounded-1 text-uppercase text-nowrap px-3">
                <?php echo Text::_('JLOGIN'); ?>
            </a>
        </div>
    <?php elseif ((!$hasContracts && !$hasInvoices) || (!$showContractsSw && !$showInvoicesSw)): ?>
        <div class="alert alert-secondary shadow-sm border rounded-2">
            <h4 class="alert-heading">
                <span class="fas fa-circle-info me-2" aria-hidden="true"></span>
                <?php echo Text::_('COM_CONTRACTOR_CLIENT_EMPTY_TITLE'); ?>
            </h4>
            <p class="mb-0"><?php echo Text::_('COM_CONTRACTOR_CLIENT_EMPTY_DESC'); ?></p>
        </div>
    <?php else: ?>
        <div class="accordion" id="clientDashboardAccordion<?php echo (int) $module->id; ?>">

            <?php if ($showContractsSw): ?>
                <?php foreach ($contracts as $contract):
                    $headingId     = 'headingModContract' . (int) $module->id . '_' . (int) $contract->id;
                    $collapseId    = 'collapseModContract' . (int) $module->id . '_' . (int) $contract->id;
                    $dateCellClass = 'bg-secondary ';
                    $statusIcon    = '';

                    if (!empty($contract->valid_thru) && $contract->valid_thru !== '0000-00-00 00:00:00') {
                        $validDate = new \DateTime($contract->valid_thru);
                        $validDate->setTime(0, 0, 0);

                        $daysLeft = (int) $today->diff($validDate)->format('%R%a');

                        if ($daysLeft < 0) {
                            $dateCellClass = 'bg-danger ';
                            $statusIcon    = '<span class="fas fa-circle-exclamation text-danger me-2" title="' . htmlspecialchars(Text::_('COM_CONTRACTOR_CLIENT_EXPIRED'), ENT_QUOTES, 'UTF-8') . '" aria-hidden="true"></span>';
                        } elseif ($daysLeft <= $warnDays) {
                            $dateCellClass = 'bg-warning text-dark ';
                            $statusIcon    = '<span class="fas fa-triangle-exclamation text-warning me-2" title="' . htmlspecialchars(Text::_('COM_CONTRACTOR_CLIENT_EXPSOON'), ENT_QUOTES, 'UTF-8') . '" aria-hidden="true"></span>';
                        }
                    }
                ?>
                    <div class="accordion-item ctr-card ctr-card-contract rounded-2 mb-4 shadow-sm overflow-hidden">
                        <h2 class="accordion-header" id="<?php echo $headingId; ?>">
                            <button class="accordion-button collapsed custom-accordion-contract-bg py-2 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#<?php echo $collapseId; ?>" aria-expanded="false" aria-controls="<?php echo $collapseId; ?>">
                                <span class="fas fa-chevron-right custom-bs-chevron me-3" aria-hidden="true"></span>
                                <span class="fas fa-file-contract me-2" aria-hidden="true"></span>

                                <strong class="flex-grow-1 text-start pe-3"><?php echo htmlspecialchars($contract->name, ENT_QUOTES, 'UTF-8'); ?></strong>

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
                                                        <img src="<?php echo htmlspecialchars($line->icon, ENT_QUOTES, 'UTF-8'); ?>"
                                                             alt="<?php echo htmlspecialchars($line->icon_alt ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                                             width="16" height="16"
                                                             class="ctr-item-icon flex-shrink-0 mt-1"
                                                             loading="lazy">
                                                    <?php endif; ?>
                                                    <span>
                                                        <?php
                                                            $safeDesc = htmlspecialchars($line->description, ENT_QUOTES, 'UTF-8');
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
            <?php endif; ?>

            <?php if ($showInvoicesSw): ?>
                <div class="accordion-item ctr-card ctr-card-invoice rounded-2 mb-4 shadow-sm overflow-hidden">
                    <h2 class="accordion-header" id="headingModInvoices<?php echo (int) $module->id; ?>">
                        <button class="accordion-button collapsed custom-accordion-invoice-bg py-2 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#collapseModInvoices<?php echo (int) $module->id; ?>" aria-expanded="false" aria-controls="collapseModInvoices<?php echo (int) $module->id; ?>">
                            <span class="fas fa-chevron-right custom-bs-chevron me-3" aria-hidden="true"></span>
                            <span class="fas fa-file-pdf me-2" aria-hidden="true"></span>
                            <strong class="flex-grow-1 text-start"><?php echo Text::_('COM_CONTRACTOR_CLIENT_INVOICES_TITLE'); ?></strong>
                            <span class="badge bg-dark bg-opacity-75 rounded-1 fw-normal">
                                <?php echo count($invoices) . ' ' . Text::_('COM_CONTRACTOR_CLIENT_INVOICES_TITLE'); ?>
                            </span>
                        </button>
                    </h2>

                    <div id="collapseModInvoices<?php echo (int) $module->id; ?>" class="accordion-collapse collapse" aria-labelledby="headingModInvoices<?php echo (int) $module->id; ?>">
                        <div class="accordion-body p-0">
                            <?php if ($hasInvoices): ?>
                                <ul class="list-group list-group-flush ctr-striped-list">
                                    <?php foreach ($invoices as $invoice): ?>
                                        <li class="list-group-item d-flex align-items-center gap-3 py-2 px-3">
                                            <span class="text-muted small flex-shrink-0 ctr-tabular ctr-invoice-date">
                                                <?php echo htmlspecialchars($invoice->invoicedate, ENT_QUOTES, 'UTF-8'); ?>
                                            </span>

                                            <div class="d-flex align-items-start gap-2 flex-grow-1 min-w-0">
                                                <?php if (!empty($invoice->icon)): ?>
                                                    <img src="<?php echo htmlspecialchars($invoice->icon, ENT_QUOTES, 'UTF-8'); ?>"
                                                         alt="<?php echo htmlspecialchars($invoice->icon_alt ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                                         width="16" height="16"
                                                         class="ctr-item-icon flex-shrink-0 mt-1"
                                                         loading="lazy">
                                                <?php endif; ?>
                                                <a class="text-dark text-decoration-none fw-medium ctr-invoice-link" href="<?php echo htmlspecialchars($invoice->invdata, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">
                                                    <?php echo htmlspecialchars($invoice->reference, ENT_QUOTES, 'UTF-8'); ?>
                                                </a>
                                            </div>

                                            <a class="btn btn-sm btn-outline-secondary flex-shrink-0 text-nowrap" href="<?php echo htmlspecialchars($invoice->invdata, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">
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
            <?php endif; ?>

        </div>
    <?php endif; ?>
</div>