# Product Requirements: Agamir Alo Foundation ERP

**Status:** accepted on 25 December 2026. Phases 2 to 6 are built; phases 7 and 8 are not.

Related documents: [database design](02-database-design.md), [business rules](03-business-rules.md), [permission matrix](04-permission-matrix.md).

## 1. Purpose

Agamir Alo Foundation (আগামীর আলো ফাউন্ডেশন) is a social welfare organization in Bangladesh. It collects monthly fees and donations, and spends them on helping people in need.

The system replaces paper registers and spreadsheets. It must answer these questions reliably:

- Who are our members, and what have they done and paid?
- Who holds which responsibility now, and who held it before?
- How much money came in, where did it go, and how much is left in each account?
- Who owes monthly fees, and for which months?
- Who entered, approved or corrected each record?

## 2. Users

| User | Main work |
|---|---|
| Super Admin | Everything, including users and settings |
| Admin | Members, committees, advisors, teams, activities |
| Accountant | Income, expenses, fees, accounts, financial reports |
| Approver (proposed) | Approves expenses and reversals |

Members are people in the register. They have no login unless a user account is created for them.

## 3. General requirements

- Bangla is the main language and English the second. Every screen exists in both.
- Currency is BDT (৳). Dates and times are shown in Asia/Dhaka time.
- Bangla and English digits are both accepted when typing.
- It works on desktop, tablet and phone.
- Daily tasks are usable by people without technical training.
- Every list has search, filters and pages, and shows clear loading, empty and error messages.
- Togor Bangla ERP is the reference for workflow and usability. The branding is the foundation's own.

## 4. Modules and acceptance criteria

A module is done when its screens, server rules, permissions and automated tests all work.

### 4.1 Core (Phase 2)
Sign-in, users, roles, organization settings, audit log and page layout.

- There is no public registration. Authorized users create accounts.
- Deactivating a user ends their access immediately.
- The owner is the only Super Admin, and cannot be removed or deactivated.
- Every important change appears in the audit log with old and new values.
- Each sign-in is kept with the person, device, system, browser, IP address and times, together with the pages they opened and what they changed (asked for by the owner on 27 December 2026).

### 4.2 Members (Phase 3)
Register, profile, photo, documents, status and type history, search, export and print.

- A new member starts as Pending and becomes Active only by an authorized approval.
- Changing a committee position never changes the member type.
- The profile shows positions, advisory assignments, teams, fees, donations, activities, documents and history.
- A member with any linked record cannot be deleted.
- Online applications are a later feature. The Pending status and approval step already support them.

### 4.3 Advisory council (Phase 3)
- Several advisors can serve at once, and former advisors stay visible.
- An advisor may also hold a committee position or team role.

### 4.4 Executive committee (Phase 3)
- Each term is a separate committee, and earlier terms are never overwritten.
- An exclusive position cannot have two holders at once in the same committee.
- Replacing someone ends their record and opens a new one.

### 4.5 Teams (Phase 3)
- The default size is five: one leader and four members. The size can be changed.
- An active team always has exactly one leader.
- The team overview shows total, active and inactive teams, assigned members, incomplete teams and teams without a leader.

### 4.6 Finance (Phase 4)
Accounts, payment methods, categories, income, expenses, transfers, approval, receipts, vouchers, statements and reconciliation.

- An account balance always equals its opening balance plus its ledger entries.
- A posted transaction cannot be edited or deleted. It can only be reversed.
- An expense cannot be approved by the person who created it.
- Saving the same form twice creates one transaction.

### 4.7 Membership fees (Phase 5)
Rates, exemptions, monthly dues, a collection page and fee history.

- ৳900 paid for three months at ৳300 creates one transaction, one receipt and three allocations.
- A new rate never changes months already charged.
- Silent Members never have dues, and never become Inactive for not paying.
- Months are charged every night by the server's scheduler. Someone who takes fees can also charge missing months with a button.

