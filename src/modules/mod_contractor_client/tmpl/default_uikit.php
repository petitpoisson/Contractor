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
<div class="mod-contractor-client com-contractor-client-view uk-margin-top <?php echo htmlspecialchars($moduleClass, ENT_QUOTES, 'UTF-8'); ?>">
    <?php if ($is_guest): ?>
        <div class="uk-alert uk-border-rounded uk-padding-small uk-flex uk-flex-middle uk-flex-between" uk-alert>
            <p class="uk-margin-remove">
                <span uk-icon="icon: lock" class="uk-margin-small-right"></span>
                <?php echo Text::_('JGLOBAL_YOU_MUST_LOGIN_FIRST'); ?>
            </p>
            <a href="<?php echo htmlspecialchars($login_url, ENT_QUOTES, 'UTF-8'); ?>" class="uk-button uk-button-default uk-button-small uk-border-rounded uk-flex-none">
                <?php echo Text::_('JLOGIN'); ?>
            </a>
        </div>
    <?php elseif ((!$hasContracts && !$hasInvoices) || (!$showContractsSw && !$showInvoicesSw)): ?>
        <div class="uk-alert-primary uk-border-rounded" uk-alert>
            <h3><span uk-icon="icon: info"></span> <?php echo Text::_('COM_CONTRACTOR_CLIENT_EMPTY_TITLE'); ?></h3>
            <p><?php echo Text::_('COM_CONTRACTOR_CLIENT_EMPTY_DESC'); ?></p>
        </div>
    <?php else: ?>

        <ul uk-accordion="multiple: true" class="uk-margin-medium-top">

            <?php if ($showContractsSw): ?>
                <?php foreach ($contracts as $contract):
                    $dateCellClass = '';
                    $statusIcon    = '';

                    if (!empty($contract->valid_thru) && $contract->valid_thru !== '0000-00-00 00:00:00') {
                        $validDate = new \DateTime($contract->valid_thru);
                        $validDate->setTime(0, 0, 0);

                        $daysLeft = (int) $today->diff($validDate)->format('%R%a');

                        if ($daysLeft < 0) {
                            $dateCellClass = 'uk-label-danger ';
                            $statusIcon    = '<span class="fas fa-circle-exclamation uk-text-danger uk-margin-small-right" title="' . htmlspecialchars(Text::_('COM_CONTRACTOR_CLIENT_EXPIRED'), ENT_QUOTES, 'UTF-8') . '" aria-hidden="true"></span>';
                        } elseif ($daysLeft <= $warnDays) {
                            $dateCellClass = 'uk-label-warning ';
                            $statusIcon    = '<span class="fas fa-triangle-exclamation uk-text-warning uk-margin-small-right" title="' . htmlspecialchars(Text::_('COM_CONTRACTOR_CLIENT_EXPSOON'), ENT_QUOTES, 'UTF-8') . '" aria-hidden="true"></span>';
                        }
                    }
                ?>

                    <li class="uk-card uk-card-default uk-card-small uk-margin-bottom uk-border-rounded uk-overflow-hidden ctr-card ctr-card-contract">
                        <a class="uk-accordion-title custom-uikit-contract-bg custom-uikit-padding uk-flex uk-flex-middle" href="#">
                            <span class="fas fa-chevron-right custom-uikit-chevron uk-margin-small-right" aria-hidden="true"></span>
                            <span class="fas fa-file-contract uk-margin-small-right" aria-hidden="true"></span>

                            <span class="uk-text-bold uk-width-expand uk-margin-small-right"><?php echo htmlspecialchars($contract->name, ENT_QUOTES, 'UTF-8'); ?></span>

                            <div class="uk-flex uk-flex-middle uk-flex-nowrap">
                                <?php echo $statusIcon; ?>
                                <span class="<?php echo $dateCellClass; ?>uk-label uk-margin-small-right uk-border-rounded ctr-tabular">
                                    <?php echo Text::_('COM_CONTRACTOR_CLIENT_EXPIRES'); ?>
                                    <?php echo Factory::getDate($contract->valid_thru)->format('d/m/Y'); ?>
                                </span>
                                <span class="uk-label uk-background-secondary uk-light uk-text-bold uk-border-rounded ctr-tabular">
                                    <?php echo number_format($contract->total_amount / 100, 2, ',', ' '); ?> €
                                </span>
                            </div>
                        </a>

                        <div class="uk-accordion-content uk-margin-remove-top">
                            <?php if (!empty($contract->lines)): ?>
                                <ul class="uk-list uk-list-divider uk-margin-remove ctr-striped-list">
                                    <?php foreach ($contract->lines as $line): ?>
                                        <li class="uk-flex uk-flex-between uk-flex-top custom-uikit-padding-lines">
                                            <div class="uk-flex uk-flex-top uk-width-expand uk-margin-small-right">
                                                <?php if (!empty($line->icon)): ?>
                                                    <img src="<?php echo htmlspecialchars($line->icon, ENT_QUOTES, 'UTF-8'); ?>"
                                                         alt="<?php echo htmlspecialchars($line->icon_alt ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                                         width="16" height="16"
                                                         class="ctr-item-icon uk-flex-none uk-margin-small-right"
                                                         style="margin-top: 3px;"
                                                         loading="lazy">
                                                <?php endif; ?>
                                                <span>
                                                    <?php
                                                        $safeDesc = htmlspecialchars($line->description, ENT_QUOTES, 'UTF-8');
                                                        echo str_replace(
                                                            ['&lt;small&gt;', '&lt;/small&gt;', '&lt;strong&gt;', '&lt;/strong&gt;', '&lt;em&gt;', '&lt;/em&gt;', '&lt;br&gt;', '&lt;br /&gt;'],
                                                            ['<small class="uk-text-muted">', '</small>', '<strong>', '</strong>', '<em>', '</em>', '<br>', '<br />'],
                                                            $safeDesc
                                                        );
                                                    ?>
                                                </span>
                                            </div>
                                            <span class="uk-text-bold uk-text-emphasis uk-text-nowrap ctr-tabular">
                                                <?php echo number_format($line->price / 100, 2, ',', ' '); ?> €
                                            </span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <div class="custom-uikit-padding-lines">
                                    <p class="uk-text-muted uk-text-italic uk-margin-remove"><?php echo Text::_('COM_CONTRACTOR_CLIENT_NOTHING_DISPLAY'); ?></p>
                                </div>
                            <?php endif; ?>

                            <?php if ($showCtMsg == '1' && !empty($ctMsgText)): ?>
                                <div class="uk-flex uk-flex-top custom-uikit-padding-lines uk-background-muted" style="border-top: 1px solid #e5e5e5;">
                                    <span class="fas fa-circle-info uk-text-muted uk-margin-small-right" style="margin-top: 3px;" aria-hidden="true"></span>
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
                <li class="uk-card uk-card-default uk-card-small uk-margin-bottom uk-border-rounded uk-overflow-hidden <?php echo $showContractsSw ? 'uk-margin-medium-top ' : ''; ?>ctr-card ctr-card-invoice">
                    <a class="uk-accordion-title custom-uikit-invoice-bg custom-uikit-padding uk-flex uk-flex-middle" href="#">
                        <span class="fas fa-chevron-right custom-uikit-chevron uk-margin-small-right" aria-hidden="true"></span>
                        <span class="fas fa-file-pdf uk-margin-small-right" aria-hidden="true"></span>
                        <span class="uk-text-bold uk-width-expand"><?php echo Text::_('COM_CONTRACTOR_CLIENT_INVOICES_TITLE'); ?></span>
                        <span class="uk-label uk-background-secondary uk-light uk-border-rounded">
                            <?php echo count($invoices) . ' ' . Text::_('COM_CONTRACTOR_CLIENT_INVOICES_TITLE'); ?>
                        </span>
                    </a>

                    <div class="uk-accordion-content uk-margin-remove-top">
                        <?php if ($hasInvoices): ?>
                            <ul class="uk-list uk-list-divider uk-margin-remove ctr-striped-list">
                                <?php foreach ($invoices as $invoice): ?>
                                    <li class="uk-flex uk-flex-middle custom-uikit-padding-lines">
                                        <span class="uk-text-muted uk-text-small uk-flex-none uk-margin-medium-right ctr-tabular ctr-invoice-date">
                                            <?php echo htmlspecialchars($invoice->invoicedate, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>

                                        <div class="uk-flex uk-flex-top uk-width-expand uk-margin-small-right">
                                            <?php if (!empty($invoice->icon)): ?>
                                                <img src="<?php echo htmlspecialchars($invoice->icon, ENT_QUOTES, 'UTF-8'); ?>"
                                                     alt="<?php echo htmlspecialchars($invoice->icon_alt ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                                     width="16" height="16"
                                                     class="ctr-item-icon uk-flex-none uk-margin-small-right"
                                                     style="margin-top: 3px;"
                                                     loading="lazy">
                                            <?php endif; ?>
                                            <a class="uk-link-reset ctr-invoice-link" href="<?php echo htmlspecialchars($invoice->invdata, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">
                                                <?php echo htmlspecialchars($invoice->reference, ENT_QUOTES, 'UTF-8'); ?>
                                            </a>
                                        </div>

                                        <a class="uk-button uk-button-default uk-button-small uk-border-rounded uk-flex-none uk-text-nowrap" href="<?php echo htmlspecialchars($invoice->invdata, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">
                                            <span class="fas fa-download uk-margin-xsmall-right" aria-hidden="true"></span>
                                            <span class="uk-visible@s"><?php echo Text::_('COM_CONTRACTOR_CLIENT_DL'); ?></span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <div class="custom-uikit-padding-lines">
                                <p class="uk-text-muted uk-text-italic uk-margin-remove"><?php echo Text::_('COM_CONTRACTOR_CLIENT_NO_INVOICES'); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endif; ?>

        </ul>
    <?php endif; ?>
</div>