<?php

namespace ShopRex\Services;

/**
 * What the shop's PDFs (invoices, shipping papers, annual report, legal
 * documents) need, on top of tFPDF: text at a position, lines and line
 * breaks, on A4 pages. The embedded DejaVu font covers all European
 * languages including Greek and Cyrillic, but not e.g. Arabic or Chinese.
 *
 * Positions are in points (1/72 inch) from the bottom left of the page.
 */
final class SimplePdf
{
    /** @var ArchivePdf */
    private ArchivePdf $pdf;

    /**
     * Starts the document with one blank page ready to draw on.
     */
    public function __construct()
    {
        $this->pdf = new ArchivePdf('P', 'pt', 'A4');
        $this->pdf->SetAutoPageBreak(false); // the callers know where a page may end
        $this->pdf->SetCreator('shopRex', true);
        $this->pdf->AddFont('DejaVu', '', 'DejaVuSansCondensed.ttf', true);
        $this->pdf->AddFont('DejaVu', 'B', 'DejaVuSansCondensed-Bold.ttf', true);
        $this->addPage();
    }

    /**
     * Appends a blank page, which everything is drawn on from now on.
     *
     * @return void
     */
    public function addPage(): void
    {
        $this->pdf->AddPage();
    }

    /**
     * In points, the unit of PDF: 72 points are one inch.
     *
     * @return float
     */
    public function pageWidth(): float
    {
        return $this->pdf->GetPageWidth();
    }

    /**
     * In points.
     *
     * @return float
     */
    public function pageHeight(): float
    {
        return $this->pdf->GetPageHeight();
    }

    /**
     * One line of text with its baseline at $y. Colors go from 0 to 1.
     *
     * @param float                 $x    Distance from the left
     * @param float                 $y    Distance from the bottom of the page
     * @param string                $text The text
     * @param float                 $size Font size in points
     * @param bool                  $bold Whether to write in bold
     * @param array<int, int|float> $rgb  Color as red, green and blue, each from 0 to 1
     * @return void
     */
    public function text(float $x, float $y, string $text, float $size = 10, bool $bold = false, array $rgb = [0, 0, 0]): void
    {
        $this->pdf->SetFont('DejaVu', $bold ? 'B' : '', $size);
        $this->pdf->SetTextColor(...array_map(fn ($part) => (int)round($part * 255), $rgb));
        $this->pdf->Text($x, $this->pageHeight() - $y, self::printable($text));
    }

    /**
     * Like text(), but ending at $right - for columns of numbers.
     *
     * @param float                 $right Right edge of the text
     * @param float                 $y     Distance from the bottom of the page
     * @param string                $text  The text
     * @param float                 $size  Font size in points
     * @param bool                  $bold  Whether to write in bold
     * @param array<int, int|float> $rgb   Color as red, green and blue, each from 0 to 1
     * @return void
     */
    public function textRight(float $right, float $y, string $text, float $size = 10, bool $bold = false, array $rgb = [0, 0, 0]): void
    {
        $this->pdf->SetFont('DejaVu', $bold ? 'B' : '', $size);
        $this->text($right - $this->pdf->GetStringWidth(self::printable($text)), $y, $text, $size, $bold, $rgb);
    }

    /**
     * A straight line from ($x1,$y1) to ($x2,$y2).
     *
     * @param float                 $x1    Start: distance from the left
     * @param float                 $y1    Start: distance from the bottom
     * @param float                 $x2    End: distance from the left
     * @param float                 $y2    End: distance from the bottom
     * @param float                 $width Thickness of the line
     * @param array<int, int|float> $rgb   Color as red, green and blue, each from 0 to 1
     * @return void
     */
    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.5, array $rgb = [0.8, 0.8, 0.8]): void
    {
        $this->pdf->SetLineWidth($width);
        $this->pdf->SetDrawColor(...array_map(fn ($part) => (int)round($part * 255), $rgb));
        $this->pdf->Line($x1, $this->pageHeight() - $y1, $x2, $this->pageHeight() - $y2);
    }

    /**
     * Breaks a text between words into lines no wider than $maxWidth. A word
     * that is too long by itself is broken, too.
     *
     * @param string $text     Text to break into lines
     * @param float  $maxWidth Greatest width of a line
     * @param float  $size     Font size in points
     * @param bool   $bold     Whether to write in bold
     * @return string[] at least one line, which may be empty
     */
    public function wrapText(string $text, float $maxWidth, float $size = 10, bool $bold = false): array
    {
        // How wide a text is depends on the font, so set that first.
        $this->pdf->SetFont('DejaVu', $bold ? 'B' : '', $size);
        $fits = fn (string $line): bool => $this->pdf->GetStringWidth($line) <= $maxWidth;
        $lines = [];
        $line = '';
        // Add word after word, as long as the line fits. [^\S\x{A0}] means: break at any space, but
        // not at a non-breaking one.
        foreach (preg_split('/[^\S\x{A0}]+/u', trim(self::printable($text))) ?: [] as $word) {
            if ($line !== '' && !$fits("$line $word")) {
                $lines[] = $line;
                $line = '';
            }
            $line = $line === '' ? $word : "$line $word";
            // One word alone is too wide: take as many letters as fit, and go on with the rest.
            while (!$fits($line) && mb_strlen($line) > 1) {
                $length = mb_strlen($line) - 1;
                while ($length > 1 && !$fits(mb_substr($line, 0, $length))) {
                    $length--;
                }
                $lines[] = mb_substr($line, 0, $length);
                $line = mb_substr($line, $length);
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        return $lines ?: [''];
    }

    /**
     * The finished file.
     *
     * @param string|null $xml   Data of an e-invoice to put into it
     * @param string      $title Title of the document, only used together with that
     * @return string
     */
    public function output(?string $xml = null, string $title = ''): string
    {
        if ($xml !== null) {
            $this->pdf->attach($xml, self::printable($title));
        }
        return $this->pdf->Output('S');
    }

    /**
     * Valid UTF-8 on one line. tFPDF can't handle characters beyond U+FFFF, which are mostly emojis.
     *
     * @param string $text The text
     * @return string
     */
    private static function printable(string $text): string
    {
        return (string)preg_replace(['/[\x{10000}-\x{10FFFF}]/u', '/[\p{Cc}]+/u'], ['?', ' '], mb_scrub($text, 'UTF-8'));
    }
}