### 4.8 Activities and meetings (Phase 6)
- An activity's actual expense is the total of its linked expenses, which count once in all reports.
- Meetings record attendance, and show who missed two in a row. The foundation's membership policy requires this (D9).

### 4.9 Dashboard and reports (Phase 6)
- Every figure comes from the database, and a user sees only what they may view.
- Report totals equal the ledger for the same period.
- Reports can be printed, read as a PDF inside the application, and downloaded as PDF, Excel or CSV. A PDF has the name and logo of the foundation, page numbers, and at most 2,000 rows; Excel and CSV have all rows (27 December 2026).

| Group | Reports |
|---|---|
| Members | Member list, by status, by type, advisors, committee, teams, contribution history, fee history, outstanding dues |
| Fees | Unpaid by member, by month, and every unpaid month; the register of a year (each member beside twelve months); payments; charged and paid |
| Income | Every entry; daily, monthly, yearly; by category, member, payment method, account |
| Expenses | Every entry; daily, monthly, yearly; by category, payment method, account |
| Financial | Income and expense, cash book with the balance after each entry, monthly cash report (cash from the previous month, income, expense and cash at the end of each month, from the first entry to the last; an amount shows what it is made of under the mouse, or by a tap on the month on a phone; its files can be only the table, or each month on a page of its own: cash from the previous month, every income and expense with their totals, and the cash at its end), financial position, account statements, monthly and yearly summary, fund balances |
| Activities | Activity list, participation, budget against actual expense |

### 4.10 Historical import (members in Phase 3, finance in Phase 7)
- Every row of a file ends as imported, skipped with a reason, or in error. None disappears.
- Original dates are kept, and imported records are marked as historical.
- The same file cannot be imported twice.

### 4.11 The application itself (added on 25 December 2026, with Phase 6)

