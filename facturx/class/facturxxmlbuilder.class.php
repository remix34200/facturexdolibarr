<?php
/* Copyright */

/**
 * Build Factur-X CrossIndustryInvoice XML from a Dolibarr customer invoice.
 */
class FacturxXmlBuilder
{
	/** @var DoliDB */
	private $db;

	/** @var string */
	public $error = '';

	/** @var array<int,string> */
	public $errors = array();

	/** @var array<string,string> */
	private $namespaces = array(
		'rsm' => 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100',
		'ram' => 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100',
		'udt' => 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100',
		'qdt' => 'urn:un:unece:uncefact:data:standard:QualifiedDataType:100',
	);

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
	 * Build XML content.
	 *
	 * @param Facture   $invoice Invoice
	 * @param Translate $langs   Language
	 * @return string
	 */
	public function build($invoice, $langs)
	{
		global $mysoc, $conf;

		if (empty($invoice->thirdparty) && method_exists($invoice, 'fetch_thirdparty')) {
			$invoice->fetch_thirdparty();
		}
		if (empty($invoice->lines) && method_exists($invoice, 'fetch_lines')) {
			$invoice->fetch_lines();
		}

		$customer = empty($invoice->thirdparty) ? null : $invoice->thirdparty;
		$this->loadThirdpartyOptionalFields($customer);
		if (!is_object($customer) || !is_object($mysoc)) {
			$this->error = 'Factur-X: missing seller or buyer information';
			return '';
		}

		$currency = !empty($invoice->multicurrency_code) ? $invoice->multicurrency_code : (empty($conf->currency) ? '' : $conf->currency);
		$profile = getDolGlobalString('FACTURX_PROFILE', 'EN16931');
		$guideline = $this->profileGuideline($profile);

		$dom = new DOMDocument('1.0', 'UTF-8');
		$dom->formatOutput = true;

		$root = $dom->createElementNS($this->namespaces['rsm'], 'rsm:CrossIndustryInvoice');
		$root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:qdt', $this->namespaces['qdt']);
		$root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ram', $this->namespaces['ram']);
		$root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:udt', $this->namespaces['udt']);
		$dom->appendChild($root);

		$context = $this->append($dom, $root, 'rsm:ExchangedDocumentContext');
		$guidelineNode = $this->append($dom, $context, 'ram:GuidelineSpecifiedDocumentContextParameter');
		$this->append($dom, $guidelineNode, 'ram:ID', $guideline);

		$document = $this->append($dom, $root, 'rsm:ExchangedDocument');
		$this->append($dom, $document, 'ram:ID', $this->cleanText($invoice->ref));
		$this->append($dom, $document, 'ram:TypeCode', $this->invoiceTypeCode($invoice));
		$issueDate = $this->append($dom, $document, 'ram:IssueDateTime');
		$this->appendDate($dom, $issueDate, $this->timestamp($invoice, array('date', 'datef', 'date_valid')));
		$this->appendFrenchMandatoryNotes($dom, $document, $invoice);

		$transaction = $this->append($dom, $root, 'rsm:SupplyChainTradeTransaction');
		$this->appendLines($dom, $transaction, $invoice, $currency);

		$agreement = $this->append($dom, $transaction, 'ram:ApplicableHeaderTradeAgreement');
		$buyerReference = $this->buyerReference($invoice, $customer);
		if ($buyerReference !== '') {
			$this->append($dom, $agreement, 'ram:BuyerReference', $buyerReference);
		}
		$seller = $this->append($dom, $agreement, 'ram:SellerTradeParty');
		$this->appendTradeParty($dom, $seller, $mysoc);
		$buyer = $this->append($dom, $agreement, 'ram:BuyerTradeParty');
		$this->appendTradeParty($dom, $buyer, $customer);

		$delivery = $this->append($dom, $transaction, 'ram:ApplicableHeaderTradeDelivery');
		$actual = $this->append($dom, $delivery, 'ram:ActualDeliverySupplyChainEvent');
		$deliveryDate = $this->timestamp($invoice, array('delivery_date', 'date_livraison', 'date'));
		$occurrence = $this->append($dom, $actual, 'ram:OccurrenceDateTime');
		$this->appendDate($dom, $occurrence, $deliveryDate);

		$settlement = $this->append($dom, $transaction, 'ram:ApplicableHeaderTradeSettlement');
		$this->append($dom, $settlement, 'ram:InvoiceCurrencyCode', $currency);
		$this->appendPaymentMeans($dom, $settlement, $invoice);
		$this->appendTaxes($dom, $settlement, $invoice);
		$this->appendPaymentTerms($dom, $settlement, $invoice);
		$this->appendMonetarySummation($dom, $settlement, $invoice, $currency);

		return $dom->saveXML();
	}

