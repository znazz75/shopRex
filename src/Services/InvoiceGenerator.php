<?php

namespace ShopRex\Services;

use ShopRex\Support\DbLock;

/**
 * Builds a VAT-aware PDF invoice for an order, in the order's language.
 * Saved under storage/invoices/ (never directly web-accessible - see
 * storage/invoices/.htaccess - always served through the storefront's
 * /order/{orderNumber}/invoice route, which checks the requester owns the
 * order or is an admin).
 *
 * The drawing itself is InvoicePdf's job.
 */
final class InvoiceGenerator
{
    /**
     * Generate the PDF, save it, and record it in the invoices table.
     * Safe to call more than once for the same order (e.g. a retry) -
     * replaces the previous file/row rather than accumulating duplicates.
     *
     * @param array<string, mixed>             $order     Row from the orders table
     * @param array<int, array<string, mixed>> $items     Rows from the order_items table
     * @param NumberSequenceService            $sequences Hands out consecutive numbers
     * @return array{invoice_number: string, pdf_path: string}
     * @throws \RuntimeException
     */
    public static function generateForOrder(array $order, array $items, NumberSequenceService $sequences): array
    {
        $language = InvoicePdf::languageOf($order);

        // The invoice number is admin-configurable (Admin -> Numbering,
        // Services\NumberSequenceService) rather than a fixed
        // 'INV-{year}-{order id}' format, but the "safe to call again for
        // the same order" contract this docblock promises still has to
        // hold: check for an already-issued number FIRST and reuse it if
        // found, rather than allocating a fresh sequence number (and a
        // fresh gap) on every retry - only a genuinely new order (no
        // invoices row yet) consumes a new number.
        // A second call for the same order waits, and then finds the number of the first
        $lock = 'invoice-' . $order['id'];
        if (!DbLock::take(db(), $lock, 20)) {
            throw new \RuntimeException(__('invoice.in_progress'));
        }
        try {
            return self::generate($order, $items, $sequences, $language);
        } finally {
            DbLock::release(db(), $lock);
        }
    }

    /**
     * Creates the PDF. An order keeps its invoice number for good, so generating
     * it again uses the same one.
     *
     * @param array<string, mixed>             $order     Row from the orders table
     * @param array<int, array<string, mixed>> $items     Rows from the order_items table
     * @param NumberSequenceService            $sequences Hands out consecutive numbers
     * @param string                           $language  Language code, e.g. "de"
     * @return array{invoice_number: string, pdf_path: string}
     * @throws \RuntimeException
     */
    private static function generate(array $order, array $items, NumberSequenceService $sequences, string $language): array
    {
        $existingStmt = db()->prepare('SELECT invoice_number FROM invoices WHERE order_id = ?');
        $existingStmt->execute([$order['id']]);
        $invoiceNumber = $existingStmt->fetchColumn();
        if ($invoiceNumber === false) {
            $invoiceNumber = $sequences->next('invoice');
        }

        // For companies: the same as data, inside the PDF and for authorities as a file of its own.
        // If that fails, there is still the usual invoice.
        $xml = $xmlFile = null;
        try {
            if (EInvoice::isFor($order)) {
                $eInvoice = new EInvoice($order, $items, $invoiceNumber, $language);
                $xml = $eInvoice->xml(false);
                $xmlFile = EInvoice::needsFile($order) ? $eInvoice->xml(true) : null;
            }
        } catch (\Throwable $e) {
            \ShopRex\Support\ErrorLog::write("no e-invoice", $e, [$invoiceNumber]);
        }
        $pdf = (new InvoicePdf($order, $items, $invoiceNumber, $language))->output($xml);

        // Make sure storage/invoices/ exists before trying to write into it
        // (e.g. on a very first invoice ever generated) - @ suppresses the
        // warning if it already exists or a race with another request just
        // created it first.
        if (!is_dir(INVOICE_DIR)) {
            @mkdir(INVOICE_DIR, 0755, true);
        }
        // The number's format is configurable and may contain a slash.
        $filePath = INVOICE_DIR . preg_replace('/[^\p{L}\p{N}._-]+/u', '-', $invoiceNumber) . '.pdf';
        if (file_put_contents($filePath, $pdf, LOCK_EX) === false) {
            \ShopRex\Support\ErrorLog::write("could not write an invoice to " . basename(dirname($filePath)) . "/");
            throw new \RuntimeException(__('invoice.not_written'));
        }
        $xmlPath = substr($filePath, 0, -4) . '.xml';
        if ($xmlFile !== null) {
            file_put_contents($xmlPath, $xmlFile, LOCK_EX);
        } elseif (is_file($xmlPath)) {
            unlink($xmlPath); // the order was changed, and the old data is wrong now
        }

        // $invoiceNumber above is the existing row's number on a retry (not
        // a freshly allocated one), so this INSERT still hits the UNIQUE
        // constraint on invoice_number for that case and cleanly updates
        // the existing row/file in place instead of erroring or duplicating.
        $stmt = db()->prepare(
            'INSERT INTO invoices (order_id, invoice_number, language, pdf_path) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE language = VALUES(language), pdf_path = VALUES(pdf_path)'
        );
        $stmt->execute([$order['id'], $invoiceNumber, $language, basename($filePath)]);

        return ['invoice_number' => $invoiceNumber, 'pdf_path' => basename($filePath)];
    }

    /**
     * Sends an invoice to the browser, for the page of the order in the shop and in the back office.
     * Who may have it is checked before.
     *
     * @param array<string, mixed>|null $invoice Row from the invoices table, null if there is none yet
     * @param bool                      $isXml   Whether the data of an e-invoice is wanted, which only some have
     * @return \ShopRex\Core\Response
     */
    public static function response(?array $invoice, bool $isXml): \ShopRex\Core\Response
    {
        $path = $invoice ? ($isXml ? self::xmlFile($invoice) : self::file($invoice)) : null;
        if ($path === null) {
            return \ShopRex\Core\Response::error(__('order.invoice_not_ready'), 404);
        }
        $content = (string)file_get_contents($path);
        return \ShopRex\Core\Response::html($content)
            ->withHeader('Content-Type', $isXml ? 'application/xml' : 'application/pdf')
            ->withHeader('Content-Disposition', ($isXml ? 'attachment' : 'inline') . '; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $invoice['invoice_number']) . ($isXml ? '.xml"' : '.pdf"'))
            ->withHeader('Content-Length', (string)strlen($content))
            // Browsers must not guess another type from the content
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }

    /**
     * Path of the PDF of a row from the invoices table, or null if it's missing.
     *
     * @param array<string, mixed> $invoice Row from the invoices table
     * @return string|null
     */
    public static function file(array $invoice): ?string
    {
        $path = INVOICE_DIR . basename($invoice['pdf_path']);
        return is_file($path) ? $path : null;
    }

    /**
     * Path of the XML file (XRechnung) that belongs to it, or null if there is none.
     *
     * @param array<string, mixed> $invoice Row from the invoices table
     * @return string|null
     */
    public static function xmlFile(array $invoice): ?string
    {
        $path = INVOICE_DIR . basename($invoice['pdf_path'], '.pdf') . '.xml';
        return is_file($path) ? $path : null;
    }
}
