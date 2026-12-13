# Changelog

All notable changes to `raintyyek/laravel-ocr` are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
See [VERSIONING.md](VERSIONING.md) for the release policy and roadmap.

## [Unreleased]

_Nothing yet._

## [1.6.0] - 2026-12-14

### Fixed

- **AWS Textract could not read PDFs through `Ocr::extract()`.** The S3
  passthrough was applied to `recognize()` / `run()` only, so extraction sent
  the file as inline bytes and failed with *"AWS Textract cannot OCR a PDF from
  inline bytes"*. `extract()` now lets Textract read S3 sources in place.

### Added

- **Multi-page PDF / TIFF with AWS Textract.** A PDF Textract refuses
  synchronously (more than one page, too large) is read with the asynchronous
  `StartDocumentTextDetection` / `StartExpenseAnalysis` job, polled with
  back-off until done (`ocr.engines.aws.async`: `mode`, `poll_seconds`,
  `max_poll_seconds`, `timeout_seconds`), every result page collected.
- **PDFs that are not in S3** (bytes, local path, URL) are copied to a staging
  S3 disk (`ocr.engines.aws.staging.disk` / `OCR_AWS_STAGING_DISK`, default the
  `ocr.s3.disk` disk when it has a bucket), read, and deleted afterwards.
- AnalyzeExpense merges the expense documents of every page
  (`AwsExpenseExtractor::mergeExpenseDocuments()`).
- `ocr.engines.aws.client` — extra AWS SDK client options (endpoint, http, retries…).
- `ImageSource::name()`; `ImageSource::s3()` also locates a `fromStorage()`
  source on a disk with a bucket.
- `ExtractedDocument::withMeta()`; Textract results report `meta['pages']` and
  `meta['textract_mode']`.

### Improved — heuristic extraction of invoices and bills

- **Utility, telco and account statements** are typed `bill` (`Bil Elektrik`,
  `Bil Air`, `Bill Statement`, `Tarikh Bil`, `Statement of Account`, 账单…).
- **Document numbers:** credit / debit note numbers, bill and statement
  numbers, e-invoice codes, `Invoice #:` / `Receipt #:`; a reference to another
  document (`Original Invoice No`) is no longer taken as the document's number.
- **Issue date:** explicit labels (`Invoice Date`, `Bill Date`, `Date of issue`,
  `Invoice Date and Time`, `Tarikh Bil`, 开票日期…) are preferred over a generic
  `Date`.
- **Due date:** `Sila bayar sebelum`, `Pay by / before`, `Due by / on`, 最后付款日….
- **Subtotal:** `Net amount`, `Total excluding tax`, `Amount before tax`,
  `Jumlah sebelum cukai`, 不含税金额.
- **Taxes:** tax registration numbers (`SST ID`, `TIN`) and totals stated with
  or without tax (`Total Including Tax`, 价税合计) are no longer read as tax
  amounts; the rate (`8%`) is never taken as the amount; an amount on the line
  below its tax label is read.
- **Total:** `Total Items: 3`, `Total Savings`, `Total Tax`… are not the
  document total, and a bare number never replaces an amount found earlier; an
  invoice or bill that states only `Amount due` uses it as its total.
- **Balance due:** a previous / opening balance (`Previous Balance`,
  `Tunggakan`, `Baki terdahulu`) is not the balance due.
- **Vendor:** page numbers, copy markers (`ORIGINAL`, `Salinan`), contact lines
  and bare numbers above the letterhead are skipped; a trailing company
  registration number is dropped (`Contoh Trading (SA0000000-X)`); a label such
  as `Supplier TIN` / `Merchant ID` is not taken as the name.

### Testing

- Corpus grown to **64 documents / 527 target fields** (cloud, SaaS, productivity
  suite and European invoices, electricity / water / telco bills, petrol, grocery,
  café and restaurant receipts, LHDN e-invoice, credit / debit notes, Chinese
  invoices and receipts, labels and values on separate lines), still gated at
  **100%**.
