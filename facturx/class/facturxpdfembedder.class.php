<?php
/* Copyright */

/**
 * Append a Factur-X XML attachment to an existing PDF using an incremental update.
 */
class FacturxPdfEmbedder
{
	/** @var string */
	public $error = '';

	/** @var array<int,string> */
	public $errors = array();

	/**
	 * Embed XML file into PDF.
	 *
	 * @param string $pdfFile        PDF path
	 * @param string $xmlFile        XML path
	 * @param string $attachmentName Attachment filename
	 * @param string $profile        Factur-X profile
	 * @return bool
	 */
	public function embedXmlFile($pdfFile, $xmlFile, $attachmentName = 'factur-x.xml', $profile = 'EN16931')
	{
		$pdf = file_get_contents($pdfFile);
		$xml = file_get_contents($xmlFile);
		if ($pdf === false || $xml === false || $xml === '') {
			$this->error = 'Unable to read PDF or XML content';
			return false;
		}

		$root = $this->findRootObject($pdf);
		$catalog = $this->findObjectBody($pdf, $root);
		$startxref = $this->findStartXref($pdf);
		$maxobj = $this->findMaxObjectNumber($pdf);
		if ($root <= 0 || $catalog === '' || $startxref < 0 || $maxobj <= 0) {
			$this->error = 'Unable to parse generated PDF catalog';
			return false;
		}

		$embeddedObj = $maxobj + 1;
		$fileSpecObj = $maxobj + 2;
		$metadataObj = $maxobj + 3;
		$infoObj = $maxobj + 4;

		$xmp = $this->buildXmpPacket($attachmentName, $profile);
		$newCatalog = $this->injectCatalogEntries($catalog, $fileSpecObj, $metadataObj, $attachmentName);
		if ($newCatalog === '') {
			$this->error = 'Unable to update PDF catalog';
			return false;
		}

		$appendStart = strlen($pdf);
		$offsets = array();
		$body = "\n";

		$offsets[$embeddedObj] = $appendStart + strlen($body);
		$compressedXml = gzcompress($xml);
		$stream = $compressedXml === false ? $xml : $compressedXml;
		$filter = $compressedXml === false ? '' : ' /Filter /FlateDecode';
		$body .= $embeddedObj." 0 obj\n";
		$body .= '<< /Type /EmbeddedFile /Subtype /text#2Fxml'.$filter.' /Length '.strlen($stream).' /Params << /Size '.strlen($xml).' /ModDate '.$this->pdfDate().' >> >>'."\n";
		$body .= "stream\n".$stream."\nendstream\nendobj\n";

		$offsets[$fileSpecObj] = $appendStart + strlen($body);
		$escapedName = $this->pdfString($attachmentName);
		$body .= $fileSpecObj." 0 obj\n";
		$body .= '<< /Type /Filespec /F '.$escapedName.' /UF '.$this->pdfUtf16String($attachmentName).' /Desc '.$this->pdfString('Factur-X invoice data').' /AFRelationship /Alternative /EF << /F '.$embeddedObj.' 0 R /UF '.$embeddedObj.' 0 R >> >>'."\n";
		$body .= "endobj\n";

		$offsets[$metadataObj] = $appendStart + strlen($body);
		$body .= $metadataObj." 0 obj\n";
		$body .= '<< /Type /Metadata /Subtype /XML /Length '.strlen($xmp)." >>\n";
		$body .= "stream\n".$xmp."\nendstream\nendobj\n";

		$offsets[$infoObj] = $appendStart + strlen($body);
		$body .= $infoObj." 0 obj\n".$this->buildInfoDictionary()."\nendobj\n";

		$offsets[$root] = $appendStart + strlen($body);
		$body .= $root." 0 obj\n".$newCatalog."\nendobj\n";

		$xrefOffset = $appendStart + strlen($body);
		$body .= "xref\n";
		$body .= $root." 1\n".$this->xrefLine($offsets[$root])."\n";
		$body .= $embeddedObj." 4\n".$this->xrefLine($offsets[$embeddedObj])."\n".$this->xrefLine($offsets[$fileSpecObj])."\n".$this->xrefLine($offsets[$metadataObj])."\n".$this->xrefLine($offsets[$infoObj])."\n";
		$body .= "trailer\n";
		$body .= '<< /Size '.($infoObj + 1).' /Root '.$root.' 0 R /Info '.$infoObj.' 0 R /Prev '.$startxref.' /ID '.$this->fileIdentifiers($pdf, $xml)." >>\n";
		$body .= "startxref\n".$xrefOffset."\n%%EOF\n";

		return file_put_contents($pdfFile, $body, FILE_APPEND | LOCK_EX) !== false;
	}

