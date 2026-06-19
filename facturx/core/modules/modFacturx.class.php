<?php
/* Copyright */

include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Factur-X module descriptor.
 */
class modFacturx extends DolibarrModules
{
	/**
	 * Constructor.
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
		$this->numero = 95000;
		$this->rights_class = 'facturx';
		$this->family = 'financial';
		$this->module_position = '95';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = 'Generate customer invoices as Factur-X PDF files';
		$this->version = '1.0.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'bill';

		$this->module_parts = array(
			'models' => 1,
			'hooks' => array('invoicecard', 'globalcard'),
		);

		$this->dirs = array();
		$this->config_page_url = array('setup.php@facturx');
		$this->hidden = false;
		$this->depends = array('always' => 'modFacture');
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->langfiles = array('facturx@facturx');
		$this->phpmin = array(7, 4);
		$this->need_dolibarr_version = array(14, 0);

		$this->const = array(
			1 => array('FACTURX_PROFILE', 'chaine', 'EN16931', 'Factur-X profile used in generated XML', 0, 'current', 1),
		);

		$this->rights = array();
		$this->menu = array();
	}

	/**
	 * Function called when module is enabled.
	 *
	 * @param string $options Options
	 * @return int
	 */
	public function init($options = '')
	{
		global $conf;

		require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
		$extrafields = new ExtraFields($this->db);
		$result = $extrafields->addExtraField(
			'facturx_party_type',
			'FacturxPartyType',
			'select',
			100,
			3,
			'thirdparty',
			0,
			1,
			'ENT',
			array('options' => array('ENT' => 'ENT', 'PART' => 'PART')),
			1,
			'',
			-1,
			'Factur-X : ENT pour entreprise, PART pour particulier. Les factures Factur-X sont uniquement disponibles pour ENT.',
			'',
			'',
			'facturx@facturx',
			'isModEnabled("facturx")'
		);
		if ($result < 0) {
			$this->error = $extrafields->error;
			return -1;
		}

		$sql = array(
			"DELETE FROM ".MAIN_DB_PREFIX."document_model WHERE nom = 'facturx' AND type = 'invoice' AND entity = ".((int) $conf->entity),
			"INSERT INTO ".MAIN_DB_PREFIX."document_model (nom, type, entity, libelle, description) VALUES('facturx', 'invoice', ".((int) $conf->entity).", 'Factur-X', '')",
		);
		return $this->_init($sql, $options);
	}

	/**
	 * Function called when module is disabled.
	 *
	 * @param string $options Options
	 * @return int
	 */
	public function remove($options = '')
	{
		global $conf;

		$sql = array(
			"DELETE FROM ".MAIN_DB_PREFIX."document_model WHERE nom = 'facturx' AND type = 'invoice' AND entity = ".((int) $conf->entity),
		);
		return $this->_remove($sql, $options);
	}
}