- AWS Textract routing tests with the SDK's MockHandler (bytes, S3 in place,
  one-page and multi-page PDF, staging, failed jobs, AnalyzeExpense page merge,
  `extract()` passthrough).
- The accuracy assertions compare floats (`344/344` is `int 1` in PHP).

## [1.5.0] - 2026-07-16

### Added

- **`PaymentInfo::$remark`** — the payer's free-text note on a payment slip.
  Banks label it very differently, so a broad multilingual vocabulary is
  recognised across **English / Malay / Chinese**: `Remark(s)`, `Note(s)`,
  `Message`, `Narrative`, `Comment`, `Purpose`, `Description`,
  `Recipient Reference`, `Reference Message`, `Payment Details`,
  `Catatan`, `Nota`, `Keterangan`, `Rujukan Penerima`, `Butiran Bayaran`,
  `Tujuan`, `备注/備註`, `附言`, `摘要`, `说明/說明`, `留言`, `用途`,
  `收款人参考`, `付款详情`, and more.
- The note is read whether it sits inline after the label, on the following
  line, or across a mobile label/value block; a note OCR wrapped onto a second
  line is rejoined (only when it was clearly cut mid-sentence).
- Remark mapping added to the **AWS AnalyzeExpense** and **Google Document AI**
  extractors too (from `REMARK`/`MEMO`/`NOTE`/… summary fields and
  `remark`/`memo`/`note`/… entities respectively), so the field is consistent
  across every extractor. Note the cloud invoice parsers rarely emit these by
  default — the heuristic extractor remains the reliable source for slips.

### Improved

- **Label/value matching is now positional-first, type-second.** A label's own
  position in the value run is used when its shape fits, falling back to the
  first shape-matching value only when the runs are shuffled. This keeps several
  same-typed labels apart (e.g. `Merchant` and `Remarks` in one block) while
  still resolving out-of-order layouts.
- A timestamp is no longer accepted where an amount is expected.
- A note is never mistaken for the machine reference, and vice versa.

### Testing

- Corpus grown to **41 documents / 344 target fields**, still gated at **100%**.
- New PHPUnit coverage for remark extraction: a data-provider over 11 label
  variants (en/ms/zh), a no-note case, and a mobile label-block case.

## [1.3.1] - 2026-07-16

### Fixed

- **Relative Google credential paths now resolve against the application root.**
  Google's SDK resolves a relative keyfile against the process' working
  directory — `public/` for web requests — so
  `GOOGLE_VISION_CREDENTIALS=google-cloud-dev.json` with the key in the project
  root failed with *"Could not find keyfile"*. Relative paths are now rebased on
  `base_path()`; absolute, UNC and stream-wrapper (`gs://`, …) paths are
  untouched. Applies to both the Vision engine and the Document AI extractor.
- A missing key file now raises `OcrConfigurationException` naming both the
  resolved and configured paths, instead of the SDK's bare error.

## [1.3.0] - 2026-07-16

### Added

- **`PaymentInfo::$references`** — every reference found on a slip, in reading
  order. Slips routinely carry more than one (a bank `Reference No.` *and* a
  `DuitNow Ref No.`); `reference` remains the first of them.

### Improved — payment-slip accuracy

- **Type-aware label/value matching.** Mobile screens emit a run of labels then
  a run of values, often in a *different* order (labels
  `Reference No. / Date & Time / Money Paid` → values `RM 125.00 / 802328 /
  07/08/2026`). Values are now matched to labels by shape (money / date / id /
  name) instead of position.
- **References split across lines are rejoined** in three shapes: label split
  (`Transaction <part1>` / `reference` / `<part2>`), head-above-label
  (`<part1>` / `Wallet Ref` / `<part2>`), and a tail stranded below the next
  label.
- **Reference values are validated** — prose such as `QR PAYMENT` or a stray
  `To` is no longer accepted as a reference (a reference has no spaces and at
  least one digit).
- **Merchant names wrapped across lines are rejoined** (`AB & DE` /
  `Restaurant`), absorbing only a single trailing word so neighbouring entries
  like `Public Bank Berhad/` are never swallowed.
