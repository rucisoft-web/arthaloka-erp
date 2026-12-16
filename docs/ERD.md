# ERD Arthaloka ERP

Dihasilkan dari skema MySQL hasil migrasi (`php artisan migrate`). Diagram per modul memakai Mermaid; GitHub/GitLab menampilkannya langsung. Versi gambar ada di folder `svg/`.

Konvensi yang tidak digambar agar diagram terbaca: setiap tabel Data Usaha punya `company_id` → `companies`; header dokumen juga punya `created_by`, `updated_by`, `approved_by/at`, `voided_by/at`, `void_reason`, `posted_at`, `number_format_id`, `notes`, `reference`, `custom_attributes`, `created_at`, `updated_at`. Relasi ke `users`, `currencies`, `number_formats`, `branches`, `departments`, `projects` hanya digambar di diagram Core.

## Ringkasan relasi inti

Garis "per baris" berarti relasi Ambil disimpan di tabel baris (mis. `sales_invoice_lines.sales_delivery_line_id`); "posting" berarti `journal_entry_id` di header dan `source_type/source_id` di `journal_entries`.

```mermaid
erDiagram
    companies ||--o{ branches : "punya"
    branches ||--o{ warehouses : "punya"
    companies ||--o{ accounts : "COA SAK EMKM"
    accounts ||--o{ journal_lines : "akun"
    journal_entries ||--|{ journal_lines : "baris"
    accounts ||--o| bank_accounts : "akun kas/bank"
    customers ||--o{ sales_orders : "memesan"
    sales_orders ||--o{ sales_deliveries : "dikirim (per baris)"
    sales_deliveries ||--o{ sales_invoices : "ditagih (per baris)"
    customers ||--o{ sales_invoices : "ditagih"
    sales_invoices ||--o{ sales_receipts : "dilunasi (alokasi)"
    bank_accounts ||--o{ sales_receipts : "masuk ke"
    vendors ||--o{ purchase_orders : "dipesan"
    purchase_orders ||--o{ goods_receipts : "diterima (per baris)"
    goods_receipts ||--o{ purchase_invoices : "ditagih (per baris)"
    purchase_invoices ||--o{ purchase_payments : "dibayar (alokasi)"
    bank_accounts ||--o{ purchase_payments : "keluar dari"
    bank_accounts ||--o{ cash_payments : "kas/bank"
    items ||--o{ stock_movements : "kartu stok"
    warehouses ||--o{ stock_movements : "gudang"
    sales_invoices ||--o| journal_entries : "posting"
    purchase_invoices ||--o| journal_entries : "posting"
    cash_payments ||--o| journal_entries : "posting"
    sales_invoices ||--o{ tax_invoices : "faktur pajak keluaran"
    purchase_invoices ||--o{ tax_invoices : "faktur pajak masukan"
    purchase_payments ||--o{ withholding_slips : "bukti potong PPh"
    tax_invoices }o--o| coretax_exports : "XML Coretax"
    withholding_slips }o--o| coretax_exports : "XML e-Bupot"
```

## Core: Data Usaha, cabang, pengguna, penomoran

Tabel: `users`, `currencies`, `companies`, `branches`, `departments`, `projects`, `company_user`, `user_access_scopes`, `settings`, `exchange_rates`, `number_formats`, `number_sequences`, `payment_terms`, `shipping_methods`, `fob_terms`, `attachments`, `audit_logs`, `partner_addresses`, `partner_contacts`.

```mermaid
erDiagram
    users {
        bigint id PK
        varchar_255 name
        varchar_50 username UK
        varchar_255 email UK
        timestamp email_verified_at
        varchar_255 password
        bool is_active
        bool is_super_admin
        varchar_5 locale
        text two_factor_secret
        text two_factor_recovery_codes
        timestamp two_factor_confirmed_at
        timestamp last_login_at
        varchar_45 last_login_ip
        varchar_100 remember_token
    }
    currencies {
        char_3 code PK
        varchar_60 name
        varchar_10 symbol
        tinyint decimals
    }
    companies {
        bigint id PK
        varchar_20 code UK
        varchar_150 name
        varchar_50 business_category
        varchar_100 business_field
        text address
        varchar_100 city
        varchar_100 province
        varchar_10 postal_code
        varchar_30 phone
        varchar_30 fax
        varchar_150 email
        varchar_255 logo_path
        varchar_150 tax_name
        text npwp
        varchar_22 nitku
        varchar_10 klu
        bool is_pkp
        varchar_50 pkp_number
        date pkp_date
        varchar_50 tax_business_type
        varchar_20 income_tax_scheme
        varchar_20 accounting_standard
        char_3 base_currency FK
        date start_date
        tinyint fiscal_year_start_month
        date lock_date
        varchar_10 inventory_cost_method
        bool allow_negative_stock
        varchar_40 timezone
        bool is_active
    }
    branches {
        bigint id PK
        bigint company_id FK
        varchar_20 code
        varchar_100 name
        text address
        varchar_30 phone
        varchar_22 nitku
        bool is_head_office
        bool is_active
    }
    departments {
        bigint id PK
        bigint company_id FK
        bigint parent_id FK
        varchar_20 code
        varchar_100 name
        bool is_active
    }
    projects {
        bigint id PK
        bigint company_id FK
        varchar_20 code
        varchar_150 name
        date start_date
        date end_date
        varchar_20 status
    }
    company_user {
        bigint id PK
        bigint company_id FK
        bigint user_id FK
        bool is_active
        bool own_transactions_only
        bool hide_cost
        varchar_20 access_restriction
        json access_schedule
    }
    user_access_scopes {
        bigint id PK
        bigint company_id FK
        bigint user_id FK
        varchar_20 scope_type
        bigint scope_id
    }
    settings {
        bigint id PK
        bigint company_id FK
        varchar_40 group
        varchar_80 key
        json value
    }
    exchange_rates {
        bigint id PK
        bigint company_id FK
        char_3 currency_code FK
        date date
        decimal_19_6 rate
        decimal_19_6 tax_rate
    }
    number_formats {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        varchar_60 document_type
        varchar_30 scope_type
        bigint scope_id
        varchar_60 name
        varchar_80 pattern
        varchar_10 reset_period
        bool allow_manual
        bool is_default
    }
    number_sequences {
        bigint id PK
        bigint company_id FK
        varchar_10 period_key
        int last_number
    }
    payment_terms {
        bigint id PK
        bigint company_id FK
        varchar_20 code
        varchar_60 name
        smallint due_days
        smallint discount_days
        decimal_7_4 discount_percent
        bool is_cod
        bool is_active
    }
    shipping_methods {
        bigint id PK
        bigint company_id FK
        varchar_60 name
        bool is_active
    }
    fob_terms {
        bigint id PK
        bigint company_id FK
        varchar_60 name
        varchar_20 responsibility
    }
    attachments {
        bigint id PK
        bigint company_id FK
        varchar_255 attachable_type
        bigint attachable_id
        varchar_20 disk
        varchar_255 path
        varchar_255 original_name
        varchar_100 mime_type
        bigint size
        bigint uploaded_by FK
    }
    audit_logs {
        bigint id PK
        bigint company_id
        bigint user_id
        varchar_30 event
        varchar_40 module
        varchar_255 auditable_type
        bigint auditable_id
        varchar_40 document_number
        json old_values
        json new_values
        varchar_45 ip
        varchar_255 user_agent
    }
    partner_addresses {
        bigint id PK
        bigint company_id FK
        varchar_255 partner_type
        bigint partner_id
        varchar_10 type
        varchar_60 label
        text street
        varchar_100 city
        varchar_100 province
        varchar_10 postal_code
        varchar_60 country
        bool is_default
    }
    partner_contacts {
        bigint id PK
        bigint company_id FK
        varchar_255 partner_type
        bigint partner_id
        varchar_100 name
        varchar_60 position
        varchar_150 email
        varchar_30 mobile
    }
    currencies ||--o{ companies : "base_currency"
    companies ||--o{ branches : "company_id"
    companies ||--o{ departments : "company_id"
    departments |o--o{ departments : "parent_id"
    companies ||--o{ projects : "company_id"
    companies ||--o{ company_user : "company_id"
    users ||--o{ company_user : "user_id"
    companies ||--o{ user_access_scopes : "company_id"
    users ||--o{ user_access_scopes : "user_id"
    companies ||--o{ settings : "company_id"
    companies ||--o{ exchange_rates : "company_id"
    currencies ||--o{ exchange_rates : "currency_code"
    branches |o--o{ number_formats : "branch_id"
    companies ||--o{ number_formats : "company_id"
    companies ||--o{ number_sequences : "company_id"
    number_formats ||--o{ number_sequences : "number_format_id"
    companies ||--o{ payment_terms : "company_id"
    companies ||--o{ shipping_methods : "company_id"
    companies ||--o{ fob_terms : "company_id"
    companies ||--o{ attachments : "company_id"
    users |o--o{ attachments : "uploaded_by"
    companies ||--o{ partner_addresses : "company_id"
    companies ||--o{ partner_contacts : "company_id"
```

## Buku Besar

Tabel: `accounts`, `account_mappings`, `fiscal_years`, `fiscal_periods`, `journal_entries`, `journal_lines`, `opening_balances`, `journal_vouchers`, `journal_voucher_lines`, `expense_entries`, `expense_entry_lines`, `recurring_transactions`.

