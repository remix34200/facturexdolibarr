<?php
/* Copyright */

require_once DOL_DOCUMENT_ROOT.'/core/modules/facture/doc/pdf_crabe.modules.php';
dol_include_once('/facturx/class/facturxpdfembedder.class.php');
dol_include_once('/facturx/class/facturxxmlbuilder.class.php');

/**
 * Factur-X invoice PDF model.
 */
class pdf_facturx extends pdf_crabe
{
	/**
	 * Constructor.
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		parent::__construct($db);

		global $langs;
		$langs->loadLangs(array('facturx@facturx'));
		$this->name = 'facturx';
		$this->description = $langs->trans('PDFFacturxDescription');
		$this->version = '1.0.0';
	}

	/**
	 * Build PDF onto disk.
	 *
	 * @param Facture   $object           Object to generate
	 * @param Translate $outputlangs      Lang output object
	 * @param string    $srctemplatepath  Full path of source filename
	 * @param int       $hidedetails      Do not show line details
	 * @param int       $hidedesc         Do not show desc
	 * @param int       $hideref          Do not show ref
	 * @return int
	 */
	public function write_file($object, $outputlangs, $srctemplatepath = '', $hidedetails = 0, $hidedesc = 0, $hideref = 0)
	{
		global $conf, $langs;

		$displaylangs = is_object($outputlangs) ? $outputlangs : $langs;
		if (is_object($displaylangs)) {
			$displaylangs->loadLangs(array('facturx@facturx'));
		}

		$builder = new FacturxXmlBuilder($this->db);
		$missing = $builder->validateRequiredFields($object, $displaylangs);
		if (!empty($missing)) {
			$this->error = $displaylangs->trans('FacturxMissingRequiredFields');
			$this->errors = $missing;
			if (function_exists('setEventMessages')) {
				setEventMessages($this->error, $missing, 'errors');
			}
			return -1;
		}

		$previouspdfa = isset($conf->global->PDF_USE_A) ? $conf->global->PDF_USE_A : null;
		$conf->global->PDF_USE_A = 3;

		$result = parent::write_file($object, $outputlangs, $srctemplatepath, $hidedetails, $hidedesc, $hideref);

		if ($previouspdfa === null) {
			unset($conf->global->PDF_USE_A);
		} else {
			$conf->global->PDF_USE_A = $previouspdfa;
		}

		if ($result <= 0) {
			return $result;
		}

		$file = empty($this->result['fullpath']) ? '' : $this->result['fullpath'];
		if (!$file || !is_file($file) || !is_writable($file)) {
			$this->error = $displaylangs->trans('FacturxGeneratedPdfNotWritable');
			return -1;
		}

		$tmpdir = DOL_DATA_ROOT.'/admin/temp';
		dol_mkdir($tmpdir);
		$tmpxml = tempnam($tmpdir, 'facturx_');
		if ($tmpxml === false) {
			$this->error = $displaylangs->trans('FacturxUnableToCreateTempXml');
			return -1;
		}

		$xml = $builder->build($object, $displaylangs);
		if ($xml === '') {
			@unlink($tmpxml);
			$this->error = $builder->error ? $builder->error : $displaylangs->trans('FacturxEmptyXml');
			$this->errors = $builder->errors;
			return -1;
		}

		if (file_put_contents($tmpxml, $xml) === false) {
			@unlink($tmpxml);
			$this->error = $displaylangs->trans('FacturxUnableToWriteTempXml');
			return -1;
		}

		$embedder = new FacturxPdfEmbedder();
		$embedded = $embedder->embedXmlFile($file, $tmpxml, 'factur-x.xml', getDolGlobalString('FACTURX_PROFILE', 'EN16931'));
		@unlink($tmpxml);

		if (!$embedded) {
			$this->error = $embedder->error;
			$this->errors = $embedder->errors;
			return -1;
		}

		dolChmod($file);
		return 1;
	}
}
