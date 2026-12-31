# Business Rules: Agamir Alo Foundation ERP

**Status:** draft for review. Rules marked **[D…]** depend on a decision in the [PRD](01-prd.md#8-decisions). Rules marked **[R]** are recommendations that are not in the brief. Rule numbers are for use in tests and discussion.

## 1. Members

- **M1.** A new member is Pending. Only a user with approval permission can make them Active or Rejected.
- **M2.** Allowed status changes:

| From | To |
|---|---|
| Pending | Active, Rejected |
| Active | Inactive, Suspended, Resigned, Deceased [D14] |
| Inactive | Active, Resigned, Deceased |
| Suspended | Active, Inactive, Resigned, Deceased |
| Resigned | Active |
| Rejected | Pending |

- **M3.** Every change records the date, user and reason.
- **M4.** Suspension needs a reason and a note of the member's explanation. The membership policy gives members the right to defend themselves.
- **M5.** Unpaid fees never change a member's status automatically.
- **M6.** Member type, committee position, advisory assignment and team role are independent.
- **M7.** When a member is Resigned or Deceased, their open positions, advisory assignments and team places end on that date, after the user confirms the list. **[R]**
- **M8.** When a member is Suspended or Inactive, open responsibilities stay but are flagged for a decision. A team leader's place follows T6. **[R]**
- **M9.** Member numbers are never reused. The next number comes after every number ever given, and only an import of old records or a new member can state a number. Lists, reports and their files show a serial number instead; the member number is on the member's page and where someone is chosen.

## 2. Advisory council

- **A1.** Any number of advisors can serve at the same time.
- **A2.** One member cannot have two open advisory assignments with the same designation.
- **A3.** Removing an advisor sets an end date. The record stays.

## 3. Committees

- **C1.** Only one executive committee is active at a time. Starting a new one ends the old one. **[R]**
- **C2.** Ending a committee ends all its open assignments on the same date.
- **C3.** An exclusive position has at most one holder at a time in a committee. President, General Secretary and Treasurer start as exclusive.
- **C4.** A member holds one position per committee, unless both positions are marked as combinable. **[D11]**
- **C5.** Only Active members can be assigned.
- **C6.** Replacing a holder ends the old assignment and opens the new one in one step.
- **C7.** Assignment dates must fall within the committee's dates. A committee starts as a draft, which can be changed and deleted, and in which each person's position can be corrected in place. After the start a position changes only by replacing or ending it. One whose dates are over goes straight to the history and does not end the current one; people who have left since can be in it.
- **C8.** A position in use cannot be deleted, only deactivated.

### Meetings [D9]

- **C9.** When a meeting is held, every current committee member is marked present, absent or excused.
- **C10.** Missing two held meetings in a row without being excused creates a reminder to record an explanation.
- **C11.** The system never removes anyone for absence. The committee decides.

## 4. Teams

- **T1.** The default size is 5, including the leader. Each team's size can be changed.
- **T2.** Size is a maximum. A team with fewer people is shown as incomplete.
- **T3.** A new team is Forming. It becomes Active only when it has exactly one leader. **[R]**
- **T4.** A member cannot be in the same team twice at the same time.
- **T5.** Only Active members can be added.
- **T6.** The leader of an Active team can only be replaced, not removed. If the leader's status stops being Active, the team returns to Forming and is listed under "Teams without a leader".
- **T7.** A member may be in several teams, if the setting allows it. **[D11]**
- **T8.** Changing the leader ends and opens dated records, so both roles stay in the history.
- **T9.** Deactivating a team ends its open places and keeps its history.

## 5. Transactions

- **F1.** Types are income, expense, and the two sides of a transfer. Fees and donations are income categories.
- **F2.** Only posted entries affect balances and reports.

| Status | Can be edited | Counts in the ledger | Next |
|---|---|---|---|
| Draft | Yes | No | Posted, Cancelled |
| Posted | No | Yes | Reversed |
| Reversed | No | Yes, with its reversal | – |
| Cancelled | No | No | – |

- **F3.** Amounts are above zero and exact to two decimals.
- **F4.** The date cannot be in the future, before the account's opening date, or inside locked months **[D13]**.
- **F5.** Every transaction has one category, one account and one fund. A payment of fee plus donation is saved as two transactions with two receipts. **[R]**
- **F6.** Receipt and voucher numbers are given at posting, in order and without gaps. Transfers and reversals have only their transaction number.
- **F7.** Each form carries a unique key, so sending it twice saves it once. The same key with other details is refused.
- **F8.** The number, balance check, ledger entry, fee allocations and audit log are saved together or not at all.

### Expense approval [D4]

- **F9.** The creator submits a draft expense, an approver approves it, and it can then be posted.
- **F10.** Nobody approves an expense they created, last changed or submitted, including a Super Admin.
- **F11.** Changing an approved draft removes the approval.
- **F12.** An approver can return an expense with a reason, also after approving it, until it is posted.

### Reversal

- **F13.** A posted entry is corrected by an opposite entry with the same type, category, account, fund and amount, linked to the original.
- **F14.** A reversal needs a reason, a request and approval by a different user.
- **F15.** The reversal is dated on the day it is posted, so earlier months do not change. The exception is I10.
- **F16.** An entry can be reversed once. A reversal cannot be reversed; enter the correct transaction again.
- **F17.** Reversing a transfer reverses both sides.
- **F18.** Reversing income or a transfer is allowed even if the account goes below zero, with a clear warning, because the money was not really there. **[R]**

**Example.** On 5 March, ৳500 is entered as a donation, but it should have been ৳50.

| Date | Entry | Status | Effect |
|---|---|---|---|
| 5 March | Donation ৳500 | Reversed | +500 |
| 9 March | Reversal of the donation | Posted | −500 |
| 9 March | Donation ৳50 | Posted | +50 |

Total income is ৳50. The new entry may be dated 5 March if that month is not locked.

### Transfers [D3]

- **F19.** A transfer saves two entries together: out of one account and into another, for the same amount and fund.
- **F20.** Transfers never count as income or expense, and never change the total balance.
- **F21.** A bank or cash-out charge is a separate expense.

### Balances and funds

- **F22.** A balance is always calculated from openings and ledger entries. It cannot be typed.
- **F23.** An expense or transfer cannot take an account below zero on its date or any later date. **[D12]**
- **F24.** An expense from a restricted fund cannot exceed that fund's balance. Ordinary expenses cannot exceed the money of the other funds together, so they never use Zakat money. **[D10]**
- **F25.** Which expenses qualify for Zakat is for the foundation to decide. The system tracks the money but does not judge.
- **F26.** Reconciliation compares the calculated balance with a bank statement or counted cash. A difference needs a reason and changes nothing. Corrections are ordinary entries.
- **F27.** An account's opening date and balance can be corrected until that day is locked, but not so that money already spent would be missing. Each change is in the audit log.
- **F28.** An account can be made inactive only when it is empty. An inactive account takes no entries, not even a reversal.
- **F29.** Months are locked up to a day before today. Files can be added to a posted entry, but not removed from it.
- **F30.** The receipt of posted income can be sent to the giver on WhatsApp, as words or as a picture. The application only prepares it: a person chooses to whom and sends it from their own phone, so nothing records that it was sent. A voucher cannot be sent this way, because it can name a person who received help, and neither can a reversed receipt. The chat of the member opens by itself only for someone who may see the details of members.
- **F31.** Someone who may see finance reports can make a picture of one month to share: income, expense and its largest categories, the cash at month end, and how many of the members who were charged the fee of that month have paid all of it. The last two can be left out. It has the same amounts as the monthly cash report, names nobody, and says so when the month is not over. The application only makes it, and does not record whether it was shared.

## 6. Membership fees

### Creating dues

- **S1.** A member owes a month if, on its first day, all of these are true:
  - the member is Active;
  - fees apply to their type in that month;
  - they are not exempt for that month;
  - the month is after the month they joined **[D5]**, or not before the first month chosen for them (S22);
  - the month is not before the first month for everyone **[D8]**, unless the member has a month of their own (S22).
- **S2.** Dues are created automatically each month. Running it again never creates a second due, and missed months are filled in.
- **S3.** The amount is copied from the rate for that month and never changes afterwards.
- **S4.** A new rate must start in a month for which no automatic dues exist yet.
- **S5.** A status change during a month does not affect that month's due.

### Silent Members and exemptions

- **S6.** Fees do not apply to the Silent type, so no dues are created. Whatever they pay is recorded as a donation.
- **S7.** If a member changes to Silent, older unpaid dues remain until paid or waived.
- **S8.** An exemption has a start month, an optional end month and a reason.
- **S9.** An exemption for past months waives the unpaid dues. Money already paid is not changed.
- **S10.** Waiving a due needs permission and a reason. It is not income or expense. Only the unpaid part is waived, so if a payment for that month is reversed later, its part is due again.

### Corrections

- **S19.** A wrong rate (its first month or its amount) can be corrected until one of its months was paid here or waived. The months it charged are taken back and charged again correctly.
- **S24.** Only fees taken in this software lock these dates. From the first one that is not reversed, the first month for everyone stays as it is. Payments from the old books (I9) lock nothing: when the first month or a rate changes, their months stay paid, with the amount that was paid, and nothing more is asked for them. What is no longer asked for is in the audit log, month by month. An old payment that was reversed locks nothing either. Saving a rate without a change does nothing.
- **S20.** A change of status that is written down late does not remove months that were already charged. Waive them. Months that are missing are charged on the next run.
- **S21.** A waived month can be charged again, and an exemption can be ended earlier. Months it already waived stay waived.

- **S22.** Each member can have their own first month of fees, chosen with a permission, one by one or for many at once. It takes the place of the month after joining and may lie before the joining date, because older members were entered late. In months before their history begins they count as Active, with their first type. The unpaid months are charged at once. A later first month takes back what was charged before it, unless one of those months was paid here or waived. Months paid in the old books stay paid (S24). Months whose money is already in an opening balance must not be chosen. A new first month for everyone can also be given to all active members who joined later or had the old one; members with another month of their own keep it. Nothing is charged before the first rate.

### Payments

- **S11.** One payment is one income transaction and one receipt, however many months it covers.
- **S23.** What a member gives on top of the fee can be a donation. The person who takes the money says how much is the fee: one month, or all that is unpaid. The rest is a second income transaction in a category they choose, with its own receipt. Both are saved together or not at all, and are reversed separately. This needs the permissions to write and post income.
- **S12.** Money fills the oldest unpaid month first.
- **S13.** Partial payments are allowed. The month shows as Partial. **[D6]**
- **S14.** Money beyond current dues pays future months, up to 12 months ahead. The limit is a setting. **[D6]**
- **S15.** An advance month uses the rate known for it when it is paid, and keeps it if the rate changes later.
- **S16.** Allocations must add up exactly to the payment, and never exceed a due.
- **S17.** Reversing a payment releases its allocations, and those months are due again.
- **S18.** Advance payments are not refunded automatically if a member leaves. An agreed refund is an expense. **[R]**

**Example 1: three months together.** The fee is ৳300. January, February and March are unpaid, and the member pays ৳900.

| Due | Amount | Allocated | Status |
|---|---|---|---|
| January | 300 | 300 | Paid |
| February | 300 | 300 | Paid |
| March | 300 | 300 | Paid |

One transaction and one receipt of ৳900.

**Example 2: partial payment.** The same member pays ৳500. January is Paid, February is Partial with ৳100 left, and March is Unpaid. Outstanding: ৳400.

**Example 3: rate change.** The fee rises to ৳400 from April. A member with February, March and April unpaid owes 300 + 300 + 400 = ৳1,000.

## 7. Activities

- **V1.** An expense can be linked to one activity. The link does not create another transaction.
- **V2.** Actual expense is calculated from linked ledger entries, never typed.
- **V3.** Going over the budget gives a warning but is not blocked. **[R]**
- **V4.** An activity with linked transactions cannot be deleted, only cancelled.

## 8. Historical import

- **I1.** The steps are: upload, map columns, check, correct or skip, review totals, accept.
- **I2.** Until a batch is accepted, its rows stay in the import area and touch no other data. It can simply be discarded.
- **I3.** Every row ends as imported or skipped with a reason. A batch with unresolved errors cannot be accepted.
- **I4.** The same file cannot be accepted twice. Rows that look like existing records are marked as possible duplicates for a person to decide.
- **I5.** Original dates are kept, and records are marked as historical.
- **I6.** An old receipt number goes in the reference field. Historical entries do not use new receipt numbers.
- **I7.** Historical expenses do not need the approval steps. Accepting the batch is their approval. Until the financial import of Phase 7 exists, old books are entered at the owner's request by `Transactions::recordOld()` and `Fees::recordOld()`, which no page can reach.
- **I8.** An account's opening balance is the amount held just before its first imported entry. **[D7]**
- **I9.** Old fee payments are matched to months when these are known. Otherwise they are kept as fee income marked "month not known", an exception to S16.
- **I10.** After acceptance, a financial batch is undone by reversing all its entries on their original dates, so old reports return to what they were. This is the only exception to F4's month lock and to F14 and F15, and needs its own permission. A member batch can be undone only for members with no other records.
- **I11.** Before acceptance, the totals per account and year are compared with the old records, and the person accepting confirms them.
- **I12.** F23 and F24 give warnings instead of errors during import, because old records may be incomplete.

## 9. Audit

- **L1.** Recorded: members, statuses, types, positions, advisors, teams, all transaction steps, accounts, rates, exemptions, waivers, users, roles, settings, imports, sign-ins and exports.
- **L2.** Each line has the user, action, record, old and new values, time, and reason where one is needed.
- **L3.** Nobody can edit or delete the log in the application.
- **L4.** Passwords are never logged. NID and account numbers are masked.
- **L5.** Each sign-in is kept with its device, IP address and times. What a browser says about its device can be made up, so it helps to recognise a device but proves nothing.
- **L6.** Each page and file that is opened is kept for a year, without what was searched or filtered. The same page again within ten minutes counts once. Sign-ins and changes are kept for good.
- **L7.** The name of a person who received help is not kept among the opened pages.
- **L8.** Only those who may read the audit log see sign-ins and opened pages. The people who use the system should be told that this is recorded.

## 10. Checks that must always hold

Automated tests, and a check that can be run at any time, confirm that:

1. each account's balance equals its openings plus its entries;
2. all account balances together equal all fund balances together;
3. total balance = openings + income − expense;
4. each reversed entry and its reversal add up to zero;
5. the two sides of every transfer add up to zero;
6. each fee payment that is not reversed equals its allocations, except those under I9;
7. no due has more allocated and waived than its amount, and no payment covers a month of another member;
8. receipt and voucher numbers have no gaps or repeats.

`php artisan ledger:check` runs these checks on the real data.

## 11. Simultaneous work

Every change to money, accounts or locked months first takes one lock, the `transactions` row of `number_sequences`, so these changes wait for each other. Members and dues are locked after it. This prevents two people from taking the same number, spending the same money, paying the same due twice or blocking each other. These cases are tested on MySQL.

## 12. Users and access

- **U1.** The owner of the software always has full access, even without a role and during maintenance. Only the owner changes that account, its email stays, and it cannot be deactivated or deleted.
- **U2.** Any member can become a user. One member has at most one account, and one account belongs to at most one member.
- **U3.** A user gets access only through roles. Without a role they can sign in and see the dashboard and their own account.
- **U4.** Nobody gives a role, or puts a permission in a role, with more access than their own. Nobody changes their own roles.
- **U5.** A new password set by someone else is temporary. The user must choose their own at the next sign-in.
- **U6.** A change of a member's status never changes their login account. The member's page warns when someone who is not active can still sign in.
- **U7.** During maintenance only Super Admins and the owner can work. Others are signed out and see the message on the sign-in page.
- **U8.** The owner is the only Super Admin. Nobody can give that role to someone else. The other built-in roles are Admin, Accountant and Approver, and a Super Admin changes what they may do on the page of roles.
- **U9.** A user can have their own photo. Without one, the photo of the linked member is shown, and without that the first letters of the name. Users change their own photo; for others it takes the same right as changing the rest of the account. Removing it brings back the photo of the member, which is changed only on the member's page.

## 13. Ask AI

- **Q1.** It explains how something is done, from the user guide. It gets no records of members, money or anything else in the database, also not for a Super Admin.
- **Q2.** Only the question, its language and the last four messages of the same conversation go to Cloudflare. What looks like a mobile, NID or account number or an email address is taken out before. A name that someone types cannot be recognised, so the window asks not to write any.
- **Q3.** The system keeps no questions or answers. The conversation is gone when the page is loaded again or someone signs out.
- **Q4.** All users together have a number of questions a day (60), a little below what Cloudflare gives for free. The day begins at 6 in the morning in Dhaka.
- **Q5.** The browser never speaks with Cloudflare itself and never gets the token.

## 14. Notifications

- **N1.** Work that waits is told to every active user whose permissions let them do it: an expense to approve or to post, income that its writer may not post, a reversal to decide, a new member to approve. Nobody is asked to approve an expense they wrote, changed or sent.
- **N2.** What becomes of someone's work is told to them: an expense to its writer and its sender, a reversal to who asked for it and, when approved, to the writer of the entry, a member to who added them. The reason is shown with it.
- **N3.** Nobody is told of what they did themselves. Fees taken, transfers, the old books and each single member of an import tell nobody; members of an import that wait for approval are one message.
- **N4.** When a decision is made, or the expense is changed or cancelled, the waiting is over for everyone who was told.
- **N5.** At the first page of each day people are reminded of what has waited for them since before that day, of members with unpaid fees (those who may see and take fees), and of absences under C10 (while meetings are in use). New reminders take the place of the old ones.
- **N6.** A notification keeps no name and no amount. They are looked up for the reader, with the permissions they have at that moment, so a person who received help stays hidden, and someone who lost a permission sees no details.
- **N7.** The bell asks for news once a minute, but not when the page is out of sight or was not touched for ten minutes. It does not count as working: it neither changes when someone was last seen nor adds an opened page.
- **N8.** Everyone sees and changes only their own notifications.
