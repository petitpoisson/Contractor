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

use Joomla\CMS\Language\Text;

// Warning logic for dates
$warnDays = isset($config['warn_days']) ? (int) $config['warn_days'] : 30;
if ($warnDays <= 0) {
    $warnDays = 30; // Safety check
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
<div class="mod-contractor-client com-contractor-client-view uk-margin-top <?php echo htmlspecialchars($moduleClass, ENT_QUOTES, 'UTF-8'); ?>">
    <?php if ($is_guest): ?>
        <div class="uk-alert uk-border-rounded-1 uk-padding-small" uk-alert>
            <a href="<?php echo htmlspecialchars($login_url, ENT_QUOTES, 'UTF-8'); ?>" class="uk-button uk-button-default uk-border-rounded-1 uk-float-right uk-margin-small-top">
                <?php echo Text::_('JLOGIN'); ?>
            </a>
            <h4 class="uk-margin-remove uk-padding-small"><span uk-icon="icon: lock"></span> <?php echo Text::_('JGLOBAL_YOU_MUST_LOGIN_FIRST'); ?></h4>
        </div>
    <?php elseif ((!$hasContracts && !$hasInvoices) || (!$showContractsSw && !$showInvoicesSw)): ?>
        <div class="uk-alert-primary" uk-alert>
            <h3><span uk-icon="icon: info"></span> <?php echo Text::_('COM_CONTRACTOR_CLIENT_EMPTY_TITLE'); ?></h3>
            <p><?php echo Text::_('COM_CONTRACTOR_CLIENT_EMPTY_DESC'); ?></p>
        </div>
    <?php else: ?>
        
        <ul uk-accordion="multiple: true" class="uk-margin-medium-top">

            <?php if ($showContractsSw): ?>
                <?php foreach ($contracts as $contract):  
                        $dateCellClass = "";
                        $statusIcon = "";

                        if (!empty($contract->valid_thru) && $contract->valid_thru !== '0000-00-00 00:00:00') {
                            $validDate = new \DateTime($contract->valid_thru);
                            $validDate->setTime(0, 0, 0);
                            
                            $diff = $today->diff($validDate);
                            $daysLeft = (int) $diff->format('%R%a');

                            if ($daysLeft < 0) {
                                $dateCellClass = 'uk-label-danger ';
                                $statusIcon = '<span class="fas fa-circle-exclamation uk-text-danger uk-margin-xsmall-right" title="'.Text::_('COM_CONTRACTOR_CLIENT_EXPIRED').'"></span>';
                            } elseif ($daysLeft <= $warnDays) {
                                $dateCellClass = 'uk-label-warning ';
                                $statusIcon = '<span class="fas fa-triangle-exclamation uk-text-warning uk-margin-xsmall-right" title="'.Text::_('COM_CONTRACTOR_CLIENT_EXPSOON').'"></span>';
                            }
                        }
                ?>

                    <li class="uk-card uk-card-default uk-card-small uk-margin-small-bottom uk-border-rounded-0">
                        <a class="uk-accordion-title custom-uikit-contract-bg custom-uikit-padding uk-flex uk-flex-middle" href="#">
                            <span class="fas fa-chevron-right custom-uikit-chevron uk-margin-small-right"></span>
                            <span class="fas fa-file-contract uk-margin-small-right"></span>
                            
                            <span class="uk-text-uppercase uk-text-bold uk-width-expand"><?php echo htmlspecialchars($contract->name, ENT_QUOTES, 'UTF-8'); ?></span>
                            
                            <div class="uk-flex uk-flex-middle">
                                <?php echo $statusIcon; ?>
                                <span class="<?php echo $dateCellClass; ?>uk-label uk-margin-small-right uk-border-rounded-0">
                                    <?php echo Text::_('COM_CONTRACTOR_CLIENT_EXPIRES'); ?> 
                                    <?php echo \Joomla\CMS\Factory::getDate($contract->valid_thru)->format('d/m/Y'); ?>
                                </span>
                                <span class="uk-label uk-label-default uk-text-bold uk-border-rounded-0">
                                    <?php echo number_format($contract->total_amount / 100, 2, ',', ' '); ?> €
                                </span>
                            </div>
                        </a>
                        <div class="uk-accordion-content uk-margin-remove-top">
                            
                            <?php if (!empty($contract->lines)): ?>
                                <ul class="uk-list uk-list-divider uk-margin-remove-top uk-margin-remove-bottom">
                                    <?php foreach ($contract->lines as $line): ?>
                                    <li class="uk-flex uk-flex-between uk-flex-middle custom-uikit-padding-lines">
                                        <span class="uk-text-muted">
                                            <?php 
                                                $safeDesc = htmlspecialchars($line->description, ENT_QUOTES, 'UTF-8');
                                                echo str_replace(
                                                    ['&lt;small&gt;', '&lt;/small&gt;', '&lt;strong&gt;', '&lt;/strong&gt;', '&lt;em&gt;', '&lt;/em&gt;', '&lt;br&gt;', '&lt;br /&gt;'],
                                                    ['<small>', '</small>', '<strong>', '</strong>', '<em>', '</em>', '<br>', '<br />'],
                                                    $safeDesc
                                                ); 
                                            ?>
                                        </span>
                                        <span class="uk-text-bold uk-text-emphasis"><?php echo number_format($line->price / 100, 2, ',', ' '); ?> €</span> 
                                    </li>
                                <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <div class="custom-uikit-padding-lines">
                                    <p class="uk-text-muted uk-text-italic uk-margin-remove"><?php echo Text::_('COM_CONTRACTOR_CLIENT_NOTHING_DISPLAY'); ?></p>
                                </div>
                            <?php endif; ?>

                            <?php if ($showCtMsg == '1' && !empty($ctMsgText)): ?>
                                <div class="uk-flex uk-flex-top custom-uikit-padding-lines uk-background-muted" style="border-top: 1px solid #e5e5e5; padding-top: 15px !important; padding-bottom: 15px !important;">
                                    <span class="fas fa-comment-dots uk-text-muted uk-margin-small-right" style="margin-top: 3px;"></span>
                                    <div class="uirem uk-text-muted uk-text-small uk-width-expand">
                                        <?php echo $ctMsgText; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                        </div>
                    </li>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($showInvoicesSw): ?>
                <li class="uk-card uk-card-default uk-card-small uk-margin-small-bottom uk-border-rounded-0">
                    <a class="uk-accordion-title custom-uikit-invoice-bg custom-uikit-padding uk-flex uk-flex-middle" href="#">
                        <span class="fas fa-chevron-right custom-uikit-chevron uk-margin-small-right"></span>
                        <span class="fas fa-file-pdf uk-margin-small-right"></span>
                        <span class="uk-text-uppercase uk-text-bold uk-width-expand"><?php echo Text::_('COM_CONTRACTOR_CLIENT_INVOICES_TITLE'); ?></span>
                        <span class="uk-label uk-border-rounded-0"><?php echo count($invoices)." ".Text::_('COM_CONTRACTOR_CLIENT_INVOICES_TITLE'); ?></span>
                    </a>
                    <div class="uk-accordion-content uk-margin-remove-top">
                        <div class="custom-uikit-padding-lines">
                            <?php if ($hasInvoices): ?>

                                <ul class="uk-list uk-list-divider">
                                    <?php foreach ($invoices as $invoice): ?>
                                        <li class="uk-flex">
                                            <span class="uk-text-muted uk-margin-large-right"><?php echo htmlspecialchars($invoice->invoicedate, ENT_QUOTES, 'UTF-8'); ?></span>
                                            <a class="uk-link-reset" href="<?php echo htmlspecialchars($invoice->invdata, ENT_QUOTES, 'UTF-8'); ?>" target="_blank"><?php echo htmlspecialchars($invoice->reference, ENT_QUOTES, 'UTF-8'); ?> 
                                            <span class="uk-text-uppercase" style="font-size: 75%;">(<?php echo Text::_('COM_CONTRACTOR_CLIENT_DL'); ?>)</span></a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>

                            <?php else: ?>
                                <p class="uk-text-muted uk-text-italic uk-margin-remove"><?php echo Text::_('COM_CONTRACTOR_CLIENT_NO_INVOICES'); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </li>
            <?php endif; ?>

        </ul>
    <?php endif; ?>
</div>