	/**
	 * @param string $pdf PDF content
	 * @return int
	 */
	private function findRootObject($pdf)
	{
		if (preg_match('/\/Root\s+(\d+)\s+0\s+R\b/s', $pdf, $m)) {
			return (int) $m[1];
		}
		return 0;
	}

	/**
	 * @param string $pdf PDF content
	 * @param int    $objectNumber Object number
	 * @return string
	 */
	private function findObjectBody($pdf, $objectNumber)
	{
		$pattern = '/(?:^|\n)'.$objectNumber.'\s+0\s+obj\s*(.*?)\s*endobj/s';
		if (preg_match($pattern, $pdf, $m)) {
			return trim($m[1]);
		}
		return '';
	}

	/**
	 * @param string $pdf PDF content
	 * @return int
	 */
	private function findStartXref($pdf)
	{
		if (preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/s', $pdf, $m)) {
			return (int) $m[1];
		}
		return -1;
	}

	/**
	 * @param string $pdf PDF content
	 * @param string $xml XML content
	 * @return string
	 */
	private function fileIdentifiers($pdf, $xml)
	{
		if (preg_match('/\/ID\s*\[\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*\]/s', $pdf, $m)) {
			return '[<'.strtoupper($m[1]).'> <'.strtoupper($m[2]).'>]';
		}
		$first = strtoupper(md5(substr($pdf, 0, 1024).strlen($pdf)));
		$second = strtoupper(md5($pdf.$xml.gmdate('c')));
		return '[<'.$first.'> <'.$second.'>]';
	}

	/**
	 * @param string $pdf PDF content
	 * @return int
	 */
	private function findMaxObjectNumber($pdf)
	{
		preg_match_all('/(?:^|\n)(\d+)\s+0\s+obj\b/s', $pdf, $m);
		if (empty($m[1])) {
			return 0;
		}
		return max(array_map('intval', $m[1]));
	}

	/**
	 * @param string $catalog Catalog object body
	 * @param int    $fileSpecObj File specification object
	 * @param int    $metadataObj Metadata object
	 * @param string $attachmentName Attachment filename
	 * @return string
	 */
	private function injectCatalogEntries($catalog, $fileSpecObj, $metadataObj, $attachmentName)
	{
		$catalog = preg_replace('/\s*\/Names\s*<<.*?>>/s', '', $catalog);
		$catalog = preg_replace('/\s*\/AF\s*\[.*?\]/s', '', $catalog);
		$catalog = preg_replace('/\s*\/Metadata\s+\d+\s+0\s+R/s', '', $catalog);
		$catalog = preg_replace('/\s*\/Lang\s*(?:\([^)]*\)|<[^>]*>)/s', '', $catalog);
		if (!is_string($catalog) || substr($catalog, 0, 2) !== '<<' || substr($catalog, -2) !== '>>') {
			return '';
		}

		$insert = ' /Names << /EmbeddedFiles << /Names ['.$this->pdfString($attachmentName).' '.$fileSpecObj.' 0 R] >> >>';
		$insert .= ' /AF ['.$fileSpecObj.' 0 R] /Metadata '.$metadataObj.' 0 R /Lang '.$this->pdfString('fr-FR');
		return substr($catalog, 0, -2).$insert.' >>';
	}

	/**
	 * @param int $offset Byte offset
	 * @return string
	 */
	private function xrefLine($offset)
	{
		return sprintf('%010d 00000 n ', $offset);
	}

	/**
	 * @param string $value Text
	 * @return string
	 */
	private function pdfString($value)
	{
		return '('.str_replace(array('\\', '(', ')'), array('\\\\', '\\(', '\\)'), $value).')';
	}

	/**
	 * @param string $value Text
	 * @return string
	 */
	private function pdfUtf16String($value)
	{
		if (function_exists('mb_convert_encoding')) {
			return '<FEFF'.strtoupper(bin2hex(mb_convert_encoding($value, 'UTF-16BE', 'UTF-8'))).'>';
		}
		return $this->pdfString($value);
	}

	/**
	 * @return string
	 */
	private function pdfDate()
	{
		return "(D:".gmdate('YmdHis')."+00'00')";
	}