```mermaid
erDiagram
    accounts {
        bigint id PK
        bigint company_id FK
        bigint parent_id FK
        varchar_30 code
        varchar_150 name
        varchar_150 name_en
        varchar_30 type
        char_1 normal_balance
        char_3 currency_code FK
        bool is_header
        tinyint level
        varchar_30 cash_flow_category
        varchar_60 report_group
        varchar_20 fiscal_correction
        varchar_60 system_key
        bool is_active
    }
    account_mappings {
        bigint id PK
        bigint company_id FK
        varchar_60 key
        bigint account_id FK
    }
    fiscal_years {
        bigint id PK
        bigint company_id FK
        smallint year
        date start_date
        date end_date
        varchar_10 status
        bigint closing_journal_entry_id
        bigint closed_by FK
        timestamp closed_at
    }
    fiscal_periods {
        bigint id PK
        bigint company_id FK
        bigint fiscal_year_id FK
        tinyint period
        date start_date
        date end_date
        varchar_10 status
        json month_end_steps
        bigint closed_by FK
        timestamp closed_at
    }
    journal_entries {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        varchar_40 number
        date date
        bigint fiscal_period_id FK
        varchar_60 source_type
        bigint source_id
        varchar_40 source_number
        varchar_255 description
        decimal_19_4 total_debit
        decimal_19_4 total_credit
        bool is_closing
        bool is_reversal
        bigint reversed_entry_id FK
    }
    journal_lines {
        bigint id PK
        bigint company_id FK
        bigint journal_entry_id FK
        smallint line_no
        bigint account_id FK
        date date
        decimal_19_4 debit
        decimal_19_4 credit
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        decimal_19_4 amount_fc
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_20 partner_type
        bigint partner_id
        varchar_60 source_line_type
        bigint source_line_id
        varchar_255 memo
    }
    opening_balances {
        bigint id PK
        bigint company_id FK
        bigint account_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        date date
        decimal_19_4 debit
        decimal_19_4 credit
        decimal_19_4 amount_fc
        bigint journal_entry_id FK
    }
    journal_vouchers {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint journal_entry_id FK
        varchar_30 transaction_type
    }
    journal_voucher_lines {
        bigint id PK
        bigint company_id FK
        bigint journal_voucher_id FK
        smallint line_no
        bigint account_id FK
        decimal_19_4 debit
        decimal_19_4 credit
        bigint department_id FK
        bigint project_id FK
        varchar_20 partner_type
        bigint partner_id
        varchar_255 memo
    }
    expense_entries {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint journal_entry_id FK
        bigint payable_account_id FK
        date due_date
        bigint vendor_id FK
        decimal_19_4 total
        decimal_19_4 paid_amount
    }
    expense_entry_lines {
        bigint id PK
        bigint company_id FK
        bigint expense_entry_id FK
        smallint line_no
        bigint account_id FK
        decimal_19_4 amount
        bigint tax_code_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_255 memo
    }
    recurring_transactions {
        bigint id PK
        bigint company_id FK
        varchar_100 name
        varchar_60 document_type
        json template
        bool is_favorite_only
        varchar_10 frequency
        smallint interval
        tinyint day_of_month
        date start_date
        date end_date
        date next_run_date
        varchar_10 create_as
        timestamp last_run_at
        bool is_active
    }
    vendors {
        bigint id PK
    }
    tax_codes {
        bigint id PK
    }
    accounts |o--o{ accounts : "parent_id"
    accounts ||--o{ account_mappings : "account_id"
    fiscal_years ||--o{ fiscal_periods : "fiscal_year_id"
    fiscal_periods |o--o{ journal_entries : "fiscal_period_id"
    journal_entries |o--o{ journal_entries : "reversed_entry_id"
    accounts ||--o{ journal_lines : "account_id"
    journal_entries ||--o{ journal_lines : "journal_entry_id"
    accounts ||--o{ opening_balances : "account_id"
    journal_entries |o--o{ opening_balances : "journal_entry_id"
    journal_entries |o--o{ journal_vouchers : "journal_entry_id"
    accounts ||--o{ journal_voucher_lines : "account_id"
    journal_vouchers ||--o{ journal_voucher_lines : "journal_voucher_id"
    journal_entries |o--o{ expense_entries : "journal_entry_id"
    accounts ||--o{ expense_entries : "payable_account_id"
    vendors |o--o{ expense_entries : "vendor_id"
    accounts ||--o{ expense_entry_lines : "account_id"
    expense_entries ||--o{ expense_entry_lines : "expense_entry_id"
    tax_codes |o--o{ expense_entry_lines : "tax_code_id"
```

## Kas & Bank

Tabel: `bank_accounts`, `cash_receipts`, `cash_receipt_lines`, `cash_payments`, `cash_payment_lines`, `bank_transfers`, `bank_transfer_charges`, `bank_statements`, `bank_statement_lines`, `bank_reconciliations`, `bank_reconciliation_items`.

```mermaid
erDiagram
    bank_accounts {
        bigint id PK
        bigint company_id FK
        bigint account_id FK
        bigint branch_id FK
        varchar_10 kind
        varchar_20 bank_code
        varchar_100 bank_branch
        text account_number
        varchar_150 account_holder
        char_3 currency_code FK
        varchar_30 integration_driver
        text integration_config
        timestamp last_synced_at
        decimal_19_4 petty_cash_limit
        bool is_active
    }
    cash_receipts {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint journal_entry_id FK
        bigint bank_account_id FK
        varchar_40 voucher_number
        varchar_150 payer_name
        varchar_40 cheque_number
        date cheque_date
        decimal_19_4 amount
    }
    cash_receipt_lines {
        bigint id PK
        bigint company_id FK
        bigint cash_receipt_id FK
        smallint line_no
        bigint account_id FK
        decimal_19_4 amount
        bigint department_id FK
        bigint project_id FK
        varchar_20 partner_type
        bigint partner_id
        varchar_255 memo
    }
    cash_payments {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint journal_entry_id FK
        bigint bank_account_id FK
        varchar_40 voucher_number
        varchar_150 payee_name
        varchar_20 payment_method
        varchar_40 cheque_number
        date cheque_date
        bool is_petty_cash_replenishment
        decimal_19_4 amount
    }
    cash_payment_lines {
        bigint id PK
        bigint company_id FK
        bigint cash_payment_id FK
        smallint line_no
        bigint account_id FK
        decimal_19_4 amount
        bigint department_id FK
        bigint project_id FK
        varchar_20 partner_type
        bigint partner_id
        varchar_40 petty_voucher_number
        varchar_60 source_type
        bigint source_id
        varchar_255 memo
    }
    bank_transfers {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint journal_entry_id FK
        bigint from_bank_account_id FK
        bigint to_bank_account_id FK
        decimal_19_4 amount
        decimal_19_4 to_amount
        decimal_19_6 to_exchange_rate
    }
    bank_transfer_charges {
        bigint id PK
        bigint company_id FK
        bigint bank_transfer_id FK
        bigint account_id FK
        varchar_10 charged_to
        decimal_19_4 amount
        varchar_255 memo
    }
    bank_statements {
        bigint id PK
        bigint company_id FK
        bigint bank_account_id FK
        date period_start
        date period_end
        varchar_10 source
        varchar_255 file_name
        decimal_19_4 opening_balance
        decimal_19_4 closing_balance
        bigint imported_by FK
    }
    bank_statement_lines {
        bigint id PK
        bigint company_id FK
        bigint bank_statement_id FK
        bigint bank_account_id FK
        date date
        varchar_255 description
        decimal_19_4 debit
        decimal_19_4 credit
        decimal_19_4 balance
        varchar_64 external_id
        varchar_15 match_status
        bigint journal_line_id FK
    }
    bank_reconciliations {
        bigint id PK
        bigint company_id FK
        bigint bank_account_id FK
        date statement_date
        decimal_19_4 statement_balance
        decimal_19_4 book_balance
        decimal_19_4 deposits_in_transit
        decimal_19_4 outstanding_cheques
        decimal_19_4 difference
        varchar_15 status
        bigint completed_by FK
        timestamp completed_at
    }
    bank_reconciliation_items {
        bigint id PK
        bigint company_id FK
        bigint bank_reconciliation_id FK
        bigint journal_line_id FK,UK
        bigint bank_statement_line_id FK
        date cleared_date
    }
    accounts {
        bigint id PK
    }
    journal_entries {
        bigint id PK
    }
    journal_lines {
        bigint id PK
    }
    accounts ||--o{ bank_accounts : "account_id"
    bank_accounts ||--o{ cash_receipts : "bank_account_id"
    journal_entries |o--o{ cash_receipts : "journal_entry_id"
    accounts ||--o{ cash_receipt_lines : "account_id"
    cash_receipts ||--o{ cash_receipt_lines : "cash_receipt_id"
    bank_accounts ||--o{ cash_payments : "bank_account_id"
    journal_entries |o--o{ cash_payments : "journal_entry_id"
    accounts ||--o{ cash_payment_lines : "account_id"
    cash_payments ||--o{ cash_payment_lines : "cash_payment_id"
    bank_accounts ||--o{ bank_transfers : "from_bank_account_id"
    journal_entries |o--o{ bank_transfers : "journal_entry_id"
    bank_accounts ||--o{ bank_transfers : "to_bank_account_id"
    accounts ||--o{ bank_transfer_charges : "account_id"
    bank_transfers ||--o{ bank_transfer_charges : "bank_transfer_id"
    bank_accounts ||--o{ bank_statements : "bank_account_id"
    bank_accounts ||--o{ bank_statement_lines : "bank_account_id"
    bank_statements ||--o{ bank_statement_lines : "bank_statement_id"
    journal_lines |o--o{ bank_statement_lines : "journal_line_id"
    bank_accounts ||--o{ bank_reconciliations : "bank_account_id"
    bank_reconciliations ||--o{ bank_reconciliation_items : "bank_reconciliation_id"
    bank_statement_lines |o--o{ bank_reconciliation_items : "bank_statement_line_id"
    journal_lines ||--o{ bank_reconciliation_items : "journal_line_id"
```

