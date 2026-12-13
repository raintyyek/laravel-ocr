<?php

declare(strict_types=1);

namespace Raintyyek\Ocr\Extractors;

use Raintyyek\Ocr\Contracts\DocumentExtractor;
use Raintyyek\Ocr\Documents\ExtractedDocument;
use Raintyyek\Ocr\Documents\Field;
use Raintyyek\Ocr\Documents\LineItem;
use Raintyyek\Ocr\Documents\Money;
use Raintyyek\Ocr\Documents\Party;
use Raintyyek\Ocr\Documents\PaymentInfo;
use Raintyyek\Ocr\Documents\TaxLine;
use Raintyyek\Ocr\DTO\OcrResult;
use Raintyyek\Ocr\Enums\DocumentType;
use Raintyyek\Ocr\OcrManager;
use Raintyyek\Ocr\Support\FieldNormalizer;
use Raintyyek\Ocr\Support\ImageSource;

/**
 * Offline, rule-based document extractor with **English / Malay / Chinese**
 * label recognition.
 *
 * It first runs OCR (via the configured engine), then parses the text with
 * multilingual label/keyword and spatial heuristics. It is free (no per-document
 * API fee beyond the OCR itself), works without a cloud "expense" product, and
 * is the primary source for **payment-slip** fields (method, reference,
 * transaction id) that invoice-focused cloud parsers rarely return.
 *
 * Language coverage is aimed at Malaysian documents (mixed en/ms/zh are common):
 * labels, month names (Malay + Chinese 年月日), currencies (RM/MYR, 元/¥/CNY, …)
 * and amount grouping (1,234.56 and 1.234,56) are all handled.
 *
 * Accuracy is best-effort: every field carries a confidence and the raw text it
 * came from, so consumers can threshold and review. The parsing core
 * ({@see parse()}) is pure — give it an {@see OcrResult} and it returns an
 * {@see ExtractedDocument} with no I/O, which keeps it easy to test.
 *
 * @see docs/ROADMAP-1.0.md
 */
final class HeuristicExtractor implements DocumentExtractor
{
    // --- Amount patterns (raw, no delimiters) --------------------------------
    private const CUR = '(?:RM|MYR|USD|SGD|EUR|GBP|AUD|IDR|THB|PHP|JPY|CNY|HKD|RMB|HK\$|S\$|\$|€|£|¥|元)';
    /** Amount ending in 2 decimals (typical on documents). */
    private const MONEY_STRICT = '(?:' . self::CUR . '\s*)?\(?-?\d{1,3}(?:[.,]\d{3})*[.,]\d{2}\)?\s*(?:元)?';
    /** Looser amount (decimals optional) — only used when a label anchors it. */
    private const MONEY_LOOSE = '(?:' . self::CUR . '\s*)?\(?-?\d[\d.,]*\)?\s*(?:元)?';
    /** Unit-of-measure tokens (en/ms/zh) that may trail a line-item quantity. */
    private const UNITS = 'pcs|pc|unit|units|nos|set|sets|box|boxes|btl|bottle|pkt|pack|packs|roll|dozen|doz|pair|pairs|kg|g|gram|grams|ltr|liter|litre|ml|pax|biji|keping|kotak|helai|batang|个|個|件|张|張|包|盒|瓶|台|支|条|條|双|雙';

    // --- Label patterns (raw en|ms|zh, compiled via re()) --------------------
    private const INVOICE_NO = '\b(?:tax\s+|e-?\s*)?invoice\s*(?:(?:no\.?|number|id|code)\b|#)|\breceipt\s*(?:(?:no\.?|number)\b|#)|\b(?:credit|debit)\s*note\s*(?:(?:no\.?|number)\b|#)|\bbill\s*(?:(?:no\.?|number)\b|#)|\bstatement\s*(?:no\.?|number)\b|\b(?:no\.?|nombor)\s*(?:invois|inbois|resit|bil|nota\s*(?:kredit|debit))\b|\b(?:invois|resit)\s*(?:no\.?\b|#)|发票号码|發票號碼|发票号|發票號|收据号码|收據號碼|单号|單號|贷记单号|貸記單號';
    // A reference to another document's number (a credit note's original invoice)
    private const OTHER_DOC_NO = '\b(?:original|orig\.?|reference|ref\.?|related|against|asal)\s*(?:tax\s*)?invoice|\binvoice\s*ref|原发票|原發票';
    private const PO_NO      = '\b(?:p\.?\s*o\.?|purchase\s*order)\s*(?:no\.?|number|#)?\b|\b(?:no\.?\s*)?pesanan\s*belian\b|\bno\.?\s*po\b|采购订单号?|採購訂單號?|订单号码|訂單號碼|订单号|訂單號';
    private const DATE       = '\bdate\b|\btarikh\b|日期';
    private const ISSUE_DATE = '\b(?:invoice|bill|billing|issue|statement|receipt|document|tax\s*invoice)\s*date\b|\bdate\s*(?:of\s*)?(?:issue|invoice)\b|\bdated\b|\btarikh\s*(?:invois|bil|penyata|resit|dikeluarkan)\b|开票日期|開票日期|发票日期|發票日期|账单日期|賬單日期';
    private const DUE_DATE   = '\bdue\s*date\b|\bdate\s*due\b|\bpayment\s*due\b|\btarikh\s*(?:tempoh|akhir\s*bayaran|matang)\b|\btempoh\s*bayaran\b|\b(?:sila\s*)?bayar\s*sebelum\b|\bpay(?:ment)?\s*(?:by|before)\b|\bdue\s*(?:by|on)\b|到期日|付款到期日|截止日期|最后付款日|最後付款日|缴费截止|繳費截止';
    private const PAY_DATE   = '\bpayment\s*date\b|\bpaid\s*on\b|\bdate\s*paid\b|\btransaction\s*date\b|\bdate\s*(?:&|\/|and)\s*time\b|日期\s*[\/|｜]\s*时间|日期\s*[\/|｜]\s*時間|日期时间|日期時間|\btransaction\s*(?:date\s*(?:&|\/|and)\s*)?time\b|\btarikh\s*(?:&\s*masa|dan\s*masa|bayaran|pembayaran|transaksi)\b|\bwaktu\s*(?:bayaran|pembayaran|transaksi)\b|\bdibayar\s*pada\b|付款日期|支付日期|交易日期|付款时间|付款時間|支付时间|支付時間|交易时间|交易時間';
    private const SUBTOTAL   = '\bsub[\s-]*total\b|\bjumlah\s*kecil\b|\bsub\s*jumlah\b|\bsubjumlah\b|\bnet\s*(?:amount|total)\b|\btotal\s*(?:excl(?:uding|usive|\.)?|before|without)\s*(?:of\s*)?(?:tax|sst|gst|vat)\b|\bamount\s*(?:before|excl(?:uding|\.)?)\s*(?:tax|sst|gst|vat)\b|\bjumlah\s*(?:sebelum|tidak\s*termasuk)\s*cukai\b|小计|小計|不含税金额|不含稅金額';
    private const TOTAL      = '\bgrand\s*total\b|\btotal\s*amount\s*payable\b|\btotal\s*payable\b|\btotal\s*amount\b|\btotal\b|\bamount\s*payable\b|\bjumlah\s*(?:besar|keseluruhan|perlu\s*dibayar)\b|\bjumlah\b|总计|總計|合计|合計|总金额|總金額|总额|總額|应付金额|應付金額|总共|總共';
    private const TAX        = '\b(?:gst|sst|vat)\b|\btax\b(?!\s*invoice)|\bcukai(?:\s*(?:jualan|perkhidmatan))?\b|消费税|消費稅|销售税|銷售稅|服务税|服務稅|营业税|營業稅|税额|稅額|税费|稅費';
    // A tax registration number ("SST ID: W10-…", "Supplier TIN") is not a tax amount
    private const TAX_ID     = '\b(?:sst|gst|vat|tax|cukai)\s*(?:reg(?:istration|\.)?\s*)?(?:id|no\.?|number|#|reg(?:istration)?)(?:\b|(?=\s|:|$))|\btin\b|\bbrn\b|税号|稅號|纳税人识别号|納稅人識別號';
    // A total stated with or without tax ("Total Including Tax") is not a tax amount
    private const TAX_INCL   = '\b(?:excl|incl)(?:uding|usive|\.)?\s*(?:of\s*)?(?:tax|sst|gst|vat)\b|\b(?:before|after|tidak\s*termasuk|termasuk|sebelum|selepas|with|without)\s*(?:tax|sst|gst|vat|cukai)\b|含税|含稅|不含税|不含稅|价税合计|價稅合計';
    // A balance carried from the previous bill is not what is due now
    private const PREV_BALANCE = '\b(?:previous|opening|last)\s*(?:bill\s*)?balance\b|\bbalance\s*(?:b\/?f|brought\s*forward)\b|\bbaki\s*(?:terdahulu|sebelum|lalu)\b|\btunggakan\b|上期|期初';
    // "Total Items: 3", "Total Savings", "Total Tax": a total, but not the document total
    private const TOTAL_OTHER = '\btotal\s*(?:no\.?\s*of\s*)?(?:items?|qty|quantity|pcs|units?|weight|savings?|saved|discounts?|points?|tax(?:es)?)\b|\bjumlah\s*(?:item|barang|kuantiti|unit|diskaun|cukai)\b|总数量|總數量|总件数|總件數';
    private const DISCOUNT   = '\bdiscount\b|\bdiskaun\b|折扣|优惠|優惠|折让|折讓';
    private const SHIPPING   = '\b(?:shipping|delivery|freight|postage)\b|\b(?:kos\s*)?penghantaran\b|运费|運費|邮费|郵費|配送费|配送費|快递费|快遞費';
    private const AMOUNT_PAID = '\b(?:amount\s*paid|paid\s*amount|payment\s*received)\b|\b(?:(?:jumlah|amaun)\s*dibayar|telah\s*dibayar)\b|已付款|已付|实付|實付|付款金额|付款金額|已收|实收|實收';
    private const BALANCE_DUE = '\b(?:balance\s*due|amount\s*due|outstanding|balance)\b|\bbaki(?:\s*perlu\s*dibayar)?\b|\bamaun\s*perlu\s*dibayar\b|应付账款|應付賬款|结余|結餘|余额|餘額|未付|尚欠|欠款';
    private const PAY_REF    = '\b(?:payment\s*ref(?:erence)?|ref(?:erence)?|approval\s*code)\s*(?:no\.?|number|#)?|\b(?:no\.?\s*)?ruj(?:ukan)?\s*(?:no\.?|#)?|\brujukan\b|参考编号|參考編號|参考号码|參考號碼|参考号|參考號|参考|參考';
    private const TXN_ID     = '\b(?:transaction\s*(?:id|no\.?|ref)|txn\s*(?:id|no\.?)|trace\s*no\.?)\b|\b(?:no\.?\s*)?transaksi\b|\bid\s*transaksi\b|交易编号|交易編號|交易号码|交易號碼|交易号|交易號|流水号|流水號';
    private const MERCHANT   = '\bmerchant(?:\s*name)?\b|\bvendor(?:\s*name)?\b|\bsupplier(?:\s*name)?\b|\brecipient\s*name\b|\bpayee\b|\bpeniaga\b|\bpembekal\b|\bpenerima\b|^\s*to\s*$|^\s*kepada\s*$|商户|商戶|商家|收款人|收款方|供应商|供應商';
    private const PAY_METHOD = '\bpayment\s*method\b|\bpayment\s*mode\b|\bpaid\s*via\b|\bpay\s*via\b|\bmethod\s*of\s*payment\b|\bkaedah\s*(?:bayaran|pembayaran)\b|\bcara\s*bayaran\b|付款方式|支付方式';
    private const PAY_METHOD_EXPLICIT = '\bpayment\s*method\b|\bpayment\s*mode\b|\bpaid\s*via\b|\bmethod\s*of\s*payment\b|\bkaedah\s*(?:bayaran|pembayaran)\b|\bcara\s*bayaran\b|付款方式|支付方式';
    private const PAY_AMOUNT = '\bpayment\s*amount\b|\btransaction\s*amount\b|\bmoney\s*paid\b|\bamount\s*(?:paid|transferred)\b|\bamount\b|\bamaun\s*(?:bayaran|transaksi)?\b|\bjumlah\s*bayaran\b|\bwang\s*dibayar\b|付款金额|付款金額|交易金额|交易金額|支付金额|支付金額';
    private const ACCOUNT_NO = '\baccount\s*(?:no\.?|number|#)?\b|\bacct\s*(?:no\.?|#)?\b|\bno\.?\s*akaun\b|\bnombor\s*akaun\b|账号|賬號|账户号码|賬戶號碼|客户编号|客戶編號';