	/**
	 * Validate invoice data required to build a usable Factur-X XML file.
	 *
	 * @param Facture        $invoice Invoice
	 * @param Translate|null $langs   Language
	 * @return array<int,string>
	 */
	public function validateRequiredFields($invoice, $langs = null)
	{
		global $mysoc, $conf;

		if (empty($invoice->thirdparty) && method_exists($invoice, 'fetch_thirdparty')) {
			$invoice->fetch_thirdparty();
		}
		if (empty($invoice->lines) && method_exists($invoice, 'fetch_lines')) {
			$invoice->fetch_lines();
		}

		$missing = array();
		$customer = empty($invoice->thirdparty) ? null : $invoice->thirdparty;
		$this->loadThirdpartyOptionalFields($customer);
		$currency = !empty($invoice->multicurrency_code) ? $invoice->multicurrency_code : (empty($conf->currency) ? '' : $conf->currency);

		$this->requireValue($missing, $invoice, 'ref', $this->label($langs, 'FacturxMissingInvoiceRef', 'Facture : reference'));
		if (!$this->timestamp($invoice, array('date', 'datef', 'date_valid'), false)) {
			$missing[] = $this->label($langs, 'FacturxMissingInvoiceDate', 'Facture : date');
		}
		if (empty($currency)) {
			$missing[] = $this->label($langs, 'FacturxMissingCurrency', 'Facture : devise');
		}
		if (!$this->timestamp($invoice, array('date_lim_reglement', 'date'), false)) {
			$missing[] = $this->label($langs, 'FacturxMissingDueDate', 'Facture : date d\'echeance');
		}
		$bankAccount = $this->invoiceBankAccount($invoice);
		if (empty($bankAccount['iban'])) {
			$missing[] = $this->label($langs, 'FacturxMissingSellerIban', 'Vendeur : IBAN du compte bancaire');
		}
		$this->requireNumericValue($missing, $invoice, 'total_ht', $this->label($langs, 'FacturxMissingTotalHt', 'Facture : total HT'));
		$this->requireNumericValue($missing, $invoice, 'total_ttc', $this->label($langs, 'FacturxMissingTotalTtc', 'Facture : total TTC'));

		if (!is_object($mysoc)) {
			$missing[] = $this->label($langs, 'FacturxMissingSeller', 'Vendeur : informations de la societe');
		} else {
			$this->validateTradeParty($missing, $mysoc, $langs, 'seller');
		}

		if (!is_object($customer)) {
			$missing[] = $this->label($langs, 'FacturxMissingBuyer', 'Client : informations du tiers');
		} else {
			if (!$this->isEligibleBuyer($customer)) {
				$missing[] = $this->label($langs, 'FacturxBuyerMustBeEnt', 'Client : le type Factur-X doit etre ENT');
			}
			$this->validateTradeParty($missing, $customer, $langs, 'buyer');
		}

		$lineNumber = 0;
		$validLines = 0;
		foreach ((array) $invoice->lines as $line) {
			if (!empty($line->special_code) && $line->special_code == 3) {
				continue;
			}
			$lineNumber++;
			$validLines++;
			$description = empty($line->desc) ? '' : $line->desc;
			$label = !empty($line->product_label) ? $line->product_label : (!empty($line->label) ? $line->label : dol_string_nohtmltag($description));
			if ($this->cleanText($label) === '') {
				$missing[] = $this->label($langs, 'FacturxMissingLineLabel', 'Ligne %s : libelle', $lineNumber);
			}
			if (!$this->hasNumericProperty($line, 'qty')) {
				$missing[] = $this->label($langs, 'FacturxMissingLineQty', 'Ligne %s : quantite', $lineNumber);
			}
			if (!$this->hasNumericProperty($line, 'subprice')) {
				$missing[] = $this->label($langs, 'FacturxMissingLineUnitPrice', 'Ligne %s : prix unitaire HT', $lineNumber);
			}
			if (!$this->hasNumericProperty($line, 'tva_tx')) {
				$missing[] = $this->label($langs, 'FacturxMissingLineVat', 'Ligne %s : taux de TVA', $lineNumber);
			}
			if (!$this->hasNumericProperty($line, 'total_ht')) {
				$missing[] = $this->label($langs, 'FacturxMissingLineTotal', 'Ligne %s : total HT', $lineNumber);
			}
		}
		if ($validLines === 0) {
			$missing[] = $this->label($langs, 'FacturxMissingInvoiceLines', 'Facture : au moins une ligne');
		}

		return array_values(array_unique($missing));
	}

