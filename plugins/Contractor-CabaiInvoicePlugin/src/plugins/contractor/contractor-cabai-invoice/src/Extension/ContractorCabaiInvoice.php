<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  Contractor.ContractorCabaiInvoice
 *
 * @copyright   (C) 2026 Xavier Spirlet - Petitpoisson. All rights reserved
 * @license     GNU/GPL 3 or later
 */

namespace XavierSpirlet\Plugin\Contractor\ContractorCabaiInvoice\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use Joomla\CMS\Event\Model\FormEvent;
use Joomla\Event\Event;
use Joomla\CMS\Factory;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use XavierSpirlet\Component\Contractor\Administrator\Helper\ContractorHelper;

final class ContractorCabaiInvoice extends CMSPlugin implements SubscriberInterface
{
    protected $autoloadLanguage = true;

    /**
     * Subscribes to necessary events
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepareForm'             => 'onContentPrepareForm',
            'onContentAfterSave'               => 'onContentAfterSave',
            'onContractorRenderInvoiceInputs'  => 'onContractorRenderInvoiceInputs',
            'onContractorRenderInvoicesFooter' => 'onContractorRenderInvoicesFooter',
            'onAjaxContractorCabaiInvoice'     => 'onAjaxContractorCabaiInvoice',
            'onContractorClientGetInvoices'    => 'onContractorClientGetInvoices',
            'onContentAfterDelete'             => 'onContentAfterDelete',
        ];
    }

    /**
     * Injects plugin fields in config
     */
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