- **Unlabeled headline amount and timestamp** are picked up on slips that print
  them as bare lines (`MYR 85.00`, `07 Aug 2026 10:00:12 AM`).
- Recognises more slip vocabulary: `Transaction Summary`, `Money Paid`,
  `Recipient Name` / `Recipient reference`, `To`, `Duit Now` (spaced),
  `日期/时间`, `商家`, `交易类型`, `电子钱包参考编号`, status/chrome words.
- Fixed `QR PAYMENT` being read as an e-wallet method, and `Duit Now` (spaced)
  not being recognised as a bank transfer.

### Testing

- Corpus grown to **37 documents / 310 target fields**, still gated at **100%**.

## [1.2.0] - 2026-07-16

### Fixed

- **`Ocr::extract()` now records an `OcrCall`.** Previously only `Ocr::run()`
  persisted to `ocr_calls`; structured extraction ran without logging, so
  extraction calls left no audit/cost trail. Extraction now creates a call
  (status, per-step logs, cost, the OCR text, and the extracted `document`),
  respecting `ocr.database.enabled`.

### Added

- `ocr_calls` columns: `operation` ("recognize" | "extract"), `extractor`
  (heuristic / aws_expense / google_docai), `document_type`, and `document`
  (the full `ExtractedDocument`). **Run `php artisan migrate`** after upgrading.
- `OcrCall::markExtracted()` and `document` cast.

> Upgrade note: this adds columns to `ocr_calls`, so run `php artisan migrate`
> — otherwise `Ocr::run()`/`Ocr::extract()` will error on the missing columns.

## [1.1.0] - 2026-07-16

### Added

- **Native PDF support in the OCR engines** (no rasterization/Imagick needed):
  - **Google Vision** reads PDF bytes directly via `batchAnnotateFiles`
    (`DOCUMENT_TEXT_DETECTION`), merging the first 5 pages (synchronous limit)
    into one `OcrResult` with `meta['pages']` and `meta['source'] = 'pdf'`.
  - **AWS Textract** reads single-page PDF from an **S3 source** (its sync API
    accepts PDF only from S3); a PDF passed as inline bytes now fails with an
    actionable message pointing at S3 or the Google engine, rather than a cryptic
    provider error. Multi-page PDF still requires Textract's async operations.

PDFs now flow through `recognize()` / `run()` / `extract()` like any image
(detected by the `%PDF` header) — the app-level service no longer needs Imagick.

## [1.0.3] - 2026-07-16

### Added

- `DocumentType::Expense` detection for expense reports / claims (English,
  Malay `tuntutan perbelanjaan`, Chinese `报销单/報銷單`).
- `NT$` / `TWD` currency detection and Taiwan business tax (`營業稅` / `营业税`).

### Improved

- Payment-history screens now handle negative debit displays, `Date/Time`,
  explicit e-wallet methods alongside bank names, OCR-truncated Malaysian
  `SDN` merchant suffixes, and wallet references wrapped around their label.
- Broadened the multilingual regression corpus to **33 documents / 277 target
  fields** spanning invoices, receipts, bills, credit notes, expense claims and
  payment slips across English / Malay / Simplified & Traditional Chinese —
  covering discounts, shipping, multi-item tables, partial payments, thousands
  separators, comma-decimal (EUR) grouping, long/abbreviated month-name dates,
  US month-first dates, currency-code suffixes, cheque / FPX / card / e-wallet /
  cash methods, and rounding / change lines.
- **Heuristic accuracy is now gated at 100%** of target fields — both the
  `tests/smoke.php` runner and the PHPUnit corpus test fail below 100% (was 95%).

## [1.0.2] - 2026-07-16

### Improved

- Heuristic extraction now understands mobile/two-column OCR reading order,
  where consecutive labels are followed by consecutive values.
- Payment-result screens now expose their prominent transaction amount as both
  `amountPaid` and `total`, even when the screen has no explicit amount label.