	/**
	 * @param DOMDocument $dom DOM
	 * @param DOMNode     $parent Parent node
	 * @param string      $name Node name
	 * @param string|null $value Value
	 * @return DOMElement
	 */
	private function append($dom, $parent, $name, $value = null)
	{
		$parts = explode(':', $name, 2);
		if (count($parts) === 2 && isset($this->namespaces[$parts[0]])) {
			$node = $dom->createElementNS($this->namespaces[$parts[0]], $name);
		} else {
			$node = $dom->createElement($name);
		}
		if ($value !== null) {
			$node->appendChild($dom->createTextNode((string) $value));
		}
		$parent->appendChild($node);
		return $node;
	}

	/**
	 * @param DOMDocument $dom DOM
	 * @param DOMNode     $parent Parent node
	 * @param int         $timestamp Unix timestamp
	 * @return void
	 */
	private function appendDate($dom, $parent, $timestamp)
	{
		$date = $this->append($dom, $parent, 'udt:DateTimeString', dol_print_date($timestamp, '%Y%m%d'));
		$date->setAttribute('format', '102');
	}

	/**
	 * @param DOMDocument $dom DOM
	 * @param DOMNode     $transaction Transaction node
	 * @param Facture     $invoice Invoice
	 * @param string      $currency Currency code
	 * @return void
	 */
	private function appendLines($dom, $transaction, $invoice, $currency)
	{
		$lineNumber = 1;
		foreach ((array) $invoice->lines as $line) {
			if (!empty($line->special_code) && $line->special_code == 3) {
				continue;
			}

			$item = $this->append($dom, $transaction, 'ram:IncludedSupplyChainTradeLineItem');
			$docLine = $this->append($dom, $item, 'ram:AssociatedDocumentLineDocument');
			$this->append($dom, $docLine, 'ram:LineID', (string) $lineNumber);

			$product = $this->append($dom, $item, 'ram:SpecifiedTradeProduct');
			$label = !empty($line->product_label) ? $line->product_label : (!empty($line->label) ? $line->label : dol_string_nohtmltag($line->desc));
			$this->append($dom, $product, 'ram:Name', $this->cleanText($label));
			if (!empty($line->desc) && $this->cleanText($line->desc) !== $this->cleanText($label)) {
				$this->append($dom, $product, 'ram:Description', $this->cleanText($line->desc));
			}

			$agreement = $this->append($dom, $item, 'ram:SpecifiedLineTradeAgreement');
			$price = $this->append($dom, $agreement, 'ram:NetPriceProductTradePrice');
			$this->appendAmount($dom, $price, 'ram:ChargeAmount', $this->num($line->subprice));

			$delivery = $this->append($dom, $item, 'ram:SpecifiedLineTradeDelivery');
			$qty = $this->append($dom, $delivery, 'ram:BilledQuantity', $this->formatNumber($this->num($line->qty), 4));
			$qty->setAttribute('unitCode', 'C62');

			$settlement = $this->append($dom, $item, 'ram:SpecifiedLineTradeSettlement');
			$tax = $this->append($dom, $settlement, 'ram:ApplicableTradeTax');
			$this->append($dom, $tax, 'ram:TypeCode', 'VAT');
			$this->append($dom, $tax, 'ram:CategoryCode', $this->vatCategory($this->num($line->tva_tx)));
			$this->append($dom, $tax, 'ram:RateApplicablePercent', $this->formatNumber($this->num($line->tva_tx), 2));
			$sum = $this->append($dom, $settlement, 'ram:SpecifiedTradeSettlementLineMonetarySummation');
			$this->appendAmount($dom, $sum, 'ram:LineTotalAmount', $this->num($line->total_ht));

			$lineNumber++;
		}
	}

