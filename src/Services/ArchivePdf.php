<?php

namespace ShopRex\Services;

/**
 * tFPDF plus what makes an e-invoice out of a PDF: the XML data as an attachment, and the format
 * PDF/A-3, which is made for archives. That one wants everything in the file that is needed to show
 * it the same way in many years: the fonts (tFPDF does that), a description of the colors and a
 * description of the document that programs can read.
 *
 * Without attach() it writes the same file as tFPDF.
 */
final class ArchivePdf extends \tFPDF
{
    /** Name of the attachment; programs look for exactly this one. */
    private const FILE = 'factur-x.xml';

    /** @var string|null The attached XML */
    private ?string $xml = null;
    /** @var array<string, int> Numbers of the additional objects in the PDF */
    private array $objects = [];

    /**
     * Attaches the data of the invoice.
     *
     * @param string $xml   From EInvoice
     * @param string $title Title of the document, e.g. "Invoice 2027-1"
     * @return void
     */
    public function attach(string $xml, string $title): void
    {
        $this->xml = $xml;
        $this->SetTitle($title, true);
        $this->PDFVersion = '1.7';
    }

    /**
     * The first lines of the file. The four strange characters tell programs that copy files that
     * this is not a text.
     *
     * @return void
     */
    protected function _putheader()
    {
        parent::_putheader();
        if ($this->xml !== null) {
            $this->_put("%\xE2\xE3\xCF\xD3");
        }
    }

    /**
     * Writes fonts and images, and then the attachment, the colors and the description.
     *
     * @return void
     */
    protected function _putresources()
    {
        parent::_putresources();
        if ($this->xml === null) {
            return;
        }
        $this->object('file', '/Type /EmbeddedFile /Subtype /text#2Fxml /Params <</Size ' . strlen($this->xml) . ' /ModDate ' . $this->_textstring($this->pdfDate()) . '>>', $this->xml);
        // "Alternative": the same invoice in another form
        $this->object('attachment', '/Type /Filespec /F (' . self::FILE . ') /UF (' . self::FILE . ') /Desc (ZUGFeRD / Factur-X) /AFRelationship /Alternative /EF <</F ' . $this->objects['file'] . ' 0 R /UF ' . $this->objects['file'] . ' 0 R>>');
        $this->object('colors', '/N 3', self::colorProfile());
        $this->object('description', '/Type /Metadata /Subtype /XML', $this->description());
    }

    /**
     * The catalog is where programs start to read: it points to everything else.
     *
     * @return void
     */
    protected function _putcatalog()
    {
        parent::_putcatalog();
        if ($this->xml !== null) {
            $file = $this->objects['attachment'] . ' 0 R';
            $this->_put('/Metadata ' . $this->objects['description'] . ' 0 R');
            $this->_put('/OutputIntents [<</Type /OutputIntent /S /GTS_PDFA1 /OutputConditionIdentifier (sRGB) /Info (sRGB) /DestOutputProfile ' . $this->objects['colors'] . ' 0 R>>]');
            $this->_put('/Names <</EmbeddedFiles <</Names [(' . self::FILE . ') ' . $file . ']>>>>');
            $this->_put("/AF [$file]");
        }
    }

    /**
     * The end of the file, with an ID for it.
     *
     * @return void
     */
    protected function _puttrailer()
    {
        parent::_puttrailer();
        if ($this->xml !== null) {
            $id = md5($this->buffer);
            $this->_put("/ID [<$id><$id>]");
        }
    }

    /**
     * Writes one object and remembers its number.
     *
     * @param string      $name    What to remember it as
     * @param string      $entries What describes it
     * @param string|null $stream  Its content, null if it has none
     * @return void
     */
    private function object(string $name, string $entries, ?string $stream = null): void
    {
        $this->_newobj();
        $this->objects[$name] = $this->n;
        $this->_put("<<$entries" . ($stream === null ? '' : ' /Length ' . strlen($stream)) . '>>');
        if ($stream !== null) {
            $this->_putstream($stream);
        }
        $this->_put('endobj');
    }

    /**
     * When the file was written, in the same way as tFPDF writes it into the document information.
     *
     * @return string
     */
    private function pdfDate(): string
    {
        $date = date('YmdHisO', $this->CreationDate);
        return 'D:' . substr($date, 0, -2) . "'" . substr($date, -2) . "'";
    }

