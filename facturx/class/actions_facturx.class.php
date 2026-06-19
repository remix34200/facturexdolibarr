<?php
/* Copyright */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';
dol_include_once('/facturx/class/facturxxmlbuilder.class.php');

/**
 * Factur-X hooks.
 */
class ActionsFacturx extends CommonHookActions
{
	/** @var DoliDB */
	public $db;

	/** @var string */
	public $resprints = '';

	/**
	 * Constructor.
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}


	/**
	 * Block invoice validation while Factur-X required data is missing.
	 *
	 * @param array<string,mixed> $parameters Hook parameters
	 * @param CommonObject        $object     Current object
	 * @param string              $action     Current action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		if (!$this->isCustomerInvoice($object) || $action !== 'confirm_valid' || GETPOST('confirm', 'alpha') !== 'yes') {
			return 0;
		}

		if (is_object($langs)) {
			$langs->loadLangs(array('facturx@facturx'));
		}

		$builder = new FacturxXmlBuilder($this->db);
		$missing = $builder->validateRequiredFields($object, $langs);
		if (empty($missing)) {
			return 0;
		}

		$this->error = $this->trans('FacturxValidationBlocked', 'Invoice validation is blocked because required Factur-X data is missing.');
		$this->errors = $missing;
		return -1;
	}

	/**
	 * Add the Factur-X checklist to existing invoice cards.
	 *
	 * @param array<string,mixed> $parameters Hook parameters
	 * @param CommonObject        $object     Current object
	 * @param string              $action     Current action
	 * @return int
	 */
	public function moreHtmlRef($parameters, &$object, &$action, $hookmanager)
	{
		if (!$this->isCustomerInvoice($object)) {
			return 0;
		}

		$this->resprints = $this->renderChecklist($object, true);
		return 0;
	}

	/**
	 * Add the Factur-X checklist to invoice creation options when enough data exists.
	 *
	 * @param array<string,mixed> $parameters Hook parameters
	 * @param CommonObject        $object     Current object
	 * @param string              $action     Current action
	 * @return int
	 */
	public function formObjectOptions($parameters, &$object, &$action, $hookmanager)
	{
		if (!$this->isCustomerInvoice($object)) {
			return 0;
		}

		$checklist = $this->renderChecklist($object, false);
		if ($checklist === '') {
			return 0;
		}

		$colspan = empty($parameters['colspan']) ? ' colspan="2"' : $parameters['colspan'];
		$this->resprints = '<tr><td>'.$this->trans('FacturxChecklistShortTitle', 'Factur-X').'</td><td'.$colspan.'>'.$checklist.'</td></tr>';
		return 0;
	}

	/**
	 * @param CommonObject $object Object
	 * @return bool
	 */
	private function isCustomerInvoice($object)
	{
		return is_object($object) && !empty($object->element) && $object->element === 'facture';
	}

	/**
	 * @param CommonObject $invoice Invoice
	 * @param bool         $compact Compact display for invoice banner
	 * @return string
	 */
	private function renderChecklist($invoice, $compact)
	{
		global $langs;

		if (is_object($langs)) {
			$langs->loadLangs(array('facturx@facturx'));
		}

		$builder = new FacturxXmlBuilder($this->db);
		$missing = $builder->validateRequiredFields($invoice, $langs);
		$title = $this->trans('FacturxChecklistTitle', 'Factur-X readiness checklist');

		$html = '<div class="facturx-checklist '.(empty($missing) ? 'ok' : 'warning').'" style="margin-top:8px; padding:8px 10px; border-left:4px solid '.(empty($missing) ? '#6aa84f' : '#e69138').'; background:'.(empty($missing) ? '#f3f8f0' : '#fff7e6').';">';
		$html .= '<div><strong>'.dol_escape_htmltag($title).'</strong></div>';

		if (empty($missing)) {
			$html .= '<div>'.dol_escape_htmltag($this->trans('FacturxChecklistReady', 'All required data is present for Factur-X generation.')).'</div>';
		} else {
			$html .= '<div>'.dol_escape_htmltag($this->trans('FacturxChecklistMissingIntro', 'Complete these fields before generating the Factur-X PDF:')).'</div>';
			$html .= '<ul style="margin:4px 0 0 18px; padding:0;">';
			foreach ($missing as $item) {
				$html .= '<li>'.dol_escape_htmltag($item).'</li>';
			}
			$html .= '</ul>';
		}

		$html .= '</div>';
		return $html;
	}

	/**
	 * @param string $key      Translation key
	 * @param string $fallback Fallback
	 * @return string
	 */
	private function trans($key, $fallback)
	{
		global $langs;

		if (is_object($langs)) {
			$translated = $langs->transnoentities($key);
			if ($translated !== $key) {
				return $translated;
			}
		}
		return $fallback;
	}
}