## Penjualan

Tabel: `customer_categories`, `price_levels`, `customers`, `item_prices`, `sales_quotations`, `sales_quotation_lines`, `sales_orders`, `sales_order_lines`, `sales_deliveries`, `sales_delivery_lines`, `sales_down_payments`, `sales_invoices`, `sales_invoice_lines`, `sales_invoice_down_payments`, `sales_receipts`, `sales_receipt_allocations`, `sales_returns`, `sales_return_lines`.

```mermaid
erDiagram
    customer_categories {
        bigint id PK
        bigint company_id FK
        bigint parent_id FK
        varchar_100 name
    }
    price_levels {
        bigint id PK
        bigint company_id FK
        varchar_60 name
        bool is_default
    }
    customers {
        bigint id PK
        bigint company_id FK
        varchar_30 code
        varchar_150 name
        bigint category_id FK
        varchar_30 phone
        varchar_30 mobile
        varchar_30 whatsapp
        varchar_150 email
        varchar_30 fax
        varchar_150 website
        bigint price_level_id FK
        bigint payment_term_id FK
        bool is_cod
        bigint salesperson_id FK
        decimal_7_4 default_discount_percent
        varchar_255 default_description
        bigint default_warehouse_id FK
        char_3 currency_code FK
        bool is_agent
        smallint credit_limit_days
        decimal_19_4 credit_limit_amount
        varchar_10 credit_limit_action
        bigint receivable_account_id FK
        bigint down_payment_account_id FK
        bigint sales_account_id FK
        bigint sales_discount_account_id FK
        bigint sales_return_account_id FK
        bigint cogs_account_id FK
        varchar_10 tax_id_type
        text tax_id_number
        varchar_150 tax_name
        varchar_22 nitku
        char_3 tax_country_code
        text tax_address
        varchar_20 tax_transaction_type
        char_2 tax_transaction_code FK
        bool is_active
    }
    item_prices {
        bigint id PK
        bigint company_id FK
        bigint item_id FK
        bigint unit_id FK
        bigint price_level_id FK
        bigint customer_category_id FK
        bigint branch_id FK
        char_3 currency_code FK
        decimal_19_6 min_qty
        decimal_19_4 price
        varchar_30 discount_percent
        date effective_from
        date effective_to
    }
    sales_quotations {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint customer_id FK
        bigint payment_term_id FK
        date valid_until
        text billing_address
        bigint contact_id FK
        bool tax_inclusive
        decimal_19_4 subtotal
        varchar_30 discount_percent
        decimal_19_4 discount_amount
        decimal_19_4 dpp_amount
        decimal_19_4 dpp_other_amount
        decimal_19_4 tax_amount
        decimal_19_4 luxury_tax_amount
        decimal_19_4 charges_amount
        decimal_19_4 total
    }
    sales_quotation_lines {
        bigint id PK
        bigint company_id FK
        bigint sales_quotation_id FK
        smallint line_no
        bigint item_id FK
        varchar_255 item_name
        bigint unit_id FK
        decimal_19_6 qty
        decimal_19_6 unit_ratio
        decimal_19_6 qty_base
        bigint department_id FK
        bigint project_id FK
        decimal_19_4 unit_price
        varchar_30 discount_percent
        decimal_19_4 discount_amount
        bigint tax_code_id FK
        bigint tax2_code_id FK
        decimal_19_4 dpp_amount
        decimal_19_4 tax_amount
        decimal_19_4 line_total
        decimal_19_6 qty_ordered
    }
    sales_orders {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint customer_id FK
        bigint payment_term_id FK
        varchar_50 customer_po_number
        text billing_address
        text shipping_address
        bigint contact_id FK
        date ship_date
        bigint shipping_method_id FK
        bigint fob_term_id FK
        bool auto_close
        bigint salesperson_id FK
        bool tax_inclusive
        decimal_19_4 subtotal
        varchar_30 discount_percent
        decimal_19_4 discount_amount
        decimal_19_4 dpp_amount
        decimal_19_4 dpp_other_amount
        decimal_19_4 tax_amount
        decimal_19_4 luxury_tax_amount
        decimal_19_4 charges_amount
        decimal_19_4 total
        decimal_19_4 down_payment_used
    }
    sales_order_lines {
        bigint id PK
        bigint company_id FK
        bigint sales_order_id FK
        smallint line_no
        bigint item_id FK
        varchar_255 item_name
        bigint unit_id FK
        decimal_19_6 qty
        decimal_19_6 unit_ratio
        decimal_19_6 qty_base
        bigint warehouse_id FK
        bigint department_id FK
        bigint project_id FK
        decimal_19_4 unit_price
        varchar_30 discount_percent
        decimal_19_4 discount_amount
        bigint tax_code_id FK
        bigint tax2_code_id FK
        decimal_19_4 dpp_amount
        decimal_19_4 tax_amount
        decimal_19_4 line_total
        bigint sales_quotation_line_id FK
        bigint salesperson_id FK
        decimal_19_6 qty_delivered
        decimal_19_6 qty_invoiced
    }
    sales_deliveries {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        bigint journal_entry_id FK
        bigint customer_id FK
        varchar_50 customer_po_number
        text shipping_address
        bigint contact_id FK
        bigint shipping_method_id FK
        bigint fob_term_id FK
        varchar_60 tracking_number
    }
    sales_delivery_lines {
        bigint id PK
        bigint company_id FK
        bigint sales_delivery_id FK
        smallint line_no
        bigint item_id FK
        varchar_255 item_name
        bigint unit_id FK
        decimal_19_6 qty
        decimal_19_6 unit_ratio
        decimal_19_6 qty_base
        bigint warehouse_id FK
        bigint department_id FK
        bigint project_id FK
        bigint sales_order_line_id FK
        bigint sales_quotation_line_id FK
        varchar_80 serial_or_batch
        decimal_19_4 unit_cost
        decimal_19_4 cost_amount
        decimal_19_6 qty_invoiced
        decimal_19_6 qty_returned
    }
    sales_down_payments {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint journal_entry_id FK
        bigint customer_id FK
        bigint sales_order_id FK
        bigint payment_term_id FK
        date due_date
        varchar_50 customer_po_number
        text billing_address
        bigint tax_code_id FK
        bool tax_inclusive
        decimal_19_4 dpp_amount
        decimal_19_4 dpp_other_amount
        decimal_19_4 tax_amount
        decimal_19_4 total
        decimal_19_4 used_amount
        decimal_19_4 paid_amount
        date tax_invoice_date
        varchar_30 tax_invoice_number
        char_2 tax_transaction_code
    }
    sales_invoices {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint journal_entry_id FK
        bigint customer_id FK
        bigint payment_term_id FK
        date due_date
        varchar_50 customer_po_number
        text billing_address
        text shipping_address
        date ship_date
        bigint shipping_method_id FK
        bigint fob_term_id FK
        bigint salesperson_id FK
        bool is_opening_balance
        bool is_advance_billing
        bool tax_inclusive
        decimal_19_4 subtotal
        varchar_30 discount_percent
        decimal_19_4 discount_amount
        decimal_19_4 dpp_amount
        decimal_19_4 dpp_other_amount
        decimal_19_4 tax_amount
        decimal_19_4 luxury_tax_amount
        decimal_19_4 charges_amount
        decimal_19_4 total
        decimal_19_4 down_payment_amount
        decimal_19_4 returned_amount
        decimal_19_4 paid_amount
        decimal_19_4 balance_due
        date tax_invoice_date
        varchar_20 tax_transaction_type
        char_2 tax_transaction_code FK
        varchar_100 tax_additional_info
        varchar_30 tax_invoice_number
        date invoice_exchange_date
        date planned_payment_date
    }
    sales_invoice_lines {
        bigint id PK
        bigint company_id FK
        bigint sales_invoice_id FK
        smallint line_no
        bigint item_id FK
        varchar_255 item_name
        bigint unit_id FK
        decimal_19_6 qty
        decimal_19_6 unit_ratio
        decimal_19_6 qty_base
        bigint warehouse_id FK
        bigint department_id FK
        bigint project_id FK
        decimal_19_4 unit_price
        varchar_30 discount_percent
        decimal_19_4 discount_amount
        bigint tax_code_id FK
        bigint tax2_code_id FK
        decimal_19_4 dpp_amount
        decimal_19_4 tax_amount
        decimal_19_4 line_total
        bigint sales_order_line_id FK
        bigint sales_delivery_line_id FK
        bigint salesperson_id FK
        bigint account_id FK
        bool defer_revenue
        varchar_80 serial_or_batch
        decimal_19_4 unit_cost
        decimal_19_4 cost_amount
        decimal_19_6 qty_returned
    }
    sales_invoice_down_payments {
        bigint id PK
        bigint company_id FK
        bigint sales_invoice_id FK
        bigint sales_down_payment_id FK
        decimal_19_4 amount
        decimal_19_4 tax_amount
    }
    sales_receipts {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint journal_entry_id FK
        bigint customer_id FK
        bigint bank_account_id FK
        varchar_40 voucher_number
        varchar_20 payment_method
        varchar_40 cheque_number
        date cheque_date
        decimal_19_4 amount
        decimal_19_4 bank_charge_amount
        decimal_19_4 used_credit_amount
    }
    sales_receipt_allocations {
        bigint id PK
        bigint company_id FK
        bigint sales_receipt_id FK
        bigint sales_invoice_id FK
        bigint sales_down_payment_id FK
        decimal_19_4 amount
        decimal_19_4 discount_amount
        bigint discount_account_id FK
        bigint pph_tax_code_id FK
        decimal_19_4 pph_amount
        varchar_40 withholding_slip_number
        decimal_19_4 fx_gain_loss
    }
    sales_returns {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint journal_entry_id FK
        bigint customer_id FK
        varchar_15 return_source
        bigint sales_invoice_id FK
        bigint sales_delivery_id FK
        bigint sales_down_payment_id FK
        varchar_10 goods_returned
        text from_address
        bool tax_inclusive
        decimal_19_4 subtotal
        varchar_30 discount_percent
        decimal_19_4 discount_amount
        decimal_19_4 dpp_amount
        decimal_19_4 dpp_other_amount
        decimal_19_4 tax_amount
        decimal_19_4 luxury_tax_amount
        decimal_19_4 charges_amount
        decimal_19_4 total
        varchar_15 settlement
        date tax_invoice_date
        varchar_30 tax_invoice_number
        varchar_40 return_document_number
    }
    sales_return_lines {
        bigint id PK
        bigint company_id FK
        bigint sales_return_id FK
        smallint line_no
        bigint item_id FK
        varchar_255 item_name
        bigint unit_id FK
        decimal_19_6 qty
        decimal_19_6 unit_ratio
        decimal_19_6 qty_base
        bigint warehouse_id FK
        bigint department_id FK
        bigint project_id FK
        decimal_19_4 unit_price
        varchar_30 discount_percent
        decimal_19_4 discount_amount
        bigint tax_code_id FK
        bigint tax2_code_id FK
        decimal_19_4 dpp_amount
        decimal_19_4 tax_amount
        decimal_19_4 line_total
        bigint sales_invoice_line_id FK
        bigint sales_delivery_line_id FK
        bool restock
        varchar_80 serial_or_batch
        decimal_19_4 unit_cost
        decimal_19_4 cost_amount
    }
    accounts {
        bigint id PK
    }
    warehouses {
        bigint id PK
    }
    payment_terms {
        bigint id PK
    }
    employees {
        bigint id PK
    }
    tax_transaction_codes {
        char_2 code PK
    }
    items {
        bigint id PK
    }
    units {
        bigint id PK
    }
    partner_contacts {
        bigint id PK
    }
    tax_codes {
        bigint id PK
    }
    fob_terms {
        bigint id PK
    }
    shipping_methods {
        bigint id PK
    }
    journal_entries {
        bigint id PK
    }
    bank_accounts {
        bigint id PK
    }
    customer_categories |o--o{ customer_categories : "parent_id"
    customer_categories |o--o{ customers : "category_id"
    accounts |o--o{ customers : "cogs_account_id"
    warehouses |o--o{ customers : "default_warehouse_id"
    accounts |o--o{ customers : "down_payment_account_id"
    payment_terms |o--o{ customers : "payment_term_id"
    price_levels |o--o{ customers : "price_level_id"
    accounts |o--o{ customers : "receivable_account_id"
    accounts |o--o{ customers : "sales_account_id"
    accounts |o--o{ customers : "sales_discount_account_id"
    accounts |o--o{ customers : "sales_return_account_id"
    employees |o--o{ customers : "salesperson_id"
    tax_transaction_codes |o--o{ customers : "tax_transaction_code"
    customer_categories |o--o{ item_prices : "customer_category_id"
    items ||--o{ item_prices : "item_id"
    price_levels |o--o{ item_prices : "price_level_id"
    units |o--o{ item_prices : "unit_id"
    partner_contacts |o--o{ sales_quotations : "contact_id"
    customers ||--o{ sales_quotations : "customer_id"
    payment_terms |o--o{ sales_quotations : "payment_term_id"
    items |o--o{ sales_quotation_lines : "item_id"
    sales_quotations ||--o{ sales_quotation_lines : "sales_quotation_id"
    tax_codes |o--o{ sales_quotation_lines : "tax2_code_id"
    tax_codes |o--o{ sales_quotation_lines : "tax_code_id"
    units |o--o{ sales_quotation_lines : "unit_id"
    partner_contacts |o--o{ sales_orders : "contact_id"
    customers ||--o{ sales_orders : "customer_id"
    fob_terms |o--o{ sales_orders : "fob_term_id"
    payment_terms |o--o{ sales_orders : "payment_term_id"
    employees |o--o{ sales_orders : "salesperson_id"
    shipping_methods |o--o{ sales_orders : "shipping_method_id"
    items |o--o{ sales_order_lines : "item_id"
    sales_orders ||--o{ sales_order_lines : "sales_order_id"
    sales_quotation_lines |o--o{ sales_order_lines : "sales_quotation_line_id"
    employees |o--o{ sales_order_lines : "salesperson_id"
    tax_codes |o--o{ sales_order_lines : "tax2_code_id"
    tax_codes |o--o{ sales_order_lines : "tax_code_id"
    units |o--o{ sales_order_lines : "unit_id"
    warehouses |o--o{ sales_order_lines : "warehouse_id"
    partner_contacts |o--o{ sales_deliveries : "contact_id"
    customers ||--o{ sales_deliveries : "customer_id"
    fob_terms |o--o{ sales_deliveries : "fob_term_id"
    journal_entries |o--o{ sales_deliveries : "journal_entry_id"
    shipping_methods |o--o{ sales_deliveries : "shipping_method_id"
    items |o--o{ sales_delivery_lines : "item_id"
    sales_deliveries ||--o{ sales_delivery_lines : "sales_delivery_id"
    sales_order_lines |o--o{ sales_delivery_lines : "sales_order_line_id"
    sales_quotation_lines |o--o{ sales_delivery_lines : "sales_quotation_line_id"
    units |o--o{ sales_delivery_lines : "unit_id"
    warehouses |o--o{ sales_delivery_lines : "warehouse_id"
    customers ||--o{ sales_down_payments : "customer_id"
    journal_entries |o--o{ sales_down_payments : "journal_entry_id"
    payment_terms |o--o{ sales_down_payments : "payment_term_id"
    sales_orders |o--o{ sales_down_payments : "sales_order_id"
    tax_codes |o--o{ sales_down_payments : "tax_code_id"
    customers ||--o{ sales_invoices : "customer_id"
    fob_terms |o--o{ sales_invoices : "fob_term_id"
    journal_entries |o--o{ sales_invoices : "journal_entry_id"
    payment_terms |o--o{ sales_invoices : "payment_term_id"
    employees |o--o{ sales_invoices : "salesperson_id"
    shipping_methods |o--o{ sales_invoices : "shipping_method_id"
    tax_transaction_codes |o--o{ sales_invoices : "tax_transaction_code"
    accounts |o--o{ sales_invoice_lines : "account_id"
    items |o--o{ sales_invoice_lines : "item_id"
    sales_delivery_lines |o--o{ sales_invoice_lines : "sales_delivery_line_id"
    sales_invoices ||--o{ sales_invoice_lines : "sales_invoice_id"
    sales_order_lines |o--o{ sales_invoice_lines : "sales_order_line_id"
    employees |o--o{ sales_invoice_lines : "salesperson_id"
    tax_codes |o--o{ sales_invoice_lines : "tax2_code_id"
    tax_codes |o--o{ sales_invoice_lines : "tax_code_id"
    units |o--o{ sales_invoice_lines : "unit_id"
    warehouses |o--o{ sales_invoice_lines : "warehouse_id"
    sales_down_payments ||--o{ sales_invoice_down_payments : "sales_down_payment_id"
    sales_invoices ||--o{ sales_invoice_down_payments : "sales_invoice_id"
    bank_accounts ||--o{ sales_receipts : "bank_account_id"
    customers ||--o{ sales_receipts : "customer_id"
    journal_entries |o--o{ sales_receipts : "journal_entry_id"
    accounts |o--o{ sales_receipt_allocations : "discount_account_id"
    tax_codes |o--o{ sales_receipt_allocations : "pph_tax_code_id"
    sales_down_payments |o--o{ sales_receipt_allocations : "sales_down_payment_id"
    sales_invoices |o--o{ sales_receipt_allocations : "sales_invoice_id"
    sales_receipts ||--o{ sales_receipt_allocations : "sales_receipt_id"
    customers ||--o{ sales_returns : "customer_id"
    journal_entries |o--o{ sales_returns : "journal_entry_id"
    sales_deliveries |o--o{ sales_returns : "sales_delivery_id"
    sales_down_payments |o--o{ sales_returns : "sales_down_payment_id"
    sales_invoices |o--o{ sales_returns : "sales_invoice_id"
    items |o--o{ sales_return_lines : "item_id"
    sales_delivery_lines |o--o{ sales_return_lines : "sales_delivery_line_id"
    sales_invoice_lines |o--o{ sales_return_lines : "sales_invoice_line_id"
    sales_returns ||--o{ sales_return_lines : "sales_return_id"
    tax_codes |o--o{ sales_return_lines : "tax2_code_id"
    tax_codes |o--o{ sales_return_lines : "tax_code_id"
    units |o--o{ sales_return_lines : "unit_id"
    warehouses |o--o{ sales_return_lines : "warehouse_id"
```

