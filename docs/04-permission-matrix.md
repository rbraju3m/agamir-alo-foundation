# Permission Matrix: Agamir Alo Foundation ERP

**Status:** draft for review. The Approver role depends on D4 in the [PRD](01-prd.md#8-decisions).

## 1. Principles

- Every address in the system checks permission on the server. Hiding a button is only for convenience.
- Users get roles, and roles get permissions. Authorized users can change roles and create new ones.
- A committee position never gives access by itself. The Treasurer gets the Accountant role only if someone assigns it.
- Nobody can give a permission they do not have, or change their own roles.
- The only Super Admin is the owner named in `config/foundation.php`. The role cannot be given to anyone else.
- No role can download until a Super Admin ticks it. Without it the buttons for PDF, Excel and CSV are gone, but a page can still be printed.
- A member becomes a user on their own page. The login account needs `users.view` to see and `users.manage` to give.

## 2. Matrix

✓ = included by default, ○ = off by default, can be added, – = not intended for this role.

| Permission | Allows | Super Admin | Admin | Accountant | Approver |
|---|---|---|---|---|---|
| **Members** | | | | | |
| `members.view` | List and profile, without NID and documents | ✓ | ✓ | ✓ | ✓ |
| `members.create` | Add | ✓ | ✓ | – | – |
| `members.update` | Edit details and type | ✓ | ✓ | – | – |
| `members.approve` | Approve or reject Pending members | ✓ | – | – | ✓ |
| `members.change_status` | Suspend, resign, reactivate | ✓ | ✓ | – | – |
| `members.sensitive` | See and change NID and documents | ✓ | ✓ | – | – |
| `members.export` | Download member lists and member reports | ✓ | ○ | ○ | ○ |
| **Organization** | | | | | |
| `advisors.view` | Advisory council | ✓ | ✓ | ✓ | ✓ |
| `advisors.manage` | Assign and end | ✓ | ✓ | – | – |
| `committees.view` | Current and past committees | ✓ | ✓ | ✓ | ✓ |
| `committees.manage` | Create, assign, replace, end | ✓ | ✓ | – | – |
| `meetings.view` | Meetings and attendance | ✓ | ✓ | – | ✓ |
| `meetings.manage` | Record meetings | ✓ | ✓ | – | – |
| `teams.view` | Teams | ✓ | ✓ | ✓ | ✓ |
| `teams.manage` | Create, assign, deactivate | ✓ | ✓ | – | – |
| `activities.view` | Activities | ✓ | ✓ | ✓ | ✓ |
| `activities.manage` | Create, assign, record participation | ✓ | ✓ | – | – |
| **Finance** | | | | | |
| `transactions.view` | All income, expenses and transfers | ✓ | – | ✓ | ✓ |
| `transactions.export` | Download income, expenses, fee and finance reports | ✓ | ○ | ○ | ○ |
| `income.create` | Create and edit drafts | ✓ | – | ✓ | – |
| `income.post` | Post income | ✓ | – | ✓ | – |
| `expenses.create` | Create, edit and submit drafts | ✓ | – | ✓ | – |
| `expenses.approve` | Approve or return, never one's own | ✓ | – | – | ✓ |
| `expenses.post` | Post approved expenses | ✓ | – | ✓ | – |
| `transfers.create` | Move money between accounts | ✓ | – | ✓ | – |
| `reversals.request` | Ask for a reversal | ✓ | – | ✓ | – |
| `reversals.approve` | Approve, never one's own request | ✓ | – | – | ✓ |
| `beneficiaries.view` | See people who received help | ✓ | – | ✓ | ✓ |
| `beneficiaries.manage` | Add and edit them | ✓ | – | ✓ | – |
| `accounts.view` | Accounts, balances, statements | ✓ | – | ✓ | ✓ |
| `accounts.manage` | Add, edit, deactivate | ✓ | – | ✓ | – |
| `accounts.identifiers` | See full account numbers | ✓ | – | ✓ | – |
| `accounts.reconcile` | Record reconciliations | ✓ | – | ✓ | – |
| `books.lock` | Lock or unlock months | ✓ | – | – | – |
| **Fees** | | | | | |
| `fees.view` | Dues and payment history | ✓ | – | ✓ | ✓ |
| `fees.collect` | Take payments | ✓ | – | ✓ | – |
| `fees.exempt` | Give exemptions, waive dues and choose the first month of fees | ✓ | – | – | ✓ |
| **Reports** | | | | | |
| `reports.members` | Member, committee and team reports | ✓ | ✓ | – | ✓ |
| `reports.activities` | Activity reports | ✓ | ✓ | – | ✓ |
| `reports.fees` | Fee and dues reports | ✓ | ○ | ✓ | ✓ |
| `reports.finance` | Income, expense and financial reports | ✓ | ○ | ✓ | ✓ |
| **Administration** | | | | | |
| `imports.members` | Prepare and accept member imports | ✓ | ○ | – | – |
| `imports.finance` | Prepare financial imports | ✓ | – | ○ | – |
| `imports.accept` | Accept or undo financial imports | ✓ | – | – | – |
| `setup.organization` | Types, positions, activity types, team rules | ✓ | ✓ | – | – |
| `setup.finance` | Categories, payment methods, funds, fee rates | ✓ | – | ○ | – |
| `settings.manage` | Organization and general settings | ✓ | – | – | – |
| `users.view` | User list | ✓ | – | – | – |
| `users.manage` | Create, edit, deactivate | ✓ | – | – | – |
| `roles.manage` | Edit roles and permissions | ✓ | – | – | – |
| `audit.view` | Audit log | ✓ | – | – | ○ |

## 3. Separation of duties

These rules apply to everyone, including a Super Admin:

- An expense is approved by someone other than the people who created, last changed or submitted it.
- A reversal is approved by someone other than the person who requested it.

The foundation therefore needs **at least two people** with finance access.

## 4. Points to review

- **Profile finances:** a member's fees and donations appear on their profile only with `fees.view` or `transactions.view`. An Admin does not see them by default.
- **Activity expenses:** an Admin sees an activity's total expense, but not the transactions or who received help.
- **Fee rates:** only the Super Admin sets these, through `setup.finance`, together with categories, payment methods and funds.
- **Member approval:** your policy says the executive committee approves members. The Approver records that decision in the system; an Admin only adds the member.

## 5. Addresses and permissions

`GET` shows, `POST` creates or acts, `PUT` changes. All need sign-in and return pages, not a public API. Lists accept `search`, filters, `sort`, `page` and `per_page`. Invalid input returns to the form with messages, and missing permission gives a 403 page.

### Organization

| Address | Permission |
|---|---|
| `GET /members`, `GET /members/{id}` | `members.view` |
| `POST /members` | `members.create` |
| `POST /members/{id}` (changes; `POST` because of the photo) | `members.update` |
| `POST /members/{id}/approve`, `/reject` | `members.approve` |
| `POST /members/{id}/status` | `members.change_status` |
| `GET /members/choices` (finds a member while typing, answers with JSON), `GET /members/{id}/photo` | Any of `members.view`, `advisors.manage`, `committees.manage`, `teams.manage`, `users.manage`, `income.create`, `activities.manage`, `reports.fees`, `reports.finance`. The mobile number and email are sent only with `users.manage` |
| `POST /members/{id}/documents`, `GET` and `DELETE /members/{id}/documents/{doc}` | `members.sensitive` |
| `GET /members/export` | `members.export` |
| `GET /advisors` | `advisors.view` |
| `POST /advisors`, `PUT /advisors/{id}`, `POST /advisors/{id}/end` | `advisors.manage` |
| `PUT /settings/parts` | `settings.manage` |
| `GET /account/phone-code` | Everyone signed in |
| `GET /committees`, `GET /committees/{id}` | `committees.view` |
| `POST /committees`, `PUT /committees/{id}`, `DELETE /committees/{id}` (drafts), `POST /committees/{id}/start`, `/assign`, `/end`, `POST /committees/{id}/places/{place}/replace`, `/end`, `PUT` and `DELETE /committees/{id}/places/{place}` (drafts) | `committees.manage` |
| `GET /meetings`, `GET /meetings/{id}` | `meetings.view` |
| `POST /meetings`, `PUT /meetings/{id}`, `PUT /meetings/{id}/attendance` | `meetings.manage` |
| `GET /teams`, `GET /teams/{id}` | `teams.view` |
| `POST /teams`, `PUT /teams/{id}`, `POST /teams/{id}/assign`, `/leader`, `/activate`, `/deactivate`, `/reopen`, `POST /teams/{id}/places/{place}/end` | `teams.manage` |
| `GET /activities`, `GET /activities/{id}` | `activities.view` |
| `POST /activities`, `PUT /activities/{id}`, `PUT /activities/{id}/participation` | `activities.manage` |

### Finance

| Address | Permission |
|---|---|
| `GET /transactions`, `GET /transactions/{id}`, `/receipt`, `/attachments/{file}` | `transactions.view` |
| `GET /transactions/export` | `transactions.export` |
| `POST /income`, `POST /income/{id}` (changes; `POST` because of files), `POST /income/{id}/cancel`, `/attachments`, `DELETE /income/{id}/attachments/{file}` (drafts) | `income.create` |
| `POST /income/{id}/post` | `income.post` |
| `POST /expenses`, `POST /expenses/{id}`, `POST /expenses/{id}/submit`, `/cancel`, `/attachments`, `DELETE /expenses/{id}/attachments/{file}` (drafts) | `expenses.create` |
| `POST /expenses/{id}/approve`, `/return` | `expenses.approve` |
| `POST /expenses/{id}/post` | `expenses.post` |
| `POST /transfers` | `transfers.create` |
| `POST /transactions/{id}/reversal-request` | `reversals.request` |
| `POST /reversal-requests/{id}/approve`, `/refuse` | `reversals.approve` |
| `GET /beneficiaries`, `GET /beneficiaries/{id}`, `GET /beneficiaries/choices` (answers with JSON) | `beneficiaries.view` |
| `POST /beneficiaries`, `PUT /beneficiaries/{id}` | `beneficiaries.manage` |
| `GET /accounts`, `GET /accounts/{id}/statement` | `accounts.view` |
| `POST /accounts`, `PUT /accounts/{id}` | `accounts.manage` |
| `GET /accounts/{id}/identifier` (answers with JSON) | `accounts.identifiers` |
| `POST /accounts/{id}/reconciliations` | `accounts.reconcile` |
| `PUT /books/lock` | `books.lock` |
| `GET /fees`, `GET /fees/members/{id}` | `fees.view` |
| `GET /fees/collection`, `POST /fees/collection` | `fees.collect` |
| `POST /fees/dues` (charge missing months) | `fees.collect` |
| `PUT /fees/start-months` (first month of fees, for one or many members) | `fees.exempt` |
| `POST /fees/members/{id}/exemptions`, `POST /fees/exemptions/{id}/end` | `fees.exempt` |
| `POST /fees/dues/{id}/waive`, `/restore` | `fees.exempt` |

The receipt of a monthly fee also opens with `fees.view` or `fees.collect`. Whoever opens a receipt can send it; the mobile number of the member comes along only with `members.view`. The picture of a month needs only `reports.finance`, not the right to download, because it has nothing but totals. Viewing a full account number is written to the audit log.

Without `beneficiaries.view`, a user sees that an expense helped a person, but not who, and cannot open its files. NID numbers of beneficiaries need `beneficiaries.manage`.

### Reports and administration

| Address | Permission |
|---|---|
| `GET /dashboard` | Signed in; each part follows its module's view permission |
| `GET /search` (finds records while typing, answers with JSON) | Signed in; each kind of record is looked for only with its own view permission, and people who received help only with `beneficiaries.view` |
| `POST /ask` ("Ask AI", answers with JSON) | Signed in, at most ten questions a minute; answers only from the user guide, whose text is not secret |
| `GET /notifications`, `POST /notifications/read`, `/notifications/seen` and `/notifications/{id}/open` | Signed in; only one's own notifications, with details only of records that the person may see |
| `GET /notifications/recent` (the bell, answers with JSON) | Signed in; the same, and not counted as working (rule N7) |
| `GET /guide/{topic?}` | Signed in; the page shows only topics about work the person may do. The text itself is not secret |
| `GET /reports/members/{report?}`, without a name the list of reports | `reports.members` |
| `GET /reports/activities/{report?}` | `reports.activities` |
| `GET /reports/fees/{report?}` | `reports.fees` |
| `GET /reports/finance/{report?}` | `reports.finance` |
| `/imports/members` and its steps | `imports.members` |
| `/imports/finance` and its steps | `imports.finance` |
| `POST /imports/finance/{id}/accept`, `/undo` | `imports.accept` |
| `GET /setup/organization` (one page for all), `/setup/member-types`, `/setup/positions`, `/setup/activity-types`, `/setup/teams` | `setup.organization` |
| `GET /setup/finance` (one page for all), `/setup/categories`, `/setup/payment-methods`, `/setup/funds` | `setup.finance` |
| `GET /setup/fees`, `PUT /setup/fees`, `/setup/fee-rates` (add, change, delete) | `setup.finance` |
| `GET /settings`, `POST /settings` | `settings.manage` |
| `GET /users`, `GET /users/{id}/photo` | `users.view` |
| `POST /users`, `PUT /users/{id}` (with a photo sent as `POST` with `_method`), `POST /users/{id}/deactivate`, `/activate` | `users.manage` |
| `GET /roles`, `POST /roles`, `PUT /roles/{id}`, `DELETE /roles/{id}` (unused, not built-in) | `roles.manage` |
| `GET /audit-log`, `GET /sign-ins`, `GET /sign-ins/{id}` | `audit.view` |
| `PUT /maintenance`, `DELETE /maintenance` | Super Admin only; no role can be given this |
| `GET /account`, `GET /account/photo`, `POST /account/photo`, `PUT /account/password` | Signed in; own account only |
| `GET /manifest.webmanifest`, `GET /logo`, `PUT /locale` | Everyone |