	/**
	 * @param DOMDocument $dom DOM
	 * @param DOMNode     $parent Parent node
	 * @param object      $party Thirdparty-like object
	 * @return void
	 */
	private function appendTradeParty($dom, $parent, $party)
	{
		$siren = $this->siren($party);
		if ($siren !== '') {
			$globalId = $this->append($dom, $parent, 'ram:GlobalID', $siren);
			$globalId->setAttribute('schemeID', '0002');
		}
		$this->append($dom, $parent, 'ram:Name', $this->cleanText($party->name));
		if ($siren !== '') {
			$specified = $this->append($dom, $parent, 'ram:SpecifiedLegalOrganization');
			$id = $this->append($dom, $specified, 'ram:ID', $siren);
			$id->setAttribute('schemeID', '0002');
		}
		if (!empty($party->email) || !empty($party->phone)) {
			$contact = $this->append($dom, $parent, 'ram:DefinedTradeContact');
			if (!empty($party->phone)) {
				$phone = $this->append($dom, $contact, 'ram:TelephoneUniversalCommunication');
				$this->append($dom, $phone, 'ram:CompleteNumber', $this->cleanText($party->phone));
			}
			if (!empty($party->email)) {
				$email = $this->append($dom, $contact, 'ram:EmailURIUniversalCommunication');
				$this->append($dom, $email, 'ram:URIID', $this->cleanText($party->email));
			}
		}
		$address = $this->append($dom, $parent, 'ram:PostalTradeAddress');
		$this->append($dom, $address, 'ram:PostcodeCode', $this->cleanText($party->zip));
		$this->append($dom, $address, 'ram:LineOne', $this->cleanText($party->address));
		$this->append($dom, $address, 'ram:CityName', $this->cleanText($party->town));
		$this->append($dom, $address, 'ram:CountryID', $this->countryCode($party));
		if (!empty($party->email)) {
			$communication = $this->append($dom, $parent, 'ram:URIUniversalCommunication');
			$emailUri = $this->append($dom, $communication, 'ram:URIID', $this->cleanText($party->email));
			$emailUri->setAttribute('schemeID', 'EM');
		}
		if (!empty($party->tva_intra)) {
			$taxRegistration = $this->append($dom, $parent, 'ram:SpecifiedTaxRegistration');
			$id = $this->append($dom, $taxRegistration, 'ram:ID', preg_replace('/\s+/', '', $party->tva_intra));
			$id->setAttribute('schemeID', 'VA');
		}
	}

	/**
	 * @param DOMDocument $dom DOM
	 * @param DOMNode     $settlement Settlement node
	 * @param Facture     $invoice Invoice
	 * @return void
	 */
	private function appendPaymentMeans($dom, $settlement, $invoice)
	{
		$means = $this->append($dom, $settlement, 'ram:SpecifiedTradeSettlementPaymentMeans');
		$this->append($dom, $means, 'ram:TypeCode', '30');
		if (!empty($invoice->mode_reglement_code)) {
			$this->append($dom, $means, 'ram:Information', $invoice->mode_reglement_code);
		}
		$bankAccount = $this->invoiceBankAccount($invoice);
		if (!empty($bankAccount['iban'])) {
			$account = $this->append($dom, $means, 'ram:PayeePartyCreditorFinancialAccount');
			$this->append($dom, $account, 'ram:IBANID', $bankAccount['iban']);
			if (!empty($bankAccount['bic'])) {
				$institution = $this->append($dom, $means, 'ram:PayeeSpecifiedCreditorFinancialInstitution');
				$this->append($dom, $institution, 'ram:BICID', $bankAccount['bic']);
			}
		}
	}

