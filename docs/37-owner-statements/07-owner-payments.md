# Owner bank details and payments

Where an owner is paid, and whether the operator has paid them. Kept small on purpose.

## Bank details

- One `unit_owner_bank_accounts` row per unit owner: bank name, account name, account number, optional SWIFT code.
- The account number is encrypted (CipherSweet). It is shown in full to the owner and to staff with Owner statements › Manage, and masked (`••••1234`) everywhere else, including the history and payment snapshots.
- **Both sides edit it.** The owner in the owner portal (`/owner/{property}/bank`, no id in the request, so it is always their own), staff in Settings › Unit owners (row menu › Bank details, needs Settings › Manage). The statement page shows the bank read-only next to the payment form.
- Staff with only Owner statements › View see the number masked on the statement page. Support "view as" sessions can read bank details but never edit them (`settings.unit-owners.bank.update` is blocked), because they decide where a payout goes.
- **Every real change is logged** in the activity log (`unit-owner.bank-account-changed`) with `by` = `owner` or `operator`, who did it, and old and new values per field. A save with no change logs nothing. Both sides see the last 10 changes.

## Payments

- One `owner_payments` row per owner and month, not per statement revision, so reissuing a statement keeps its payment.
- Only a month with an issued statement can get a payment. No row means Pending.
- Statuses: Pending, Processing, Partially paid, Awaiting confirmation, Paid, On hold, Failed or returned.
    - Paid and Partially paid need an amount and a date paid (not in the future).
    - On hold needs a note.
    - Method (bank transfer, cash, cheque, other), payment reference and note are optional.
- Paid and Partially paid snapshot the owner's bank (name, holder, masked number), so a later bank change does not rewrite where it was paid.
- Each save is logged (`owner-payment.recorded`). Recording a payment is on the support money-corrections list, so a support session can only do it while the property's `allow_support_money_corrections` switch is on.
- The owner sees status, amount, date, method and reference on their statement page.

## Owner owes the operator

A negative owner amount means the owner owes the operator (their share of the costs is bigger than the revenue). Then:

- The owner statement shows **How to pay**: the property's active bank accounts (Settings › Bank accounts), until the payment is Paid.
- The owner can press **I've paid** (amount, date, optional reference). That only sets **Awaiting confirmation** and is never Paid. The owner can send it again to correct it while it is Pending, Failed or Awaiting confirmation.
- The operator sees the claim on the statement (the card is prefilled and says what the owner reported) and on the list, checks their bank and sets Paid. The operator cannot pick Awaiting confirmation. The card says "Settlement from owner" and does not show the owner's bank.
- A statement where the operator pays the owner has none of this.

## Not built (add when asked)

Verified flag on bank details, a notification to the operator when an owner reports a payment, proof upload on a report, email alerts on bank changes or payments, payout list and CSV export, proof upload, multiple payments per month.

## Routes

Staff: `PUT settings/unit-owners/{unitOwner}/bank` (Settings › Manage), `PUT finance/owner-statements/{unitOwner}/{month}/payment` (Owner statements › Manage). Owner: `GET|PUT owner/{property}/bank`, `POST owner/{property}/statements/{month}/payment` (report a payment).