## Pembelian

Tabel: `vendor_categories`, `vendors`, `vendor_bank_accounts`, `vendor_branch`, `vendor_prices`, `purchase_requests`, `purchase_request_lines`, `purchase_orders`, `purchase_order_lines`, `goods_receipts`, `goods_receipt_lines`, `purchase_down_payments`, `purchase_invoices`, `purchase_invoice_lines`, `purchase_invoice_down_payments`, `purchase_payments`, `purchase_payment_allocations`, `purchase_returns`, `purchase_return_lines`.

```mermaid
erDiagram
    vendor_categories {
        bigint id PK
        bigint company_id FK
        varchar_100 name
    }
    vendors {
        bigint id PK
        bigint company_id FK
        varchar_30 code
        varchar_150 name
        bigint category_id FK
        varchar_15 vendor_type
        varchar_30 phone
        varchar_30 mobile
        varchar_150 email
        varchar_150 website
        bigint payment_term_id FK
        bool is_cod
        decimal_7_4 default_discount_percent
        varchar_255 default_description
        char_3 currency_code FK
        bigint payable_account_id FK
        bigint down_payment_account_id FK
        bigint purchase_account_id FK
        varchar_10 tax_id_type
        text tax_id_number
        varchar_150 tax_name
        varchar_22 nitku
        text tax_address
        bool is_pkp
        varchar_25 tax_transaction_type
        bigint default_pph_tax_code_id FK
        bool is_active
    }
    vendor_bank_accounts {
        bigint id PK
        bigint company_id FK
        bigint vendor_id FK
        varchar_60 bank_name
        text account_number
        varchar_150 account_holder
        bool is_default
    }
    vendor_branch {
        bigint vendor_id PK,FK
        bigint branch_id PK,FK
    }
    vendor_prices {
        bigint id PK
        bigint company_id FK
        bigint vendor_id FK
        bigint item_id FK
        bigint unit_id FK
        char_3 currency_code FK
        decimal_19_6 min_qty
        decimal_19_4 price
        varchar_30 discount_percent
        date effective_from
        date effective_to
    }
    purchase_requests {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        varchar_10 request_type
        decimal_19_4 estimated_total
    }
    purchase_request_lines {
        bigint id PK
        bigint company_id FK
        bigint purchase_request_id FK
        smallint line_no
        bigint item_id FK
        varchar_255 item_name
        bigint unit_id FK
        decimal_19_6 qty
        decimal_19_6 unit_ratio
        decimal_19_6 qty_base
        bigint warehouse_id FK
        bigint department_id FK
        bigint project_id FK
        date required_date
        decimal_19_4 estimated_price
        decimal_19_6 qty_ordered
    }
    purchase_orders {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint vendor_id FK
        bigint payment_term_id FK
        bigint vendor_bank_account_id FK
        text ship_to_address
        date ship_date
        bigint shipping_method_id FK
        bigint fob_term_id FK
        bool auto_close
        bool tax_inclusive
        decimal_19_4 subtotal
        varchar_30 discount_percent
        decimal_19_4 discount_amount
        decimal_19_4 dpp_amount
        decimal_19_4 dpp_other_amount
        decimal_19_4 tax_amount
        decimal_19_4 luxury_tax_amount
        decimal_19_4 charges_amount
        decimal_19_4 total
        decimal_19_4 down_payment_used
    }
    purchase_order_lines {
        bigint id PK
        bigint company_id FK
        bigint purchase_order_id FK
        smallint line_no
        bigint item_id FK
        varchar_255 item_name
        bigint unit_id FK
        decimal_19_6 qty
        decimal_19_6 unit_ratio
        decimal_19_6 qty_base
        bigint warehouse_id FK
        bigint department_id FK
        bigint project_id FK
        decimal_19_4 unit_price
        varchar_30 discount_percent
        decimal_19_4 discount_amount
        bigint tax_code_id FK
        bigint tax2_code_id FK
        decimal_19_4 dpp_amount
        decimal_19_4 tax_amount
        decimal_19_4 line_total
        bigint purchase_request_line_id FK
        bigint sales_order_line_id FK
        decimal_19_6 qty_received
        decimal_19_6 qty_invoiced
    }
    goods_receipts {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint journal_entry_id FK
        bigint vendor_id FK
        varchar_50 vendor_delivery_number
        text address
        date ship_date
        bigint shipping_method_id FK
        bigint fob_term_id FK
    }
    goods_receipt_lines {
        bigint id PK
        bigint company_id FK
        bigint goods_receipt_id FK
        smallint line_no
        bigint item_id FK
        varchar_255 item_name
        bigint unit_id FK
        decimal_19_6 qty
        decimal_19_6 unit_ratio
        decimal_19_6 qty_base
        bigint warehouse_id FK
        bigint department_id FK
        bigint project_id FK
        bigint purchase_order_line_id FK
        decimal_19_4 unit_price
        decimal_19_4 line_total
        varchar_80 serial_or_batch
        date expiry_date
        decimal_19_6 qty_invoiced
        decimal_19_6 qty_returned
    }
    purchase_down_payments {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint journal_entry_id FK
        bigint vendor_id FK
        bigint purchase_order_id FK
        bigint payment_term_id FK
        date due_date
        varchar_50 vendor_invoice_number
        bigint vendor_bank_account_id FK
        bigint tax_code_id FK
        bool tax_inclusive
        decimal_19_4 dpp_amount
        decimal_19_4 tax_amount
        decimal_19_4 total
        decimal_19_4 used_amount
        decimal_19_4 paid_amount
        varchar_30 tax_invoice_number
        date tax_invoice_date
    }
    purchase_invoices {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint journal_entry_id FK
        bigint vendor_id FK
        varchar_50 vendor_invoice_number
        bigint payment_term_id FK
        date due_date
        bigint vendor_bank_account_id FK
        text address
        date ship_date
        bigint shipping_method_id FK
        bigint fob_term_id FK
        varchar_10 invoice_kind
        bool is_opening_balance
        bool is_advance_billing
        bool tax_inclusive
        decimal_19_4 subtotal
        varchar_30 discount_percent
        decimal_19_4 discount_amount
        decimal_19_4 dpp_amount
        decimal_19_4 dpp_other_amount
        decimal_19_4 tax_amount
        decimal_19_4 luxury_tax_amount
        decimal_19_4 charges_amount
        decimal_19_4 total
        decimal_19_4 down_payment_amount
        decimal_19_4 returned_amount
        decimal_19_4 paid_amount
        decimal_19_4 balance_due
        varchar_25 tax_transaction_type
        char_2 tax_transaction_code FK
        varchar_30 tax_invoice_number
        date tax_invoice_date
    }
    purchase_invoice_lines {
        bigint id PK
        bigint company_id FK
        bigint purchase_invoice_id FK
        smallint line_no
        bigint item_id FK
        varchar_255 item_name
        bigint unit_id FK
        decimal_19_6 qty
        decimal_19_6 unit_ratio
        decimal_19_6 qty_base
        bigint warehouse_id FK
        bigint department_id FK
        bigint project_id FK
        decimal_19_4 unit_price
        varchar_30 discount_percent
        decimal_19_4 discount_amount
        bigint tax_code_id FK
        bigint tax2_code_id FK
        decimal_19_4 dpp_amount
        decimal_19_4 tax_amount
        decimal_19_4 line_total
        bigint purchase_order_line_id FK
        bigint goods_receipt_line_id FK
        bigint account_id FK
        decimal_19_4 landed_cost_amount
        varchar_80 serial_or_batch
        date expiry_date
        decimal_19_6 qty_returned
    }
    purchase_invoice_down_payments {
        bigint id PK
        bigint company_id FK
        bigint purchase_invoice_id FK
        bigint purchase_down_payment_id FK
        decimal_19_4 amount
        decimal_19_4 tax_amount
    }
    purchase_payments {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint journal_entry_id FK
        bigint vendor_id FK
        bigint bank_account_id FK
        varchar_40 voucher_number
        varchar_20 payment_method
        varchar_40 cheque_number
        date cheque_date
        decimal_19_4 amount
        decimal_19_4 bank_charge_amount
    }
    purchase_payment_allocations {
        bigint id PK
        bigint company_id FK
        bigint purchase_payment_id FK
        bigint purchase_invoice_id FK
        bigint purchase_down_payment_id FK
        bigint expense_entry_id FK
        decimal_19_4 amount
        decimal_19_4 discount_amount
        bigint discount_account_id FK
        bigint pph_tax_code_id FK
        decimal_19_4 pph_base_amount
        decimal_19_4 pph_amount
        decimal_19_4 fx_gain_loss
    }
    purchase_returns {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        char_3 currency_code FK
        decimal_19_6 exchange_rate
        bigint journal_entry_id FK
        bigint vendor_id FK
        varchar_15 return_source
        bigint purchase_invoice_id FK
        bigint goods_receipt_id FK
        bigint purchase_down_payment_id FK
        text to_address
        bool tax_inclusive
        decimal_19_4 subtotal
        varchar_30 discount_percent
        decimal_19_4 discount_amount
        decimal_19_4 dpp_amount
        decimal_19_4 dpp_other_amount
        decimal_19_4 tax_amount
        decimal_19_4 luxury_tax_amount
        decimal_19_4 charges_amount
        decimal_19_4 total
        varchar_15 settlement
        date tax_invoice_date
        varchar_30 tax_invoice_number
        varchar_40 return_document_number
    }
    purchase_return_lines {
        bigint id PK
        bigint company_id FK
        bigint purchase_return_id FK
        smallint line_no
        bigint item_id FK
        varchar_255 item_name
        bigint unit_id FK
        decimal_19_6 qty
        decimal_19_6 unit_ratio
        decimal_19_6 qty_base
        bigint warehouse_id FK
        bigint department_id FK
        bigint project_id FK
        decimal_19_4 unit_price
        varchar_30 discount_percent
        decimal_19_4 discount_amount
        bigint tax_code_id FK
        bigint tax2_code_id FK
        decimal_19_4 dpp_amount
        decimal_19_4 tax_amount
        decimal_19_4 line_total
        bigint purchase_invoice_line_id FK
        bigint goods_receipt_line_id FK
        varchar_80 serial_or_batch
        decimal_19_4 unit_cost
        decimal_19_4 cost_amount
    }
    tax_codes {
        bigint id PK
    }
    accounts {
        bigint id PK
    }
    payment_terms {
        bigint id PK
    }
    items {
        bigint id PK
    }
    units {
        bigint id PK
    }
    warehouses {
        bigint id PK
    }
    fob_terms {
        bigint id PK
    }
    shipping_methods {
        bigint id PK
    }
    sales_order_lines {
        bigint id PK
    }
    journal_entries {
        bigint id PK
    }
    tax_transaction_codes {
        char_2 code PK
    }
    bank_accounts {
        bigint id PK
    }
    expense_entries {
        bigint id PK
    }
    vendor_categories |o--o{ vendors : "category_id"
    tax_codes |o--o{ vendors : "default_pph_tax_code_id"
    accounts |o--o{ vendors : "down_payment_account_id"
    accounts |o--o{ vendors : "payable_account_id"
    payment_terms |o--o{ vendors : "payment_term_id"
    accounts |o--o{ vendors : "purchase_account_id"
    vendors ||--o{ vendor_bank_accounts : "vendor_id"
    vendors ||--o{ vendor_branch : "vendor_id"
    items ||--o{ vendor_prices : "item_id"
    units |o--o{ vendor_prices : "unit_id"
    vendors ||--o{ vendor_prices : "vendor_id"
    items |o--o{ purchase_request_lines : "item_id"
    purchase_requests ||--o{ purchase_request_lines : "purchase_request_id"
    units |o--o{ purchase_request_lines : "unit_id"
    warehouses |o--o{ purchase_request_lines : "warehouse_id"
    fob_terms |o--o{ purchase_orders : "fob_term_id"
    payment_terms |o--o{ purchase_orders : "payment_term_id"
    shipping_methods |o--o{ purchase_orders : "shipping_method_id"
    vendor_bank_accounts |o--o{ purchase_orders : "vendor_bank_account_id"
    vendors ||--o{ purchase_orders : "vendor_id"
    items |o--o{ purchase_order_lines : "item_id"
    purchase_orders ||--o{ purchase_order_lines : "purchase_order_id"
    purchase_request_lines |o--o{ purchase_order_lines : "purchase_request_line_id"
    sales_order_lines |o--o{ purchase_order_lines : "sales_order_line_id"
    tax_codes |o--o{ purchase_order_lines : "tax2_code_id"
    tax_codes |o--o{ purchase_order_lines : "tax_code_id"
    units |o--o{ purchase_order_lines : "unit_id"
    warehouses |o--o{ purchase_order_lines : "warehouse_id"
    fob_terms |o--o{ goods_receipts : "fob_term_id"
    journal_entries |o--o{ goods_receipts : "journal_entry_id"
    shipping_methods |o--o{ goods_receipts : "shipping_method_id"
    vendors ||--o{ goods_receipts : "vendor_id"
    goods_receipts ||--o{ goods_receipt_lines : "goods_receipt_id"
    items |o--o{ goods_receipt_lines : "item_id"
    purchase_order_lines |o--o{ goods_receipt_lines : "purchase_order_line_id"
    units |o--o{ goods_receipt_lines : "unit_id"
    warehouses |o--o{ goods_receipt_lines : "warehouse_id"
    journal_entries |o--o{ purchase_down_payments : "journal_entry_id"
    payment_terms |o--o{ purchase_down_payments : "payment_term_id"
    purchase_orders |o--o{ purchase_down_payments : "purchase_order_id"
    tax_codes |o--o{ purchase_down_payments : "tax_code_id"
    vendor_bank_accounts |o--o{ purchase_down_payments : "vendor_bank_account_id"
    vendors ||--o{ purchase_down_payments : "vendor_id"
    fob_terms |o--o{ purchase_invoices : "fob_term_id"
    journal_entries |o--o{ purchase_invoices : "journal_entry_id"
    payment_terms |o--o{ purchase_invoices : "payment_term_id"
    shipping_methods |o--o{ purchase_invoices : "shipping_method_id"
    tax_transaction_codes |o--o{ purchase_invoices : "tax_transaction_code"
    vendor_bank_accounts |o--o{ purchase_invoices : "vendor_bank_account_id"
    vendors ||--o{ purchase_invoices : "vendor_id"
    accounts |o--o{ purchase_invoice_lines : "account_id"
    goods_receipt_lines |o--o{ purchase_invoice_lines : "goods_receipt_line_id"
    items |o--o{ purchase_invoice_lines : "item_id"
    purchase_invoices ||--o{ purchase_invoice_lines : "purchase_invoice_id"
    purchase_order_lines |o--o{ purchase_invoice_lines : "purchase_order_line_id"
    tax_codes |o--o{ purchase_invoice_lines : "tax2_code_id"
    tax_codes |o--o{ purchase_invoice_lines : "tax_code_id"
    units |o--o{ purchase_invoice_lines : "unit_id"
    warehouses |o--o{ purchase_invoice_lines : "warehouse_id"
    purchase_down_payments ||--o{ purchase_invoice_down_payments : "purchase_down_payment_id"
    purchase_invoices ||--o{ purchase_invoice_down_payments : "purchase_invoice_id"
    bank_accounts ||--o{ purchase_payments : "bank_account_id"
    journal_entries |o--o{ purchase_payments : "journal_entry_id"
    vendors ||--o{ purchase_payments : "vendor_id"
    accounts |o--o{ purchase_payment_allocations : "discount_account_id"
    expense_entries |o--o{ purchase_payment_allocations : "expense_entry_id"
    tax_codes |o--o{ purchase_payment_allocations : "pph_tax_code_id"
    purchase_down_payments |o--o{ purchase_payment_allocations : "purchase_down_payment_id"
    purchase_invoices |o--o{ purchase_payment_allocations : "purchase_invoice_id"
    purchase_payments ||--o{ purchase_payment_allocations : "purchase_payment_id"
    goods_receipts |o--o{ purchase_returns : "goods_receipt_id"
    journal_entries |o--o{ purchase_returns : "journal_entry_id"
    purchase_down_payments |o--o{ purchase_returns : "purchase_down_payment_id"
    purchase_invoices |o--o{ purchase_returns : "purchase_invoice_id"
    vendors ||--o{ purchase_returns : "vendor_id"
    goods_receipt_lines |o--o{ purchase_return_lines : "goods_receipt_line_id"
    items |o--o{ purchase_return_lines : "item_id"
    purchase_invoice_lines |o--o{ purchase_return_lines : "purchase_invoice_line_id"
    purchase_returns ||--o{ purchase_return_lines : "purchase_return_id"
    tax_codes |o--o{ purchase_return_lines : "tax2_code_id"
    tax_codes |o--o{ purchase_return_lines : "tax_code_id"
    units |o--o{ purchase_return_lines : "unit_id"
    warehouses |o--o{ purchase_return_lines : "warehouse_id"
```