        // Inject the Cabai API key field only if another plugin has not already done so
        if (!$form->getField('cabai_api_key')) {
            Form::addFormPath(\dirname(__DIR__, 2) . '/forms');
            $form->loadFile('config', false);

            $app = $this->getApplication();
            if ($app->isClient('administrator')) {
                $wa = $app->getDocument()->getWebAssetManager();
                $txtChecking = json_encode(Text::_('PLG_CONTRACTOR_CCI_VERIFYING'));
                $txtValid    = json_encode(Text::_('PLG_CONTRACTOR_CCI_APIKEY_VALID'));
                $txtInvalid  = json_encode(Text::_('PLG_CONTRACTOR_CCI_ERR_INVALID_APIKEY_BACKEND'));
                $txtUnreach  = json_encode(Text::_('PLG_CONTRACTOR_CCI_WARN_API_UNREACHABLE'));

                $wa->addInlineScript(<<<JS
document.addEventListener('DOMContentLoaded', function () {
    const input = document.querySelector('input[name$="[cabai_api_key]"], input[name="cabai_api_key"]');
    if (!input) return;

    // Create feedback container right after the input group (or input)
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
            const response = await fetch('index.php?option=com_ajax&plugin=ContractorCabaiInvoice&group=contractor&format=raw', {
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

    // Reveal key in plain text on focus
    input.addEventListener('focus', function () {
        input.type = 'text';
    });

    // Mask key again on blur and validate it
    input.addEventListener('blur', function () {
        input.type = 'password';
        verifyApiKey(input.value);
    });

    // Verify existing saved key on page load (uses server-side cache)
    if (input.value.trim() !== '') {
        verifyApiKey(input.value);
    }
});
JS
                );
            }
        }
    }

    /**
     * Injects Cabai invoice form and dynamically builds the com_ajax URL
     */
    public function onContractorRenderInvoiceInputs(Event $event): void
    {
        $html = $event->getArgument('html', []);
        
        $html[] = '
        <div class="input-group input-group-sm transition-height overflow-hidden plugin-invoice-input" id="newInvCabaiWrapper">
            <span class="fw-bold pe-2 fs-4 text-dark">'.Text::_("PLG_CONTRACTOR_CCI_CID").'</span>
            <input type="text" id="newInvCabai" class="form-control" placeholder="UUID (ex: 123e4567-e89b...)" oninput="syncCabaiLink()">
        </div>

        <script>

            const txtErrInvalidUuid = "'.Text::_("PLG_CONTRACTOR_CCI_ERR_INVALID_UUID", true).'";

            // A. Basic sync with native link field
            function syncCabaiLink() {
                const cabaiInput = document.getElementById("newInvCabai");
                const linkInput  = document.getElementById("newInvLink");
                
                if (cabaiInput.value.trim() !== "") {
                    const cabaiId = cabaiInput.value.trim();
                    const ajaxUrl = "/index.php?option=com_ajax&plugin=ContractorCabaiInvoice&group=contractor&format=raw&cabai_id=" + cabaiId;
                    linkInput.value = ajaxUrl;
                    
                    if (typeof toggleInvoiceInputs === "function") {
                        toggleInvoiceInputs("plugin");
                    }
                } else {
                    linkInput.value = "";
                    if (typeof window.resetInvoiceInputsVisibility === "function") {
                        window.resetInvoiceInputsVisibility();
                    }
                }
            }

            document.addEventListener("DOMContentLoaded", function() {
                
                // B. Overwrite native reset
                if (typeof window.originalResetNewInvoice === "undefined" && typeof window.resetNewInvoice === "function") {
                    window.originalResetNewInvoice = window.resetNewInvoice;
                    
                    window.resetNewInvoice = function() {
                        window.originalResetNewInvoice();
                        const cabaiInput = document.getElementById("newInvCabai");
                        if (cabaiInput) {
                            cabaiInput.value = "";
                        }
                    };
                }

                // C. Overwrite native insert for invalid UUID
                if (typeof window.originalAddInvoiceAjax === "undefined" && typeof window.addInvoiceAjax === "function") {
                    window.originalAddInvoiceAjax = window.addInvoiceAjax;
                    
                    window.addInvoiceAjax = async function() {
                        const cabaiInput = document.getElementById("newInvCabai");
                        const uuidRegex  = /^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/i;
                        
                        if (cabaiInput && cabaiInput.value.trim() !== "") {
                            if (!uuidRegex.test(cabaiInput.value.trim())) {
                                alert(txtErrInvalidUuid);
                                return; 
                            }
                        }
                        return window.originalAddInvoiceAjax.apply(this, arguments);
                    };
                }
            });
        </script>
        ';

        $event->setArgument('html', $html);
    }

    /**
     * Manages download via com_ajax.
     */
    public function onAjaxContractorCabaiInvoice(Event $event): void
    {
        $app = $this->getApplication();
        $action = $app->getInput()->getCmd('action', '');

        if ($action === 'verify_vat') {
            $this->handleVerifyVat($app);
            return;
        }
        if ($action === 'verify_apikey') {
            $this->handleVerifyApiKey($app);
            return;
        }

        if ($app->getIdentity()->guest) {
            http_response_code(403);
            echo 'Unauthorized.';
            $app->close();
        }

        $cabaiId = $app->getInput()->getString('cabai_id', '');
        $uuidPattern = '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/i';

        if (empty($cabaiId) || !preg_match($uuidPattern, $cabaiId)) {
            http_response_code(400);
            echo "Invalid or missing Cabai UUID.";
            $app->close(); // Clean exit
        }

        $config = ContractorHelper::getConfig();
        $apiKey = $config['cabai_api_key'] ?? '';

        if (empty($apiKey)) {
            http_response_code(500);
            echo Text::_('PLG_CONTRACTOR_CCI_ERR_NO_APIKEY');
            $app->close();
        }

        $url  = "https://cabai.cloud/api/accountable/invoice/{$cabaiId}/download";
        $http = HttpFactory::getHttp();
        $response = $http->get($url, ['X-API-Key' => $apiKey], 10);

        if ($response->code == 200) {
            // Clean so we don't corrupt binary file
            while (ob_get_level()) {
                ob_end_clean();
            }

            // Headers for PDF display
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="cabai_invoice_' . $cabaiId . '.pdf"');
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');
            
            echo $response->body;
        } else {
            http_response_code(502);
            echo "Cabai API Error: HTTP " . $response->code;
        }

        // Mandatory if format=raw
        $app->close();
    }
    /**
     * Renders the Cabai client linking card at the bottom of the Invoices tab
     */
    public function onContractorRenderInvoicesFooter(Event $event): void
    {
        $clientId = (int) $event->getArgument('clientId', 0);
        if ($clientId <= 0) {
            return;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['enabled', 'vat_number', 'cabai_client_id']))
            ->from($db->quoteName('#__ctr_cabai_clients'))
            ->where($db->quoteName('client_id') . ' = ' . $clientId);
        $row = $db->setQuery($query)->loadObject();

        $enabled       = $row ? (int) $row->enabled : 0;
        $vatNumber     = $row ? htmlspecialchars($row->vat_number, ENT_QUOTES, 'UTF-8') : '';
        $cabaiClientId = $row ? htmlspecialchars($row->cabai_client_id, ENT_QUOTES, 'UTF-8') : '';

        $config    = ContractorHelper::getConfig();
        $apiKey    = trim((string) ($config['cabai_api_key'] ?? ''));
        $alertHtml = '';

        if ($apiKey === '') {
            $alertHtml = '<div class="alert alert-danger py-2 px-3 mb-3" role="alert">'
                . '<span class="icon-exclamation-triangle me-2" aria-hidden="true"></span>'
                . Text::_('PLG_CONTRACTOR_CCI_ERR_NO_APIKEY_BACKEND')
                . '</div>';
        } else {
            $status = $this->checkApiKeyStatus($apiKey);

            if ($status === 'invalid') {
                $alertHtml = '<div class="alert alert-danger py-2 px-3 mb-3" role="alert">'
                    . '<span class="icon-exclamation-triangle me-2" aria-hidden="true"></span>'
                    . Text::_('PLG_CONTRACTOR_CCI_ERR_INVALID_APIKEY_BACKEND')
                    . '</div>';
            } elseif ($status === 'error') {
                $alertHtml = '<div class="alert alert-warning py-2 px-3 mb-3" role="alert">'
                    . '<span class="icon-exclamation-triangle me-2" aria-hidden="true"></span>'
                    . Text::_('PLG_CONTRACTOR_CCI_WARN_API_UNREACHABLE')
                    . '</div>';
            }
        }

        $html = $event->getArgument('html', []);

        // Note: disabled inputs are not submitted in POST, so a hidden input mirrors cabai_client_id
        $html[] = '
        <div class="card mt-3 border-2 border-primary shadow-sm" id="cabaiClientLinkCard">
            <div class="card-header bg-primary text-white fw-bold py-2 px-3">
                ' . Text::_('PLG_CONTRACTOR_CCI_CLIENT_LINK_TITLE') . '
            </div>
            <div class="card-body p-2">
                ' . $alertHtml . '
                <div class="form-check mb-2">
                    <input type="hidden" name="cabai_client[enabled]" value="0">
                    <input class="form-check-input" type="checkbox" id="cabaiClientEnabled" name="cabai_client[enabled]" value="1"' . ($enabled ? ' checked' : '') . '>
                    <label class="form-check-label fw-semibold" for="cabaiClientEnabled">
                        ' . Text::_('PLG_CONTRACTOR_CCI_LINK_ALL_LBL') . '
                    </label>
                </div>

                <div class="row g-3 align-items-start">
                    <div class="col-md-5">
                        <label for="cabaiVatNumber" class="form-label form-label-sm mb-1">' . Text::_('PLG_CONTRACTOR_CCI_VAT_LBL') . '</label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="cabaiVatNumber" name="cabai_client[vat_number]" class="form-control" value="' . $vatNumber . '" placeholder="BE0123456789" autocomplete="off">
                            <button type="button" id="cabaiVerifyVatBtn" class="btn btn-primary">
                                ' . Text::_('PLG_CONTRACTOR_CCI_VERIFY_BTN') . '
                            </button>
                        </div>
                        <div id="cabaiVatFeedback" class="form-text mt-1" style="min-height: 1.25rem;"></div>
                    </div>

                    <div class="col-md-4">
                        <label for="cabaiClientIdDisplay" class="form-label form-label-sm mb-1">' . Text::_('PLG_CONTRACTOR_CCI_CLIENT_ID_LBL') . '</label>
                        <input type="text" id="cabaiClientIdDisplay" class="form-control form-control-sm" value="' . $cabaiClientId . '" disabled>
                        <input type="hidden" id="cabaiClientIdHidden" name="cabai_client[cabai_client_id]" value="' . $cabaiClientId . '">
                    </div>
                </div>
                <div class="alert alert-info py-2 px-3 mb-3">
                    <span class="icon-exclamation-triangle me-2" aria-hidden="true"></span>' . Text::_('PLG_CONTRACTOR_CCI_REMALL') . '
                </div>

            </div>
        </div>

        <script>
        document.addEventListener("DOMContentLoaded", function() {
            const enabledCheckbox = document.getElementById("cabaiClientEnabled");
            const vatInput        = document.getElementById("cabaiVatNumber");
            const verifyBtn       = document.getElementById("cabaiVerifyVatBtn");
            const feedback        = document.getElementById("cabaiVatFeedback");
            const idDisplay       = document.getElementById("cabaiClientIdDisplay");
            const idHidden        = document.getElementById("cabaiClientIdHidden");

            const txtInvalidVat = "' . Text::_('PLG_CONTRACTOR_CCI_ERR_INVALID_VAT', true) . '";
            const txtChecking   = "' . Text::_('PLG_CONTRACTOR_CCI_VERIFYING', true) . '";
            const txtFound      = "' . Text::_('PLG_CONTRACTOR_CCI_CLIENT_FOUND', true) . '";
            const txtNotFound   = "' . Text::_('PLG_CONTRACTOR_CCI_CLIENT_NOT_FOUND', true) . '";
            const txtNetErr     = "' . Text::_('PLG_CONTRACTOR_CCI_ERR_NETWORK', true) . '";
            const txtErrIdReq   = "' . Text::_('PLG_CONTRACTOR_CCI_ERR_ID_REQUIRED', true) . '";

            function normalizeVat(val) {
                return val.toUpperCase().replace(/[^A-Z0-9]/g, "");
            }

            const vatPatterns = {
                AT: /^ATU\d{8}$/,
                BE: /^BE[01]\d{9}$/,
                BG: /^BG\d{9,10}$/,
                CY: /^CY\d{8}[A-Z]$/,
                CZ: /^CZ\d{8,10}$/,
                DE: /^DE\d{9}$/,
                DK: /^DK\d{8}$/,
                EE: /^EE\d{9}$/,
                EL: /^EL\d{9}$/,
                ES: /^ES[A-Z0-9]\d{7}[A-Z0-9]$/,
                FI: /^FI\d{8}$/,
                FR: /^FR[A-HJ-NP-Z0-9]{2}\d{9}$/,
                GB: /^GB(\d{9}|\d{12}|GD\d{3}|HA\d{3})$/,
                HR: /^HR\d{11}$/,
                HU: /^HU\d{8}$/,
                IE: /^IE(\d{7}[A-Z]{1,2}|\d[A-Z]\d{5}[A-Z])$/,
                IT: /^IT\d{11}$/,
                LT: /^LT(\d{9}|\d{12})$/,
                LU: /^LU\d{8}$/,
                LV: /^LV\d{11}$/,
                MT: /^MT\d{8}$/,
                NL: /^NL\d{9}B\d{2}$/,
                PL: /^PL\d{10}$/,
                PT: /^PT\d{9}$/,
                RO: /^RO\d{2,10}$/,
                SE: /^SE\d{12}$/,
                SI: /^SI\d{8}$/,
                SK: /^SK\d{10}$/,
                XI: /^XI(\d{9}|\d{12}|GD\d{3}|HA\d{3})$/
            };

            function isValidVat(val) {
                if (val.length < 4) return false;

                const country = val.slice(0, 2);
                const pattern = vatPatterns[country];
                if (!pattern || !pattern.test(val)) {
                    return false;
                }

                // Belgian VAT modulo 97 checksum
                if (country === "BE") {
                    const base  = parseInt(val.slice(2, 10), 10);
                    const check = parseInt(val.slice(10, 12), 10);
                    if (97 - (base % 97) !== check) {
                        return false;
                    }
                }

                return true;
            }

            function validateVatInput() {
                const cleaned = normalizeVat(vatInput.value);
                if (vatInput.value !== cleaned) {
                    vatInput.value = cleaned;
                }

                if (cleaned === "") {
                    vatInput.classList.remove("is-valid", "is-invalid");
                    verifyBtn.disabled = true;
                    feedback.textContent = "";
                    return false;
                }

                if (isValidVat(cleaned)) {
                    vatInput.classList.remove("is-invalid");
                    vatInput.classList.add("is-valid");
                    verifyBtn.disabled = false;
                    feedback.textContent = "";
                    return true;
                } else {
                    vatInput.classList.remove("is-valid");
                    vatInput.classList.add("is-invalid");
                    verifyBtn.disabled = true;
                    feedback.innerHTML = "<span class=\"text-danger\">" + txtInvalidVat + "</span>";
                    return false;
                }
            }

            // Clear Cabai ID immediately when VAT input is modified
            vatInput.addEventListener("input", function() {
                if (idDisplay.value !== "" || idHidden.value !== "") {
                    idDisplay.value = "";
                    idHidden.value  = "";
                }
                validateVatInput();
            });
            validateVatInput();

            verifyBtn.addEventListener("click", async function() {
                if (!validateVatInput()) return;

                const vat = vatInput.value;
                verifyBtn.disabled = true;
                feedback.innerHTML = "<span class=\"text-info\">" + txtChecking + "</span>";

                const formData = new FormData();
                formData.append("action", "verify_vat");
                formData.append("vat", vat);

                const token = Joomla.getOptions("csrf.token");
                if (token) formData.append(token, "1");

                try {
                    const response = await fetch("index.php?option=com_ajax&plugin=ContractorCabaiInvoice&group=contractor&format=raw", {
                        method: "POST",
                        body: formData
                    });
                    const data = await response.json();

                    if (data.success && data.clientId) {
                        idDisplay.value = data.clientId;
                        idHidden.value  = data.clientId;
                        enabledCheckbox.checked = true;
                        feedback.innerHTML = "<span class=\"text-success\">" + txtFound + "</span>";
                        // Mark form as dirty so user knows to save
                        idHidden.dispatchEvent(new Event("change", { bubbles: true }));
                    } else {
                        idDisplay.value = "";
                        idHidden.value  = "";
                        feedback.innerHTML = "<span class=\"text-danger\">" + (data.message || txtNotFound) + "</span>";
                    }
                } catch (err) {
                    feedback.innerHTML = "<span class=\"text-danger\">" + txtNetErr + "</span>";
                } finally {
                    verifyBtn.disabled = false;
                }
            });

            // Block save if sync is enabled without a verified Cabai client ID
            const prevSubmitbutton = Joomla.submitbutton;
            Joomla.submitbutton = function(task) {
                const isSaving = task && (task.includes("save") || task.includes("apply"));

                if (isSaving && enabledCheckbox.checked && idHidden.value.trim() === "") {
                    const invoicesBtn = document.querySelector("button[aria-controls=\"invoices\"]");
                    if (invoicesBtn) {
                        invoicesBtn.click();
                    }
                    feedback.innerHTML = "<span class=\"text-danger\">" + txtErrIdReq + "</span>";
                    vatInput.focus();
                    alert(txtErrIdReq);
                    return false;
                }

                if (typeof prevSubmitbutton === "function") {
                    return prevSubmitbutton(task);
                }
            };
        });
        </script>
        ';

        $event->setArgument('html', $html);
    }