	/**
	 * @param DOMDocument $dom DOM
	 * @param DOMNode     $settlement Settlement node
	 * @param Facture     $invoice Invoice
	 * @return void
	 */
	private function appendTaxes($dom, $settlement, $invoice)
	{
		$taxes = array();
		foreach ((array) $invoice->lines as $line) {
			$rate = $this->num($line->tva_tx);
			$key = $this->formatNumber($rate, 2);
			if (!isset($taxes[$key])) {
				$taxes[$key] = array('basis' => 0.0, 'amount' => 0.0, 'rate' => $rate);
			}
			$taxes[$key]['basis'] += $this->num($line->total_ht);
			$taxes[$key]['amount'] += $this->num($line->total_tva);
		}
		foreach ($taxes as $taxData) {
			$tax = $this->append($dom, $settlement, 'ram:ApplicableTradeTax');
			$this->appendAmount($dom, $tax, 'ram:CalculatedAmount', $taxData['amount']);
			$this->append($dom, $tax, 'ram:TypeCode', 'VAT');
			$this->appendAmount($dom, $tax, 'ram:BasisAmount', $taxData['basis']);
			$this->append($dom, $tax, 'ram:CategoryCode', $this->vatCategory($taxData['rate']));
			$this->append($dom, $tax, 'ram:RateApplicablePercent', $this->formatNumber($taxData['rate'], 2));
		}
	}

	/**
	 * @param DOMDocument $dom DOM
	 * @param DOMNode     $settlement Settlement node
	 * @param Facture     $invoice Invoice
	 * @return void
	 */
	private function appendPaymentTerms($dom, $settlement, $invoice)
	{
		$terms = $this->append($dom, $settlement, 'ram:SpecifiedTradePaymentTerms');
		if (!empty($invoice->cond_reglement_doc)) {
			$this->append($dom, $terms, 'ram:Description', $this->cleanText($invoice->cond_reglement_doc));
		}
		$dueDate = $this->timestamp($invoice, array('date_lim_reglement', 'date'));
		$due = $this->append($dom, $terms, 'ram:DueDateDateTime');
		$this->appendDate($dom, $due, $dueDate);
	}

	/**
	 * @param DOMDocument $dom DOM
	 * @param DOMNode     $settlement Settlement node
	 * @param Facture     $invoice Invoice
	 * @param string      $currency Currency code
	 * @return void
	 */
	private function appendMonetarySummation($dom, $settlement, $invoice, $currency)
	{
		$sum = $this->append($dom, $settlement, 'ram:SpecifiedTradeSettlementHeaderMonetarySummation');
		$totalHt = $this->num($invoice->total_ht);
		$totalTva = $this->num($invoice->total_tva);
		$totalTtc = $this->num($invoice->total_ttc);
		$this->appendAmount($dom, $sum, 'ram:LineTotalAmount', $totalHt);
		$this->appendAmount($dom, $sum, 'ram:ChargeTotalAmount', 0);
		$this->appendAmount($dom, $sum, 'ram:AllowanceTotalAmount', 0);
		$this->appendAmount($dom, $sum, 'ram:TaxBasisTotalAmount', $totalHt);
		$this->appendAmount($dom, $sum, 'ram:TaxTotalAmount', $totalTva, $currency);
		$this->appendAmount($dom, $sum, 'ram:GrandTotalAmount', $totalTtc);
		$this->appendAmount($dom, $sum, 'ram:DuePayableAmount', $totalTtc);
	}

	/**
	 * @param DOMDocument $dom DOM
	 * @param DOMNode     $document Exchanged document node
	 * @param Facture     $invoice Invoice
	 * @return void
	 */
	private function appendFrenchMandatoryNotes($dom, $document, $invoice)
	{
		$notes = array(
			'PMT' => 'Indemnite forfaitaire pour frais de recouvrement : 40 EUR.',
			'PMD' => 'Penalites de retard exigibles selon les conditions legales et contractuelles applicables.',
			'AAB' => 'Aucun escompte pour paiement anticipe.',
		);
		if (!empty($invoice->note_public)) {
			$note = $this->append($dom, $document, 'ram:IncludedNote');
			$this->append($dom, $note, 'ram:Content', $this->cleanText($invoice->note_public));
			$this->append($dom, $note, 'ram:SubjectCode', 'AAI');
		}
		foreach ($notes as $code => $content) {
			$note = $this->append($dom, $document, 'ram:IncludedNote');
			$this->append($dom, $note, 'ram:Content', $content);
			$this->append($dom, $note, 'ram:SubjectCode', $code);
		}
	}

	/**
	 * @param DOMDocument $dom DOM
	 * @param DOMNode     $parent Parent node
	 * @param string      $name Node name
	 * @param float       $amount Amount
	 * @param string      $currency Currency
	 * @return DOMElement
	 */
	private function appendAmount($dom, $parent, $name, $amount, $currency = '')
	{
		$node = $this->append($dom, $parent, $name, $this->formatNumber($amount, 2));
		if ($currency !== '') {
			$node->setAttribute('currencyID', $currency);
		}
		return $node;
	}