## Persediaan

Tabel: `units`, `item_categories`, `brands`, `warehouses`, `items`, `item_units`, `item_bundle_components`, `item_warehouse_balances`, `cost_layers`, `stock_movements`, `item_batches`, `item_transfers`, `item_transfer_lines`, `inventory_adjustments`, `inventory_adjustment_lines`, `stocktake_orders`, `stocktake_order_lines`, `stocktake_results`, `stocktake_result_lines`.

```mermaid
erDiagram
    units {
        bigint id PK
        bigint company_id FK
        varchar_20 code
        varchar_50 name
    }
    item_categories {
        bigint id PK
        bigint company_id FK
        bigint parent_id FK
        varchar_30 code
        varchar_100 name
        json default_accounts
    }
    brands {
        bigint id PK
        bigint company_id FK
        varchar_100 name
    }
    warehouses {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        varchar_20 code
        varchar_100 name
        varchar_255 description
        text address
        varchar_100 person_in_charge
        bool is_damaged_goods
        bool is_consignment
        bool is_active
    }
    items {
        bigint id PK
        bigint company_id FK
        varchar_50 code
        varchar_50 barcode
        varchar_200 name
        varchar_20 type
        bigint category_id FK
        bigint brand_id FK
        bigint base_unit_id FK
        bigint sales_unit_id FK
        bigint purchase_unit_id FK
        varchar_10 tracking
        decimal_7_4 waste_percent
        decimal_19_4 sales_price
        decimal_19_6 min_sales_qty
        decimal_19_4 purchase_price
        decimal_19_6 min_purchase_qty
        bigint main_vendor_id FK
        decimal_19_6 min_stock
        decimal_19_6 max_stock
        bigint sales_tax_code_id FK
        bigint purchase_tax_code_id FK
        bigint pph_tax_code_id FK
        bigint inventory_account_id FK
        bigint sales_account_id FK
        bigint sales_return_account_id FK
        bigint sales_discount_account_id FK
        bigint delivered_goods_account_id FK
        bigint cogs_account_id FK
        bigint purchase_return_account_id FK
        bigint unbilled_purchase_account_id FK
        bigint expense_account_id FK
        decimal_12_4 weight
        varchar_50 dimensions
        varchar_255 image_path
        bool is_active
    }
    item_units {
        bigint id PK
        bigint company_id FK
        bigint item_id FK
        bigint unit_id FK
        decimal_19_6 ratio
        decimal_19_4 sales_price
        varchar_50 barcode
    }
    item_bundle_components {
        bigint id PK
        bigint company_id FK
        bigint item_id FK
        bigint component_item_id FK
        bigint unit_id FK
        decimal_19_6 qty
    }
    item_warehouse_balances {
        bigint id PK
        bigint company_id FK
        bigint item_id FK
        bigint warehouse_id FK
        decimal_19_6 qty_on_hand
        decimal_19_6 qty_ordered
        decimal_19_6 qty_on_order
        decimal_19_6 qty_in_transit
        decimal_19_4 value
        decimal_19_4 avg_cost
    }
    cost_layers {
        bigint id PK
        bigint company_id FK
        bigint item_id FK
        bigint warehouse_id FK
        date date
        bigint stock_movement_id
        decimal_19_6 qty_in
        decimal_19_6 qty_remaining
        decimal_19_4 unit_cost
    }
    stock_movements {
        bigint id PK
        bigint company_id FK
        bigint item_id FK
        bigint warehouse_id FK
        date date
        bigint sequence
        varchar_60 source_type
        bigint source_id
        varchar_40 source_number
        bigint source_line_id
        decimal_19_6 qty
        decimal_19_4 unit_cost
        decimal_19_4 total_cost
        decimal_19_6 running_qty
        decimal_19_4 running_value
        varchar_80 serial_or_batch
        date expiry_date
        bool cost_is_final
    }
    item_batches {
        bigint id PK
        bigint company_id FK
        bigint item_id FK
        bigint warehouse_id FK
        varchar_80 number
        varchar_10 kind
        date expiry_date
        decimal_19_6 qty_on_hand
    }
    item_transfers {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        varchar_10 process
        bigint from_warehouse_id FK
        bigint to_warehouse_id FK
        bigint send_transfer_id FK
        varchar_15 shipment_status
    }
    item_transfer_lines {
        bigint id PK
        bigint company_id FK
        bigint item_transfer_id FK
        smallint line_no
        bigint item_id FK
        varchar_255 item_name
        bigint unit_id FK
        decimal_19_6 qty
        decimal_19_6 unit_ratio
        decimal_19_6 qty_base
        bigint department_id FK
        bigint project_id FK
        bigint send_line_id FK
        varchar_80 serial_or_batch
        decimal_19_4 unit_cost
        decimal_19_6 qty_received
    }
    inventory_adjustments {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        bigint journal_entry_id FK
        bigint adjustment_account_id FK
        varchar_60 source_type
        bigint source_id
        bool is_opening_balance
    }
    inventory_adjustment_lines {
        bigint id PK
        bigint company_id FK
        bigint inventory_adjustment_id FK
        smallint line_no
        bigint item_id FK
        varchar_255 item_name
        bigint unit_id FK
        decimal_19_6 qty
        decimal_19_6 unit_ratio
        decimal_19_6 qty_base
        bigint warehouse_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_3 adjustment_type
        decimal_19_4 unit_cost
        decimal_19_4 total_cost
        varchar_80 serial_or_batch
        date expiry_date
    }
    stocktake_orders {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        bigint warehouse_id FK
        date start_date
        varchar_100 person_in_charge
        varchar_100 counted_by
        json filters
        timestamp snapshot_at
        bigint inventory_adjustment_id FK
    }
    stocktake_order_lines {
        bigint id PK
        bigint company_id FK
        bigint stocktake_order_id FK
        bigint item_id FK
        bigint unit_id FK
        varchar_80 serial_or_batch
        decimal_19_6 system_qty
        decimal_19_6 counted_qty
        decimal_19_4 unit_cost
    }
    stocktake_results {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        bigint stocktake_order_id FK
    }
    stocktake_result_lines {
        bigint id PK
        bigint company_id FK
        bigint stocktake_result_id FK
        bigint item_id FK
        bigint unit_id FK
        decimal_19_6 qty
        decimal_19_6 unit_ratio
        decimal_19_6 qty_base
        varchar_80 serial_or_batch
    }
    accounts {
        bigint id PK
    }
    vendors {
        bigint id PK
    }
    tax_codes {
        bigint id PK
    }
    journal_entries {
        bigint id PK
    }
    item_categories |o--o{ item_categories : "parent_id"
    units ||--o{ items : "base_unit_id"
    brands |o--o{ items : "brand_id"
    item_categories |o--o{ items : "category_id"
    accounts |o--o{ items : "cogs_account_id"
    accounts |o--o{ items : "delivered_goods_account_id"
    accounts |o--o{ items : "expense_account_id"
    accounts |o--o{ items : "inventory_account_id"
    vendors |o--o{ items : "main_vendor_id"
    tax_codes |o--o{ items : "pph_tax_code_id"
    accounts |o--o{ items : "purchase_return_account_id"
    tax_codes |o--o{ items : "purchase_tax_code_id"
    units |o--o{ items : "purchase_unit_id"
    accounts |o--o{ items : "sales_account_id"
    accounts |o--o{ items : "sales_discount_account_id"
    accounts |o--o{ items : "sales_return_account_id"
    tax_codes |o--o{ items : "sales_tax_code_id"
    units |o--o{ items : "sales_unit_id"
    accounts |o--o{ items : "unbilled_purchase_account_id"
    items ||--o{ item_units : "item_id"
    units ||--o{ item_units : "unit_id"
    items ||--o{ item_bundle_components : "component_item_id"
    items ||--o{ item_bundle_components : "item_id"
    units ||--o{ item_bundle_components : "unit_id"
    items ||--o{ item_warehouse_balances : "item_id"
    warehouses ||--o{ item_warehouse_balances : "warehouse_id"
    items ||--o{ cost_layers : "item_id"
    warehouses ||--o{ cost_layers : "warehouse_id"
    items ||--o{ stock_movements : "item_id"
    warehouses ||--o{ stock_movements : "warehouse_id"
    items ||--o{ item_batches : "item_id"
    warehouses ||--o{ item_batches : "warehouse_id"
    warehouses ||--o{ item_transfers : "from_warehouse_id"
    item_transfers |o--o{ item_transfers : "send_transfer_id"
    warehouses ||--o{ item_transfers : "to_warehouse_id"
    items |o--o{ item_transfer_lines : "item_id"
    item_transfers ||--o{ item_transfer_lines : "item_transfer_id"
    item_transfer_lines |o--o{ item_transfer_lines : "send_line_id"
    units |o--o{ item_transfer_lines : "unit_id"
    accounts ||--o{ inventory_adjustments : "adjustment_account_id"
    journal_entries |o--o{ inventory_adjustments : "journal_entry_id"
    inventory_adjustments ||--o{ inventory_adjustment_lines : "inventory_adjustment_id"
    items |o--o{ inventory_adjustment_lines : "item_id"
    units |o--o{ inventory_adjustment_lines : "unit_id"
    warehouses |o--o{ inventory_adjustment_lines : "warehouse_id"
    inventory_adjustments |o--o{ stocktake_orders : "inventory_adjustment_id"
    warehouses ||--o{ stocktake_orders : "warehouse_id"
    items ||--o{ stocktake_order_lines : "item_id"
    stocktake_orders ||--o{ stocktake_order_lines : "stocktake_order_id"
    units ||--o{ stocktake_order_lines : "unit_id"
    stocktake_orders ||--o{ stocktake_results : "stocktake_order_id"
    items ||--o{ stocktake_result_lines : "item_id"
    stocktake_results ||--o{ stocktake_result_lines : "stocktake_result_id"
    units ||--o{ stocktake_result_lines : "unit_id"
```