    /**
     * Persists Cabai client settings when a Contractor client is saved
     */
    public function onContentAfterSave(Event $event): void
    {
        $context = $event->getArgument('context') ?? $event->getArgument(0);
        if ($context !== 'com_contractor.client') {
            return;
        }

        $table    = $event->getArgument('subject') ?? $event->getArgument(1);
        $clientId = (int) ($table->id ?? 0);
        if ($clientId <= 0) {
            return;
        }

        $app  = $this->getApplication();
        $post = $app->getInput()->post->get('cabai_client', null, 'array');
        if ($post === null) {
            return;
        }

        $enabled       = !empty($post['enabled']) ? 1 : 0;
        $vatNumber     = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) ($post['vat_number'] ?? '')));
        $cabaiClientId = trim((string) ($post['cabai_client_id'] ?? ''));
        // Never allow synchronization to be enabled without a verified Cabai client ID
        if ($cabaiClientId === '') {
            $enabled = 0;
        }
        // Clear VAT number and Cabai client ID when synchronization is disabled
        if ($enabled === 0) {
            $vatNumber     = '';
            $cabaiClientId = '';
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $sql = "INSERT INTO " . $db->quoteName('#__ctr_cabai_clients') . "
                (" . $db->quoteName('client_id') . ", " . $db->quoteName('enabled') . ", " . $db->quoteName('vat_number') . ", " . $db->quoteName('cabai_client_id') . ")
                VALUES (" . $clientId . ", " . $enabled . ", " . $db->quote($vatNumber) . ", " . $db->quote($cabaiClientId) . ")
                ON DUPLICATE KEY UPDATE
                " . $db->quoteName('enabled') . " = VALUES(" . $db->quoteName('enabled') . "),
                " . $db->quoteName('vat_number') . " = VALUES(" . $db->quoteName('vat_number') . "),
                " . $db->quoteName('cabai_client_id') . " = VALUES(" . $db->quoteName('cabai_client_id') . ")";

        $db->setQuery($sql)->execute();
        $this->clearCabaiCache();
    }
    private function handleVerifyVat($app): void
    {
        header('Content-Type: application/json; charset=utf-8');

        if (!Session::checkToken('request') || !$app->getIdentity()->authorise('core.manage.clients', 'com_contractor')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            $app->close();
        }

        $vat = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $app->getInput()->getString('vat', '')));
        if (empty($vat)) {
            echo json_encode(['success' => false, 'message' => Text::_('PLG_CONTRACTOR_CCI_ERR_INVALID_VAT')]);
            $app->close();
        }

        $config = ContractorHelper::getConfig();
        $apiKey = $config['cabai_api_key'] ?? '';
        if (empty($apiKey)) {
            echo json_encode(['success' => false, 'message' => Text::_('PLG_CONTRACTOR_CCI_ERR_NO_APIKEY')]);
            $app->close();
        }

        $url      = 'https://cabai.cloud/api/accountable/clients?search=' . rawurlencode($vat);
        $http     = HttpFactory::getHttp();
        $response = $http->get($url, ['X-API-Key' => $apiKey]);

        if ($response->code !== 200) {
            echo json_encode(['success' => false, 'message' => 'Cabai API Error: HTTP ' . $response->code]);
            $app->close();
        }

        $decoded  = json_decode($response->body, true);
        $clientId = $decoded['data'][0]['id'] ?? null;

        if ($clientId === null || $clientId === '' || !is_numeric($clientId)) {
            echo json_encode(['success' => false, 'message' => Text::_('PLG_CONTRACTOR_CCI_CLIENT_NOT_FOUND')]);
            $app->close();
        }

        echo json_encode(['success' => true, 'clientId' => (string) $clientId]);
        $app->close();
    }
    /**
     * Fetches Cabai invoices for a linked client and merges them chronologically with local invoices
     */
    /**
     * Fetches Cabai invoices for a linked client (with caching) and merges them chronologically with local invoices
     */
    public function onContractorClientGetInvoices(Event $event): void
    {
        $clientId = (int) $event->getArgument('clientId', 0);
        if ($clientId <= 0) {
            return;
        }

        $cabaiIcon = Uri::root(true) . '/media/plg_contractor_contractor-cabai-invoice/images/cabai-icon.svg';

        // Check if this client has Cabai synchronization enabled
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['enabled', 'cabai_client_id']))
            ->from($db->quoteName('#__ctr_cabai_clients'))
            ->where($db->quoteName('client_id') . ' = ' . $clientId);
        $link = $db->setQuery($query)->loadObject();

        if (!$link || (int) $link->enabled !== 1 || empty($link->cabai_client_id)) {
            return;
        }

        $config = ContractorHelper::getConfig();
        $apiKey = $config['cabai_api_key'] ?? '';
        if (empty($apiKey)) {
            return;
        }

        $cache    = $this->getCabaiCache(10); // 10 minutes
        $cacheKey = 'invoices_' . $clientId . '_' . md5((string) $link->cabai_client_id);
        $cached   = $cache->get($cacheKey);

        $cabaiItems = null;
        if ($cached !== false) {
            $decodedCache = json_decode($cached, true);
            if (is_array($decodedCache)) {
                $cabaiItems = $decodedCache;
            }
        }

        if ($cabaiItems === null) {
            $cabaiItems    = [];
            $cabaiClientId = rawurlencode($link->cabai_client_id);
            $http          = HttpFactory::getHttp();
            $page          = 1;
            $totalPage     = 1;
            $maxPages      = 10; // Safety cap against infinite pagination loops
            $fetchSuccess  = true;

            try {
                do {
                    $url      = "https://cabai.cloud/api/accountable/invoices/all?clientId={$cabaiClientId}&pagination=100&page={$page}";
                    $response = $http->get($url, ['X-API-Key' => $apiKey]);

                    if ($response->code !== 200) {
                        $fetchSuccess = false;
                        break;
                    }

                    $decoded = json_decode($response->body, true);
                    if (!is_array($decoded) || !isset($decoded['data']) || !is_array($decoded['data'])) {
                        $fetchSuccess = false;
                        break;
                    }

                    $totalPage = isset($decoded['totalPage']) ? (int) $decoded['totalPage'] : 1;

                    foreach ($decoded['data'] as $cabaiInv) {
                        // Skip draft invoices or entries missing a UUID
                        if (!empty($cabaiInv['draft']) || empty($cabaiInv['uuid'])) {
                            continue;
                        }

                        $cabaiItems[] = [
                            'uuid' => trim((string) $cabaiInv['uuid']),
                            'date' => !empty($cabaiInv['date']) ? substr((string) $cabaiInv['date'], 0, 10) : '',
                            'ref'  => trim((string) ($cabaiInv['reference'] ?? '')),
                        ];
                    }

                    $page++;
                } while ($page <= $totalPage && $page <= $maxPages);
            } catch (\Throwable $e) {
                // Fail silently on frontend so local contracts/invoices still render if Cabai is unreachable
                return;
            }

            if ($fetchSuccess) {
                $cache->store(json_encode($cabaiItems), $cacheKey);
            }
        }

        $invoices = $event->getArgument('invoices', []);

        // Collect already-linked Cabai UUIDs from local DB to avoid duplicates
        $existingUuids = [];
        foreach ($invoices as $inv) {
            if (!empty($inv->invdata) && preg_match('/cabai_id=([0-9a-fA-F-]{36})/', $inv->invdata, $matches)) {
                $existingUuids[strtolower($matches[1])] = true;
                $inv->icon     = $cabaiIcon;
                $inv->icon_alt = 'Cabai';
            }
        }

        $prefix  = Text::_('PLG_CONTRACTOR_CCI_INVOICE_PREFIX');
        $baseUrl = Uri::root(true) . '/index.php?option=com_ajax&plugin=ContractorCabaiInvoice&group=contractor&format=raw&cabai_id=';

        foreach ($cabaiItems as $item) {
            $uuid = $item['uuid'];
            if (isset($existingUuids[strtolower($uuid)])) {
                continue;
            }

            $obj = new \stdClass();
            $obj->id          = 0;
            $obj->client_id   = $clientId;
            $obj->invoicedate = $item['date'];
            $obj->reference   = $prefix . $item['ref'];
            $obj->invdata     = $baseUrl . rawurlencode($uuid);
            $obj->icon        = $cabaiIcon;
            $obj->icon_alt    = 'Cabai';

            $invoices[] = $obj;
            $existingUuids[strtolower($uuid)] = true;
        }

        // Re-sort all invoices in reverse chronological order (matching ClientModel::getInvoices())
        usort($invoices, function ($a, $b) {
            $dateCmp = strcmp((string) ($b->invoicedate ?? ''), (string) ($a->invoicedate ?? ''));
            if ($dateCmp !== 0) {
                return $dateCmp;
            }
            return ((int) ($b->id ?? 0)) <=> ((int) ($a->id ?? 0));
        });

        $event->setArgument('invoices', $invoices);
    }
    /**
     * Removes Cabai client link when a Contractor client is deleted
     */
    public function onContentAfterDelete(Event $event): void
    {
        $context = $event->getArgument('context') ?? $event->getArgument(0);
        if ($context !== 'com_contractor.client') {
            return;
        }

        $table    = $event->getArgument('subject') ?? $event->getArgument(1);
        $clientId = (int) ($table->id ?? 0);
        if ($clientId <= 0) {
            return;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__ctr_cabai_clients'))
            ->where($db->quoteName('client_id') . ' = ' . $clientId);

        try {
            $db->setQuery($query)->execute();
        } catch (\Exception $e) {
            // Fail silently
        }

        $this->clearCabaiCache();
    }
    /**
     * Returns a dedicated Joomla output cache controller for Cabai API calls
     */
    private function getCabaiCache(int $lifetimeMinutes = 10)
    {
        return Factory::getContainer()
            ->get(CacheControllerFactoryInterface::class)
            ->createCacheController('output', [
                'defaultgroup' => 'plg_contractor_cabai',
                'caching'      => true,
                'lifetime'     => $lifetimeMinutes,
            ]);
    }

    /**
     * Clears the plugin's dedicated cache group
     */
    private function clearCabaiCache(): void
    {
        try {
            $this->getCabaiCache()->clean('plg_contractor_cabai');
        } catch (\Throwable $e) {
            // Fail silently
        }
    }
    /**
     * Checks whether the configured Cabai API key is valid (cached per key hash)
     *
     * @return string 'valid' | 'invalid' | 'error'
     */
    private function checkApiKeyStatus(string $apiKey): string
    {
        $cache    = $this->getCabaiCache(60); // 60 minutes
        $cacheKey = 'apikey_status_' . md5($apiKey);
        $cached   = $cache->get($cacheKey);

        if ($cached === 'valid' || $cached === 'invalid') {
            return $cached;
        }

        try {
            $http     = HttpFactory::getHttp();
            $response = $http->get(
                'https://cabai.cloud/api/accountable/clients?pagination=1',
                ['X-API-Key' => $apiKey],
                10
            );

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
     * Validates a Cabai API key submitted from the component configuration screen
     */
    private function handleVerifyApiKey($app): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $user = $app->getIdentity();
        $canManage = $user->authorise('core.admin', 'com_contractor')
            || $user->authorise('core.manage', 'com_contractor');

        if (!Session::checkToken('request') || !$canManage) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
            $app->close();
        }

        $apiKey = trim($app->getInput()->post->getString('api_key', ''));
        if ($apiKey === '') {
            echo json_encode(['status' => 'invalid']);
            $app->close();
        }

        $status = $this->checkApiKeyStatus($apiKey);
        echo json_encode(['status' => $status]);
        $app->close();
    }
}