	/**
	 * @param object $object Object
	 * @param array<int,string> $fields Field list
	 * @return int|false
	 */
	private function timestamp($object, $fields, $useNowAsFallback = true)
	{
		foreach ($fields as $field) {
			if (!empty($object->$field)) {
				return (int) $object->$field;
			}
		}
		return $useNowAsFallback ? dol_now() : false;
	}

	/**
	 * @param array<int,string> $missing Missing fields
	 * @param object            $party   Thirdparty-like object
	 * @param Translate|null    $langs   Language
	 * @param string            $type    Party type
	 * @return void
	 */
	private function validateTradeParty(&$missing, $party, $langs, $type)
	{
		$prefix = $type === 'seller' ? 'Seller' : 'Buyer';
		$fallbackPrefix = $type === 'seller' ? 'Vendeur' : 'Client';

		$this->requireValue($missing, $party, 'name', $this->label($langs, 'FacturxMissing'.$prefix.'Name', $fallbackPrefix.' : nom'));
		$this->requireValue($missing, $party, 'address', $this->label($langs, 'FacturxMissing'.$prefix.'Address', $fallbackPrefix.' : adresse'));
		$this->requireValue($missing, $party, 'zip', $this->label($langs, 'FacturxMissing'.$prefix.'Zip', $fallbackPrefix.' : code postal'));
		$this->requireValue($missing, $party, 'town', $this->label($langs, 'FacturxMissing'.$prefix.'Town', $fallbackPrefix.' : ville'));
		if (!$this->hasCountryCode($party)) {
			$missing[] = $this->label($langs, 'FacturxMissing'.$prefix.'Country', $fallbackPrefix.' : pays');
		}
		if ($this->countryCode($party) === 'FR' && $this->siren($party) === '') {
			$missing[] = $this->label($langs, 'FacturxMissing'.$prefix.'Siren', $fallbackPrefix.' : SIREN');
		}
	}

	/**
	 * @param array<int,string> $missing Missing fields
	 * @param object            $object  Object
	 * @param string            $field   Field name
	 * @param string            $label   Missing field label
	 * @return void
	 */
	private function requireValue(&$missing, $object, $field, $label)
	{
		if (!is_object($object) || $this->cleanText(isset($object->$field) ? $object->$field : '') === '') {
			$missing[] = $label;
		}
	}

	/**
	 * @param array<int,string> $missing Missing fields
	 * @param object            $object  Object
	 * @param string            $field   Field name
	 * @param string            $label   Missing field label
	 * @return void
	 */
	private function requireNumericValue(&$missing, $object, $field, $label)
	{
		if (!$this->hasNumericProperty($object, $field)) {
			$missing[] = $label;
		}
	}

	/**
	 * @param object $object Object
	 * @param string $field  Field name
	 * @return bool
	 */
	private function hasNumericProperty($object, $field)
	{
		return is_object($object) && isset($object->$field) && $object->$field !== '' && is_numeric(price2num($object->$field, 'MU'));
	}

	/**
	 * @param Facture $invoice Invoice
	 * @return array{iban:string,bic:string}
	 */
	private function invoiceBankAccount($invoice)
	{
		if (!defined('DOL_DOCUMENT_ROOT')) {
			return array('iban' => '', 'bic' => '');
		}
		require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';

		$bankid = 0;
		if (!empty($invoice->fk_account)) {
			$bankid = (int) $invoice->fk_account;
		} elseif (!empty($invoice->fk_bank)) {
			$bankid = (int) $invoice->fk_bank;
		} elseif (function_exists('getDolGlobalInt') && getDolGlobalInt('FACTURE_RIB_NUMBER')) {
			$bankid = (int) getDolGlobalInt('FACTURE_RIB_NUMBER');
		}
		if ($bankid <= 0) {
			return array('iban' => '', 'bic' => '');
		}

		$account = new Account($this->db);
		if ($account->fetch($bankid) <= 0) {
			return array('iban' => '', 'bic' => '');
		}
		return array(
			'iban' => preg_replace('/\s+/', '', (string) $account->iban),
			'bic' => preg_replace('/\s+/', '', (string) $account->bic),
		);
	}