## Pajak & Coretax

Tabel: `tax_codes`, `tax_rates`, `tax_transaction_codes`, `tax_invoice_ranges`, `coretax_exports`, `tax_invoices`, `withholding_slips`, `tax_payments`.

```mermaid
erDiagram
    tax_codes {
        bigint id PK
        bigint company_id FK
        varchar_20 code
        varchar_100 name
        varchar_20 type
        decimal_9_6 rate
        bool is_withholding
        bool use_dpp_other
        varchar_20 tax_object_code
        bigint sales_account_id FK
        bigint purchase_account_id FK
        bool is_active
    }
    tax_rates {
        bigint id PK
        bigint company_id FK
        bigint tax_code_id FK
        date effective_from
        date effective_to
        decimal_9_6 rate
        smallint dpp_numerator
        smallint dpp_denominator
    }
    tax_transaction_codes {
        char_2 code PK
        varchar_255 name
        varchar_10 direction
        bool uses_dpp_other
    }
    tax_invoice_ranges {
        bigint id PK
        bigint company_id FK
        smallint year
        varchar_10 prefix
        bigint start_number
        bigint end_number
        bigint next_number
        bool is_active
    }
    coretax_exports {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        varchar_20 type
        smallint period_year
        tinyint period_month
        int document_count
        varchar_255 file_path
        varchar_15 status
        varchar_255 response_file_path
        timestamp response_imported_at
    }
    tax_invoices {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        varchar_6 direction
        varchar_10 kind
        varchar_60 source_type
        bigint source_id
        varchar_20 partner_type
        bigint partner_id
        varchar_30 tax_invoice_number
        date tax_invoice_date
        smallint period_year
        tinyint period_month
        char_2 transaction_code FK
        varchar_100 additional_info
        varchar_10 counterparty_id_type
        text counterparty_tax_id
        varchar_22 counterparty_nitku
        varchar_150 counterparty_name
        text counterparty_address
        decimal_19_4 dpp_amount
        decimal_19_4 dpp_other_amount
        decimal_19_4 ppn_amount
        decimal_19_4 ppnbm_amount
        bigint replaces_tax_invoice_id FK
        bool is_creditable
        smallint credit_period_year
        tinyint credit_period_month
        varchar_15 status
        bigint coretax_export_id FK
        varchar_60 coretax_reference
    }
    withholding_slips {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        varchar_20 direction
        bigint tax_code_id FK
        varchar_20 tax_object_code
        varchar_40 number
        date date
        smallint period_year
        tinyint period_month
        varchar_60 source_type
        bigint source_id
        varchar_20 partner_type
        bigint partner_id
        varchar_10 counterparty_id_type
        text counterparty_tax_id
        varchar_22 counterparty_nitku
        varchar_150 counterparty_name
        varchar_60 reference_document
        decimal_19_4 base_amount
        decimal_9_6 rate
        decimal_19_4 tax_amount
        varchar_15 status
        bigint coretax_export_id FK
    }
    tax_payments {
        bigint id PK
        bigint company_id FK
        varchar_20 tax_type
        smallint period_year
        tinyint period_month
        varchar_30 billing_code
        varchar_30 ntpn
        date paid_date
        decimal_19_4 amount
        bigint cash_payment_id FK
    }
    accounts {
        bigint id PK
    }
    cash_payments {
        bigint id PK
    }
    accounts |o--o{ tax_codes : "purchase_account_id"
    accounts |o--o{ tax_codes : "sales_account_id"
    tax_codes ||--o{ tax_rates : "tax_code_id"
    coretax_exports |o--o{ tax_invoices : "coretax_export_id"
    tax_invoices |o--o{ tax_invoices : "replaces_tax_invoice_id"
    tax_transaction_codes |o--o{ tax_invoices : "transaction_code"
    coretax_exports |o--o{ withholding_slips : "coretax_export_id"
    tax_codes ||--o{ withholding_slips : "tax_code_id"
    cash_payments |o--o{ tax_payments : "cash_payment_id"
```