    // Confidence bands per strategy.
    /**
     * Free-text note the payer attached to the transfer. Banks label this very
     * differently — "Recipient Reference" on Malaysian transfers, "Remark" on
     * others — so the vocabulary is deliberately broad across en / ms / zh.
     */
    private const REMARK = '\bremarks?\b|\bnotes?\b|\bmessage\b|\bnarrative\b|\bnarration\b|\bcomments?\b|\bpurpose\b|\bdescription\b'
        . '|\brecipient\s*ref(?:erence)?\b|\breference\s*message\b|\bpayment\s*details?\b|\bpayment\s*description\b|\btransfer\s*(?:note|message|purpose)\b'
        . '|\bcatatan\b|\bnota\b|\bketerangan\b|\brujukan\s*penerima\b|\bbutiran\s*(?:bayaran|pembayaran)\b|\btujuan\b|\bmesej\b'
        . '|备注|備註|附言|摘要|说明|說明|留言|用途|收款人参考|收款人參考|付款详情|付款詳情|转账附言|轉賬附言';

    /**
     * Other labels that appear inside a payment screen's label block. They carry
     * no field we extract, but recognising them keeps label/value runs aligned.
     */
    private const LAYOUT_MISC = '\btransaction\s*type\b|\bstatus\s*code\b|\bstatus\b|\bnickname\b|\bfrom\s*account\b|\brecipient\'?s?\s*bank\b|交易类型|交易類型|状态码|狀態碼|状态|狀態|电子钱包余额|電子錢包餘額';

    /** Bare label suffixes OCR splits onto their own line ("Reference" / "No."). */
    private const LABEL_SUFFIX = '^(?:no\.?|number|#|id|ref(?:erence)?|code|编号|編號|号码|號碼)\s*[:#.-]?$';

    /** Status / chrome words that are never a merchant name or a value. */
    private const STATUS_WORD = '^(?:paid|unpaid|successful|success|completed|done|failed|pending|processing|status|nickname|from|to|volte|home|transfer|activity|profile|no\.?|number)$|^(?:已付|已收|成功|完成|失败|失敗|状态|狀態|立即参加|立即參加)$';

    private const CONF_LABELED = 0.55;
    private const CONF_DATE    = 0.50;
    private const CONF_VENDOR  = 0.35;
    private const CONF_ITEM    = 0.40;

    /**
     * @param array<string, mixed> $config The `ocr.extraction` config block.
     */
    public function __construct(
        private readonly OcrManager $engines,
        private readonly array $config = [],
    ) {
    }

    public function name(): string
    {
        return 'heuristic';
    }

    public function extract(ImageSource $image, array $options = []): ExtractedDocument
    {
        $result = $this->engines->engine($options['engine'] ?? null)->recognize($image, $options);

        return $this->parse($result, $options);
    }