	/**
	 * @param object|null $party Thirdparty-like object
	 * @return void
	 */
	private function loadThirdpartyOptionalFields($party)
	{
		if (is_object($party) && method_exists($party, 'fetch_optionals') && empty($party->array_options)) {
			$party->fetch_optionals();
		}
	}

	/**
	 * @param object $party Thirdparty-like object
	 * @return bool
	 */
	private function isEligibleBuyer($party)
	{
		return $this->partyFacturxType($party) === 'ENT';
	}

	/**
	 * @param object $party Thirdparty-like object
	 * @return string
	 */
	private function partyFacturxType($party)
	{
		if (!is_object($party)) {
			return '';
		}
		if (!empty($party->array_options['options_facturx_party_type'])) {
			return strtoupper((string) $party->array_options['options_facturx_party_type']);
		}
		return 'ENT';
	}

	/**
	 * @param object $party Thirdparty-like object
	 * @return bool
	 */
	private function hasCountryCode($party)
	{
		return is_object($party) && (!empty($party->country_code) || !empty($party->country_code_insee));
	}

	/**
	 * @param Translate|null $langs    Language
	 * @param string         $key      Translation key
	 * @param string         $fallback Fallback label
	 * @param mixed          $param    Optional parameter
	 * @return string
	 */
	private function label($langs, $key, $fallback, $param = null)
	{
		if (is_object($langs)) {
			$translated = $param === null ? $langs->transnoentities($key) : $langs->transnoentities($key, $param);
			if ($translated !== $key) {
				return $translated;
			}
		}
		return $param === null ? $fallback : sprintf($fallback, $param);
	}

	/**
	 * @param mixed $value Number-like value
	 * @return float
	 */
	private function num($value)
	{
		return (float) price2num($value, 'MU');
	}

	/**
	 * @param float $value Number
	 * @param int   $decimals Decimals
	 * @return string
	 */
	private function formatNumber($value, $decimals)
	{
		return number_format((float) $value, $decimals, '.', '');
	}

	/**
	 * @param string $text Text
	 * @return string
	 */
	private function cleanText($text)
	{
		return trim(preg_replace('/\s+/', ' ', dol_string_nohtmltag((string) $text)));
	}

	/**
	 * @param object $party Thirdparty-like object
	 * @return string
	 */
	private function countryCode($party)
	{
		if (!empty($party->country_code)) {
			return strtoupper($party->country_code);
		}
		if (!empty($party->country_code_insee)) {
			return strtoupper($party->country_code_insee);
		}
		return 'FR';
	}


	/**
	 * @param object $party Thirdparty-like object
	 * @return string
	 */
	private function siren($party)
	{
		if (!is_object($party) || empty($party->idprof1)) {
			return '';
		}
		$value = preg_replace('/\D+/', '', (string) $party->idprof1);
		if (strlen($value) === 14) {
			$value = substr($value, 0, 9);
		}
		return strlen($value) === 9 ? $value : '';
	}

	/**
	 * @param Facture $invoice  Invoice
	 * @param object  $customer Buyer
	 * @return string
	 */
	private function buyerReference($invoice, $customer)
	{
		foreach (array('ref_client', 'ref_customer') as $field) {
			if (!empty($invoice->$field)) {
				return $this->cleanText($invoice->$field);
			}
		}
		foreach (array('code_client', 'code_customer') as $field) {
			if (is_object($customer) && !empty($customer->$field)) {
				return $this->cleanText($customer->$field);
			}
		}
		return '';
	}

	/**
	 * @param float $rate VAT rate
	 * @return string
	 */
	private function vatCategory($rate)
	{
		return abs($rate) < 0.00001 ? 'Z' : 'S';
	}

	/**
	 * @param Facture $invoice Invoice
	 * @return string
	 */
	private function invoiceTypeCode($invoice)
	{
		return !empty($invoice->type) && (int) $invoice->type === 2 ? '381' : '380';
	}

	/**
	 * @param string $profile Profile
	 * @return string
	 */
	private function profileGuideline($profile)
	{
		$profile = strtoupper($profile);
		if ($profile === 'BASIC') {
			return 'urn:factur-x.eu:1p0:basic';
		}
		if ($profile === 'EXTENDED') {
			return 'urn:factur-x.eu:1p0:extended';
		}
		return 'urn:cen.eu:en16931:2017';
	}
}