## Karyawan & Pencatatan Gaji

Tabel: `employees`, `salary_components`, `employee_salary_components`, `salary_records`, `salary_record_employees`, `salary_record_lines`.

```mermaid
erDiagram
    employees {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint user_id FK
        varchar_30 code
        varchar_10 salutation
        varchar_150 name
        text nik
        text npwp
        varchar_100 position
        date join_date
        date resign_date
        varchar_150 email
        varchar_30 phone
        text address
        varchar_3 nationality
        bool is_salesperson
        bool is_pph21_subject
        varchar_30 employment_status
        bool uses_ptkp
        varchar_5 ptkp_status
        varchar_2 ter_category
        tinyint pph_start_month
        decimal_19_4 prior_income
        decimal_19_4 prior_pph21
        varchar_60 bank_name
        text bank_account_number
        varchar_100 bank_account_holder
        bool is_active
    }
    salary_components {
        bigint id PK
        bigint company_id FK
        varchar_20 code
        varchar_100 name
        varchar_15 type
        bool is_taxable
        varchar_20 bpjs_type
        bigint expense_account_id FK
        bigint liability_account_id FK
        bool is_active
    }
    employee_salary_components {
        bigint id PK
        bigint company_id FK
        bigint employee_id FK
        bigint salary_component_id FK
        decimal_19_4 amount
    }
    salary_records {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint project_id FK
        varchar_40 number
        date date
        varchar_20 status
        bigint journal_entry_id FK
        smallint period_year
        tinyint period_month
        bigint salary_payable_account_id FK
        bigint pph21_payable_account_id FK
        decimal_19_4 total_earnings
        decimal_19_4 total_deductions
        decimal_19_4 total_pph21
        decimal_19_4 net_pay
        decimal_19_4 paid_amount
    }
    salary_record_employees {
        bigint id PK
        bigint company_id FK
        bigint salary_record_id FK
        bigint employee_id FK
        bigint department_id FK
        bigint project_id FK
        decimal_19_4 earnings
        decimal_19_4 deductions
        varchar_10 pph21_method
        decimal_9_6 pph21_rate
        decimal_19_4 pph21_amount
        decimal_19_4 net_pay
    }
    salary_record_lines {
        bigint id PK
        bigint company_id FK
        bigint salary_record_employee_id FK
        bigint salary_component_id FK
        decimal_19_4 amount
    }
    accounts {
        bigint id PK
    }
    journal_entries {
        bigint id PK
    }
    accounts |o--o{ salary_components : "expense_account_id"
    accounts |o--o{ salary_components : "liability_account_id"
    employees ||--o{ employee_salary_components : "employee_id"
    salary_components ||--o{ employee_salary_components : "salary_component_id"
    journal_entries |o--o{ salary_records : "journal_entry_id"
    accounts |o--o{ salary_records : "pph21_payable_account_id"
    accounts ||--o{ salary_records : "salary_payable_account_id"
    employees ||--o{ salary_record_employees : "employee_id"
    salary_records ||--o{ salary_record_employees : "salary_record_id"
    salary_components ||--o{ salary_record_lines : "salary_component_id"
    salary_record_employees ||--o{ salary_record_lines : "salary_record_employee_id"
```