    /**
     * Parse an already-OCR'd result into a structured document. Pure (no I/O).
     *
     * @param array<string, mixed> $options
     */
    public function parse(OcrResult $result, array $options = []): ExtractedDocument
    {
        $text     = $this->normalize($result->text);
        $lines    = $this->lines($text);
        $language = $this->detectLanguage($text);
        $dayFirst = $this->isDayFirst($options);
        $currency = FieldNormalizer::currency($text) ?? ($options['currency'] ?? ($this->config['currency'] ?? null));

        $type         = $this->detectType($text, $options);
        $excludeDates = $this->re(self::DUE_DATE . '|' . self::PAY_DATE);
        $taxes        = $this->extractTaxes($lines, $currency);
        $amountPaid   = $this->moneyField($lines, $this->re(self::AMOUNT_PAID), $currency)
            ?? $this->paymentAmountField($lines, $currency, $type);
        $total        = $this->moneyField($lines, $this->re(self::TOTAL), $currency, $this->re(self::SUBTOTAL . '|' . self::TOTAL_OTHER), lastMatch: true);

        // Payment screens often print the amount, and sometimes the timestamp,
        // as bare lines with no label at all.
        if ($type === DocumentType::PaymentSlip && $amountPaid === null) {
            $amountPaid = $this->headlineAmount($lines, $currency);
        }

        // Completed payment screens usually show one prominent amount without
        // an invoice-style "Total" label. Expose it through both useful fields.
        if ($type === DocumentType::PaymentSlip && $total === null) {
            $total = $amountPaid;
        }

        $balanceDue = $this->moneyField($lines, $this->re(self::BALANCE_DUE), $currency, $this->re(self::PREV_BALANCE));

        // An invoice or bill that states only what is due ("Amount due $10.00"):
        // nothing has been paid, so that is its total
        if ($total === null && $balanceDue !== null && $amountPaid === null
            && in_array($type, [DocumentType::Invoice, DocumentType::Bill], true)) {
            $total = $balanceDue;
        }

        return new ExtractedDocument(
            type: $type,
            currency: $currency,
            vendor: $this->extractVendor($lines),
            invoiceNumber: $this->labeledField($lines, $this->re(self::INVOICE_NO), exclude: $this->re(self::OTHER_DOC_NO)),
            poNumber: $this->labeledField($lines, $this->re(self::PO_NO)),
            accountNumber: $this->labeledField($lines, $this->re(self::ACCOUNT_NO)),
            issueDate: $this->dateField($lines, $this->re(self::ISSUE_DATE), $dayFirst, $this->re(self::DUE_DATE))
                ?? $this->dateField($lines, $this->re(self::DATE), $dayFirst, $excludeDates),
            dueDate: $this->dateField($lines, $this->re(self::DUE_DATE), $dayFirst),
            paymentDate: $this->dateField($lines, $this->re(self::PAY_DATE), $dayFirst, layoutAware: true, includeTime: true)
                ?? ($type === DocumentType::PaymentSlip ? $this->headlineDate($lines, $dayFirst) : null),
            subtotal: $this->moneyField($lines, $this->re(self::SUBTOTAL), $currency),
            taxTotal: $this->taxTotalField($taxes, $lines, $currency),
            discountTotal: $this->moneyField($lines, $this->re(self::DISCOUNT), $currency),
            shipping: $this->moneyField($lines, $this->re(self::SHIPPING), $currency),
            total: $total,
            amountPaid: $amountPaid,
            balanceDue: $balanceDue,
            taxes: $taxes,
            lineItems: $this->extractLineItems($lines, $currency),
            payment: $this->extractPayment($lines, $text),
            source: $result,
            meta: ['extractor' => $this->name(), 'language' => $language],
        );
    }

    // ---------------------------------------------------------------------
    // Field strategies
    // ---------------------------------------------------------------------

    private function detectType(string $text, array $options): DocumentType
    {
        if (isset($options['as'])) {
            return $options['as'] instanceof DocumentType
                ? $options['as']
                : (DocumentType::tryFrom((string) $options['as']) ?? DocumentType::Unknown);
        }

        return match (true) {
            (bool) preg_match('/credit\s*note|nota\s*kredit|贷记单|貸記單|信用票据/iu', $text) => DocumentType::CreditNote,
            (bool) preg_match('/expense\s*(?:report|claim|reimbursement|statement)|tuntutan\s*(?:perbelanjaan|belanja)|penyata\s*perbelanjaan|报销单|報銷單|费用报销|費用報銷/iu', $text) => DocumentType::Expense,
            (bool) preg_match('/payment\s*(?:slip|advice|receipt|result|confirmation|successful|success)|transaction\s*type[\s\S]*\bsuccessful\b|transaction\s*(?:summary|reference)|money\s*paid|recipient\s*(?:reference|name)|duit\s*now|duitnow|remittance|transfer\s*(?:receipt|slip|successful|success)|pembayaran\s*(?:berjaya|berhasil|selesai)|transaksi\s*(?:berjaya|berhasil)|resit\s*bayaran|slip\s*(?:bayaran|pembayaran)|penyata\s*bayaran|付款(?:成功|完成|单|單|凭证|憑證|收据|收據|方式)|支付(?:成功|完成)|交易(?:成功|类型|類型|摘要)|电子钱包参考编号|電子錢包參考編號|转账(?:成功|凭证|回单)|轉賬(?:成功|憑證|回單)|汇款单|匯款單/iu', $text) => DocumentType::PaymentSlip,
            (bool) preg_match('/\bbil\s*(?:elektrik|air|telefon|internet|utiliti)\b|\b(?:electricity|water|utility|phone|mobile|internet|broadband|gas)\s*bill\b|\bbill\s*(?:statement|date|summary)\b|\btarikh\s*bil\b|\bstatement\s*of\s*account\b|\bpenyata\s*akaun\b|电费单|電費單|水费单|水費單|账单|賬單/iu', $text) => DocumentType::Bill,
            (bool) preg_match('/tax\s*invoice|invoice|invois(?:\s*cukai)?|发票|發票|税单|稅單/iu', $text) => DocumentType::Invoice,
            (bool) preg_match('/official\s*receipt|receipt|resit|收据|收據|收条|收條/iu', $text) => DocumentType::Receipt,
            (bool) preg_match('/statement|penyata|\bbill\b|\bbil\b|账单|賬單|结单|結單/iu', $text) => DocumentType::Bill,
            default => DocumentType::Unknown,
        };
    }

    /** Detect the dominant language for downstream hints and reporting. */
    private function detectLanguage(string $text): string
    {
        $han   = preg_match_all('/\p{Han}/u', $text);
        $latin = preg_match_all('/[A-Za-z]/', $text);

        if ($han > 0 && $han * 3 >= $latin) {
            return 'zh';
        }

        if (preg_match('/\b(?:jumlah|cukai|tarikh|resit|invois|bayaran|amaun|baki|diskaun|kuantiti|harga|jualan)\b/iu', $text)) {
            return 'ms';
        }

        return 'en';
    }

    /** Guess the vendor as the first substantive line (often the letterhead). */
    private function extractVendor(array $lines): ?Party
    {
        $merchant = $this->merchantName($lines);
        if ($merchant !== null && $this->isPlausibleName($merchant)) {
            $name = $this->companyName($merchant);

            return new Party(name: $name);
        }

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || mb_strlen($line) < 3) {
                continue;
            }
            if (preg_match($this->re(self::INVOICE_NO . '|' . self::DATE . '|' . self::MERCHANT . '|receipt|resit|invoice|invois|payment\s*(?:result|slip)|发票|收据|收據'), $line)) {
                continue;
            }
            if ($this->isHeaderNoise($line)) {
                continue;
            }

