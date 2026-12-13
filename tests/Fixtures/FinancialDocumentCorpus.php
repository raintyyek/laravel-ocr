<?php

declare(strict_types=1);

/**
 * Multilingual regression corpus for the pure heuristic parser.
 *
 * Expected keys are resolved by tests/smoke.php and the PHPUnit data test.
 * Adding a real-world OCR sample here automatically contributes to the global
 * target-field accuracy score.
 *
 * @return list<array{name: string, locale: string, text: string, expected: array<string, scalar>}>
 */
return [
    [
        'name' => 'mobile e-wallet grouped labels',
        'locale' => 'en_MY',
        'text' => "12:44 PM\nPayment Result\nRM 45.00\nPaid\nMerchant\nDate & Time\nBusOnlineTicket\n26/10/2023 12:45:09\neWallet Reference\nNo.\n202310262112128001101714035177\nPayment Method\neWallet Balance\nDone",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'MYR', 'vendor' => 'BusOnlineTicket',
            'amount_paid' => '45.00', 'total' => '45.00', 'payment_date' => '2023-10-26 12:45:09',
            'payment_reference' => '202310262112128001101714035177', 'payment_method' => 'e_wallet', 'paid' => true,
        ],
    ],
    [
        'name' => 'English card payment inline labels',
        'locale' => 'en_US',
        'text' => "Payment Confirmation\nMerchant: Tech World Pte Ltd\nPayment Amount: SGD 1,299.00\nTransaction Date: 07/16/2026 09:15 PM\nReference No: SGREF-7788\nPayment Method: Visa Card\nPaid",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'SGD', 'vendor' => 'Tech World Pte Ltd',
            'amount_paid' => '1299.00', 'payment_date' => '2026-07-16 21:15:00',
            'payment_reference' => 'SGREF-7788', 'payment_method' => 'card', 'paid' => true,
        ],
    ],
    [
        'name' => 'Malay DuitNow payment',
        'locale' => 'ms_MY',
        'text' => "PEMBAYARAN BERJAYA\nPeniaga: Kedai Buku Maju\nAmaun Bayaran: RM 125,50\nTarikh Transaksi: 16/07/2026 08:05\nNo. Rujukan: MY-99118\nKaedah Pembayaran: DuitNow",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'MYR', 'vendor' => 'Kedai Buku Maju',
            'amount_paid' => '125.50', 'payment_date' => '2026-07-16 08:05:00',
            'payment_reference' => 'MY-99118', 'payment_method' => 'bank_transfer', 'paid' => true,
        ],
    ],
    [
        'name' => 'Simplified Chinese Alipay payment',
        'locale' => 'zh_CN',
        'text' => "支付成功\n商户：上海书城\n付款金额：¥88.00\n支付日期：2026年7月16日 09:30:05\n参考编号：CN20260716001\n付款方式：支付宝",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'CNY', 'vendor' => '上海书城',
            'amount_paid' => '88.00', 'payment_date' => '2026-07-16 09:30:05',
            'payment_reference' => 'CN20260716001', 'payment_method' => 'e_wallet', 'paid' => true, 'language' => 'zh',
        ],
    ],
    [
        'name' => 'Traditional Chinese bank transfer',
        'locale' => 'zh_HK',
        'text' => "轉賬成功\n商戶：香港電訊\n交易金額：HK$ 320.40\n交易日期：2026/07/16 18:20:11\n參考編號：HK-TR-66008\n付款方式：銀行轉賬",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'HKD', 'vendor' => '香港電訊',
            'amount_paid' => '320.40', 'payment_date' => '2026-07-16 18:20:11',
            'payment_reference' => 'HK-TR-66008', 'payment_method' => 'bank_transfer', 'paid' => true, 'language' => 'zh',
        ],
    ],
    [
        'name' => 'English tax invoice with item',
        'locale' => 'en_MY',
        'text' => "ACME Supplies Sdn Bhd\nTax Invoice\nInvoice No: INV-2026-088\nDate: 15/07/2026\nDue Date: 14/08/2026\nDescription  Qty  Unit Price  Amount\nPrinter Paper  2  RM 10.00  RM 20.00\nSubtotal RM 20.00\nSST 8% RM 1.60\nGrand Total RM 21.60",
        'expected' => [
            'type' => 'invoice', 'currency' => 'MYR', 'vendor' => 'ACME Supplies Sdn Bhd',
            'invoice_number' => 'INV-2026-088', 'issue_date' => '2026-07-15', 'due_date' => '2026-08-14',
            'subtotal' => '20.00', 'tax_total' => '1.60', 'total' => '21.60', 'line_items_min' => 1,
        ],
    ],
    [
        'name' => 'Malay service invoice',
        'locale' => 'ms_MY',
        'text' => "Maju Jaya Enterprise\nINVOIS CUKAI\nNo. Invois: MJ-2044\nTarikh: 16 Julai 2026\nTarikh Akhir Bayaran: 30 Julai 2026\nPerihal  Kuantiti  Harga  Jumlah\nServis penyelenggaraan  1  RM 200,00  RM 200,00\nJumlah Kecil RM 200,00\nCukai Perkhidmatan 8% RM 16,00\nJumlah Keseluruhan RM 216,00",
        'expected' => [
            'type' => 'invoice', 'currency' => 'MYR', 'vendor' => 'Maju Jaya Enterprise', 'language' => 'ms',
            'invoice_number' => 'MJ-2044', 'issue_date' => '2026-07-16', 'due_date' => '2026-07-30',
            'subtotal' => '200.00', 'tax_total' => '16.00', 'total' => '216.00', 'line_items_min' => 1,
        ],
    ],
    [
        'name' => 'Simplified Chinese invoice',
        'locale' => 'zh_CN',
        'text' => "深圳科技有限公司\n增值税发票\n发票号码：SZ-77881\n日期：2026年7月1日\n到期日：2026年7月31日\n项目  数量  单价  金额\n技术服务  2  ¥50.00  ¥100.00\n小计 ¥100.00\n消费税 6% ¥6.00\n总计 ¥106.00",
        'expected' => [
            'type' => 'invoice', 'currency' => 'CNY', 'vendor' => '深圳科技有限公司', 'language' => 'zh',
            'invoice_number' => 'SZ-77881', 'issue_date' => '2026-07-01', 'due_date' => '2026-07-31',
            'subtotal' => '100.00', 'tax_total' => '6.00', 'total' => '106.00', 'line_items_min' => 1,
        ],
    ],
    [
        'name' => 'Traditional Chinese cash receipt',
        'locale' => 'zh_TW',
        'text' => "台北咖啡館\n正式收據\n收據號碼：TW-9001\n日期：2026年7月16日\n總計 NT$ 180.00\n現金\n已付",
        'expected' => [
            'type' => 'receipt', 'vendor' => '台北咖啡館', 'invoice_number' => 'TW-9001',
            'issue_date' => '2026-07-16', 'total' => '180.00', 'payment_method' => 'cash', 'paid' => true, 'language' => 'zh',
        ],
    ],
    [
        'name' => 'Malay official receipt',
        'locale' => 'ms_MY',
        'text' => "Klinik Sentosa\nRESIT RASMI\nNo. Resit: RS-5510\nTarikh: 16/07/2026\nJumlah RM 75.00\nKaedah Bayaran: Tunai\nTelah Dibayar",
        'expected' => [
            'type' => 'receipt', 'currency' => 'MYR', 'vendor' => 'Klinik Sentosa', 'language' => 'ms',
            'invoice_number' => 'RS-5510', 'issue_date' => '2026-07-16', 'total' => '75.00', 'payment_method' => 'cash', 'paid' => true,
        ],
    ],
    [
        'name' => 'English utility bill',
        'locale' => 'en_MY',
        'text' => "Tenaga Utility Berhad\nElectricity Bill\nAccount No: 778899\nBill Date: 01/07/2026\nDue Date: 31/07/2026\nAmount Due RM 125.40",
        'expected' => [
            'type' => 'bill', 'currency' => 'MYR', 'vendor' => 'Tenaga Utility Berhad',
            'account_number' => '778899', 'issue_date' => '2026-07-01', 'due_date' => '2026-07-31', 'balance_due' => '125.40',
        ],
    ],
    [
        'name' => 'Malay water bill',
        'locale' => 'ms_MY',
        'text' => "Air Negeri Sdn Bhd\nBIL AIR\nNo. Akaun: 44556677\nTarikh: 02/07/2026\nTarikh Akhir Bayaran: 25/07/2026\nBaki Perlu Dibayar RM 48.90",
        'expected' => [
            'type' => 'bill', 'currency' => 'MYR', 'vendor' => 'Air Negeri Sdn Bhd', 'language' => 'ms',
            'account_number' => '44556677', 'issue_date' => '2026-07-02', 'due_date' => '2026-07-25', 'balance_due' => '48.90',
        ],
    ],
    [
        'name' => 'Simplified Chinese water bill',
        'locale' => 'zh_CN',
        'text' => "城市水务公司\n水费账单\n账户号码：CN-300022\n日期：2026年7月2日\n到期日：2026年7月28日\n应付金额：¥66.80",
        'expected' => [
            'type' => 'bill', 'currency' => 'CNY', 'vendor' => '城市水务公司', 'language' => 'zh',
            'account_number' => 'CN-300022', 'issue_date' => '2026-07-02', 'due_date' => '2026-07-28', 'total' => '66.80',
        ],
    ],
    [
        'name' => 'mixed language four-label mobile layout',
        'locale' => 'en_MY',
        'text' => "Payment Success\nMerchant\nDate & Time\nReference No.\nPayment Method\nMegaMart\n2026-07-16 14:22:11\nMIX-20260716-88\nQR Pay\nUSD 32.10\nPaid",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'USD', 'vendor' => 'MegaMart',
            'amount_paid' => '32.10', 'payment_date' => '2026-07-16 14:22:11',
            'payment_reference' => 'MIX-20260716-88', 'payment_method' => 'e_wallet', 'paid' => true,
        ],
    ],
    [
        'name' => 'DuitNow payment history with wrapped wallet reference',
        'locale' => 'en_MY',
        'text' => "12:45'e\n← Details\n-RM11.95\nTransaction Type\nO points\nD DuitNow QR\nDut\nMerchant\nPay Via\nAA MANAGEMENT SDN\nPublic Bank Berhad DuitNow QR\nPayment Details\nDuit Now QR - AA\nMANAGEMENT SDN\nPayment Method\nDate/Time\neWallet Balance\n13/07/2026 10:36:05\n20260713w3243MY1\nWallet Ref\n71650019113088\nStatus\nSuccessful\n2026213452300QR3209\nTransaction No.\n1022\n203232043256870\nDuitNow Ref No.\n91022\nWant to earn points?\n☑\nHome\nTransfer\nActivity\nProfile",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'MYR', 'vendor' => 'AA MANAGEMENT SDN BHD',
            'amount_paid' => '11.95', 'total' => '11.95', 'payment_date' => '2026-07-13 10:36:05',
            'payment_reference' => '20260713w3243MY17165001911308', 'payment_method' => 'e_wallet', 'paid' => true,
        ],
    ],
    [
        'name' => 'English invoice with discount, shipping and three items',
        'locale' => 'en_MY',
        'text' => "Globex Trading Sdn Bhd\nTax Invoice\nInvoice No: GBX-3001\nDate: 10/07/2026\nDue Date: 09/08/2026\nDescription  Qty  Unit Price  Amount\nWidget A  2  RM 30.00  RM 60.00\nWidget B  1  RM 40.00  RM 40.00\nCable  5  RM 4.00  RM 20.00\nSubtotal RM 120.00\nDiscount RM 20.00\nShipping RM 10.00\nSST 8% RM 8.80\nGrand Total RM 118.80",
        'expected' => [
            'type' => 'invoice', 'currency' => 'MYR', 'vendor' => 'Globex Trading Sdn Bhd',
            'invoice_number' => 'GBX-3001', 'issue_date' => '2026-07-10', 'due_date' => '2026-08-09',
            'subtotal' => '120.00', 'tax_total' => '8.80', 'total' => '118.80', 'line_items_min' => 3,
        ],
    ],
    [
        'name' => 'European invoice with comma-decimal grouping (EUR)',
        'locale' => 'en_MY',
        'text' => "Muller GmbH\nRechnung / Invoice\nInvoice No: DE-9001\nDate: 05/07/2026\nSubtotal EUR 1.000,00\nVAT 19% EUR 190,00\nTotal EUR 1.190,00",
        'expected' => [
            'type' => 'invoice', 'currency' => 'EUR', 'vendor' => 'Muller GmbH',
            'invoice_number' => 'DE-9001', 'issue_date' => '2026-07-05',
            'subtotal' => '1000.00', 'tax_total' => '190.00', 'total' => '1190.00',
        ],
    ],
    [
        'name' => 'British receipt paid by card (GBP)',
        'locale' => 'en_MY',
        'text' => "The Corner Shop\nReceipt\nReceipt No: UK-220\nDate: 16/07/2026\nTotal GBP 45.50\nPayment Method: Credit Card\nPaid",
        'expected' => [
            'type' => 'receipt', 'currency' => 'GBP', 'vendor' => 'The Corner Shop',
            'invoice_number' => 'UK-220', 'issue_date' => '2026-07-16', 'total' => '45.50',
            'payment_method' => 'card', 'paid' => true,
        ],
    ],
    [
        'name' => 'Cheque payment advice',
        'locale' => 'en_MY',
        'text' => "Payment Advice\nMerchant: Ace Hardware\nPayment Amount: RM 500.00\nTransaction Date: 12/07/2026\nReference No: CHQ-889\nPayment Method: Cheque\nPaid",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'MYR', 'vendor' => 'Ace Hardware',
            'amount_paid' => '500.00', 'payment_date' => '2026-07-12',
            'payment_reference' => 'CHQ-889', 'payment_method' => 'cheque', 'paid' => true,
        ],
    ],
    [
        'name' => 'FPX online banking payment',
        'locale' => 'en_MY',
        'text' => "Payment Successful\nMerchant: Online Store MY\nPayment Amount: RM 89.90\nTransaction Date: 14/07/2026 16:30:00\nReference No: FPX1234567\nPayment Method: FPX\nPaid",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'MYR', 'vendor' => 'Online Store MY',
            'amount_paid' => '89.90', 'payment_date' => '2026-07-14 16:30:00',
            'payment_reference' => 'FPX1234567', 'payment_method' => 'bank_transfer', 'paid' => true,
        ],
    ],
    [
        'name' => 'US month-first invoice with partial payment',
        'locale' => 'en_US',
        'text' => "Sunrise Corp\nInvoice\nInvoice No: US-500\nDate: 07/10/2026\nDue Date: 08/10/2026\nSubtotal \$1,000.00\nTax \$80.00\nTotal \$1,080.00\nAmount Paid \$500.00\nBalance Due \$580.00",
        'expected' => [
            'type' => 'invoice', 'currency' => 'USD', 'vendor' => 'Sunrise Corp',
            'invoice_number' => 'US-500', 'issue_date' => '2026-07-10', 'due_date' => '2026-08-10',
            'subtotal' => '1000.00', 'tax_total' => '80.00', 'total' => '1080.00',
            'amount_paid' => '500.00', 'balance_due' => '580.00',
        ],
    ],
    [
        'name' => 'English credit note',
        'locale' => 'en_MY',
        'text' => "ACME Supplies Sdn Bhd\nCredit Note\nCredit Note No: CN-2026-01\nDate: 16/07/2026\nSubtotal RM 100.00\nSST 8% RM 8.00\nTotal RM 108.00",
        'expected' => [
            'type' => 'credit_note', 'currency' => 'MYR', 'vendor' => 'ACME Supplies Sdn Bhd',
            'issue_date' => '2026-07-16', 'subtotal' => '100.00', 'tax_total' => '8.00', 'total' => '108.00',
        ],
    ],
    [
        'name' => 'English expense claim',
        'locale' => 'en_MY',
        'text' => "Expense Claim\nStaff: Sarah Lim\nDate: 16/07/2026\nTotal RM 250.00",
        'expected' => [
            'type' => 'expense', 'currency' => 'MYR', 'issue_date' => '2026-07-16', 'total' => '250.00',
        ],
    ],
    [
        'name' => 'Thai QR payment slip (THB)',
        'locale' => 'en_MY',
        'text' => "Payment Successful\nMerchant: Bangkok Cafe\nPayment Amount: THB 350.00\nTransaction Date: 15/07/2026 12:00:00\nReference No: TH-778\nPayment Method: QR Pay\nPaid",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'THB', 'vendor' => 'Bangkok Cafe',
            'amount_paid' => '350.00', 'payment_date' => '2026-07-15 12:00:00',
            'payment_reference' => 'TH-778', 'payment_method' => 'e_wallet', 'paid' => true,
        ],
    ],
    [
        'name' => 'Malay invoice with discount',
        'locale' => 'ms_MY',
        'text' => "Perniagaan Setia\nINVOIS CUKAI\nNo. Invois: PS-700\nTarikh: 12/07/2026\nPerihal  Kuantiti  Harga  Jumlah\nBarang A  3  RM 20,00  RM 60,00\nJumlah Kecil RM 60,00\nDiskaun RM 10,00\nCukai Jualan 8% RM 4,00\nJumlah Keseluruhan RM 54,00",
        'expected' => [
            'type' => 'invoice', 'currency' => 'MYR', 'vendor' => 'Perniagaan Setia', 'language' => 'ms',
            'invoice_number' => 'PS-700', 'issue_date' => '2026-07-12',
            'subtotal' => '60.00', 'tax_total' => '4.00', 'total' => '54.00', 'line_items_min' => 1,
        ],
    ],
    [
        'name' => 'Simplified Chinese cash receipt',
        'locale' => 'zh_CN',
        'text' => "北京餐厅\n收据\n收据号码：BJ-101\n日期：2026年7月16日\n总计 ¥68.00\n现金\n已付",
        'expected' => [
            'type' => 'receipt', 'currency' => 'CNY', 'vendor' => '北京餐厅', 'language' => 'zh',
            'invoice_number' => 'BJ-101', 'issue_date' => '2026-07-16', 'total' => '68.00',
            'payment_method' => 'cash', 'paid' => true,
        ],
    ],
    [
        'name' => 'English GST invoice',
        'locale' => 'en_MY',
        'text' => "Old Trade Sdn Bhd\nTax Invoice\nInvoice No: OT-01\nDate: 16/07/2026\nSubtotal RM 100.00\nGST 6% RM 6.00\nTotal RM 106.00",
        'expected' => [
            'type' => 'invoice', 'currency' => 'MYR', 'vendor' => 'Old Trade Sdn Bhd',
            'invoice_number' => 'OT-01', 'issue_date' => '2026-07-16',
            'subtotal' => '100.00', 'tax_total' => '6.00', 'total' => '106.00',
        ],
    ],
    [
        'name' => 'Receipt with abbreviated month-name date',
        'locale' => 'en_MY',
        'text' => "Cafe Mocha\nReceipt\nReceipt No: CM-77\nDate: 16-Jul-2026\nTotal RM 18.50\nCash\nPaid",
        'expected' => [
            'type' => 'receipt', 'currency' => 'MYR', 'vendor' => 'Cafe Mocha',
            'invoice_number' => 'CM-77', 'issue_date' => '2026-07-16', 'total' => '18.50',
            'payment_method' => 'cash', 'paid' => true,
        ],
    ],
    [
        'name' => 'US invoice with long month-name date',
        'locale' => 'en_US',
        'text' => "Sunset LLC\nInvoice\nInvoice No: SL-9\nDate: July 16, 2026\nTotal \$99.00",
        'expected' => [
            'type' => 'invoice', 'currency' => 'USD', 'vendor' => 'Sunset LLC',
            'invoice_number' => 'SL-9', 'issue_date' => '2026-07-16', 'total' => '99.00',
        ],
    ],
    [
        'name' => 'Receipt with currency code suffix',
        'locale' => 'en_MY',
        'text' => "Kedai Test\nReceipt\nReceipt No: KT-1\nDate: 16/07/2026\nTotal 45.50 MYR\nCash",
        'expected' => [
            'type' => 'receipt', 'currency' => 'MYR', 'vendor' => 'Kedai Test',
            'invoice_number' => 'KT-1', 'issue_date' => '2026-07-16', 'total' => '45.50',
            'payment_method' => 'cash',
        ],
    ],
    [
        'name' => 'Receipt with rounding and change lines',
        'locale' => 'en_MY',
        'text' => "Mini Mart\nReceipt\nReceipt No: MM-5\nDate: 16/07/2026\nSubtotal RM 9.85\nRounding RM 0.05\nTotal RM 9.90\nCash RM 10.00\nChange RM 0.10",
        'expected' => [
            'type' => 'receipt', 'currency' => 'MYR', 'vendor' => 'Mini Mart',
            'invoice_number' => 'MM-5', 'issue_date' => '2026-07-16',
            'subtotal' => '9.85', 'total' => '9.90', 'payment_method' => 'cash',
        ],
    ],
    [
        'name' => 'Invoice with large thousands-separated amounts',
        'locale' => 'en_MY',
        'text' => "Big Corp Sdn Bhd\nTax Invoice\nInvoice No: BC-1\nDate: 16/07/2026\nSubtotal RM 1,234,567.89\nSST 8% RM 98,765.43\nTotal RM 1,333,333.32",
        'expected' => [
            'type' => 'invoice', 'currency' => 'MYR', 'vendor' => 'Big Corp Sdn Bhd',
            'invoice_number' => 'BC-1', 'issue_date' => '2026-07-16',
            'subtotal' => '1234567.89', 'tax_total' => '98765.43', 'total' => '1333333.32',
        ],
    ],
    [
        'name' => 'QR slip without a date, reference wrapped around its label',
        'locale' => 'en_MY',
        'text' => "Το\nAB & DE Restaurant\nAmount\n55.00 MYR\nRecipient reference\nQR PAYMENT\nTransaction 20260808D320QE167\nreference\n096203\nDuit Now",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'MYR', 'vendor' => 'AB & DE Restaurant',
            'amount_paid' => '55.00', 'total' => '55.00',
            'payment_reference' => '20260808D320QE167096203',
            'payment_method' => 'bank_transfer',
            // "Recipient reference" is the payer's free-text note, not an id.
            'payment_remark' => 'QR PAYMENT',
            // No date anywhere on the slip: the reference's leading 20260808 must
            // not be mistaken for one.
            'payment_date' => null,
        ],
    ],
    [
        'name' => 'English transfer slip with Remark label',
        'locale' => 'en_MY',
        'text' => "Transfer Successful\nRecipient Name: AB & DE Restaurant\nAmount: RM 250.00\nDate: 08/08/2026 09:15:00\nReference No: TRF-99001\nRemark: Deposit for booking 8891\nPayment Method: Online Banking",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'MYR', 'vendor' => 'AB & DE Restaurant',
            'amount_paid' => '250.00', 'payment_date' => '2026-08-08 09:15:00',
            'payment_reference' => 'TRF-99001', 'payment_method' => 'bank_transfer',
            'payment_remark' => 'Deposit for booking 8891',
        ],
    ],
    [
        'name' => 'Malay payment slip with Catatan remark',
        'locale' => 'ms_MY',
        'text' => "PEMBAYARAN BERJAYA\nPenerima: Kedai Runcit Maju\nAmaun Bayaran: RM 180.00\nTarikh Transaksi: 08/08/2026 14:30\nNo. Rujukan: MY-77112\nCatatan: Bayaran deposit tempahan\nKaedah Pembayaran: DuitNow",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'MYR', 'vendor' => 'Kedai Runcit Maju', 'language' => 'ms',
            'amount_paid' => '180.00', 'payment_date' => '2026-08-08 14:30:00',
            'payment_reference' => 'MY-77112', 'payment_method' => 'bank_transfer',
            'payment_remark' => 'Bayaran deposit tempahan',
        ],
    ],
    [
        'name' => 'Simplified Chinese payment slip with 备注 remark',
        'locale' => 'zh_CN',
        'text' => "支付成功\n商家：上海书城\n付款金额：¥128.00\n支付日期：2026年8月8日 11:20:30\n参考编号：CN20260808777\n备注：预订定金\n付款方式：支付宝",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'CNY', 'vendor' => '上海书城', 'language' => 'zh',
            'amount_paid' => '128.00', 'payment_date' => '2026-08-08 11:20:30',
            'payment_reference' => 'CN20260808777', 'payment_method' => 'e_wallet',
            'payment_remark' => '预订定金',
        ],
    ],
    [
        'name' => 'mobile slip with remark on the line below its label',
        'locale' => 'en_MY',
        'text' => "Payment Successful\nMerchant\nAmount\nReference No.\nRemarks\nMegaMart Sdn Bhd\nRM 64.20\nMM-20260808-14\nMonthly supplies order\n08/08/2026 17:45:10\nDone",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'MYR', 'vendor' => 'MegaMart Sdn Bhd',
            'amount_paid' => '64.20', 'payment_reference' => 'MM-20260808-14',
            'payment_remark' => 'Monthly supplies order', 'paid' => true,
        ],
    ],
    [
        'name' => 'bank app transaction summary with wrapped recipient name',
        'locale' => 'en_MY',
        'text' => "Celcom Digi... 11:53\nVOLTE\nSuccessful\nTransaction Summary\nMYR 85.00\n07 Aug 2026 10:00:12 AM\nReference No.\nTo\n23123278\nAB & DE\nRestaurant\nPublic Bank Berhad/\nPublic Islamic Bank\nBerhad 123631523\nNickname\nFrom\nAB DE\nCURRENT ACCOUNT\n12345678\nWhen\nToday, 07 Aug 2026\nDone",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'MYR', 'vendor' => 'AB & DE Restaurant',
            'amount_paid' => '85.00', 'total' => '85.00',
            'payment_date' => '2026-08-07 10:00:12',
            'payment_reference' => '23123278', 'paid' => true,
        ],
    ],
    [
        'name' => 'DuitNow QR slip with two references and shuffled label block',
        'locale' => 'en_MY',
        'text' => "Reference No.\nDate & Time\nMoney Paid\nRM 125.00\n802328\n07/08/2026 01:09:15 PM\nDuitNow Ref No. 20260807P321dxfMYS30321R532\nDuitNow Status Code\n672128\nU000\nPayment Method\nDuitNow QR\nDuit Now\nRecipient Name\nAB & DE Restaurant\nRecipient's Bank\nPUBLIC BANK BERHAD\nFrom Account\nAE & CD\n******5678\nPUBLIC BANK\nPUBLIC ISLAMIC BANK\nPublic Bank Berhad 125434632253 (2145-H)\nPublic Islamic Bank Berhad 1223145323 (12356-V)",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'MYR', 'vendor' => 'AB & DE Restaurant',
            'amount_paid' => '125.00', 'total' => '125.00',
            'payment_date' => '2026-08-07 13:09:15',
            'payment_reference' => '802328',
            'payment_references' => '802328|20260807P321dxfMYS30321R532672128',
            'payment_method' => 'bank_transfer',
        ],
    ],
    [
        'name' => 'Simplified Chinese e-wallet QR slip with two references',
        'locale' => 'zh_CN',
        'text' => "1:29 1\n商家\n交易类型\nRM 55.00\n已付\nAB & DE Restaurant\nD\nDuit Now QR\nDuit Now\nDuitNow 参考编号 20260807TNdreqw42356fasd\n日期/时间\n3885\n07/08/2026 13:19:28\n电子钱包参考编号 20260807101eqw001das0eqwTNeqweqw\n付款方式\nMY17eqwe2tert354352\n电子钱包余额\n参加我们的奖励计划,每消费RM1即可获得1分,并兑换奖励!\n立即参加\n完成",
        'expected' => [
            'type' => 'payment_slip', 'currency' => 'MYR', 'vendor' => 'AB & DE Restaurant',
            'amount_paid' => '55.00', 'total' => '55.00',
            'payment_date' => '2026-08-07 13:19:28',
            'payment_references' => '20260807TNdreqw42356fasd3885|20260807101eqw001das0eqwTNeqweqwMY17eqwe2tert354352',
            'paid' => true,
        ],
    ],
    [
        'name' => 'Traditional Chinese invoice with business tax',
        'locale' => 'zh_TW',
        'text' => "台灣科技股份有限公司\n統一發票\n發票號碼：TW-5001\n日期：2026年7月16日\n小計 NT\$ 500.00\n營業稅 5% NT\$ 25.00\n總計 NT\$ 525.00",
        'expected' => [
            'type' => 'invoice', 'currency' => 'TWD', 'vendor' => '台灣科技股份有限公司', 'language' => 'zh',
            'invoice_number' => 'TW-5001', 'issue_date' => '2026-07-16',
            'subtotal' => '500.00', 'tax_total' => '25.00', 'total' => '525.00',
        ],
    ],
    // ---------------------------------------------------------------------
    // 1.6.0: invoices and bills of everyday kinds (cloud / SaaS, utilities,
    // telco, fuel, restaurants, LHDN e-invoices, credit notes, foreign formats)
    // ---------------------------------------------------------------------
    [
        'name' => 'Cloud provider invoice in USD with month-name dates',
        'locale' => 'en_MY',
        'text' => "Nimbus Cloud Services, Inc.\nTax Invoice\nInvoice Number: 2026123456\nInvoice Date: December 2, 2026\nAccount number: 123456789012\nBilling period: November 1 - November 30, 2026\nBill to Address:\nContoh Niaga Sdn Bhd\nKuala Lumpur, Malaysia\nCharges  USD 120.50\nService Tax (8%)  USD 9.64\nTotal amount due  USD 130.14\nDue date: January 1, 2027",
        'expected' => [
            'type' => 'invoice', 'currency' => 'USD', 'vendor' => 'Nimbus Cloud Services, Inc.',
            'invoice_number' => '2026123456', 'issue_date' => '2026-12-02', 'due_date' => '2027-01-01',
            'account_number' => '123456789012', 'tax_total' => '9.64', 'total' => '130.14',
        ],
    ],
    [
        'name' => 'SaaS invoice (card-processor style)',
        'locale' => 'en_US',
        'text' => "Invoice\nInvoice number  A1B2C3D4-0007\nDate of issue  December 1, 2026\nDate due  December 1, 2026\nLumen Deploy Inc.\n100 Example Street #200\nSampletown, Oregon 97000\nUnited States\nBill to\nContoh Niaga\n\$20.00 USD due December 1, 2026\nPay online\nDescription  Qty  Unit price  Amount\nPro plan  1  \$20.00  \$20.00\nSubtotal  \$20.00\nTotal  \$20.00\nAmount due  \$20.00 USD",
        'expected' => [
            'type' => 'invoice', 'currency' => 'USD', 'vendor' => 'Lumen Deploy Inc.',
            'invoice_number' => 'A1B2C3D4-0007', 'issue_date' => '2026-12-01', 'due_date' => '2026-12-01',
            'subtotal' => '20.00', 'total' => '20.00', 'balance_due' => '20.00', 'line_items_min' => 1,
        ],
    ],
    [
        'name' => 'Productivity suite invoice with short month dates',
        'locale' => 'en_MY',
        'text' => "Orbit Apps Asia Pte. Ltd.\nInvoice\nInvoice number: 5123456789\nBilling ID: 1234-5678-9012\nIssue date: Dec 1, 2026\nSummary for Nov 1, 2026 - Nov 30, 2026\nSubtotal in MYR  RM 72.00\nService tax (8%)  RM 5.76\nTotal in MYR  RM 77.76",
        'expected' => [
            'type' => 'invoice', 'currency' => 'MYR', 'vendor' => 'Orbit Apps Asia Pte. Ltd.',
            'invoice_number' => '5123456789', 'issue_date' => '2026-12-01',
            'subtotal' => '72.00', 'tax_total' => '5.76', 'total' => '77.76',
        ],
    ],
    [
        'name' => 'European invoice with decimal commas and net amount',
        'locale' => 'en_MY',
        'text' => "Bergwerk Hosting GmbH\nRechnung / Invoice\nInvoice No.: R0012345678\nInvoice date: 01.12.2026\nNet amount  € 40,00\nVAT 19%  € 7,60\nTotal  € 47,60",
        'expected' => [
            'type' => 'invoice', 'currency' => 'EUR', 'vendor' => 'Bergwerk Hosting GmbH',
            'invoice_number' => 'R0012345678', 'issue_date' => '2026-12-01',
            'subtotal' => '40.00', 'tax_total' => '7.60', 'total' => '47.60',
        ],
    ],
    [
        'name' => 'Electricity bill (Malay)',
        'locale' => 'ms_MY',
        'text' => "SYARIKAT ELEKTRIK CONTOH BERHAD\nBIL ELEKTRIK\nNo. Akaun: 220012345678\nNo. Invois: 1234567890\nTarikh Bil: 05.12.2026\nTempoh Bil: 05.11.2026 - 04.12.2026\nCaj Semasa RM 245.30\nTunggakan RM 0.00\nJumlah Perlu Dibayar RM 245.30\nTarikh Akhir Bayaran: 26.12.2026",
        'expected' => [
            'type' => 'bill', 'currency' => 'MYR', 'vendor' => 'SYARIKAT ELEKTRIK CONTOH BERHAD',
            'account_number' => '220012345678', 'invoice_number' => '1234567890',
            'issue_date' => '2026-12-05', 'due_date' => '2026-12-26', 'total' => '245.30',
        ],
    ],
    [
        'name' => 'Water bill with pay-before due date',
        'locale' => 'ms_MY',
        'text' => "Syarikat Air Contoh Sdn Bhd\nBIL AIR\nNo. Akaun: 1234567890\nTarikh Bil: 03/12/2026\nCaj Semasa: RM 32.40\nTunggakan: RM 10.00\nJumlah Perlu Dibayar: RM 42.40\nSila bayar sebelum 24/12/2026",
        'expected' => [
            'type' => 'bill', 'currency' => 'MYR', 'vendor' => 'Syarikat Air Contoh Sdn Bhd',
            'account_number' => '1234567890', 'issue_date' => '2026-12-03', 'due_date' => '2026-12-24', 'total' => '42.40',
        ],
    ],
    [
        'name' => 'Telco bill statement with previous balance',
        'locale' => 'en_MY',
        'text' => "Talian Pantas Broadband Sdn Bhd\nBill Statement\nAccount No  1-23456789\nBill Date  10 Dec 2026\nBill No  B0123456789\nPayment Due Date  30 Dec 2026\nPrevious Balance  RM 158.00\nPayment Received  RM 158.00\nCurrent Charges  RM 146.28\nTotal Amount Due  RM 146.28",
        'expected' => [
            'type' => 'bill', 'currency' => 'MYR', 'vendor' => 'Talian Pantas Broadband Sdn Bhd',
            'account_number' => '1-23456789', 'invoice_number' => 'B0123456789',
            'issue_date' => '2026-12-10', 'due_date' => '2026-12-30', 'total' => '146.28', 'balance_due' => '146.28',
        ],
    ],
    [
        'name' => 'Petrol station receipt',
        'locale' => 'en_MY',
        'text' => "STESEN MINYAK JALAN CONTOH\nKedai Mesra\nReceipt No: 0012-3456\nDate: 12/12/2026 08:41\nRON 95  30.12 L  RM 2.05  RM 61.75\nTotal RM 61.75\nCard RM 61.75\nChange RM 0.00",
        'expected' => [
            'type' => 'receipt', 'currency' => 'MYR', 'vendor' => 'STESEN MINYAK JALAN CONTOH',
            'invoice_number' => '0012-3456', 'issue_date' => '2026-12-12', 'total' => '61.75',
        ],
    ],
    [
        'name' => 'Restaurant receipt with SST ID, service charge and change',
        'locale' => 'ms_MY',
        'text' => "Restoran Mawar Contoh\nSST ID: W10-0000-31000000\nResit No: R-55821\nTarikh: 13/12/2026 13:05\nNasi Lemak Ayam  2  RM 12.50  RM 25.00\nTeh Tarik  2  RM 3.00  RM 6.00\nSubtotal RM 31.00\nService Charge 10% RM 3.10\nSST 6% RM 2.05\nTotal RM 36.15\nTunai RM 50.00\nBaki RM 13.85",
        'expected' => [
            'type' => 'receipt', 'currency' => 'MYR', 'vendor' => 'Restoran Mawar Contoh',
            'invoice_number' => 'R-55821', 'issue_date' => '2026-12-13',
            'subtotal' => '31.00', 'tax_total' => '2.05', 'total' => '36.15', 'line_items_min' => 2,
        ],
    ],
    [
        'name' => 'LHDN MyInvois e-invoice',
        'locale' => 'en_MY',
        'text' => "e-Invoice\nSyarikat Teknologi Contoh Sdn Bhd\nSupplier TIN: C00000000010\nSupplier Registration No: 202001000000\ne-Invoice Type: 01 - Invoice\ne-Invoice Code: INV-000245\nUnique Identifier No: EXAMPLE0UUID001\nOriginal Invoice Ref. No: Not Applicable\nInvoice Date and Time: 2026-12-10 14:22:05\nBuyer TIN: C00000000020\nClassification  Description  Quantity  Unit Price  Amount\n022  Software maintenance  1  1,000.00  1,000.00\nTotal Excluding Tax  1,000.00\nTax Amount  80.00\nTotal Including Tax  1,080.00\nTotal Payable Amount  1,080.00\nValidated at 2026-12-10 14:25:31",
        'expected' => [
            'type' => 'invoice', 'vendor' => 'Syarikat Teknologi Contoh Sdn Bhd',
            'invoice_number' => 'INV-000245', 'issue_date' => '2026-12-10',
            'subtotal' => '1000.00', 'tax_total' => '80.00', 'total' => '1080.00', 'line_items_min' => 1,
        ],
    ],
    [
        'name' => 'Credit note with original invoice reference',
        'locale' => 'en_MY',
        'text' => "Contoh Office Supplies Sdn Bhd\nCREDIT NOTE\nCredit Note No: CN-2026-014\nDate: 11/12/2026\nOriginal Invoice No: INV-2026-0981\nReason: Damaged goods returned\nA4 Paper Box  1  RM 120.00  RM 120.00\nSubtotal RM 120.00\nSST 10% RM 12.00\nTotal Credit RM 132.00",
        'expected' => [
            'type' => 'credit_note', 'currency' => 'MYR', 'vendor' => 'Contoh Office Supplies Sdn Bhd',
            'invoice_number' => 'CN-2026-014', 'issue_date' => '2026-12-11',
            'subtotal' => '120.00', 'tax_total' => '12.00', 'total' => '132.00',
        ],
    ],
    [
        'name' => 'Supplier invoice with PO, discount, shipping, part payment',
        'locale' => 'en_MY',
        'text' => "Contoh Parts Trading\nINVOICE\nInvoice #: GP-7781\nPO Number: PO-55120\nInvoice Date: 2026-12-01\nTerms: Net 30\nDue Date: 2026-12-31\nItem  Qty  Rate  Amount\nBearing 6204  10  RM 8.50  RM 85.00\nV-Belt A42  4  RM 12.00  RM 48.00\nSubtotal  RM 133.00\nDiscount  RM 13.30\nShipping  RM 15.00\nSST 8%  RM 9.58\nTotal  RM 144.28\nAmount Paid  RM 50.00\nBalance Due  RM 94.28",
        'expected' => [
            'type' => 'invoice', 'currency' => 'MYR', 'vendor' => 'Contoh Parts Trading',
            'invoice_number' => 'GP-7781', 'po_number' => 'PO-55120', 'issue_date' => '2026-12-01', 'due_date' => '2026-12-31',
            'subtotal' => '133.00', 'discount_total' => '13.30', 'shipping' => '15.00', 'tax_total' => '9.58',
            'total' => '144.28', 'amount_paid' => '50.00', 'balance_due' => '94.28', 'line_items_min' => 2,
        ],
    ],
    [
        'name' => 'Chinese VAT invoice with tax-inclusive total',
        'locale' => 'zh_CN',
        'text' => "示例云端科技有限公司\n增值税普通发票\n发票号码：12345678\n开票日期：2026年12月08日\n项目名称  数量  单价  金额\n云服务器  1  500.00  500.00\n合计  ¥500.00\n税额  ¥30.00\n价税合计  ¥530.00",
        'expected' => [
            'type' => 'invoice', 'currency' => 'CNY', 'vendor' => '示例云端科技有限公司', 'language' => 'zh',
            'invoice_number' => '12345678', 'issue_date' => '2026-12-08', 'tax_total' => '30.00', 'total' => '530.00',
        ],
    ],
    [
        'name' => 'Chinese bookshop receipt in MYR',
        'locale' => 'zh_CN',
        'text' => "示例书局\n收据\n收据号码：R889120\n日期：2026-12-09\n中文书  2  RM 25.00  RM 50.00\n总计 RM 50.00\n现金 RM 50.00",
        'expected' => [
            'type' => 'receipt', 'currency' => 'MYR', 'vendor' => '示例书局', 'language' => 'zh',
            'invoice_number' => 'R889120', 'issue_date' => '2026-12-09', 'total' => '50.00',
        ],
    ],
    [
        'name' => 'Ride-hailing e-receipt',
        'locale' => 'en_MY',
        'text' => "RideKita\nYour RideKita E-Receipt\nBooking ID: A-7KPQ2XYZ3\nPicked up on 12 Dec 2026, 09:14 AM\nFare  RM 18.00\nPlatform fee  RM 1.00\nTotal Paid  RM 19.00\nPaid by  Card ending 0000",
        'expected' => [
            'type' => 'receipt', 'currency' => 'MYR', 'vendor' => 'RideKita', 'total' => '19.00',
        ],
    ],
    [
        'name' => 'Invoice with labels and values on separate lines',
        'locale' => 'en_MY',
        'text' => "Kilang Plastik Contoh Sdn Bhd\nINVOICE\nInvoice No.\nKPC/2026/1207\nInvoice Date\n07/12/2026\nDue Date\n06/01/2027\nPlastic container 20L  50  RM 9.00  RM 450.00\nSub Total\nRM 450.00\nSST 10%\nRM 45.00\nTotal Payable\nRM 495.00",
        'expected' => [
            'type' => 'invoice', 'currency' => 'MYR', 'vendor' => 'Kilang Plastik Contoh Sdn Bhd',
            'invoice_number' => 'KPC/2026/1207', 'issue_date' => '2026-12-07', 'due_date' => '2027-01-06',
            'subtotal' => '450.00', 'tax_total' => '45.00', 'total' => '495.00', 'line_items_min' => 1,
        ],
    ],
    [
        'name' => 'Grocery POS receipt with item count after the total',
        'locale' => 'ms_MY',
        'text' => "88 Kedai Contoh\nNo. Resit: 0101-2026-009988\nTarikh: 14/12/2026 19:22\nCoklat Malt 1kg  1  RM 32.90  RM 32.90\nRoti Putih  2  RM 4.20  RM 8.40\nSub Total  RM 41.30\nRounding Adj  RM 0.00\nTotal  RM 41.30\nCash  RM 50.00\nChange  RM 8.70\nTotal Items: 3",
        'expected' => [
            'type' => 'receipt', 'currency' => 'MYR', 'vendor' => '88 Kedai Contoh',
            'invoice_number' => '0101-2026-009988', 'issue_date' => '2026-12-14',
            'subtotal' => '41.30', 'total' => '41.30', 'line_items_min' => 2,
        ],
    ],
    [
        'name' => 'Invoice under page / copy headers with company number',
        'locale' => 'en_MY',
        'text' => "Page 1 of 1\nORIGINAL\nContoh Hardware Trading (SA0000000-X)\nNo. 12, Jalan Besi 3, 80000 Bandar Contoh\nTel: 07-1234567\nINVOICE\nInvoice No: SH-00921\nDate: 14-12-2026\nCement 50kg  10  RM 21.00  RM 210.00\nTotal  RM 210.00",
        'expected' => [
            'type' => 'invoice', 'currency' => 'MYR', 'vendor' => 'Contoh Hardware Trading',
            'invoice_number' => 'SH-00921', 'issue_date' => '2026-12-14', 'total' => '210.00', 'line_items_min' => 1,
        ],
    ],
    [
        'name' => 'Debit note',
        'locale' => 'en_MY',
        'text' => "Contoh Logistics Sdn Bhd\nDEBIT NOTE\nDebit Note No: DN-2026-031\nDate: 09/12/2026\nBeing additional handling charges\nHandling charges  RM 80.00\nTotal  RM 80.00",
        'expected' => [
            'currency' => 'MYR', 'vendor' => 'Contoh Logistics Sdn Bhd',
            'invoice_number' => 'DN-2026-031', 'issue_date' => '2026-12-09', 'total' => '80.00',
        ],
    ],
    [
        'name' => 'Hotel invoice with two taxes and a negative discount',
        'locale' => 'en_MY',
        'text' => "Hotel Contoh Pantai Sdn Bhd\nTAX INVOICE\nInvoice No: HSP-88120\nInvoice Date: 12/12/2026\nRoom Deluxe  2  RM 250.00  RM 500.00\nSubtotal  RM 500.00\nMember Discount  -RM 50.00\nService Tax 8%  RM 36.00\nTourism Tax  RM 20.00\nTotal Discount: RM 50.00\nTotal  RM 506.00",
        'expected' => [
            'type' => 'invoice', 'currency' => 'MYR', 'vendor' => 'Hotel Contoh Pantai Sdn Bhd',
            'invoice_number' => 'HSP-88120', 'issue_date' => '2026-12-12',
            'subtotal' => '500.00', 'discount_total' => '50.00', 'tax_total' => '56.00', 'total' => '506.00',
        ],
    ],
    [
        'name' => 'Cafe receipt with prices inclusive of SST',
        'locale' => 'en_MY',
        'text' => "Kopi Contoh Mid Town\nReceipt #: KK-771203\nDate: 14/12/2026 10:02\nIced Latte  1  RM 13.90\nCroissant  1  RM 8.50\nTotal  RM 22.40\nAll prices are inclusive of SST\nPaid by: eWallet",
        'expected' => [
            'type' => 'receipt', 'currency' => 'MYR', 'vendor' => 'Kopi Contoh Mid Town',
            'invoice_number' => 'KK-771203', 'issue_date' => '2026-12-14', 'total' => '22.40',
        ],
    ],
    [
        'name' => 'Traditional Chinese restaurant receipt',
        'locale' => 'zh_HK',
        'text' => "示例酒家\n收據\n收據號碼：HK-20261214-07\n日期：2026/12/14\n點心拼盤  1  HK$ 128.00\n服務費 10%  HK$ 12.80\n合計  HK$ 140.80",
        'expected' => [
            'type' => 'receipt', 'currency' => 'HKD', 'vendor' => '示例酒家', 'language' => 'zh',
            'invoice_number' => 'HK-20261214-07', 'issue_date' => '2026-12-14', 'total' => '140.80',
        ],
    ],
    [
        'name' => 'SaaS invoice with only an amount due',
        'locale' => 'en_US',
        'text' => "Notebook Labs, Inc.\nInvoice\nInvoice number  NB-2026-12\nDate of issue  Dec 3, 2026\nNotebook Plus  1  \$10.00  \$10.00\nAmount due  \$10.00 USD",
        'expected' => [
            'type' => 'invoice', 'currency' => 'USD', 'vendor' => 'Notebook Labs, Inc.',
            'invoice_number' => 'NB-2026-12', 'issue_date' => '2026-12-03', 'total' => '10.00', 'balance_due' => '10.00',
        ],
    ],
];
