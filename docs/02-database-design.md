# Database Design: Agamir Alo Foundation ERP

**Status:** draft for review. No migration has been written. Uses the working answers to D1–D14 in the [PRD](01-prd.md#8-decisions).

## 1. Conventions

- **Engine:** MySQL 8.0, InnoDB, `utf8mb4`.
- **Keys:** every table has `id` (bigint) unless noted. Foreign keys refuse to delete a record that is in use.
- **Money:** `decimal(14,2)`, never float.
- **Months:** a `date` holding the first day of the month.
- **Common columns**, not repeated below: `created_at`, `updated_at`, and on business tables `created_by`, `updated_by`.
- **Names:** configurable lists have `name_bn` (required) and `name_en`.
- **Statuses** are fixed in code because rules depend on them. Types, positions and categories are data.
- **No soft deletes.** Setup records are deactivated. Mistaken records without links may be deleted, and the audit log keeps their values.
- `?` after a type means the column may be empty.

## 2. Diagrams

### Organization

```mermaid
erDiagram
    member_types ||--o{ members : classifies
    members ||--o{ member_type_histories : has
    members ||--o{ member_status_histories : has
    members ||--o{ member_documents : has
    members ||--o{ advisory_assignments : serves
    members ||--o{ committee_members : serves
    committees ||--o{ committee_members : has
    positions ||--o{ committee_members : names
    members ||--o{ team_members : joins
    teams ||--o{ team_members : has
    committees ||--o{ meetings : holds
    meetings ||--o{ meeting_attendances : records
    members ||--o{ meeting_attendances : attends
```

### Finance and fees

```mermaid
erDiagram
    financial_accounts ||--o{ account_openings : starts
    funds ||--o{ account_openings : splits
    financial_accounts ||--o{ transactions : holds
    categories ||--o{ transactions : groups
    payment_methods ||--o{ transactions : paid_by
    funds ||--o{ transactions : belongs
    members ||--o{ transactions : pays
    beneficiaries ||--o{ transactions : receives
    activities ||--o{ transactions : costs
    transactions ||--o{ transaction_attachments : has
    transactions ||--o{ reversal_requests : corrected_by
    financial_accounts ||--o{ account_reconciliations : checked
    member_types ||--o{ fee_rates : priced
    members ||--o{ fee_exemptions : excused
    members ||--o{ membership_dues : owes
    transactions ||--o{ fee_allocations : splits
    membership_dues ||--o{ fee_allocations : covered_by
```

### Activities, access and system

```mermaid
erDiagram
    activity_types ||--o{ activities : classifies
    activities ||--o{ activity_teams : has
    teams ||--o{ activity_teams : works
    activities ||--o{ activity_members : has
    members ||--o{ activity_members : joins
    activities ||--o{ activity_attachments : has
    members ||--o| users : may_have
    users ||--o{ role_user : has
    roles ||--o{ role_user : given
    roles ||--o{ permission_role : has
    permissions ||--o{ permission_role : allows
    users ||--o{ audit_logs : causes
    users ||--o{ sign_ins : starts
    users ||--o{ notices : hears
    sign_ins ||--o{ page_visits : has
    sign_ins |o--o{ audit_logs : has
    import_batches ||--o{ import_rows : contains
```

## 3. Data dictionary

### 3.1 Access

**users**

| Column | Type | Notes |
|---|---|---|
| name | varchar(150) | |
| email | varchar(190)? | Unique |
| mobile | varchar(15)? | Unique. Email or mobile is required, and either can be used to sign in |
| password | varchar(255) | Hashed |
| member_id | FK? | Unique; set when the user is also a member |
| photo_path | varchar? | Private storage. Their own photo; without one the photo of the member is shown |
| locale | varchar(5) | Default `bn` |
| is_active | boolean | |
| must_change_password | boolean | |

**roles**, **permissions**, **role_user**, **permission_role**: standard role tables. If a permission package is used, its own table names apply.

### 3.2 Members

**member_types**

| Column | Type | Notes |
|---|---|---|
| name_bn, name_en | varchar(100) | Initially General and Silent |
| sort_order | int | |
| is_active | boolean | |

Whether fees apply is in `fee_rates`, because it can change over time.

**members**

| Column | Type | Notes |
|---|---|---|
| member_no | int unsigned | Unique, never reused; can match the paper register |
| name_bn, name_en | varchar(150), varchar(150)? | |
| father_name | varchar(150)? | Required in the form; may be empty on old imported records |
| mother_name | varchar(150)? | |
| date_of_birth | date? | |
| gender | varchar(10)? | |
| mobile | varchar(15)? | Indexed. Not unique, as families share phones; duplicates give a warning |
| alt_mobile, email | varchar? | |
| present_village, present_post, present_thana, present_district | varchar? | |
| permanent_village, permanent_post, permanent_thana, permanent_district | varchar? | |
| photo_path | varchar? | Private storage |
| nid_encrypted | text? | |
| nid_hash | char(64)? | Unique keyed hash, to find duplicates without reading the number |
| occupation | varchar(100)? | |
| emergency_name, emergency_mobile | varchar? | |
| joined_on | date | |
| fee_from | date? | First month of the monthly fee. Empty means the month after joining (S22) |
| member_type_id | FK | Current type |
| status | varchar(15) | `pending`, `active`, `inactive`, `suspended`, `resigned`, `rejected`, `deceased` |
| approved_by, approved_at | FK?, datetime? | |
| notes | text? | |
| import_batch_id | FK? | Set for historical records; added in Phase 7 |

**member_type_histories**, **member_status_histories**

| Column | Type | Notes |
|---|---|---|
| member_id | FK | |
| from_value, to_value | FK or varchar | Old and new type or status |
| effective_on | date | |
| reason | varchar(500)? | Required for suspension, resignation and rejection |
| hearing_note | text? | Status history only; the member's explanation before suspension |
| changed_by | FK users | |

**member_documents**: `member_id`, `title`, `path`, `mime`, `size`.

### 3.3 Organization

**positions**

| Column | Type | Notes |
|---|---|---|
| name_bn, name_en | varchar(100) | |
| duty | varchar(500)? | What the holder does; shown on the committee page |
| is_exclusive | boolean | Only one holder at a time per committee |
| can_combine | boolean | Holder may also have another position in the committee |
| sort_order, is_active | int, boolean | |

**committees**: `name_bn`, `name_en`, `type` (`executive`, `sub`), `starts_on`, `ends_on`?, `status` (`draft`, `active`, `ended`), `description`?, `notes`?.

**committee_members**

| Column | Type | Notes |
|---|---|---|
| committee_id, member_id, position_id | FK | |
| started_on, ended_on | date, date? | Empty end means current |
| end_reason | varchar(255)? | |
| notes | text? | |

**advisory_assignments**: `member_id`, `designation`, `started_on`, `ended_on`?, `end_reason`?, `notes`?.

**teams**: `name_bn`, `name_en`, `description`?, `size` (default 5), `formed_on`, `status` (`forming`, `active`, `inactive`), `notes`?.

**team_members**: `team_id`, `member_id`, `role` (`leader`, `member`), `started_on`, `ended_on`?, `end_reason`?.

**meetings** (D9): `committee_id`, `title`, `held_on`, `place`?, `minutes`?, `status` (`planned`, `held`, `cancelled`).

**meeting_attendances** (D9): `meeting_id`, `member_id`, `status` (`present`, `absent`, `excused`), `explanation`?, `explained_on`?. Unique on meeting and member.

### 3.4 Finance

**financial_accounts**

| Column | Type | Notes |
|---|---|---|
| name_bn, name_en | varchar(100) | |
| type | varchar(15) | `cash`, `bank`, `mobile` |
| provider | varchar(100)? | Bank or mobile service |
| identifier_encrypted | text? | Account number; shown masked |
| opened_on | date | Transactions before this date are refused |
| is_active | boolean | |
| notes | text? | |

There is no balance column. `name_bn` is unique.

**account_openings**: `financial_account_id`, `fund_id`, `amount`. Unique on account and fund. Without funds (D10), this becomes one `opening_balance` column.

**payment_methods**: `name_bn` (unique), `name_en`, `sort_order`, `is_active`.

**categories**: `type` (`income`, `expense`), `name_bn` (unique within its type), `name_en`, `system_key`? (unique; protects Monthly Membership Fee), `sort_order`, `is_active`.

**funds** (D10): `name_bn` (unique), `name_en`, `system_key`? (unique; protects General), `is_restricted`, `sort_order`, `is_active`. Initially General and Zakat.

**beneficiaries**: `name`, `mobile`?, `address`?, `nid_encrypted`?, `nid_hash`?, `notes`?. Restricted access.

**transactions**

| Column | Type | Notes |
|---|---|---|
| number | int unsigned | Unique; shown as `TRX-000123` |
| type | varchar(15) | `income`, `expense`, `transfer_in`, `transfer_out` |
| status | varchar(10) | `draft`, `posted`, `reversed`, `cancelled` |
| transaction_date | date | |
| amount | decimal(14,2) | Always above zero |
| is_reversal | boolean | |
| reverses_id | FK transactions? | Unique, so an entry can be reversed only once |
| effect | decimal(14,2) | Calculated by the database: + for `income` and `transfer_in`, − for `expense` and `transfer_out`, opposite for a reversal |
| financial_account_id | FK | |
| payment_method_id | FK? | Required except for transfers |
| category_id | FK? | Required except for transfers |
| fund_id | FK | Default General |
| member_id | FK? | Payer |
| beneficiary_id | FK? | |
| party_name | varchar(150)? | A giver who is not a member, or a receiver who is not a beneficiary, such as a shop |
| is_historical | boolean | From the old books (rules I5 to I7): no document number, and an expense without approval |
| activity_id | FK? | Added in Phase 6 |
| transfer_group | char(36)? | Joins the two sides of a transfer |
| document_no | int unsigned? | Receipt or voucher number, given when posted |
| reference_no | varchar(100)? | Bank, bKash or old paper receipt number |
| description | varchar(500)? | |
| edited_by | FK? | Who last changed the draft; may not approve it |
| submitted_at, submitted_by | datetime?, FK? | Expense sent for approval |
| return_reason | varchar(500)? | Why the approver returned it; emptied when it is sent again |
| approved_at, approved_by | datetime?, FK? | |
| posted_at, posted_by | datetime?, FK? | |
| cancelled_at, cancelled_by, cancel_reason | ? | Drafts only |
| request_key | char(36)? | Unique; stops double saving |
| collection_batch | char(36)? | Joins payments saved together on the collection page; added in Phase 5 |
| import_batch_id | FK? | Set for historical records |

Unique on `type` and `document_no`. Indexed on date, status, account with date, category with date, member with date, and activity.

**transaction_attachments**: `transaction_id`, `path`, `original_name`, `mime`, `size`.

**reversal_requests**: `transaction_id`, `reason`, `requested_by`, `status` (`waiting`, `approved`, `refused`), `decided_by`?, `decided_at`?, `decision_note`?.

**account_reconciliations**: `financial_account_id`, `as_of`, `statement_balance`, `book_balance`, `difference`, `reason`?.

**number_sequences**: `name` (key), `next_number`. Locked while a number is given out. Member numbers use it too. The `transactions` row is also the lock of the whole ledger (section 11 of the business rules).

### 3.5 Membership fees

**fee_rates**

| Column | Type | Notes |
|---|---|---|
| member_type_id | FK | |
| effective_from | date | First of a month. Unique with member type |
| is_applicable | boolean | False when the type stops paying. A type without any rate pays no fee, such as Silent Members |
| amount | decimal(14,2) | Monthly fee; 0 when not applicable |

**fee_exemptions**: `member_id`, `from_month`, `to_month`?, `reason`, `approved_by`.

**membership_dues**

| Column | Type | Notes |
|---|---|---|
| member_id | FK | |
| month | date | Unique with member |
| amount | decimal(14,2) | Copied from the rate. It changes only when a rate or first month is corrected (S19, S24): a month that was paid in the old books then keeps just what was paid |
| fee_rate_id | FK? | Empty for imported arrears |
| waived_amount | decimal(14,2) | What was unpaid when the month was waived. Unpaid = amount − waived − paid |
| source | varchar(10) | `system`, `advance`, `import` |
| waived_at, waived_by, waive_reason | ? | |

Paid, Partial and Unpaid are calculated, not stored. A month of the source `advance` whose payment was reversed is not charged until it comes; then its row is used again with the rate of that time. `advance` also marks a month that stays only because it was paid in the old books (S24).

**fee_allocations**

| Column | Type | Notes |
|---|---|---|
| transaction_id, membership_due_id | FK | Unique together |
| amount | decimal(14,2) | Above zero |
| released_at | datetime? | Set when the payment is reversed |

### 3.6 Activities

**activity_types**: `name_bn`, `name_en`, `is_active`.

**activities**: `activity_type_id`, `name`, `description`?, `starts_on`, `ends_on`?, `location`?, `estimated_budget`?, `status` (`planned`, `ongoing`, `completed`, `cancelled`), `notes`?.

**activity_teams**: `activity_id`, `team_id`, `is_responsible`. Unique on activity and team.

**activity_members**: `activity_id`, `member_id`, `duty`?, `participated`?. Unique on activity and member.

**activity_attachments**: `activity_id`, `path`, `original_name`, `mime`, `size`.

### 3.7 System

**audit_logs**: `user_id`? (empty for the system), `sign_in_id`?, `event`, `module`, `subject_type`, `subject_id`, `subject_label`, `old_values`? (json), `new_values`? (json), `reason`?, `ip_address`?, `created_at`. Only added to. NID and account numbers are masked.

**sign_ins**: `user_id`, `ip_address`?, `device_type`? (phone, tablet, computer), `device`?, `platform`?, `browser`?, `user_agent`?, `is_remembered`, `created_at`, `last_seen_at`, `ended_at`? (empty when someone left without signing out).

**page_visits**: `sign_in_id`, `path`, `subject`?, `ip_address`?, `created_at`. Removed after a year.

**notices**: `user_id`, `kind` (such as `expense.approve`), `subject_type`? and `subject_id`? (the record; empty for a reminder), `actor_id`? (who did it), `data`? (json: the number of the audit line that has the reason, or how many members an import has), `seen_at`? (the bell was opened), `read_at`? (opened, or dealt with by someone), `created_at`. Never a name or an amount. Removed 90 days after it was read, and in any case after a year.

**settings**: `key` (unique), `value` (json). Includes organization details, fee start month, the longest advance payment, team rules and the books-locked-until date.

**import_batches**: `kind`, `original_name`, `file_hash`, `headers` (json), `mapping` (json)?, `defaults` (json; used where a row is empty)?, `status` (`uploaded`, `checked`, `accepted`, `reversed`, `discarded`), `row_count`, `accepted_by`?, `accepted_at`?.

**import_rows**: `import_batch_id`, `row_no`, `raw` and `cleaned`? (encrypted json, because they can hold NID numbers), `status` (`valid`, `error`, `duplicate`, `skipped`, `imported`)?, `errors` (json)?, `is_confirmed` (a possible duplicate that someone wants imported), `skip_reason`?, `record_type`?, `record_id`?.

## 4. How key figures are calculated

"Ledger rows" are transactions with status `posted` or `reversed`.

| Figure | Calculation |
|---|---|
| Account balance | Openings + sum of `effect` for the account's ledger rows |
| Fund balance | Openings + sum of `effect` for the fund's ledger rows |
| Total income | Sum of `effect` where type is `income` |
| Total expense | − Sum of `effect` where type is `expense` |
| Paid on a due | Sum of its allocations that are not released |
| Outstanding dues | Due amount − paid, for months up to now that are not waived |
| Activity expense | − Sum of `effect` for its expenses |

A reversed entry and its reversal are both ledger rows, so together they come to zero.

## 5. Rules the database cannot enforce alone

These are checked in one service inside a database transaction, with the parent row locked:

- one holder per exclusive position;
- one leader per active team;
- allocations never above the due, and equal to the payment;
- account and restricted fund balances not below zero.

## 6. Differences from the brief's table list

| Brief | Here | Why |
|---|---|---|
| `membership_statuses` | Fixed in code | Rules depend on each status |
| `membership_applications` | Not yet | Belongs to the future online feature |
| `income_categories`, `expense_categories` | `categories` | Same structure |
| `team_assignment_history` | `team_members` with dates | The dated rows are the history |
| `transaction_allocations`, `membership_fee_periods` | `fee_allocations`, `membership_dues` | Clearer names; one due per member per month |
| `import_errors` | `import_rows` | Keeps every row, not only errors |
| – | `account_openings`, `funds`, `beneficiaries`, `reversal_requests`, `number_sequences`, `fee_rates`, `fee_exemptions`, `activity_types`, `meetings`, `meeting_attendances`, two member history tables | Needed by the rules |
