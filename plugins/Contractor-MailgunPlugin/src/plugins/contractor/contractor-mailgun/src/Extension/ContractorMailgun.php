<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  Contractor.ContractorMailgun
 *
 * @copyright   (C) 2026 Xavier Spirlet - Petitpoisson. All rights reserved
 * @license     GNU/GPL 3 or later
 */

namespace XavierSpirlet\Plugin\Contractor\ContractorMailgun\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Event\Model\FormEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;
use Joomla\Utilities\ArrayHelper;
use XavierSpirlet\Component\Contractor\Administrator\Helper\ContractorHelper;

final class ContractorMailgun extends CMSPlugin implements SubscriberInterface
{
    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepareForm'              => 'onContentPrepareForm',
            'onContractorAfterSave'             => 'onContractorAfterSave',
            'onContractorAfterDelete'           => 'onContractorAfterDelete',
            'onContractorRenderServiceSettings' => 'onContractorRenderServiceSettings',
            'onContractorGetLines'              => 'onContractorGetLines',
            'onContractorClientGetContracts'    => 'onContractorClientGetContracts',
            'onAjaxContractorMailgun'           => 'onAjaxContractorMailgun',
        ];
    }

    public function onContentPrepareForm($event): void
    {
        if ($event instanceof FormEvent) {
            $form = $event->getForm();
        } else {
            $form = $event->getArgument('form') ?? $event->getArgument(1);
        }

        if (!$form instanceof Form || $form->getName() !== 'com_contractor.config') {
            return;
        }

        Form::addFormPath(\dirname(__DIR__, 2) . '/forms');
        $form->loadFile('config', false);

        $app = $this->getApplication();
        if ($app->isClient('administrator')) {
            $wa          = $app->getDocument()->getWebAssetManager();
            $txtChecking = json_encode(Text::_('PLG_CONTRACTOR_MG_VERIFYING'));
            $txtValid    = json_encode(Text::_('PLG_CONTRACTOR_MG_APIKEY_VALID'));
            $txtInvalid  = json_encode(Text::_('PLG_CONTRACTOR_MG_APIKEY_INVALID'));
            $txtUnreach  = json_encode(Text::_('PLG_CONTRACTOR_MG_API_UNREACHABLE'));

            $wa->addInlineScript(<<<JS
document.addEventListener('DOMContentLoaded', function () {
    const input = document.querySelector('input[name$="[mg_api_key]"], input[name="mg_api_key"]');
    if (!input) return;

    const container = input.closest('.input-group') || input;
    const feedback = document.createElement('div');
    feedback.className = 'form-text mt-1';
    container.insertAdjacentElement('afterend', feedback);

    const txtChecking = {$txtChecking};
    const txtValid    = {$txtValid};
    const txtInvalid  = {$txtInvalid};
    const txtUnreach  = {$txtUnreach};

    let lastCheckedValue = null;

    async function verifyApiKey(val) {
        const trimmed = val.trim();
        if (trimmed === '') {
            input.classList.remove('is-valid', 'is-invalid');
            feedback.textContent = '';
            lastCheckedValue = '';
            return;
        }

        if (trimmed === lastCheckedValue) {
            return;
        }
        lastCheckedValue = trimmed;

        feedback.innerHTML = '<span class="text-info">' + txtChecking + '</span>';

        const formData = new FormData();
        formData.append('action', 'verify_apikey');
        formData.append('api_key', trimmed);

        const token = Joomla.getOptions('csrf.token');
        if (token) formData.append(token, '1');

        try {
            const response = await fetch('index.php?option=com_ajax&plugin=ContractorMailgun&group=contractor&format=raw', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();

            if (data.status === 'valid') {
                input.classList.remove('is-invalid');
                input.classList.add('is-valid');
                feedback.innerHTML = '<span class="text-success">' + txtValid + '</span>';
            } else if (data.status === 'invalid') {
                input.classList.remove('is-valid');
                input.classList.add('is-invalid');
                feedback.innerHTML = '<span class="text-danger">' + txtInvalid + '</span>';
            } else {
                input.classList.remove('is-valid', 'is-invalid');
                feedback.innerHTML = '<span class="text-warning">' + txtUnreach + '</span>';
            }
        } catch (err) {
            input.classList.remove('is-valid', 'is-invalid');
            feedback.innerHTML = '<span class="text-warning">' + txtUnreach + '</span>';
        }
    }

    input.addEventListener('focus', function () {
        input.type = 'text';
    });

    input.addEventListener('blur', function () {
        input.type = 'password';
        verifyApiKey(input.value);
    });

    if (input.value.trim() !== '') {
        verifyApiKey(input.value);
    }
});
JS
            );
        }
    }

    public function onContractorAfterSave(Event $event): void
    {
        $context = $event->getArgument('context');
        if ($context !== 'com_contractor.contract') {
            return;
        }

        $item       = $event->getArgument('item');
        $contractId = (int) ($item->id ?? 0);

        if ($contractId <= 0) {
            return;
        }

        $app   = $this->getApplication();
        $jform = $app->getInput()->post->get('jform', [], 'raw');

        if (!is_array($jform) || empty($jform)) {
            return;
        }

        $mgEnabled = !empty($jform['mg_enabled']) ? 1 : 0;
        $mgDomain  = trim((string) ($jform['mg_domain'] ?? ''));

        // Ensure absolute precision by treating the input as a string and stripping invalid chars
        $mgCostRaw = str_replace(',', '.', (string) ($jform['mg_cost'] ?? '0.0000'));
        $mgCost    = preg_replace('/[^0-9.-]/', '', $mgCostRaw);
        if ($mgCost === '' || !is_numeric($mgCost)) {
            $mgCost = '0.0000';
        }

        // Preserve empty string as an explicit clear; strip HTML tags
        $mgNote = trim(strip_tags((string) ($jform['mg_note'] ?? '')));
        if (mb_strlen($mgNote) > 500) {
            $mgNote = mb_substr($mgNote, 0, 500);
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $query = $db->getQuery(true)
            ->select($db->quoteName('contract_id'))
            ->from($db->quoteName('#__ctr_contract_mailgun'))
            ->where($db->quoteName('contract_id') . ' = ' . $contractId);
        $exists = $db->setQuery($query)->loadResult();

        $obj = new \stdClass();
        $obj->contract_id = $contractId;
        $obj->mg_enabled  = $mgEnabled;
        $obj->mg_domain   = $mgDomain;
        $obj->mg_cost     = (string) $mgCost; // Strictly passed as string to preserve DECIMAL(10,4)
        $obj->mg_note     = $mgNote;

        if ($exists) {
            $db->updateObject('#__ctr_contract_mailgun', $obj, 'contract_id');
        } else {
            $db->insertObject('#__ctr_contract_mailgun', $obj, 'contract_id');
        }

        $this->clearMailgunCache();
    }

    public function onContractorAfterDelete(Event $event): void
    {
        $context = $event->getArgument('context');
        if ($context !== 'com_contractor.contract') {
            return;
        }

        $contractId = (int) $event->getArgument('id', 0);

        if ($contractId > 0) {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__ctr_contract_mailgun'))
                ->where($db->quoteName('contract_id') . ' = ' . $contractId);
            $db->setQuery($query)->execute();

            $this->clearMailgunCache();
        }
    }

    public function onContractorRenderServiceSettings(Event $event): void
    {
        $contractId = (int) $event->getArgument('contractId', 0);
        $html       = $event->getArgument('html', []);

        $config      = ContractorHelper::getConfig();
        $defaultCost = (string) ($config['mg_default_cost'] ?? '0.0000');
        $currency    = htmlspecialchars((string) ($config['currency'] ?? '€'), ENT_QUOTES, 'UTF-8');

        $mgEnabled = 0;
        $mgDomain  = '';
        $mgCost    = $defaultCost;
        $mgNote    = Text::_('PLG_CONTRACTOR_MG_DEFAULT_NOTE');

        if ($contractId > 0) {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__ctr_contract_mailgun'))
                ->where($db->quoteName('contract_id') . ' = ' . $contractId);
            $contractData = $db->setQuery($query)->loadObject();

            if ($contractData) {
                $mgEnabled = (int) $contractData->mg_enabled;
                $mgDomain  = htmlspecialchars((string) $contractData->mg_domain, ENT_QUOTES, 'UTF-8');
                $mgCost    = htmlspecialchars((string) $contractData->mg_cost, ENT_QUOTES, 'UTF-8');
                if ($contractData->mg_note !== null) {
                    $mgNote = (string) $contractData->mg_note;
                }
            }
        }

        $mgNoteEsc = htmlspecialchars($mgNote, ENT_QUOTES, 'UTF-8');
        $checked   = $mgEnabled ? 'checked' : '';

        $txtAutoLine        = json_encode(Text::_('PLG_CONTRACTOR_MG_AUTO_LINE'));
        $txtChecking        = json_encode(Text::_('PLG_CONTRACTOR_MG_VERIFYING'));
        $txtKeyValid        = json_encode(Text::_('PLG_CONTRACTOR_MG_APIKEY_VALID'));
        $txtKeyMissing      = json_encode(Text::_('PLG_CONTRACTOR_MG_APIKEY_MISSING'));
        $txtKeyInvalid      = json_encode(Text::_('PLG_CONTRACTOR_MG_APIKEY_INVALID'));
        $txtDomainValid     = json_encode(Text::_('PLG_CONTRACTOR_MG_DOMAIN_VALID'));
        $txtDomainNotFound  = json_encode(Text::_('PLG_CONTRACTOR_MG_DOMAIN_NOT_FOUND'));
        $txtUnreachable     = json_encode(Text::_('PLG_CONTRACTOR_MG_API_UNREACHABLE'));

        $ui = '
        <div class="card border-2 border-primary shadow-sm mt-4 mb-3" id="mgServiceSettingsCard">
            <div class="card-header bg-primary text-white fw-bold py-2 px-3">
                <span class="icon-envelope me-1" aria-hidden="true"></span> ' . Text::_('PLG_CONTRACTOR_MG_ZONE_TITLE') . '
            </div>
            <div class="card-body bg-light p-3">
                <div id="mgValidationAlert" class="mb-2"></div>
                <div class="row g-3 align-items-center">
                    <div class="col-md-3">
                        <div class="form-check form-switch fs-5 mb-0">
                            <input type="hidden" name="jform[mg_enabled]" value="0">
                            <input class="form-check-input" type="checkbox" id="jform_mg_enabled" name="jform[mg_enabled]" value="1" ' . $checked . '>
                            <label class="form-check-label ms-2" for="jform_mg_enabled">' . Text::_('PLG_CONTRACTOR_MG_ENABLE') . '</label>
                        </div>
                    </div>
                    <div class="col-md-5">
                        <div class="d-flex align-items-center gap-2">
                            <label id="jform_mg_domain-lbl" for="jform_mg_domain" class="mb-0 text-nowrap">' . Text::_('PLG_CONTRACTOR_MG_DOMAIN') . '</label>
                            <input type="text" class="form-control" id="jform_mg_domain" name="jform[mg_domain]" value="' . $mgDomain . '" placeholder="www.example.com" autocomplete="off">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="d-flex align-items-center gap-2">
                            <label id="jform_mg_cost-lbl" for="jform_mg_cost" class="mb-0 text-nowrap">' . Text::_('PLG_CONTRACTOR_MG_COST') . ' (' . $currency . ')</label>
                            <input type="number" step="0.0001" class="form-control text-end" id="jform_mg_cost" name="jform[mg_cost]" value="' . $mgCost . '">
                        </div>
                    </div>
                </div>
                <div class="row mt-3">
                    <div class="col-12">
                        <label id="jform_mg_note-lbl" for="jform_mg_note" class="form-label form-label-sm mb-1">' . Text::_('PLG_CONTRACTOR_MG_NOTE_LBL') . '</label>
                        <input type="text" class="form-control form-control-sm" id="jform_mg_note" name="jform[mg_note]" value="' . $mgNoteEsc . '" maxlength="500">
                    </div>
                </div>
            </div>
        </div>
        ';

        $ui .= <<<HTML
        <script>
        document.addEventListener("DOMContentLoaded", function() {
            const txtAutoLine       = {$txtAutoLine};
            const txtChecking       = {$txtChecking};
            const txtKeyValid       = {$txtKeyValid};
            const txtKeyMissing     = {$txtKeyMissing};
            const txtKeyInvalid     = {$txtKeyInvalid};
            const txtDomainValid    = {$txtDomainValid};
            const txtDomainNotFound = {$txtDomainNotFound};
            const txtUnreachable    = {$txtUnreachable};

            // 1. Live Mailgun API key & domain validation on toggle or domain change
            const enabledInput = document.getElementById("jform_mg_enabled");
            const domainInput  = document.getElementById("jform_mg_domain");
            const alertBox     = document.getElementById("mgValidationAlert");

            function renderAlert(type, message) {
                if (!alertBox) return;
                if (!message) {
                    alertBox.innerHTML = "";
                    return;
                }
                alertBox.innerHTML = '<div class="alert alert-' + type + ' py-2 px-3 mb-2" role="alert">' + message + '</div>';
            }

            async function validateMailgunSettings() {
                if (!enabledInput || !domainInput) return;

                // Clear any previous error alert
                renderAlert("", "");

                if (!enabledInput.checked) {
                    domainInput.classList.remove("is-valid", "is-invalid");
                    return;
                }

                const domain = domainInput.value.trim();

                const formData = new FormData();
                formData.append("action", "verify_domain");
                formData.append("domain", domain);

                const token = Joomla.getOptions("csrf.token");
                if (token) formData.append(token, "1");

                try {
                    const response = await fetch("index.php?option=com_ajax&plugin=ContractorMailgun&group=contractor&format=raw", {
                        method: "POST",
                        body: formData
                    });
                    const data = await response.json();

                    if (data.status === "missing_key") {
                        domainInput.classList.remove("is-valid", "is-invalid");
                        renderAlert("danger", txtKeyMissing);
                    } else if (data.status === "invalid_key") {
                        domainInput.classList.remove("is-valid", "is-invalid");
                        renderAlert("danger", txtKeyInvalid);
                    } else if (data.status === "domain_not_found") {
                        domainInput.classList.remove("is-valid");
                        domainInput.classList.add("is-invalid");
                        renderAlert("warning", txtDomainNotFound);
                    } else if (data.status === "domain_valid") {
                        domainInput.classList.remove("is-invalid");
                        domainInput.classList.add("is-valid");
                    } else if (data.status === "key_valid") {
                        domainInput.classList.remove("is-valid", "is-invalid");
                    } else {
                        domainInput.classList.remove("is-valid", "is-invalid");
                        renderAlert("warning", txtUnreachable);
                    }
                } catch (err) {
                    domainInput.classList.remove("is-valid", "is-invalid");
                    renderAlert("warning", txtUnreachable);
                }
            }

            if (enabledInput && domainInput) {
                enabledInput.addEventListener("change", validateMailgunSettings);
                domainInput.addEventListener("change", function() {
                    if (enabledInput.checked) {
                        validateMailgunSettings();
                    }
                });
            }

            // 2. Override native renderLines JS (safe on new contract where lines table may not exist)
            if (typeof window.originalRenderLines === "undefined" && typeof window.renderLines === "function") {
                window.originalRenderLines = window.renderLines;

                window.renderLines = function(lines, focusAfterLoad = false) {
                    const tbody = document.getElementById("lines-table-body");
                    if (!tbody) return;

                    let html = "";
                    let totalCents = 0;

                    if (lines.length === 0) {
                        const emptyLabel = typeof tNoLines !== "undefined" ? tNoLines : "";
                        html = "<tr><td colspan='3' class='text-center text-muted'>" + emptyLabel + "</td></tr>";
                    } else {
                        lines.forEach(line => {
                            const priceCents = parseInt(line.price, 10) || 0;
                            totalCents += priceCents;
                            const priceEuros = (priceCents / 100).toFixed(2);

                            const isVirtual = line.is_virtual || false;
                            const rowClass  = isVirtual ? "table-info" : "";

                            const actions = isVirtual
                                ? `<span class="badge bg-secondary p-2">` + txtAutoLine + `</span>`
                                : `
                                <button type="button" class="btn btn-sm btn-primary" onclick="editLine(\${line.id}, '\${line.description.replace(/'/g, "\\\\'")}', \${priceEuros})" title="Edit"><span class="icon-edit"></span></button>
                                <button type="button" class="btn btn-sm btn-danger" onclick="deleteLine(\${line.id})" title="Delete"><span class="icon-trash"></span></button>
                                `;

                            html += `
                                <tr class="\${rowClass}">
                                    <td class="align-middle">\${line.description}</td>
                                    <td class="align-middle text-end fw-bold">\${priceEuros}</td>
                                    <td class="text-end">\${actions}</td>
                                </tr>
                            `;
                        });
                    }

                    tbody.innerHTML = html;

                    const costDisplay = document.getElementById("total-cost-display");
                    if (costDisplay) {
                        const currMatch = costDisplay.innerHTML.match(/^(.+?) total/);
                        const curr = currMatch ? currMatch[1].trim() : "€";
                        costDisplay.innerHTML = `\${curr} total \${(totalCents / 100).toFixed(2)}`;
                    }

                    if (typeof window.resetLineForm === "function") {
                        window.resetLineForm(focusAfterLoad);
                    }
                };
            }
        });
        </script>
HTML;

        $html[] = $ui;
        $event->setArgument('html', $html);
    }

    public function onContractorGetLines(Event $event): void
    {
        $contractId = (int) $event->getArgument('contractId', 0);
        if ($contractId <= 0) {
            return;
        }

        $lines = $event->getArgument('lines', []);

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.valid_thru', 'mg.mg_enabled', 'mg.mg_domain', 'mg.mg_cost', 'mg.mg_note']))
            ->from($db->quoteName('#__ctr_contract', 'a'))
            ->join('LEFT', $db->quoteName('#__ctr_contract_mailgun', 'mg') . ' ON ' . $db->quoteName('mg.contract_id') . ' = ' . $db->quoteName('a.id'))
            ->where($db->quoteName('a.id') . ' = ' . $contractId);
        $contract = $db->setQuery($query)->loadObject();

        if (!$contract || empty($contract->mg_enabled) || empty($contract->mg_domain)) {
            return;
        }

        $config = ContractorHelper::getConfig();
        $apiKey = trim((string) ($config['mg_api_key'] ?? ''));
        if ($apiKey === '') {
            return;
        }

        $vLine = $this->generateVirtualLine($contractId, clone $contract, $apiKey, false);
        if ($vLine) {
            $lines[] = $vLine;
            $event->setArgument('lines', $lines);
        }
    }

    public function onContractorClientGetContracts(Event $event): void
    {
        $contracts = $event->getArgument('contracts', []);
        if (empty($contracts)) {
            return;
        }

        $config = ContractorHelper::getConfig();
        $apiKey = trim((string) ($config['mg_api_key'] ?? ''));
        if ($apiKey === '') {
            return;
        }

        $db          = Factory::getContainer()->get(DatabaseInterface::class);
        $contractIds = ArrayHelper::toInteger(array_column($contracts, 'id'));
        $contractIds = array_filter($contractIds, static fn ($id) => $id > 0);

        if (empty($contractIds)) {
            return;
        }

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__ctr_contract_mailgun'))
            ->where($db->quoteName('contract_id') . ' IN (' . implode(',', $contractIds) . ')')
            ->where($db->quoteName('mg_enabled') . ' = 1');
        $mgConfigs = $db->setQuery($query)->loadObjectList('contract_id');

        if (empty($mgConfigs)) {
            return;
        }

        foreach ($contracts as &$contract) {
            if (isset($mgConfigs[$contract->id]) && !empty($mgConfigs[$contract->id]->mg_domain)) {
                $mgConfig             = clone $mgConfigs[$contract->id];
                $mgConfig->valid_thru = $contract->valid_thru;

                $vLine = $this->generateVirtualLine((int) $contract->id, $mgConfig, $apiKey, true);

                if ($vLine) {
                    $contract->lines[]       = $vLine;
                    $contract->total_amount += $vLine->price;
                }
            }
        }
        unset($contract);

        $event->setArgument('contracts', $contracts);
    }

    /**
     * AJAX endpoint for validating Mailgun API key and tracked domain (authenticated administrators only)
     */
    public function onAjaxContractorMailgun(Event $event): void
    {
        $app = $this->getApplication();
        header('Content-Type: application/json; charset=utf-8');

        $user = $app->getIdentity();
        if ($user->guest) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
            $app->close();
        }

        $canManage = $user->authorise('core.admin', 'com_contractor')
            || $user->authorise('core.manage', 'com_contractor');

        if (!Session::checkToken('request') || !$canManage) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
            $app->close();
        }

        $action = $app->getInput()->getCmd('action', '');

        if ($action === 'verify_apikey') {
            $apiKey = trim($app->getInput()->post->getString('api_key', ''));
            if ($apiKey === '') {
                echo json_encode(['status' => 'invalid']);
                $app->close();
            }

            echo json_encode(['status' => $this->checkApiKeyStatus($apiKey)]);
            $app->close();
        }

        if ($action === 'verify_domain') {
            $config = ContractorHelper::getConfig();
            $apiKey = trim((string) ($config['mg_api_key'] ?? ''));

            if ($apiKey === '') {
                echo json_encode(['status' => 'missing_key']);
                $app->close();
            }

            $domain = trim($app->getInput()->post->getString('domain', ''));
            echo json_encode(['status' => $this->checkDomainStatus($apiKey, $domain)]);
            $app->close();
        }

        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
        $app->close();
    }

    /**
     * Returns a dedicated Joomla output cache controller for Mailgun API calls
     */
    private function getMailgunCache(int $lifetimeMinutes = 30)
    {
        return Factory::getContainer()
            ->get(CacheControllerFactoryInterface::class)
            ->createCacheController('output', [
                'defaultgroup' => 'plg_contractor_mailgun',
                'caching'      => true,
                'lifetime'     => $lifetimeMinutes,
            ]);
    }

    /**
     * Clears the plugin's dedicated cache group
     */
    private function clearMailgunCache(): void
    {
        try {
            $this->getMailgunCache()->clean('plg_contractor_mailgun');
        } catch (\Throwable $e) {
            // Fail silently
        }
    }

    /**
     * Checks whether the Mailgun API key is valid (cached per key hash)
     *
     * @return string 'valid' | 'invalid' | 'error'
     */
    private function checkApiKeyStatus(string $apiKey): string
    {
        $cache    = $this->getMailgunCache(60);
        $cacheKey = 'apikey_status_' . md5($apiKey);
        $cached   = $cache->get($cacheKey);

        if ($cached === 'valid' || $cached === 'invalid') {
            return $cached;
        }

        try {
            $http     = HttpFactory::getHttp();
            $headers  = ['Authorization' => 'Basic ' . base64_encode('api:' . $apiKey)];
            $response = $http->get('https://api.eu.mailgun.net/v3/domains?limit=1', $headers, 10);

            if ($response->code === 200) {
                $cache->store('valid', $cacheKey);
                return 'valid';
            }

            if ($response->code === 401 || $response->code === 403) {
                $cache->store('invalid', $cacheKey);
                return 'invalid';
            }
        } catch (\Throwable $e) {
            // Do not cache transient network failures
        }

        return 'error';
    }

    /**
     * Checks API key validity and, if a domain is provided, whether it exists in Mailgun
     *
     * @return string 'key_valid' | 'domain_valid' | 'domain_not_found' | 'invalid_key' | 'error'
     */
    private function checkDomainStatus(string $apiKey, string $domain): string
    {
        if ($domain === '') {
            $keyStatus = $this->checkApiKeyStatus($apiKey);
            if ($keyStatus === 'valid') {
                return 'key_valid';
            }
            return $keyStatus === 'invalid' ? 'invalid_key' : 'error';
        }

        $cache    = $this->getMailgunCache(30);
        $cacheKey = 'domain_status_' . md5($apiKey . '|' . strtolower($domain));
        $cached   = $cache->get($cacheKey);

        if (in_array($cached, ['domain_valid', 'domain_not_found', 'invalid_key'], true)) {
            return $cached;
        }

        try {
            $http     = HttpFactory::getHttp();
            $headers  = ['Authorization' => 'Basic ' . base64_encode('api:' . $apiKey)];
            $url      = 'https://api.eu.mailgun.net/v3/domains/' . rawurlencode($domain);
            $response = $http->get($url, $headers, 10);

            if ($response->code === 200) {
                $cache->store('domain_valid', $cacheKey);
                return 'domain_valid';
            }

            if ($response->code === 401 || $response->code === 403) {
                $cache->store('invalid_key', $cacheKey);
                return 'invalid_key';
            }

            if ($response->code === 404) {
                $cache->store('domain_not_found', $cacheKey);
                return 'domain_not_found';
            }
        } catch (\Throwable $e) {
            // Do not cache transient network failures
        }

        return 'error';
    }

    /**
     * Helper for Mailgun stats retrieval and virtual line construction (with caching)
     */
    private function generateVirtualLine(int $contractId, object $contractConfig, string $apiKey, bool $includeNote = false): ?\stdClass
    {
        $app = $this->getApplication();

        // Prevent unauthenticated requests from triggering outbound Mailgun API calls
        if ($app->getIdentity()->guest) {
            return null;
        }

        if (empty($contractConfig->valid_thru) || str_starts_with((string) $contractConfig->valid_thru, '0000-00-00')) {
            return null;
        }

        try {
            $validThru = new \DateTime((string) $contractConfig->valid_thru);
            $validThru->modify('first day of this month')->modify('-1 day');
            $validThru->setTime(23, 59, 59);
            $endTime = $validThru->getTimestamp();

            $startObj = clone $validThru;
            $startObj->modify('-1 year');
            $startObj->setTime(0, 0, 0);
            $startTime = $startObj->getTimestamp();
        } catch (\Throwable $e) {
            return null;
        }

        $domain   = trim((string) $contractConfig->mg_domain);
        $cache    = $this->getMailgunCache(30);
        $cacheKey = 'stats_' . $contractId . '_' . md5($domain . '|' . $startTime . '|' . $endTime);
        $cached   = $cache->get($cacheKey);

        $totalAccepted = null;
        if ($cached !== false && is_numeric($cached)) {
            $totalAccepted = (int) $cached;
        }

        if ($totalAccepted === null) {
            $endDateString   = date('r', $endTime);
            $startDateString = date('r', $startTime);
            $url             = 'https://api.eu.mailgun.net/v3/' . rawurlencode($domain)
                . '/stats/total?event=accepted&resolution=month&start=' . rawurlencode($startDateString)
                . '&end=' . rawurlencode($endDateString);

            $totalAccepted = 0;

            try {
                $http     = HttpFactory::getHttp();
                $headers  = ['Authorization' => 'Basic ' . base64_encode('api:' . $apiKey)];
                $response = $http->get($url, $headers, 10);

                if ($response->code === 200) {
                    $data = json_decode($response->body, true);
                    if (isset($data['stats']) && \is_array($data['stats'])) {
                        foreach ($data['stats'] as $stat) {
                            if (isset($stat['accepted']['total'])) {
                                $totalAccepted += (int) $stat['accepted']['total'];
                            }
                        }
                    }
                    $cache->store((string) $totalAccepted, $cacheKey);
                }
            } catch (\Throwable $e) {
                // Fail silently and do not cache transient errors
            }
        }

        $costPerEmail = (string) $contractConfig->mg_cost;
        $totalCents   = (int) round($totalAccepted * (float) $costPerEmail * 100);

        $langTag = $app->getLanguage()->getTag();

        $dateFormatter = new \IntlDateFormatter($langTag, \IntlDateFormatter::SHORT, \IntlDateFormatter::NONE);
        $strStart      = $dateFormatter->format($startTime);
        $strEnd        = $dateFormatter->format($endTime);

        $numFormatter      = new \NumberFormatter($langTag, \NumberFormatter::DECIMAL);
        $formattedAccepted = $numFormatter->format($totalAccepted);

        $description = Text::sprintf('PLG_CONTRACTOR_MG_VLINE_DESC', $formattedAccepted, $strStart, $strEnd);

        if ($includeNote) {
            $noteText = isset($contractConfig->mg_note) && $contractConfig->mg_note !== null
                ? trim((string) $contractConfig->mg_note)
                : Text::_('PLG_CONTRACTOR_MG_DEFAULT_NOTE');

            if ($noteText !== '') {
                $description .= '<br><small><em>⚠ ' . $noteText . '</em></small>';
            }
        }

        $vLine = new \stdClass();
        $vLine->id          = 'mg_' . $contractId;
        $vLine->contract_id = $contractId;
        $vLine->description = $description;
        $vLine->price       = $totalCents;
        $vLine->is_virtual  = true;

        $vLine->icon     = Uri::root(true) . '/media/plg_contractor_contractor-mailgun/images/mailgun-icon.svg';
        $vLine->icon_alt = 'Mailgun';
        return $vLine;
    }
}