- Merchant/vendor labels, `Date & Time`, split `Reference` / `No.` labels, and
  more payment-result and payment-method variants are recognized.
- Added localized account-number extraction and expanded payment-success,
  timestamp, transfer, card, wallet, and paid-status terms across English,
  Malay, Simplified Chinese, and Traditional Chinese documents.
- Multi-word labeled values such as merchant names are preserved instead of
  being truncated at capitalized words.
- Payment dates retain an available time as `Y-m-d H:i:s`; date-only documents
  continue to return `Y-m-d`.
- Added a 14-document multilingual regression corpus covering payment slips,
  invoices, receipts, bills, totals, dates, accounts, line items, payment
  methods, merchants, and references. The suite enforces at least 95% target-
  field accuracy and currently passes all 123 expected fields.

## [1.0.0] - 2026-07-15

First stable release.

### Added — Core OCR
- Driver-based OCR abstraction with a single `OcrEngine` contract.
- **Google Cloud Vision** engine (`document` / `text` modes, language hints).
- **AWS Textract** engine (`DetectDocumentText`, in-place S3 reads).
- Normalized result DTOs: `OcrResult`, `TextBlock`, `BoundingBox`, `Point`,
  with 0.0–1.0 confidence and geometry.
- `ImageSource` inputs: path, bytes, base64, URL, S3, and Laravel Storage disks.
- Persistence: `OcrCall` Eloquent model + migration (status, logs, result, cost,
  timings), on the app's own DB connection.
- Cost calculation via a configurable pricing table (`CostCalculator`, `CostEstimate`).
- Scheduling: run inline, on a queue (`ProcessOcrCall` job), or via cron
  (`ocr:process-pending` command + optional scheduler auto-registration).
- `Ocr` facade, `OcrManager` (driver resolution), `OcrService` (orchestration),
  deferred-free service provider with config + migration publishing.
- S3 reads through Laravel's `config/filesystems.php` disks (no duplicated creds).

### Added — Structured document extraction
- Domain model for invoices/receipts/bills/expenses/payment slips:
  `ExtractedDocument`, `Field` (value + confidence + provenance), `Money`,
  `Party`, `TaxLine`, `LineItem`, `PaymentInfo`, `DocumentType`, and the
  `DocumentExtractor` contract.
- **Heuristic extractor** (offline, free) — document type, vendor, invoice/PO no.,
  issue/due/payment dates (locale-aware → `Y-m-d`), subtotal/tax/discount/
  shipping/total/amount-paid/balance, tax lines (type + rate), line items, and
  payment method/reference/transaction id.
- **Trilingual extraction (English / Malay / Chinese)** — localized labels, Malay
  and Chinese (`年月日`) dates, currencies (`RM`/`MYR`, `¥`/`元`/`CNY`), full-width
  punctuation, and both `1,234.56` and `1.234,56` grouping; detected language in
  `meta.language`.
- **Column-aware line items** — product code/SKU, quantity (leading/middle/`2 x`/
  with a unit), unit price and amount in any column order; reconciles
  `qty × unit ≈ amount` and infers a missing value; integer prices and CJK.
- **Paid structured extractors with per-provider toggles** — opt-in
  `AwsExpenseExtractor` (Textract AnalyzeExpense) and `GoogleDocumentAiExtractor`
  (Document AI), enabled via `ocr.extraction.aws.analyze_expense` /
  `ocr.extraction.google.document_ai`. `ExtractorManager` routes to the paid API
  when enabled for the active engine, else the free heuristic — same
  `ExtractedDocument` either way. New `Ocr::extract()` facade method.
- **`FieldNormalizer`** — shared date/money/currency normalization used by every
  extractor.

[Unreleased]: https://github.com/raintyyek/laravel-ocr/compare/v1.0.2...HEAD
[1.0.2]: https://github.com/raintyyek/laravel-ocr/compare/v1.0.0...v1.0.2
[1.0.0]: https://github.com/raintyyek/laravel-ocr/releases/tag/v1.0.0