## Sistem: approval, biaya lain, laporan, hak akses

Tabel: `document_charges`, `document_comments`, `approval_rules`, `approval_rule_steps`, `approval_requests`, `approval_actions`, `report_definitions`, `saved_reports`, `notifications`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`.

```mermaid
erDiagram
    document_charges {
        bigint id PK
        bigint company_id FK
        varchar_255 chargeable_type
        bigint chargeable_id
        smallint line_no
        bigint account_id FK
        decimal_19_4 amount
        bigint tax_code_id FK
        decimal_19_4 tax_amount
        bigint vendor_id FK
        bool allocate_to_cost
        varchar_10 allocation_method
        varchar_255 memo
    }
    document_comments {
        bigint id PK
        bigint company_id FK
        varchar_255 commentable_type
        bigint commentable_id
        bigint user_id FK
        text body
    }
    approval_rules {
        bigint id PK
        bigint company_id FK
        varchar_60 document_type
        varchar_100 name
        bigint branch_id FK
        decimal_19_4 min_amount
        json conditions
        smallint priority
        bool is_active
    }
    approval_rule_steps {
        bigint id PK
        bigint company_id FK
        bigint approval_rule_id FK
        tinyint level
        bigint approver_user_id FK
        bigint approver_role_id
    }
    approval_requests {
        bigint id PK
        bigint company_id FK
        varchar_255 approvable_type
        bigint approvable_id
        bigint approval_rule_id FK
        tinyint current_level
        varchar_15 status
        bigint requested_by FK
    }
    approval_actions {
        bigint id PK
        bigint company_id FK
        bigint approval_request_id FK
        tinyint level
        bigint user_id FK
        varchar_10 action
        varchar_10 channel
    }
    report_definitions {
        bigint id PK
        varchar_60 code UK
        varchar_40 group
        varchar_150 name
        text description
        varchar_255 generator_class
        json default_params
        json available_columns
        varchar_80 permission
    }
    saved_reports {
        bigint id PK
        bigint company_id FK
        bigint user_id FK
        varchar_60 report_code FK
        varchar_150 name
        json params
        json columns
        bool is_favorite
        bool is_shared
        varchar_20 email_schedule
    }
    notifications {
        char_36 id PK
        varchar_255 type
        varchar_255 notifiable_type
        bigint notifiable_id
        text data
        timestamp read_at
    }
    roles {
        bigint id PK
        bigint company_id
        varchar_255 name
        varchar_255 guard_name
    }
    permissions {
        bigint id PK
        varchar_255 name
        varchar_255 guard_name
    }
    model_has_roles {
        bigint role_id PK,FK
        varchar_255 model_type PK
        bigint model_id PK
        bigint company_id PK
    }
    model_has_permissions {
        bigint permission_id PK,FK
        varchar_255 model_type PK
        bigint model_id PK
        bigint company_id PK
    }
    role_has_permissions {
        bigint permission_id PK,FK
        bigint role_id PK,FK
    }
    accounts {
        bigint id PK
    }
    tax_codes {
        bigint id PK
    }
    vendors {
        bigint id PK
    }
    accounts ||--o{ document_charges : "account_id"
    tax_codes |o--o{ document_charges : "tax_code_id"
    vendors |o--o{ document_charges : "vendor_id"
    approval_rules ||--o{ approval_rule_steps : "approval_rule_id"
    approval_rules |o--o{ approval_requests : "approval_rule_id"
    approval_requests ||--o{ approval_actions : "approval_request_id"
    report_definitions ||--o{ saved_reports : "report_code"
    roles ||--o{ model_has_roles : "role_id"
    permissions ||--o{ model_has_permissions : "permission_id"
    permissions ||--o{ role_has_permissions : "permission_id"
    roles ||--o{ role_has_permissions : "role_id"
```