- **Owner:** the account named in `config/foundation.php` always exists with full access. Nobody else can change it, and nobody can deactivate or delete it.
- **Users from members:** any member can get a login account from their page, with roles. A role is a set of permissions, made on the Roles page.
- **Who uses it** (decided on 26 December 2026): the people who do the work, most of whom are not used to computers and have little education. There is one easy look for everyone, no simple mode to switch on, and no page for ordinary members.
- **Easy screens:** large letters and buttons, pictures beside the words, and everyday Bangla. Receipts, vouchers and finance reports keep the formal words, because donors and auditors read them.
- **Quick to use** (approved on 26 December 2026): a tap anywhere in a line opens it, and what is pressed shows it. On a phone, income, expenses and unpaid fees are short lines with a picture and a large amount. Taking a fee and calling stand beside each person who owes, and on the page of a member. The next step of an expense is in large buttons below its amount, and what is seldom needed is under "More". Empty details are hidden until someone asks for them, but are printed. Reports start with buttons for the month and the year.
- **Movement:** pages, steps, the total on the home page and the tick after saving move a little, and grey shapes show when a page takes long. All of it stands still for people who chose less motion.
- **Logo:** the logo of the foundation is built in. The whole logo is on the sign-in page, receipts and vouchers; in small places only the hands and the sun are shown, because the words around them could not be read. A logo uploaded under Foundation details takes its place, except in the browser tab and the phone app.
- **Forms** open in a pop-up over a blurred page, and ask before unsaved work is lost. Taking a fee, income and expenses go one question at a time, and the last step repeats everything before it is saved. Then a window shows the amount and leads to the receipt. The account and method used last are chosen again in the same browser, and always shown before saving.
- **Help:** the daily pages have a button with three or four short steps, which leads to the same work in the user guide. Other pages in the menu lead to the guide at once.
- **Read aloud** (29 December 2026): the help window reads its steps. In Bangla it plays recordings, made with a computer voice, because few phones and computers have a Bangla voice. In English it uses the voice of the device.
- **Ask AI** (29 December 2026): anyone who signs in can ask how something is done, in Bangla or English, from every page. The answer is written by an AI on Cloudflare from the user guide alone (rules Q1 to Q5). The owner chose this kind only: it does not answer questions about members or money. It is off until its address and token are in `.env` (`workers/ask-ai/README.md`).
- **Notifications** (29 December 2026): the bell above every page tells people what waits for them, what became of their own work, and once a day what is still left to do (rules N1 to N8). It works while the application is open. There is no SMS, no email and no message on a phone while the application is closed.
- **Sending a receipt** (31 December 2026): after a fee is taken, and on every receipt of income, a button opens WhatsApp with a thank-you and the receipt in words. A phone can also send the receipt as a picture. People send it themselves from their own WhatsApp; there is no paid message service (rule F30).
- **Sharing a month** (31 December 2026): the monthly cash report makes a picture of a month for the WhatsApp or Facebook group of the foundation, without names. The person looks at it first, and can leave out the cash and the number of payers (rule F31).
- **User guide** (added on 26 December 2026): "ব্যবহার শিখুন" in the menu, for everyone who signs in. It has a search, one topic at a time, and pictures of the real screens with numbers that match the steps, in Bangla and English. People see only the topics about their own work. The names, numbers and money in the pictures are made up.
- **Sign-in page:** the stars fade, the sun rises behind the hills with turning rays, and seven people in the colours of the logo come over the hill hand in hand. The form can be used from the first moment. It plays once each time the application is opened, and stands still for people who chose less motion. The mobile number from Foundation details is shown there, to call for help.
- **Maintenance mode:** a Super Admin closes the system to everyone else, with a message and an expected time.
- **Colours and full screen:** six main colours and five backgrounds, kept per browser.
- **Getting around:** Ctrl + K (or the search button) finds a member, an entry or receipt by its number, a committee, a team, an account, a page or something to do, each only for those who may open it. What was opened last shows first, until the browser is closed or the person signs out. Daily work comes first in the menu, and the rest folds. Members show as cards or as a table, and the menu can be made narrow.
- **Home page** (decided by the owner on 29 December 2026): on a computer the money there is, the daily work in one row, what waits, and at once every figure and chart. On a phone the large buttons come first, then what waits and the figures of this month, and the charts are behind "See more". A figure of a month has the amount of the month before beside it, not a percentage, because a month that has just begun would always look bad.
- **Charts that open** (29 December 2026): a month, year, category or type leads to the entries or members it is made of, with the same total. On a phone a tap first shows the amounts, with a button to the entries.
- **Lists** (29 December 2026): what is chosen shows as labels that can be taken away one by one or all at once. Income and expenses, members and unpaid fees can be put in another order. Downloads keep their own order.
- **Approving one after the other** (29 December 2026): where expenses, reversals or members wait, "Check" opens a panel with all that is needed to decide, and after a decision the next one opens. The rules are the same as on the page of the record. There is no button that approves all at once.
- **Page of a member** (29 December 2026): the details, fees and donations, history, and documents with the login account are four parts that open with a tap. Paper has all of them.
- **Parts in use:** activities and meetings can be switched off under Foundation details, and are off at first (the owner did not need them, 25 December 2026). Everyone stops seeing them; nothing is deleted. While meetings are off, nobody is reminded of members who missed two in a row (D9).
- **First steps:** the dashboard lists what a new foundation still has to do, until all of it is done.
- **Phone address:** "Use on your phone" in the account menu shows a code to scan. `PHONE_URL` in `.env` is only for a computer at home.
- **On a phone:** it can be installed like an app (this needs HTTPS), has a menu at the bottom, shows lists as cards, and says when there is no internet. Pages with data are never kept on the phone.
- **Font:** Noto Serif Bengali, which is free. The font of Prothom Alo needs a licence; `resources/js/fonts.css` is the only place to change it.
- **Server:** PHP 8.2 and Laravel 12.

## 5. Quality requirements

| Area | Requirement |
|---|---|
| Accuracy | Exact decimal arithmetic for money, never floating point |
| Security | Server-side permission checks, protected files, encrypted NID numbers |
| History | Dated records instead of overwriting |
| Backup | Daily encrypted backup with an off-site copy, and a tested restore before real data is entered |
| Speed (target) | Normal pages load within 2 seconds with 10,000 members and 200,000 transactions |