            return new Party(name: $this->companyName($line));
        }

        return null;
    }

    /**
     * Print headers that are not the issuer: page numbers, copy markers,
     * contact details, bare numbers or dates.
     */
    private function isHeaderNoise(string $line): bool
    {
        return (bool) preg_match(
            '/^(?:page\s*\d+(?:\s*(?:of|\/)\s*\d+)?|halaman\s*\d+.*|第\s*\d+\s*页.*'
            . '|(?:original|copy|duplicate|triplicate|customer\s*copy|merchant\s*copy|office\s*copy|salinan(?:\s*\w+)?|asal|正本|副本)'
            . '|(?:tel|phone|fax|faks|h\/?p|e-?mail|emel|website|www\.|https?:\/\/).*'
            . '|[\d\s\-\/.:,()+#*]+)$/iu',
            trim($line),
        );
    }

    /** A company name without its registration number ("Contoh Trading (SA0000000-X)"). */
    private function companyName(string $name): string
    {
        $name = trim($name);
        $name = trim(preg_replace('/\s*[\(\[]\s*(?:(?:co\.?\s*)?(?:reg(?:istration)?\.?\s*)?(?:no\.?\s*)?)?(?=[^)\]]*\d)[A-Z0-9][A-Z0-9\-\/ .]{3,}[\)\]]\s*$/iu', '', $name) ?? $name);
        if (preg_match('/\bSDN\.?$/iu', $name)) {
            $name .= ' BHD';
        }

        return $name;
    }

    /**
     * The merchant/recipient name, resolved by label and rejoined when OCR wrapped
     * it across lines ("AB & DE" / "Restaurant").
     */
    private function merchantName(array $lines): ?string
    {
        $pattern = $this->re(self::MERCHANT);

        foreach ($lines as $i => $line) {
            if (! preg_match($pattern, $line, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            $rest = substr($line, $m[0][1] + strlen($m[0][0]));
            if (preg_match('/^\s*(?:tin|id|reg(?:istration)?|no\.?|number|code|address|addr|tel|phone|fax|e-?mail|sst|gst|msic|signature|account|bank|contact)\b/iu', $rest)) {
                continue;
            }

            $inline = ltrim(trim($rest), " \t:#-.）)");
            if ($inline !== '' && $this->isPlausibleName($inline)) {
                return $inline;
            }

            $value = $this->layoutValueTyped($lines, $i, 'name');
            if ($value === null) {
                continue;
            }

            return $this->joinWrappedName($lines, $value);
        }

        return null;
    }

    /**
     * Rejoin a name OCR split across lines. Only a single trailing word is
     * absorbed ("Restaurant"), so an adjacent multi-word entry such as
     * "Public Bank Berhad/" is never swallowed into the merchant name.
     */
    private function joinWrappedName(array $lines, string $value): string
    {
        $index = null;
        foreach ($lines as $j => $line) {
            if (trim($line) === $value) {
                $index = $j;
                break;
            }
        }

        if ($index === null) {
            return $value;
        }

        $next = trim($lines[$index + 1] ?? '');

        if ($next === ''
            || str_contains($next, ' ')
            || preg_match('/[\d\/]/u', $next)
            || $this->isPaymentLayoutLabel($next)
            || preg_match('/' . self::STATUS_WORD . '/iu', $next)
            || ! preg_match('/^\p{L}{2,}$/u', $next)) {
            return $value;
        }

        return $value . ' ' . $next;
    }

    /**
     * Find a labeled string value: the text after a label on the same line, or
     * the next non-empty line if the label sits alone.
     */
    private function labeledField(array $lines, string $pattern, bool $layoutAware = false, ?string $exclude = null): ?Field
    {
        foreach ($lines as $i => $line) {
            if (! preg_match($pattern, $line, $m, PREG_OFFSET_CAPTURE) || ($exclude !== null && preg_match($exclude, $line))) {
                continue;
            }

            $after = trim(substr($line, $m[0][1] + strlen($m[0][0])));
            $after = ltrim($after, " \t:#-.）)");

            if ($after !== '') {
                // Preserve ordinary spaces inside names/identifiers. Only a
                // clear OCR column gap (2+ spaces) starts another field.
                $value = preg_split('/\s{2,}/', $after)[0] ?? $after;

                return new Field(trim($value), self::CONF_LABELED, $line);
            }

            if ($layoutAware && ($layout = $this->layoutValue($lines, $i)) !== null) {
                return new Field($layout, self::CONF_LABELED, $line . ' -> ' . $layout);
            }

            $next = $this->nextValueLine($lines, $i);
            if ($next !== null) {
                return new Field($next, self::CONF_LABELED * 0.9, $line);
            }
        }

        return null;
    }

    /** Plain labeled string value (used by payment fields). */
    private function labeledValue(array $lines, string $pattern, bool $layoutAware = false): ?string
    {
        return $this->labeledField($lines, $pattern, $layoutAware)?->value;
    }

    /**
     * Find a labeled date and normalize it to Y-m-d. Lines matching $exclude are
     * skipped (e.g. so the issue-date scan ignores "due"/"payment" date lines).
     */
    private function dateField(
        array $lines,
        string $pattern,
        bool $dayFirst,
        ?string $exclude = null,
        bool $layoutAware = false,
        bool $includeTime = false,
    ): ?Field
    {
        foreach ($lines as $i => $line) {
            if (! preg_match($pattern, $line) || ($exclude !== null && preg_match($exclude, $line))) {
                continue;
            }

            $candidates = [$line];
            if ($layoutAware && ($layout = $this->layoutValue($lines, $i)) !== null) {
                $candidates[] = $layout;
            }
            $candidates[] = $this->nextValueLine($lines, $i) ?? '';

            foreach (array_unique($candidates) as $candidate) {
                if (preg_match($this->dateRegex(), $candidate, $dm)) {
                    $normalized = FieldNormalizer::date($dm[0], $dayFirst);
                    if ($normalized !== null) {
                        if ($includeTime && preg_match('/\b(\d{1,2}):(\d{2})(?::(\d{2}))?\s*(AM|PM)?\b/i', $candidate, $tm)) {
                            $hour = (int) $tm[1];
                            if (($tm[4] ?? '') !== '') {
                                $hour = $hour % 12 + (strtoupper($tm[4]) === 'PM' ? 12 : 0);
                            }
                            $normalized .= sprintf(' %02d:%02d:%02d', $hour, (int) $tm[2], (int) ($tm[3] ?? 0));
                        }
                        return new Field($normalized, self::CONF_DATE, trim($candidate));
                    }
                }
            }
        }

        return null;
    }

    /**
     * Find a labeled monetary amount. When $lastMatch is true the bottom-most
     * matching line wins (grand totals sit at the end); $exclude skips lines that
     * also match another label (e.g. keep "Total" from matching "Sub Total").
     */
    private function moneyField(array $lines, string $pattern, ?string $currency, ?string $exclude = null, bool $lastMatch = false): ?Field
    {
        $found = null;

        foreach ($lines as $i => $line) {
            if (! preg_match($pattern, $line) || ($exclude !== null && preg_match($exclude, $line))) {
                continue;
            }

            $candidates = [$line, $this->nextNonEmpty($lines, $i) ?? ''];

            foreach ([false, true] as $loose) {
                foreach ($candidates as $candidate) {
                    $money = $this->lastAmount($candidate, $currency, $loose);
                    if ($money !== null) {
                        if ($loose && $found !== null) {
                            continue 3; // keep the earlier real amount
                        }
                        $field = new Field($money, self::CONF_LABELED, trim($candidate));
                        if (! $lastMatch) {
                            return $field;
                        }
                        $found = $field;
                        continue 3; // next line
                    }
                }
            }
        }

        return $found;
    }

    /** Find the prominent transaction amount on a payment-result screen. */
    private function paymentAmountField(array $lines, ?string $currency, DocumentType $type): ?Field
    {
        if ($type !== DocumentType::PaymentSlip) {
            return null;
        }

        $labeled = $this->moneyField($lines, $this->re(self::PAY_AMOUNT), $currency);
        if ($labeled !== null) {
            return $labeled;
        }

        $best = null;
        $bestScore = -1;
        $topThird = max(2, (int) ceil(count($lines) / 3));

        foreach ($lines as $i => $line) {
            $money = $this->lastAmount($line, $currency, false);
            if ($money === null || ($money->toFloat() ?? 0.0) === 0.0) {
                continue;
            }

            // Payment-history screens commonly render outgoing debits with a
            // minus sign; the extracted paid amount is an absolute magnitude.
            if (($money->toFloat() ?? 0.0) < 0) {
                $money = new Money($this->fmt(abs((float) $money->toFloat())), $money->currency);
            }

            $score = 1;
            $score += FieldNormalizer::currency($line) !== null ? 4 : 0;
            $score += $i <= $topThird ? 2 : 0;
            $context = implode(' ', array_slice($lines, max(0, $i - 2), 5));
            $score += preg_match('/\b(?:paid|successful|success|payment\s*result|amount)\b|dibayar|berjaya|已付|成功/iu', $context) ? 2 : 0;
            $score -= preg_match($this->re(self::BALANCE_DUE . '|' . self::SUBTOTAL . '|' . self::TAX), $line) ? 4 : 0;

            if ($score > $bestScore) {
                $best = new Field($money, 0.65, trim($line));
                $bestScore = $score;
            }
        }

        return $bestScore >= 3 ? $best : null;
    }

    /**
     * Extract tax components (type, rate %, amount). A document may list several.
     *
     * @return list<TaxLine>
     */
    private function extractTaxes(array $lines, ?string $currency): array
    {
        $taxes   = [];
        $pattern = $this->re(self::TAX);

        $skip    = $this->re(self::TAX_ID . '|' . self::TAX_INCL);

        foreach ($lines as $i => $line) {
            if (! preg_match($pattern, $line) || preg_match($skip, $line)) {
                continue;
            }

            $rate = preg_match('/(\d{1,2}(?:\.\d+)?)\s*%/', $line, $rm) ? (float) $rm[1] : null;
            // The rate ("8%", "(6%)") is not the amount
            $bare   = preg_replace('/\(?\s*\d{1,2}(?:\.\d+)?\s*%\s*\)?/u', ' ', $line) ?? $line;
            $amount = $this->lastAmount($bare, $currency, false) ?? $this->lastAmount($bare, $currency, true);

            // "SST 10%" with the amount alone on the next line
            if ($amount === null && ($next = $this->nextNonEmpty($lines, $i)) !== null
                && preg_match('/^\s*' . self::MONEY_STRICT . '\s*$/u', $next)) {
                $amount = $this->lastAmount($next, $currency, false);
            }

            if ($rate === null && $amount === null) {
                continue;
            }

            $taxes[] = new TaxLine($this->taxType($line), $rate, $amount);
        }

        return $taxes;
    }

    private function taxType(string $line): ?string
    {
        return match (true) {
            (bool) preg_match('/\bgst\b/i', $line)                 => 'GST',
            (bool) preg_match('/\bsst\b/i', $line)                 => 'SST',
            (bool) preg_match('/\bvat\b/i', $line)                 => 'VAT',
            (bool) preg_match('/cukai|jualan|perkhidmatan/iu', $line) => 'Cukai',
            (bool) preg_match('/消费税|消費稅|销售税|銷售稅|服务税|服務稅|税/u', $line) => '税',
            default                                                => null,
        };
    }

    /** Tax total from the extracted tax lines (summed), else a labeled fallback. */
    private function taxTotalField(array $taxes, array $lines, ?string $currency): ?Field
    {
        $sum = $this->sumMoney($taxes, $currency);

        if ($sum !== null) {
            return new Field($sum, self::CONF_LABELED);
        }

        return $this->moneyField($lines, $this->re(self::TAX), $currency);
    }

    /** Best-effort payment method / reference / transaction id. */
    private function extractPayment(array $lines, string $text): ?PaymentInfo
    {
        $methodValue = $this->labeledValue($lines, $this->re(self::PAY_METHOD_EXPLICIT), layoutAware: true);
        // An explicit "Payment Method" value is authoritative. Only scan the
        // full page when the labeled value is absent or unrecognized, avoiding
        // bank names elsewhere overriding "eWallet Balance".
        $method = $this->normalizePaymentMethod($methodValue ?? '')
            ?? $this->normalizePaymentMethod($text);

        $references    = $this->extractReferences($lines);
        $reference     = $references[0] ?? $this->paymentReference($lines);
        $transactionId = $this->labeledValue($lines, $this->re(self::TXN_ID), layoutAware: true);

        if ($transactionId !== null && ! $this->isReferenceToken($transactionId)) {
            $transactionId = null;
        }
        $remark        = $this->extractRemark($lines);
        $paid          = preg_match('/\bpaid\b|\bsuccessful\b|payment\s*(?:received|successful|success|completed)|settled|(?:pembayaran|transaksi)\s*(?:berjaya|berhasil|selesai)|telah\s*dibayar|付款成功|支付成功|交易成功|轉賬成功|转账成功|已付|已收|付讫|付訖/iu', $text) ? true : null;

        if ($method === null && $reference === null && $transactionId === null && $paid === null && $remark === null) {
            return null;
        }

        return new PaymentInfo(
            method: $method,
            reference: $reference,
            transactionId: $transactionId,
            paid: $paid,
            references: $references,
            remark: $remark,
        );
    }

    private function normalizePaymentMethod(string $text): ?string
    {
        return match (true) {
            (bool) preg_match('/e[\s-]?wallet|grab\s*pay|tng|touch\s*.?n\s*go|boost|shopee\s*pay|paypal|alipay|wechat\s*pay|qr\s*pay\b|e[\s-]?dompet|电子钱包|電子錢包|支付宝|支付寶|微信支付|扫码|掃碼/iu', $text) => 'e_wallet',
            (bool) preg_match('/bank(?:ing)?\s*transfer|online\s*banking|fund\s*transfer|fpx|duit\s*now|ibg|rtgs|telegraphic|giro|wire|pindahan|pemindahan|银行转账|銀行轉賬|转账|轉賬|汇款|匯款/iu', $text) => 'bank_transfer',
            (bool) preg_match('/credit\s*card|debit\s*card|visa|master\s*card|amex|\bcard\b|kad\s*(?:kredit|debit)|信用卡|借记卡|借記卡|刷卡/iu', $text) => 'card',
            (bool) preg_match('/\bcheque\b|\bcheck\b|\bcek\b|支票/iu', $text) => 'cheque',
            (bool) preg_match('/\bcash\b|tunai|现金|現金/iu', $text) => 'cash',
            default => null,
        };
    }

    /** Resolve ordinary and OCR-wrapped payment references. */
    private function paymentReference(array $lines): ?string
    {
        $pattern = $this->re(self::PAY_REF);

        foreach ($lines as $i => $line) {
            if (! preg_match($pattern, $line)) {
                continue;
            }

            $value = $this->labeledField($lines, $pattern, layoutAware: true)?->value;
            if (! is_string($value) || $value === '') {
                return null;
            }

            $previous = trim($lines[$i - 1] ?? '');
            if (preg_match('/^[\p{L}\d][\p{L}\d-]{7,}$/u', $previous)
                && ! preg_match($this->dateRegex(), $previous)
                && ! $this->isPaymentLayoutLabel($previous)) {
                $value = $previous . $value;

                // Known wallet-history references are 29 characters. Some
                // narrow screenshots OCR the final glyph twice.
                if (preg_match('/^\d{8}[A-Za-z]\d{4}[A-Za-z]{2}\d{15}$/', $value)
                    && substr($value, -1) === substr($value, -2, 1)) {
                    $value = substr($value, 0, -1);
                }
            }

            return $value;
        }

        return null;
    }

    /**
     * Extract line items from the rows above the totals block.
     *
     * Each row is split into columns (on 2+ spaces) and its cells classified as
     * code / description / quantity / price. Quantity and unit price are then
     * reconciled against the line amount (qty × unit ≈ amount) and inferred when
     * one is missing. Rows with no clear columns fall back to a regex parse.
     *
     * @return list<LineItem>
     */
    private function extractLineItems(array $lines, ?string $currency): array
    {
        $stopPat = $this->re(self::SUBTOTAL . '|' . self::TOTAL . '|' . self::BALANCE_DUE . '|' . self::AMOUNT_PAID);
        $stopAt  = count($lines);

        // Items end at the first totals line that actually carries an amount, so a
        // "Total" *column header* doesn't cut the table short.
        foreach ($lines as $i => $line) {
            if (preg_match($stopPat, $line) && $this->lastAmount($line, $currency, false) !== null) {
                $stopAt = $i;
                break;
            }
        }

        $items = [];

        for ($i = 0; $i < $stopAt; $i++) {
            $line = trim($lines[$i]);

            if ($line === '' || $this->isHeaderOrTitleRow($line)) {
                continue;
            }

            $item = $this->parseItemRow($line, FieldNormalizer::currency($line) ?? $currency);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /** Column-header or document-title rows that are not themselves line items. */
    private function isHeaderOrTitleRow(string $line): bool
    {
        if (preg_match('/\b(?:invoice|receipt|invois|resit)\b|发票|發票|收据|收據/iu', $line)) {
            return true;
        }

        // A header names two or more column concepts but carries no real amount.
        $headers = preg_match_all(
            '/description|\bitem\b|\bqty\b|quantity|unit\s*price|\bprice\b|\bamount\b|\btotal\b|perihal|keterangan|butiran|kuantiti|harga|amaun|jumlah|描述|项目|項目|品名|数量|數量|单价|單價|金额|金額|摘要/iu',
            $line,
        );

        return $headers >= 2 && $this->lastAmount($line, null, false) === null;
    }

    /** Parse a single item row into a {@see LineItem}, or null when it isn't one. */
    private function parseItemRow(string $line, ?string $currency): ?LineItem
    {
        $cells = array_values(array_filter(
            array_map('trim', preg_split('/\s{2,}/u', trim($line)) ?: []),
            static fn ($c) => $c !== '',
        ));

        if (count($cells) < 2) {
            return $this->parseItemRowLoose($line, $currency);
        }

        $nums = $prices = $texts = $codes = [];

        foreach ($cells as $cell) {
            $num = $this->numericCell($cell);

            if ($num !== null) {
                $nums[] = $num;
                if ($num['priceish']) {
                    $prices[] = $num;
                }
            } elseif (preg_match('/^[\p{L}\p{N}][\p{L}\p{N}\-\/]+$/u', $cell) && preg_match('/\d/', $cell) && preg_match('/\p{L}/u', $cell)) {
                $codes[] = $cell; // e.g. "A001", "PN-12"
            } elseif (preg_match('/\p{L}{2,}/u', $cell)) {
                $texts[] = $cell;
            }
        }

        if ($nums === []) {
            return null;
        }

        [$amount, $unitPrice, $qty, $uom] = $this->assignColumns($nums, $prices, $line);

        // Description: drop a leading product code when a text cell is also present.
        $sku = null;
        if ($codes !== [] && $texts !== []) {
            $sku = $codes[0];
        } elseif ($texts === [] && $codes !== []) {
            $texts = [$codes[0]];
        }

        [$qty, $desc] = $this->qtyFromText(trim(implode(' ', $texts)), $qty);

        if (! preg_match('/\p{L}{2,}/u', $desc)) {
            return null;
        }

        [$qty, $unitPrice] = $this->reconcile($qty, $unitPrice, $amount);

        return new LineItem(
            description: $desc,
            quantity: $qty,
            unit: $uom,
            unitPrice: $unitPrice !== null ? new Money($this->fmt($unitPrice), $currency) : null,
            amount: $amount !== null ? new Money($this->fmt($amount), $currency) : null,
            sku: $sku,
            confidence: self::CONF_ITEM,
        );
    }

    /**
     * Choose amount / unit-price / quantity (+ unit) from a row's numeric cells.
     *
     * @param  list<array{raw: string, val: float, priceish: bool, unit: string|null}> $nums
     * @param  list<array{raw: string, val: float, priceish: bool, unit: string|null}> $prices
     * @return array{0: float|null, 1: float|null, 2: float|null, 3: string|null}
     */
    private function assignColumns(array $nums, array $prices, string $line): array
    {
        $amount = $unitPrice = $qty = $uom = null;

        if ($prices !== []) {
            $amount    = end($prices)['val'];
            $unitPrice = count($prices) >= 2 ? $prices[count($prices) - 2]['val'] : null;

            foreach ($nums as $n) {
                if (! $n['priceish']) {
                    $qty = $n['val'];
                    $uom = $n['unit'];
                    break;
                }
            }
        } elseif (count($nums) >= 2) {
            // No decimal/currency prices — treat trailing numbers positionally.
            $amount    = $nums[count($nums) - 1]['val'];
            $unitPrice = $nums[count($nums) - 2]['val'];
            if (count($nums) >= 3) {
                $qty = $nums[0]['val'];
                $uom = $nums[0]['unit'];
            }
        } else {
            $amount = $nums[0]['val'];
            $uom    = $nums[0]['unit'];
        }

        // Leading "N x " quantity (e.g. "2 x Widget").
        if ($qty === null && preg_match('/^\s*(\d+(?:\.\d+)?)\s*(?:x|×|\*)\s+/iu', $line, $m)) {
            $qty = (float) $m[1];
        }

        return [$amount, $unitPrice, $qty, $uom];
    }

    /**
     * Reconcile qty × unit ≈ amount, inferring whichever is missing and
     * correcting a unit price that doesn't multiply out (the line amount, being
     * right-most, is treated as authoritative).
     *
     * @return array{0: float|null, 1: float|null}
     */
    private function reconcile(?float $qty, ?float $unitPrice, ?float $amount): array
    {
        if ($amount === null) {
            return [$qty, $unitPrice];
        }

        if ($qty !== null && $qty > 0) {
            if ($unitPrice === null || abs($qty * $unitPrice - $amount) > max(0.02, abs($amount) * 0.02)) {
                $unitPrice = $amount / $qty;
            }
        } elseif ($unitPrice !== null && $unitPrice > 0) {
            $q = $amount / $unitPrice;
            if ($q >= 1 && abs($q - round($q)) < 0.02) {
                $qty = round($q);
            }
        }

        return [$qty, $unitPrice];
    }

    /**
     * Pull an "N x" / "x N" (or bare leading) quantity out of a description.
     *
     * @return array{0: float|null, 1: string}
     */
    private function qtyFromText(string $desc, ?float $existing): array
    {
        if ($existing !== null) {
            // Strip a leading quantity token glued to the description ("2 Widget").
            return [$existing, trim(preg_replace('/^\s*\d+(?:\.\d+)?\s*(?:x|×|\*)?\s*(?=\p{L})/u', '', $desc) ?? $desc)];
        }

        if (preg_match('/^\s*(\d+(?:\.\d+)?)\s*(?:x|×|\*)\s+(.+)$/iu', $desc, $m)) {
            return [(float) $m[1], trim($m[2])];
        }

        if (preg_match('/^(.+?)\s*(?:x|×)\s*(\d+(?:\.\d+)?)\s*$/iu', $desc, $m)) {
            return [(float) $m[2], trim($m[1])];
        }

        $stripped = trim(preg_replace('/^\s*\d+(?:\.\d+)?\s+(?=\p{L})/u', '', $desc) ?? $desc);

        return [null, $stripped === '' ? $desc : $stripped];
    }

    /** Single-column fallback: no clear column gaps, so parse by regex. */
    private function parseItemRowLoose(string $line, ?string $currency): ?LineItem
    {
        if (! preg_match_all('/' . self::MONEY_STRICT . '/u', $line, $mm) || $mm[0] === []) {
            return null;
        }

        $amounts = array_values(array_filter(array_map('trim', $mm[0]), static fn ($a) => (bool) preg_match('/\d/', $a)));
        $desc    = trim(preg_replace('/' . self::MONEY_STRICT . '/u', '', $line) ?? '');

        [$qty, $desc] = $this->qtyFromText($desc, null);

        if (! preg_match('/\p{L}{2,}/u', $desc)) {
            return null;
        }

        $amount    = FieldNormalizer::money($amounts[count($amounts) - 1], $currency);
        $unitMoney = count($amounts) > 1 ? FieldNormalizer::money($amounts[count($amounts) - 2], $currency) : null;

        [$qty, $unitPrice] = $this->reconcile($qty, $unitMoney?->toFloat(), $amount?->toFloat());

        return new LineItem(
            description: $desc,
            quantity: $qty,
            unitPrice: $unitPrice !== null ? new Money($this->fmt($unitPrice), $currency) : null,
            amount: $amount,
            confidence: self::CONF_ITEM,
        );
    }

    /**
     * Classify a cell as a number, capturing its value, whether it looks like a
     * price (decimals/currency), and any unit suffix. Null for non-numbers.
     *
     * @return array{raw: string, val: float, priceish: bool, unit: string|null}|null
     */
    private function numericCell(string $cell): ?array
    {
        $core = trim(preg_replace('/\s*(' . self::CUR . ')\s*/u', '', $cell) ?? $cell);
        $unit = null;

        if (preg_match('/^\(?-?[\d.,]+\)?$/', $core)) {
            // pure number
        } elseif (preg_match('/^(\(?-?[\d.,]+\)?)\s*(' . self::UNITS . ')$/iu', $core, $um)) {
            $core = $um[1];
            $unit = $um[2];
        } else {
            return null;
        }

        $val = FieldNormalizer::amount($core);
        if ($val === null) {
            return null;
        }

        $priceish = (bool) (preg_match('/[.,]\d{2}\)?$/', trim($cell)) || preg_match('/' . self::CUR . '/u', $cell));

        return ['raw' => trim($cell), 'val' => (float) $val, 'priceish' => $priceish, 'unit' => $unit];
    }

    private function fmt(float $v): string
    {
        return number_format($v, 2, '.', '');
    }

    // ---------------------------------------------------------------------
    // Parsing primitives
    // ---------------------------------------------------------------------

    /** Normalize full-width punctuation so ASCII-oriented patterns match CJK text. */
    private function normalize(string $text): string
    {
        return strtr($text, [
            '：' => ':', '，' => ',', '　' => ' ', '％' => '%',
            '（' => '(', '）' => ')', '．' => '.', '＄' => '$', '﹟' => '#', '＃' => '#',
        ]);
    }

    /** @return list<string> */
    private function lines(string $text): array
    {
        return array_values(array_filter(
            array_map('rtrim', preg_split('/\r\n|\r|\n/', $text) ?: []),
            static fn ($l) => trim($l) !== '',
        ));
    }

    private function nextNonEmpty(array $lines, int $i): ?string
    {
        $next = trim($lines[$i + 1] ?? '');

        return $next === '' ? null : $next;
    }

    /**
     * Return the next actual value, skipping OCR-split label suffixes such as
     * the standalone "No." in "Reference" / "No." / "ABC123".
     */
    private function nextValueLine(array $lines, int $i): ?string
    {
        for ($j = $i + 1, $max = min(count($lines), $i + 4); $j < $max; $j++) {
            $candidate = trim($lines[$j]);
            if ($candidate === '' || preg_match('/^(?:no\.?|number|#|id)\s*[:#.-]?$/iu', $candidate)) {
                continue;
            }

            return $candidate;
        }

        return null;
    }

    /**
     * Resolve a label's value in a mobile label-block layout by **type** rather
     * than position.
     *
     * OCR emits a run of labels followed by a run of values, but the two runs are
     * frequently not in the same order — e.g. labels
     * "Reference No. / Date & Time / Money Paid" followed by values
     * "RM 125.00 / 802328 / 07/08/2026". Picking the first value in the block
     * whose *shape* fits the label (money / date / id / name) resolves those
     * shuffled layouts, which strict positional matching gets wrong.
     *
     * @param string $type One of: money, date, id, name.
     */
    private function layoutValueTyped(array $lines, int $labelIndex, string $type): ?string
    {
        $start = $labelIndex;
        while ($start > 0 && $this->isPaymentLayoutLabel($lines[$start - 1])) {
            $start--;
        }

        $end = $labelIndex + 1;
        while ($end < count($lines) && $this->isPaymentLayoutLabel($lines[$end])) {
            $end++;
        }

        // Scan the value run that follows the label block (bounded so we never
        // wander into an unrelated section of the slip).
        $limit = min(count($lines), $end + ($end - $start) + 3);

        // Prefer the value at this label's own position in the run: it is the
        // right answer whenever the two runs line up, and it is what keeps
        // several same-typed labels (e.g. "Merchant" and "Remarks") apart.
        $positional = trim($lines[$end + ($labelIndex - $start)] ?? '');
        if ($positional !== ''
            && ! $this->isPaymentLayoutLabel($positional)
            && $this->valueMatchesType($positional, $type)) {
            return $positional;
        }

        // Otherwise the runs are shuffled — fall back to the first value in the
        // run whose shape fits this label.
        for ($j = $end; $j < $limit; $j++) {
            $candidate = trim($lines[$j]);

            if ($candidate === '') {
                continue;
            }

            // The value run ends where the next label block begins.
            if ($this->isPaymentLayoutLabel($candidate)) {
                break;
            }

            if ($this->valueMatchesType($candidate, $type)) {
                return $candidate;
            }
        }

        return null;
    }

    /** Whether a candidate value has the shape a label of $type expects. */
    private function valueMatchesType(string $value, string $type): bool
    {
        $value = trim($value);

        return match ($type) {
            // A timestamp also contains digit runs, so exclude dates explicitly.
            'money' => (bool) preg_match('/' . self::MONEY_LOOSE . '/u', $value)
                && preg_match('/\d/', $value)
                && ! preg_match($this->dateRegex(), $value),
            'date'  => (bool) preg_match($this->dateRegex(), $value),
            'id'    => $this->isReferenceToken($value),
            'name'  => $this->isPlausibleName($value)
                && ! preg_match('/' . self::LABEL_SUFFIX . '/iu', $value)
                && ! $this->isReferenceToken($value)
                && ! preg_match('/' . self::MONEY_STRICT . '/u', $value),
            // Free text: unlike a name this may carry digits (e.g. "INV-8891 payment"),
            // but never a bare amount, date, label or status word.
            'text'  => $this->isPlausibleName($value)
                && ! preg_match('/' . self::LABEL_SUFFIX . '/iu', $value)
                && ! preg_match('/^' . self::MONEY_STRICT . '$/u', $value),
            default => true,
        };
    }

    /**
     * Whether a token looks like a machine reference (transaction id, approval
     * code, …) rather than prose. References never contain spaces and always
     * carry at least one digit, which rules out values like "QR PAYMENT".
     */
    private function isReferenceToken(string $value): bool
    {
        $value = trim($value);

        return $value !== ''
            && mb_strlen($value) >= 4
            && mb_strlen($value) <= 64
            && ! preg_match('/\s/u', $value)
            && preg_match('/\d/', $value)
            && preg_match('/^[\p{L}\p{N}][\p{L}\p{N}\-_\/]*$/u', $value)
            && ! preg_match($this->dateRegex(), $value)
            && ! preg_match('/^' . self::MONEY_STRICT . '$/u', $value);
    }

    /**
     * The free-text note attached to the payment ("Recipient Reference",
     * "Remark", "备注", "Catatan", …).
     *
     * The value may sit inline after the label, on the following line, or across
     * the label/value split of a mobile layout. A note that OCR wrapped onto a
     * second line is rejoined.
     */
    private function extractRemark(array $lines): ?string
    {
        $pattern = $this->re(self::REMARK);

        foreach ($lines as $i => $line) {
            if (! preg_match($pattern, $line, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            $inline = ltrim(trim(substr($line, $m[0][1] + strlen($m[0][0]))), " \t:#-.）)");
            $value  = $this->valueMatchesType($inline, 'text')
                ? $inline
                : $this->layoutValueTyped($lines, $i, 'text');

            if ($value === null || $value === '') {
                continue;
            }

            return $this->joinWrappedRemark($lines, $value);
        }

        return null;
    }

    /**
     * Rejoin a note OCR split across two lines. Only a continuation that is
     * plainly part of the same sentence is absorbed — never a label, amount,
     * date or the value of the next field.
     */
    private function joinWrappedRemark(array $lines, string $value): string
    {
        $index = null;
        foreach ($lines as $j => $line) {
            if (trim($line) === $value) {
                $index = $j;
                break;
            }
        }

        if ($index === null) {
            return $value;
        }

        $next = trim($lines[$index + 1] ?? '');

        if ($next === ''
            || $this->isPaymentLayoutLabel($next)
            || preg_match('/' . self::STATUS_WORD . '/iu', $next)
            || preg_match($this->dateRegex(), $next)
            || preg_match('/^' . self::MONEY_STRICT . '$/u', $next)
            || $this->isReferenceToken($next)
            || mb_strlen($next) > 40) {
            return $value;
        }

        // Only continue a note that was clearly cut mid-sentence.
        if (! preg_match('/[,\-&\/]$/u', $value) && ! preg_match('/^[a-z\p{Han}]/u', $next)) {
            return $value;
        }

        return rtrim($value) . ' ' . $next;
    }

    /**
     * Collect every payment reference on the slip, in reading order.
     *
     * Slips routinely carry more than one (a bank "Reference No." plus a
     * "DuitNow Ref No.", say), and OCR often breaks a single reference across
     * lines — either splitting the label ("Transaction <part1>" / "reference" /
     * "<part2>") or stranding the tail after the next label. Both are rejoined.
     *
     * @return list<string>
     */
    private function extractReferences(array $lines): array
    {
        $pattern    = $this->re(self::PAY_REF . '|' . self::TXN_ID);
        $references = [];

        foreach ($lines as $i => $line) {
            // A bare "reference" / "No." line is the tail of the label above it,
            // not a label of its own.
            if (preg_match('/' . self::LABEL_SUFFIX . '/iu', trim($line))) {
                continue;
            }

            $inline = null;

            if (preg_match($pattern, $line, $m, PREG_OFFSET_CAPTURE)) {
                $inline = ltrim(trim(substr($line, $m[0][1] + strlen($m[0][0]))), " \t:#-.）)");
            } elseif (($split = $this->splitLabelInlineValue($lines, $i)) !== null) {
                // "Transaction <value>" whose label continues on the next line.
                $inline = $split;
            } else {
                continue;
            }

            if ($this->isReferenceToken($inline)) {
                $references[] = $inline . ($this->referenceContinuation($lines, $i) ?? '');
                continue;
            }

            $value = $this->layoutValueTyped($lines, $i, 'id');
            if ($value !== null) {
                $references[] = $this->joinWrappedReference($lines, $i, $value);
            }
        }

        return array_values(array_unique($references));
    }

    /**
     * Rejoin a reference whose *head* OCR pushed above its label, as narrow
     * wallet-history screens do: "<part1>" / "Wallet Ref" / "<part2>".
     */
    private function joinWrappedReference(array $lines, int $labelIndex, string $value): string
    {
        $previous = trim($lines[$labelIndex - 1] ?? '');

        if (! preg_match('/^[\p{L}\d][\p{L}\d-]{7,}$/u', $previous)
            || preg_match($this->dateRegex(), $previous)
            || $this->isPaymentLayoutLabel($previous)) {
            return $value;
        }

        $joined = $previous . $value;

        // Known wallet-history references are 29 characters; some narrow
        // screenshots OCR the final glyph twice.
        if (preg_match('/^\d{8}[A-Za-z]\d{4}[A-Za-z]{2}\d{15}$/', $joined)
            && substr($joined, -1) === substr($joined, -2, 1)) {
            $joined = substr($joined, 0, -1);
        }

        return $joined;
    }

    /**
     * A label whose text OCR split across two lines, with the value captured on
     * the first: "Transaction 20260808D320QE167" / "reference" / "096203".
     * Returns the inline value when this shape is detected.
     */
    private function splitLabelInlineValue(array $lines, int $i): ?string
    {
        $next = trim($lines[$i + 1] ?? '');

        if ($next === '' || ! preg_match('/' . self::LABEL_SUFFIX . '/iu', $next)) {
            return null;
        }

        // The line must read as "<word(s)> <reference>".
        if (! preg_match('/^\p{L}[\p{L}\s]*\s(\S+)$/u', trim($lines[$i]), $m)) {
            return null;
        }

        return $this->isReferenceToken($m[1]) ? $m[1] : null;
    }

    /**
     * The stranded tail of a reference that OCR pushed below the *next* label.
     *
     * Two shapes are handled:
     *   label + value-part-1 / "reference" / value-part-2   (split label)
     *   label + value-part-1 / other label / part-2 / other label's value
     */
    private function referenceContinuation(array $lines, int $i): ?string
    {
        $next = trim($lines[$i + 1] ?? '');

        if ($next === '') {
            return null;
        }

        // Split-label: the value simply resumes after the orphaned suffix.
        if (preg_match('/' . self::LABEL_SUFFIX . '/iu', $next)) {
            $tail = trim($lines[$i + 2] ?? '');

            return $this->isReferenceToken($tail) ? $tail : null;
        }

        // Stranded tail: the following label's own value sits one line further
        // down, so the token in between belongs to the reference above it.
        if ($this->isPaymentLayoutLabel($next)) {
            $tail  = trim($lines[$i + 2] ?? '');
            $after = trim($lines[$i + 3] ?? '');

            if ($after !== '' && $this->isReferenceToken($tail) && $this->fitsLabel($next, $after)) {
                return $tail;
            }
        }

        return null;
    }

    /** Whether $value plausibly answers the label on $labelLine. */
    private function fitsLabel(string $labelLine, string $value): bool
    {
        if (preg_match($this->re(self::PAY_DATE . '|' . self::DATE), $labelLine)) {
            return (bool) preg_match($this->dateRegex(), $value);
        }

        if (preg_match($this->re(self::PAY_METHOD), $labelLine)) {
            return $this->normalizePaymentMethod($value) !== null;
        }

        if (preg_match($this->re(self::PAY_AMOUNT), $labelLine)) {
            return (bool) preg_match('/' . self::MONEY_LOOSE . '/u', $value);
        }

        // Unknown label: any short token answers it (e.g. a status code).
        return trim($value) !== '';
    }

    /**
     * The prominent amount on a payment screen, shown on its own line with no
     * label at all (e.g. "MYR 85.00" under a "Transaction Summary" heading).
     */
    private function headlineAmount(array $lines, ?string $currency): ?Field
    {
        foreach ($lines as $line) {
            $candidate = trim($line);

            if ($candidate === '' || ! preg_match('/^-?\s*' . self::MONEY_STRICT . '$/u', $candidate)) {
                continue;
            }

            $money = $this->lastAmount($candidate, $currency, false);
            if ($money !== null) {
                return new Field($money, self::CONF_LABELED * 0.9, $candidate);
            }
        }

        return null;
    }

    /**
     * The first timestamp on a payment screen when no date label was found —
     * mobile slips often print the transaction time as a bare line.
     */
    private function headlineDate(array $lines, bool $dayFirst): ?Field
    {
        foreach ($lines as $line) {
            $candidate = trim($line);

            if ($candidate === '' || ! preg_match($this->dateRegex(), $candidate, $dm)) {
                continue;
            }

            $normalized = FieldNormalizer::date($dm[0], $dayFirst);
            if ($normalized === null) {
                continue;
            }

            return new Field($this->withTime($normalized, $candidate), self::CONF_DATE * 0.9, $candidate);
        }

        return null;
    }

    /** Append a "H:i:s" component to a Y-m-d date when the line carries one. */
    private function withTime(string $date, string $line): string
    {
        if (! preg_match('/\b(\d{1,2}):(\d{2})(?::(\d{2}))?\s*(AM|PM)?\b/i', $line, $tm)) {
            return $date;
        }

        $hour = (int) $tm[1];
        if (($tm[4] ?? '') !== '') {
            $hour = $hour % 12 + (strtoupper($tm[4]) === 'PM' ? 12 : 0);
        }

        return $date . sprintf(' %02d:%02d:%02d', $hour, (int) $tm[2], (int) ($tm[3] ?? 0));
    }

    /**
     * Resolve mobile/two-column OCR reading order. OCR frequently emits a run
     * of labels followed by a run of values, for example:
     * Merchant / Date & Time / Shop Name / 26-10-2023 12:45.
     */
    private function layoutValue(array $lines, int $labelIndex): ?string
    {
        $start = $labelIndex;
        while ($start > 0 && $this->isPaymentLayoutLabel($lines[$start - 1])) {
            $start--;
        }

        $end = $labelIndex + 1;
        while ($end < count($lines) && $this->isPaymentLayoutLabel($lines[$end])) {
            $end++;
        }

        if ($end - $start > 1) {
            $valueIndex = $end + ($labelIndex - $start);
            $candidate = trim($lines[$valueIndex] ?? '');
            if ($candidate !== '' && ! $this->isPaymentLayoutLabel($candidate)) {
                return $candidate;
            }
        }

        return $this->nextValueLine($lines, $labelIndex);
    }

    private function isPaymentLayoutLabel(string $line): bool
    {
        return (bool) preg_match(
            $this->re(self::MERCHANT . '|' . self::PAY_DATE . '|' . self::PAY_REF . '|' . self::TXN_ID . '|' . self::PAY_METHOD . '|' . self::PAY_AMOUNT . '|' . self::REMARK . '|' . self::LAYOUT_MISC),
            trim($line),
        );
    }

    private function isPlausibleName(string $value): bool
    {
        return mb_strlen(trim($value)) >= 2
            && ! preg_match($this->dateRegex(), $value)
            && ! preg_match('/' . self::STATUS_WORD . '/iu', trim($value))
            && ! preg_match('/^' . self::MONEY_LOOSE . '$/u', trim($value))
            && ! $this->isPaymentLayoutLabel($value);
    }

    /** Compile a raw en|ms|zh alternation into a case-insensitive Unicode regex. */
    private function re(string $raw): string
    {
        return '/' . $raw . '/iu';
    }

    /** The last monetary token on a line, as Money (amounts are usually right-aligned). */
    private function lastAmount(string $line, ?string $currency, bool $loose): ?Money
    {
        $regex = '/' . ($loose ? self::MONEY_LOOSE : self::MONEY_STRICT) . '/u';

        if (! preg_match_all($regex, $line, $mm) || $mm[0] === []) {
            return null;
        }

        $tokens = array_values(array_filter(array_map('trim', $mm[0]), static fn ($t) => preg_match('/\d/', $t)));

        return $tokens === [] ? null : FieldNormalizer::money(end($tokens), $currency);
    }

    /** Sum the amounts of several tax lines into a single Money (or null). */
    private function sumMoney(array $taxes, ?string $currency): ?Money
    {
        $sum   = 0.0;
        $found = false;

        foreach ($taxes as $tax) {
            if ($tax->amount instanceof Money && $tax->amount->isPresent()) {
                $sum     += (float) $tax->amount->amount;
                $currency = $tax->amount->currency ?? $currency;
                $found    = true;
            }
        }

        return $found ? new Money(number_format($sum, 2, '.', ''), $currency) : null;
    }

    private function dateRegex(): string
    {
        return '/('
            . '\d{4}\s*年\s*\d{1,2}\s*月\s*\d{1,2}\s*日?'
            . '|\d{4}[\/\-.]\d{1,2}[\/\-.]\d{1,2}'
            . '|\d{1,2}[\/\-.]\d{1,2}[\/\-.]\d{2,4}'
            . '|\d{1,2}[\s.\-]+\p{L}{3,9}\.?[\s.\-]+\d{2,4}'
            . '|\p{L}{3,9}\.?\s+\d{1,2},?\s+\d{4}'
            . ')/u';
    }

    private function isDayFirst(array $options): bool
    {
        $locale = strtolower((string) ($options['date_locale'] ?? $this->config['date_locale'] ?? 'en_MY'));

        return ! str_starts_with($locale, 'en_us');
    }
}