    /**
     * Describes the document in XMP, an XML format: which kind of PDF it is, title and date as in
     * the document information, and that there is an invoice inside. The long part explains the
     * four fields of the latter, because PDF/A only knows its own ones.
     *
     * @return string
     */
    private function description(): string
    {
        $text = fn (string $key): string => htmlspecialchars((string)($this->metadata[$key] ?? ''), ENT_XML1);
        $date = date('c', $this->CreationDate);
        $fields = '';
        foreach (['DocumentFileName' => 'name of the embedded XML invoice file', 'DocumentType' => 'INVOICE', 'Version' => 'version of the Factur-X XML schema', 'ConformanceLevel' => 'conformance level of the embedded data'] as $name => $meaning) {
            $fields .= "<rdf:li rdf:parseType=\"Resource\"><pdfaProperty:name>$name</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>$meaning</pdfaProperty:description></rdf:li>";
        }
        $fx = 'urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#';
        return "<?xpacket begin=\"\u{FEFF}\" id=\"W5M0MpCehiHzreSzNTczkc9d\"?>\n<x:xmpmeta xmlns:x=\"adobe:ns:meta/\"><rdf:RDF xmlns:rdf=\"http://www.w3.org/1999/02/22-rdf-syntax-ns#\">\n"
            . "<rdf:Description rdf:about=\"\" xmlns:pdfaid=\"http://www.aiim.org/pdfa/ns/id/\"><pdfaid:part>3</pdfaid:part><pdfaid:conformance>B</pdfaid:conformance></rdf:Description>\n"
            . '<rdf:Description rdf:about="" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title><rdf:Alt><rdf:li xml:lang="x-default">' . $text('Title') . "</rdf:li></rdf:Alt></dc:title></rdf:Description>\n"
            . '<rdf:Description rdf:about="" xmlns:pdf="http://ns.adobe.com/pdf/1.3/"><pdf:Producer>' . $text('Producer') . "</pdf:Producer></rdf:Description>\n"
            . '<rdf:Description rdf:about="" xmlns:xmp="http://ns.adobe.com/xap/1.0/"><xmp:CreatorTool>' . $text('Creator') . "</xmp:CreatorTool><xmp:CreateDate>$date</xmp:CreateDate></rdf:Description>\n"
            . '<rdf:Description rdf:about="" xmlns:pdfaExtension="http://www.aiim.org/pdfa/ns/extension/" xmlns:pdfaSchema="http://www.aiim.org/pdfa/ns/schema#" xmlns:pdfaProperty="http://www.aiim.org/pdfa/ns/property#"><pdfaExtension:schemas><rdf:Bag><rdf:li rdf:parseType="Resource">'
            . "<pdfaSchema:schema>Factur-X PDFA Extension Schema</pdfaSchema:schema><pdfaSchema:namespaceURI>$fx</pdfaSchema:namespaceURI><pdfaSchema:prefix>fx</pdfaSchema:prefix><pdfaSchema:property><rdf:Seq>$fields</rdf:Seq></pdfaSchema:property></rdf:li></rdf:Bag></pdfaExtension:schemas></rdf:Description>\n"
            . "<rdf:Description rdf:about=\"\" xmlns:fx=\"$fx\"><fx:DocumentType>INVOICE</fx:DocumentType><fx:DocumentFileName>" . self::FILE . "</fx:DocumentFileName><fx:Version>1.0</fx:Version><fx:ConformanceLevel>EN 16931</fx:ConformanceLevel></rdf:Description>\n"
            . "</rdf:RDF></x:xmpmeta>\n<?xpacket end=\"w\"?>";
    }

    /**
     * What red, green and blue mean: the usual colors of screens (sRGB) as an ICC profile. It is
     * calculated here, so that no file from somebody else is needed.
     *
     * @return string
     */
    private static function colorProfile(): string
    {
        // Numbers in such a profile are whole ones: 65536 stands for 1.
        $xyz = fn (float ...$v): string => "XYZ \0\0\0\0" . pack('N3', ...array_map(fn ($x) => (int)round($x * 65536) & 0xFFFFFFFF, $v));
        // How bright a color value is: 1024 steps of the curve that the sRGB standard describes
        $curve = "curv\0\0\0\0" . pack('N', 1024);
        for ($i = 0; $i < 1024; $i++) {
            $x = $i / 1023;
            $curve .= pack('n', (int)round(($x <= 0.04045 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4) * 65535));
        }
        $name = 'sRGB';
        $tags = [
            'desc' => "desc\0\0\0\0" . pack('N', strlen($name) + 1) . "$name\0" . str_repeat("\0", 4 + 4 + 2 + 1 + 67),
            'cprt' => "text\0\0\0\0No copyright\0",
            'wtpt' => $xyz(0.9642, 1.0, 0.8249), // white, and then the three colors
            'rXYZ' => $xyz(0.4360, 0.2225, 0.0139), 'gXYZ' => $xyz(0.3851, 0.7169, 0.0971), 'bXYZ' => $xyz(0.1431, 0.0606, 0.7139),
            'rTRC' => $curve, 'gTRC' => $curve, 'bTRC' => $curve,
        ];
        // A list of the parts with their positions comes first, then the parts themselves. Equal
        // ones are stored only once.
        $list = pack('N', count($tags));
        $data = '';
        $positions = [];
        $start = 128 + 4 + 12 * count($tags);
        foreach ($tags as $tag => $content) {
            if (!isset($positions[$content])) {
                $positions[$content] = $start + strlen($data);
                $data .= str_pad($content, (int)ceil(strlen($content) / 4) * 4, "\0");
            }
            $list .= $tag . pack('N2', $positions[$content], strlen($content));
        }
        // The header is 128 bytes long: size, version 2.1, kind (screen), colors, date, signature, ...
        $header = pack('N', $start + strlen($data)) . "\0\0\0\0" . pack('N', 0x02100000) . 'mntrRGB XYZ ' . pack('n6', 2027, 1, 1, 0, 0, 0) . 'acsp' . str_repeat("\0", 28)
            . pack('N3', 63190, 65536, 54061); // the white that all profiles refer to
        return str_pad($header, 128, "\0") . $list . $data;
    }
}