	/**
	 * @param string $attachmentName Attachment filename
	 * @param string $profile        Factur-X profile
	 * @return string
	 */
	private function buildXmpPacket($attachmentName, $profile)
	{
		$name = htmlspecialchars($attachmentName, ENT_XML1 | ENT_COMPAT, 'UTF-8');
		$conformance = htmlspecialchars($this->xmpConformanceLevel($profile), ENT_XML1 | ENT_COMPAT, 'UTF-8');
		$now = gmdate('Y-m-d\TH:i:s\Z');
		$fxNamespace = 'urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#';

		return '<?xpacket begin="" id="W5M0MpCehiHzreSzNTczkc9d"?>'."\n"
			.'<x:xmpmeta xmlns:x="adobe:ns:meta/">'."\n"
			.'<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'."\n"
			.'<rdf:Description rdf:about="" xmlns:xmp="http://ns.adobe.com/xap/1.0/">'."\n"
			.'<xmp:CreatorTool>Dolibarr Factur-X module</xmp:CreatorTool>'."\n"
			.'<xmp:MetadataDate>'.$now.'</xmp:MetadataDate>'."\n"
			.'</rdf:Description>'."\n"
			.'<rdf:Description rdf:about="" xmlns:pdf="http://ns.adobe.com/pdf/1.3/">'."\n"
			.'<pdf:Producer>Dolibarr Factur-X module</pdf:Producer>'."\n"
			.'</rdf:Description>'."\n"
			.'<rdf:Description rdf:about="" xmlns:dc="http://purl.org/dc/elements/1.1/">'."\n"
			.'<dc:title><rdf:Alt><rdf:li xml:lang="x-default">Factur-X invoice</rdf:li></rdf:Alt></dc:title>'."\n"
			.'</rdf:Description>'."\n"
			.'<rdf:Description rdf:about="" xmlns:pdfaid="http://www.aiim.org/pdfa/ns/id/" pdfaid:part="3" pdfaid:conformance="B"/>'."\n"
			.'<rdf:Description rdf:about="" xmlns:fx="'.$fxNamespace.'" fx:DocumentFileName="'.$name.'" fx:DocumentType="INVOICE" fx:Version="1.0" fx:ConformanceLevel="'.$conformance.'"/>'."\n"
			.$this->buildXmpExtensionSchemas($fxNamespace)
			.'</rdf:RDF>'."\n"
			.'</x:xmpmeta>'."\n"
			.'<?xpacket end="w"?>';
	}

	/**
	 * @param string $fxNamespace Factur-X XMP namespace
	 * @return string
	 */
	private function buildXmpExtensionSchemas($fxNamespace)
	{
		$properties = array(
			'DocumentFileName' => 'Name of the embedded XML invoice file',
			'DocumentType' => 'Type of the embedded document',
			'Version' => 'Factur-X version',
			'ConformanceLevel' => 'Factur-X conformance level',
		);

		$xmp = '<rdf:Description rdf:about="" xmlns:pdfaExtension="http://www.aiim.org/pdfa/ns/extension/" xmlns:pdfaSchema="http://www.aiim.org/pdfa/ns/schema#" xmlns:pdfaProperty="http://www.aiim.org/pdfa/ns/property#">'."\n";
		$xmp .= '<pdfaExtension:schemas><rdf:Bag><rdf:li rdf:parseType="Resource">'."\n";
		$xmp .= '<pdfaSchema:schema>Factur-X PDFA Extension Schema</pdfaSchema:schema>'."\n";
		$xmp .= '<pdfaSchema:namespaceURI>'.$fxNamespace.'</pdfaSchema:namespaceURI>'."\n";
		$xmp .= '<pdfaSchema:prefix>fx</pdfaSchema:prefix>'."\n";
		$xmp .= '<pdfaSchema:property><rdf:Seq>'."\n";
		foreach ($properties as $name => $description) {
			$xmp .= '<rdf:li rdf:parseType="Resource">'."\n";
			$xmp .= '<pdfaProperty:name>'.$name.'</pdfaProperty:name>'."\n";
			$xmp .= '<pdfaProperty:valueType>Text</pdfaProperty:valueType>'."\n";
			$xmp .= '<pdfaProperty:category>external</pdfaProperty:category>'."\n";
			$xmp .= '<pdfaProperty:description>'.$description.'</pdfaProperty:description>'."\n";
			$xmp .= '</rdf:li>'."\n";
		}
		$xmp .= '</rdf:Seq></pdfaSchema:property>'."\n";
		$xmp .= '</rdf:li></rdf:Bag></pdfaExtension:schemas>'."\n";
		$xmp .= '</rdf:Description>'."\n";
		return $xmp;
	}

	/**
	 * @return string
	 */
	private function buildInfoDictionary()
	{
		$date = $this->pdfDate();
		return '<< /Title '.$this->pdfString('Factur-X invoice').' /Producer '.$this->pdfString('Dolibarr Factur-X module').' /Creator '.$this->pdfString('Dolibarr').' /ModDate '.$date.' /CreationDate '.$date.' >>';
	}

	/**
	 * @param string $profile Factur-X profile
	 * @return string
	 */
	private function xmpConformanceLevel($profile)
	{
		$profile = strtoupper((string) $profile);
		if ($profile === 'BASIC') {
			return 'BASIC';
		}
		if ($profile === 'EXTENDED') {
			return 'EXTENDED';
		}
		return 'EN 16931';
	}
}