## 6. Not included

- Payment gateway or automatic bKash/Nagad collection.
- Member login or a mobile app.
- SMS messages.
- Payroll, stock or full double-entry accounting.
- Public online applications, until approved separately.

## 7. Roadmap

| Phase | Scope |
|---|---|
| 1 | These documents |
| 2 | Project setup, sign-in, users, roles, settings, audit log, layout |
| 3 | Members, types, advisors, committees, teams, member import |
| 4 | Accounts, categories, income, expenses, approval, ledger, receipts |
| 5 | Membership fees and collection page |
| 6 | Activities, meetings, dashboard, reports, exports |
| 7 | Backups, financial history import, reconciliation |
| 8 | Security review, deployment, manuals, training |

Each phase ends with tests, a report and a stop for approval. **No real data is entered before backups work.** If you want to use the system before Phase 7, backups must move earlier.

## 8. Decisions

The working answers below were accepted on 25 December 2026. For D2, nobody has confirmed the rights to the Togor code, so everything is written new.

| # | Question | Working answer | If you choose otherwise |
|---|---|---|---|
| D1 | Technology | Laravel, Inertia, React, Mantine, MySQL | Phase 2 changes; the rules stay |
| D2 | Reuse general parts of Togor code | Only if you confirm you own the rights; until then, all new | Affects Phase 2 effort only |
| D3 | Transfers between accounts | Allowed; neither income nor expense | Cash deposits to the bank cannot be recorded |
| D4 | Expense approval | Always, by someone other than the creator | Approver role may be dropped |
| D5 | Fee start and stop | Starts the month after joining, or in the month chosen for the member; stops when not Active | Changes how dues are created |
| D6 | Partial and advance payments | Both allowed | Changes the collection page and allocation |
| D7 | Historical start | Earliest reliable date, with the opening balance just before it | Changes opening balances and import |
| D8 | Old unpaid dues | Import only those you still intend to collect | More or fewer arrears at the start |
| D9 | Meetings and attendance | Included in Phase 6 | Two tables and one module are dropped |
| D10 | Zakat and restricted donations | Tracked by fund | Fund tables and checks are dropped |
| D11 | Several teams or positions per person | Several teams: yes. Several positions in one committee: only if permitted | A setting |
| D12 | Spending more than an account holds | Blocked | Becomes a warning |

Two questions came up while writing these documents:

| # | Question | Working answer |
|---|---|---|
| D13 | Lock finished months, so nobody can add or change entries in them? | Yes, an authorized user sets a "books locked until" date |
| D14 | Add a "Deceased" member status to the six in the brief? | Yes, so these members are not recorded as Resigned |

## 9. Information needed

| Needed | For |
|---|---|
| Logo, official address, registration number if any | Phase 2 |
| Member types, positions, current committee, advisor and team lists | Phase 3 |
| Sample of the old member records | Phase 3 |
| Real accounts and who controls them | Phase 4 |
| Monthly fee now, earlier rates and their dates, and the first month to charge | Phase 5 (built; to be entered on the Fee rates page) |
| Sample of the old income and expense records | Phase 7 |
| Hosting and domain | Phase 8 |

## 10. Glossary

| English | বাংলা | Meaning |
|---|---|---|
| Member type | সদস্যের ধরন | General or Silent; decides whether fees apply |
| Silent Member | সাইলেন্ট মেম্বার | Full member with no monthly fee |
| Advisory council | উপদেষ্টা মণ্ডলী | Current and former advisors |
| Executive committee | কার্যনির্বাহী পরিষদ | One term of office holders |
| Due | বকেয়া চাঁদা | The fee one member owes for one month |
| Allocation | বণ্টন | The part of a payment that covers one due |
| Posting | চূড়ান্তকরণ | Making a draft final, so it affects balances |
| Reversal | বিপরীত এন্ট্রি | An opposite entry that corrects a posted one |
| Fund | তহবিল | Money kept for a purpose, such as Zakat |
