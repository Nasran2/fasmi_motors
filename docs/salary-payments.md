# Salary details, overtime and adjustments

## Advance account deduction choices from 10 December 2026

Advance Payments now highlights two account deduction choices for payments dated **10 December 2026 onward**. **Full advance** is the default; **Only payment given to staff** is optional. For an advance of Rs. 6,500 with Rs. 2,000 applied to old dues, staff receive Rs. 4,500 and salary recovery remains Rs. 6,500 in either mode. The selected account/source is debited Rs. 6,500 in full mode, or Rs. 4,500 in payment-given mode. Funding allocations must match that selected basis, including when splitting accounts. Insufficient funds roll back the advance and due recovery together.

The saved mode is independent of gross advance, due recovery and net payment. Editing or deleting an advance reverses its actual account postings. Changing the account deduction mode cannot recover the same due twice. Advances and Staff History display the gross advance, dues recovered, amount given and account deduction separately for the new dates. The SMS still describes the actual payment given and the gross salary recovery.

Migration `2026_12_10_000001_add_account_debit_mode_to_technician_advances` adds a nullable field without rewriting existing advances or ledger entries. NULL preserves the earlier payment-given treatment. New backdated advances before 10 December use that treatment, and an older record cannot acquire the new full default through an ordinary edit. Existing explicit choices on or after the cutoff are retained when edited.

The supplied demo advance `ADV-261210-MKOSG` is not in the local database. After deploying the application and rebuilt assets to the demo server, apply the schema migration and the targeted correction there:

```sh
php artisan migrate --path=database/migrations/2026_12_10_000001_add_account_debit_mode_to_technician_advances.php
php artisan staff-advances:correct-dec10-accounts --advance=ADV-261210-MKOSG
php artisan staff-advances:correct-dec10-accounts --advance=ADV-261210-MKOSG --apply
```

The correction is deliberately limited to **10 December 2026**, pending unlinked advances with a NULL mode and a recovered due. It reverses the old account posting and reposts the full amount to the same selected source, with an audit entry; it preserves the advance, due settlements and payment given. A repeat run does nothing. Earlier dates, later dates, finalized salary links, cancelled entries and explicit choices are excluded. Split funding and unexpected existing ledger totals require review in Edit Advance; they are not automatically reassigned. `--shop=helmet` supports the other shop without crossing accounts; Workshop is the default. Omitting `--advance` previews all eligible records on the fixed start date.


Verification: 73 focused advance, staff due, POS and salary-debt cases passed (706 assertions). The latest run of the 15 new account-debit cases passed 96 assertions, including the history breakdown. All 11 account-choice/salary-preview JavaScript checks passed. New service/model/command static analysis, the production build, Blade compilation, PHP syntax and formatting checks passed. A real browser check against a read-only fixture verified default Rs. 6,500 funding, switching to Rs. 4,500, editing an existing net choice, and reverting to legacy treatment on 9 December. The schema migration was applied locally; the demo correction was previewed locally and found no matching record. No demo or earlier advance postings were changed.

## Staff POS dues and recovery across salary months (9 December 2026)

In POS, select **Staff: name** in the customer selector, then choose **Save as staff due** or **Pay in full**. Cash, card and bank transfer remain available at checkout. Selecting staff does not force a due sale: a fully paid POS or job-card bill has no salary/advance due, and a partial payment leaves only the unpaid remainder recoverable. A due bill later paid off in full disappears from recovery selections. The commission technician remains separate. The invoice records its staff purchaser, prints their name and moves stock normally. A due sale does not create a payment or a duplicate manually entered debt. Staff quotations preserve the purchaser when loaded into POS and become recoverable only after conversion to a sale.

Salary preview and the finalization bill selector include outstanding staff POS invoices alongside staff bike job-card bills from every month, including bills created today while paying an earlier salary month. Each bill has its own amount; zero skips it. Loans, other staff dues and staff opening balances dated through today are also available when preparing an earlier month's paysheet. Advances pending from earlier months and advances given today are recovered once; explicitly future-scheduled advances retain their scheduled month. Advance references, full dates and amounts appear before saving the draft. Attendance periods and salary-generated debt carry-forward dates retain their existing rules.

Drafts do not settle bills. Finalization caps recovery by salary capacity and actual due, and reopening restores it. Subsequent partial salary cash payments do not recover a bill again. A repayment, new due or changed invoice balance invalidates a stale draft and requires recalculation. POS dues can also be offset when giving an advance, using the existing dated per-bill allocation flow. Active salary/advance offsets must be reversed before editing, returning or cancelling the sale.

Apply migration `2026_12_09_000001_link_pos_invoices_to_staff_customers` before using the updated screens. Existing invoices and finalized paysheets are not reassigned or rewritten. Recalculate existing drafts to include newly eligible dues and advances.

Verification: 118 focused POS, staff-due, repair, salary-balance, advance and period cases passed (2,760 assertions), with the latest run of all 10 new staff POS/salary cases passing 113 assertions. Six salary-preview JavaScript tests, the production build, Blade compilation, changed-file PHP syntax and formatting passed. Targeted static analysis passed for the three salary/bill calculation services. Nine failures in broader legacy payroll tests were reproduced with the original application classes; they concern existing account-funding fixtures and salary/period expectations. Five existing StaffDueService static-analysis findings were also reproduced against the original source. These broader checks remain outstanding. The new migration was applied only to the local `fasmir_motors` database; no existing business payments were changed.


Full-payment follow-up: all 30 staff POS, POS workflow and per-bill salary cases passed (336 assertions), including full cash/card/bank payments, full job-card payment and paying off a previous due. Build, Blade compilation and test formatting passed.

## Every unpaid staff repair bill is listed separately (30 November 2026)

Salary Payments now lists every unpaid staff repair invoice with its **bill number, job/bike and actual due**, including old bills, bills created this month, normal-payment bills without a salary plan, and bills scheduled for later recovery. Bills with no due and cancelled bills/jobs are excluded. Multiple invoices on the same job remain separate, while overlapping legacy plans cannot list one invoice twice. Older registered/quick staff bike links are recognized even when the job lacks the newer staff flag.

Existing plans supply their scheduled deduction only when that salary month is due. Unscheduled/later bills start at zero; choose a separate amount for each bill, or leave zero to skip it. Listing, previewing and saving drafts do not create recovery plans or settle invoices. A positive choice for an unscheduled bill creates its plan only at finalization, inside the staff/invoice locks. Recovery is capped by salary capacity and the actual bill due. A deliberately selected amount can extend an older partial recovery plan up to the unpaid bill balance. Each payment, correction and reopen remains tied to its own invoice and recovery plan.

The invoice-creation path now creates salary recovery against the exact new invoice, rather than selecting the first bill on the job. A completed partial recovery plan no longer hides an invoice which still has a due balance.

Saved drafts also show newly discovered bills in **Additional unpaid bills · not included in this draft** on details and the slip. Use **Recalculate Paysheet** to include those bills in the saved calculation; newly found bills are not silently deducted. Finalized historical deductions remain preserved.

Verification: all 11 bill-specific cases passed (109 assertions); a focused run of bill/old-balance/negative-salary cases passed all 25 cases (291 assertions), and six preview JavaScript checks passed. PHP syntax, formatting, Blade compilation and the frontend build passed. The new bill-list service passed targeted static analysis. A broader 63-case repair/period run passed 58, with five failures in existing opening-balance funding fixtures. No live data or payments were changed, and no migration is required.


## Negative salary drafts and immediate carry-forward (30 November 2026)

A salary can now be saved as a draft when ordinary deductions exceed earnings. For example, gross Rs. 50,300 minus deductions Rs. 56,350 saves a **Rs. -6,050 salary balance**, labelled **Staff owes shop**, with zero cash payable. The draft remains unpaid; no cash transaction is created. Actual cash overpayments remain separate from the salary shortfall.

Saving the draft immediately creates one `salary_shortfall` debt linked to that paysheet. It becomes eligible on the first date of the next salary period. The next month's preview selects the outstanding amount automatically; enter 0 to skip it or select a smaller recovery. Actual recovery is capped at available salary and recorded only when that later paysheet is finalized. Any remainder stays on the same debt, without creating another debt for it.

Staff History now shows **Balance owed to shop** across all months, including saved drafts, original debt, recovered amount and the balance still owed. A fully recovered source draft is not counted again. Salary lists, details and payslips distinguish staff debt from cash payable and retain the negative salary figure.

Replacing, recalculating or adjusting a draft updates its linked debt. Deleting an unused draft removes that debt; adding earnings which clear the shortfall cancels it. Once a later finalized paysheet has recovered any of the debt, changing its amount or deleting/replacing its source is blocked until the recovery is reopened. Reopening the source retains the debt because saved drafts carry forward immediately.

No schema migration or change to existing business records was required. Verification: all 37 negative-salary, old-balance and month-end feature cases passed (430 assertions), along with six salary-preview JavaScript cases. The build, Blade compilation, PHP syntax checks and formatting passed. A broader 82-case run passed 71 and reported 11 failures in funding fixtures, overtime amounts and older print/refresh expectations; that broader suite is not fully passing.

## Month-end salary periods (30 November 2026)

The company default now runs from the previous month's last date through the current month's second-to-last date, inclusive. November 2026 is **31 October–29 November**; December is **30 November–30 December**. February and leap years use their actual month lengths. Exactly one date carries forward each month, with no gaps or duplicate attendance dates.

Migration `2026_11_30_000002_use_month_end_salary_periods` adds the `month_end` cycle, activates it for the company and resets existing staff period overrides to the company default. New profiles inherit it. Explicit calendar/custom staff settings remain available when an exception is needed. Existing finalized/payment records are not rewritten by the migration.

Salary previews, generation, staff history, monthly attendance lists/exports, monthly attendance/salary reports and deduction eligibility use the same boundaries. Salary list labels no longer subtract an extra day. Payslips display the actual saved start/end dates alongside the salary month. Advances/installments explicitly assigned to a salary month and EPF/ETF contribution months retain that month assignment.

An older draft shows its new period in a notice. **Recalculate Paysheet** applies current dates and attendance to that draft, retains described monetary adjustments, and logs the old period. Overlapping sheets block the change. Finalized/paid periods retain the existing safeguard against changing their dates. Deploy the migration before using the new mode; recalculate old drafts after deployment.

The migration was applied to the local development database after backing up the affected tables. Both existing local drafts were recalculated, including Chamara's November draft, now **31 October–29 November 2026**. No salary payment was recorded.

Verification: 121 focused payroll, period, debt, bulk-attendance and report cases passed (2,483 assertions), followed by all 20 month-end cases after the import-month correction (217 assertions). Frontend build, Blade compilation and formatting passed. A broader 152-case run had six failures in advance editing and holiday/import expectations; selected PHPStan analysis reported 16 errors in existing model/property/type handling. Those broader checks are not fully passing.

## Recalculate saved paysheets and record dated partial payments

Salary Payments now offers **Recalculate** on Draft, Finalized, Partially Paid and Paid rows. The reason popup applies current attendance, staff salary, OT and EPF/ETF rules to the saved salary period. Drafts remain drafts. Finalized sheets retain their applied advances, repair deductions and old-balance recoveries; recalculation does not recover them again or select new debts. Manual monetary overrides and described adjustments remain. Recorded salary payments and their dates are preserved, and the outstanding balance/status update. A previously paid sheet with a larger net amount becomes Partially Paid so its extra balance can be paid separately.

The recalculation reason and earlier totals are saved in the snapshot and audit log. Overpayments use the existing carried-balance recovery mechanism, without issuing a refund. Recalculation rolls back if applied deductions exceed the new earnings, if the salary period changes or overlaps another finalized sheet, if already-paid EPF/ETF figures would change, or if an already-recovered overpayment would be rewritten. Ordinary attendance editing and bulk recalculation still respect finalized-period locks; the explicit paysheet action recalculates its own attendance under the staff lock.

**Finalize** offers full payment, partial payment or finalize only without payment. Unpaid finalized and partially paid sheets show **Pay / Partial Pay**. Select the amount, payment date and funding source; balances before and after payment are displayed. Sources refresh for the selected payment date. Finalizing without payment does not require a funding source. No tests or browser/runtime checks were run for this change, and live data was not changed.

Overtime eligibility includes a check-in exactly at workshop opening time. With opening at 08:00, 07:59 and 08:00 qualify; 08:01 does not. Eligibility still requires an actual checkout beyond the configured closing grace period. Missing/automatic checkout does not earn automatic OT. Existing manual amount overrides remain available.

In Salary Payments, save a draft and choose **View** to see the complete salary period with daily check-in/out times, status, worked hours, overtime and attendance deductions. New calculations capture attendance times with the salary snapshot. Legacy sheets without this snapshot show current attendance records with an explanatory note; their saved salary amounts are unchanged.

Use **Add an earning or deduction** in View to enter multiple items, one at a time. A description is required; an additional note is optional. Descriptions and notes appear on the payslip. The generation form also accepts an initial described earning and named deductions with notes. Adjustments are available for drafts, finalized unpaid sheets and partial payments. Each is audited. They update salary totals without creating cash payments, changing paid amounts or reapplying advances, repair deductions or commissions. Unpaid drafts and finalized unpaid sheets may have negative earnings after deductions, creating a linked salary debt. Adjustments on partially paid sheets cannot reduce net payable below salary already paid. Fully paid sheets do not accept these new adjustments.

**View / Print Payslip** is available before payment and after partial/full payment. It shows status, paid amount and balance. Drafts are explicitly marked as drafts, and an unpaid/partial slip does not imply full payment.

For earlier attendance saved under the previous strict-before-opening OT rule, choose **Refresh Attendance & OT** on a draft and provide a reason. It recalculates attendance and draft salary together, retains manual amount overrides and adjustment descriptions, refreshes the attendance snapshot and contribution totals, and never creates a payment. Finalized attendance remains locked; an unpaid finalized sheet can first be reopened through the existing action. Refreshing cannot change a salary period or update dates overlapping another finalized sheet. Finalization rejects attendance-time changes after a draft snapshot.

Verification was local using the isolated testing database: 167 payroll/attendance/repair/advance regression cases passed (2,893 assertions), plus three salary-preview JavaScript cases. No live server or live financial data was changed.

## Recalculate attendance in bulk

Staff Attendance now has **Recalculate All Attendance** below the filters. Choose the applied period, or **All recorded dates** to process historical records too. Both scopes respect the applied staff and status filters; choose All technicians and All statuses to recalculate all recorded attendance. A reason is required and saved with each updated record. Processing uses ID-based chunks, so it includes all table pages even when derived statuses change.

Finalized, partially paid and paid salary periods are skipped under the same staff lock used by payroll. Manual OT/deduction amount overrides are retained while other metrics refresh. Invalid punch times are skipped and reported. The result reports recalculated records, locked skips, preserved manual amounts and invalid rows. It does not create attendance, record payments or overwrite stored salary drafts; use the existing draft salary refresh action before finalization.

Bulk recalculation verification: 55 selected attendance/payroll cases passed (383 assertions), including 205 filtered records across pagination/chunk boundaries, staff/date/status filtering, all locked salary states, manual overrides, invalid times, reason validation and permissions. The production build and compiled attendance template passed locally.

## Nearest half-hour overtime

Eligible OT is now rounded to the nearest 30 minutes, with half-way ties rounding up. For a 17:00 closing and Rs. 150 hourly OT rate, 17:16 and 17:44 each pay 30 minutes (Rs. 75); 17:45 pays 60 minutes (Rs. 150). The eligibility check uses the actual check-in/out and configured closing grace period before rounding. A check-in after opening and an automatically filled checkout remain ineligible for automatic OT.

Actual checkout times and working minutes are unchanged. Migration `2026_10_29_000007_add_actual_ot_minutes_to_attendance` adds nullable `actual_ot_minutes`. The existing `ot_minutes` / `ot_hours` hold payable duration after recalculation. Hourly regular earnings subtract actual OT duration; rounded overtime therefore does not take away regular earnings or pay the same actual overtime again as regular time. Older rows retain their existing basis until recalculated, and manual amount overrides remain intact.

Deploy the migration before using the updated calculator. Use **Recalculate All** for existing unlocked attendance, then **Refresh Attendance & OT** for existing salary drafts. Finalized and paid salary records remain locked. Fallback slab amount rounding remains a separate setting from the new nearest-half-hour duration rule. The migration was applied only to the guarded local development database; live data was untouched.

Nearest-half-hour verification: 192 selected payroll/attendance/repair regression cases passed (3,059 assertions), including 17:16 / 17:44 / 17:45 boundaries, later-hour ties, actual punch preservation, hourly regular-pay protection, grace/late/auto-checkout exclusions and legacy bulk/draft refresh. Production build, compiled modified templates, PHP formatting and whitespace checks passed locally.

## Commission payments

New/refreshed salary calculations exclude commission. Commission is managed separately under Staff → Commission, including described deductions, partial/full payments and daily/monthly slips; see `docs/commission-payments.md`. Historical finalized totals remain as recorded, and an old draft containing commission must be refreshed before finalization.

## Separate EPF / ETF salary basic

Add Staff and Edit Staff include an editable **EPF / ETF salary basic · LKR** field. Migration `2026_10_29_000009_add_epf_etf_basic_salary_to_technicians` supplies Rs. 30,000 for existing and new profiles. The field accepts non-negative amounts with up to two decimal places; an omitted field on an older profile update preserves the saved value.

Employee EPF, company EPF and company ETF use this amount and the staff member's configured percentages and eligibility flags. Main basic pay, attendance earnings, OT, allowances, commissions and deductions do not form the contribution base. Changing the field does not change those earnings or their rates. The contribution amount is not prorated by salary type, attendance days or the salary period.

For a Rs. 75,000 main salary and Rs. 30,000 contribution basic, rates of 8%, 12% and 3% produce Rs. 2,400 employee EPF, Rs. 3,600 company EPF and Rs. 900 ETF. Only employee EPF reduces net salary, as before.

New paysheets snapshot the contribution basic and percentages. Contribution records, reports, salary details and payslips show the saved basis. Updating a profile does not rewrite existing sheets or contribution records. Use **Refresh Attendance & OT** to explicitly recalculate an unpaid draft from the new profile settings. Old drafts with contribution eligibility must be refreshed before finalization; finalized and paid sheets remain preserved.

Deploy the migration before using the field. It was applied only to the guarded local development database. Local verification: 168 selected staff, payroll, commission and print cases passed (2,716 assertions); production build and Blade compilation passed. No live server changes or tests were performed.
# Old balances and repair recovery

**Old balance owed to shop** accepts an opening debt, description, note and the amount to recover this month. Enter existing debt once; do not enter advances or repair bills again. Available carried balances appear on later monthly previews with a separate recovery input; zero skips recovery for that month.

Ordinary deductions are applied first. Recovery then uses available salary for old balances followed by repairs. Requests exceeding that capacity produce a highlighted negative requested balance, while actual salary payable remains non-negative. Unrecovered old debt stays on its original balance, and unrecovered repair debt stays on its original repair plan. Only applied repair recovery settles an invoice; no extra cash receipt is created.

Previewing, saving/replacing and refreshing drafts never create debt or recoveries. Finalization records the opening debt and its actual recovery once, with staff-level locking and stale-balance checks. Reopening an unpaid sheet restores recovery. An originating sheet cannot be reopened while a later finalized sheet uses its debt. Saved debt snapshots remain historical; profile edits do not recalculate prior paysheets.

Migration `2026_10_29_000010_add_salary_balance_recoveries` adds recovered amounts and per-paysheet recovery records. Run pending migrations when deploying. Existing salary-overpayment adjustments use the same optional partial-recovery flow, preserving earlier deducted amounts.

Payslips show old balances, repair references/bikes, recovery and the combined remaining balance prominently. Month-boundary counters and the salary-cycle conditions panel are removed from the slip; actual salary period dates remain. Print spacing was compacted and a sample with old debt and a repair was visually verified as one A4 page. Long item lists may continue onto additional pages rather than clip.

Latest local monetary regression run: 102 cases passed (2,552 assertions), plus five salary-preview JavaScript checks. A broader run also exposed an unrelated existing attendance expectation: an Absent row with punches is now normalized to Present in the current attendance code. This salary work does not alter that behavior. Live data was not changed.

## Full basic salary and separate unpaid leave deductions

New/refreshed Daily and Monthly paysheets show the saved staff-profile **Basic Salary** in earnings. Daily salary no longer multiplies attended days to reduce the earnings line. **Unpaid leave / absence** is a separate deduction: explicitly recorded Absent / No Pay Leave days on working dates × the staff daily salary rate. Paid/approved leave and weekly/special shop-closed dates do not produce automatic no-pay deductions. Missing attendance rows are not silently counted as absences.

Half-day deductions use 50% of the staff daily salary once, now that the Daily basic is no longer reduced by half-day attendance. Manual attendance amount overrides remain explicit adjustments in deductions, including waived amounts; they are not also added to Daily base earnings. Late/early leave, advances and other deductions retain their own lines. Hourly earnings continue to use actual regular hours, and Weekly earnings keep their prorated period basis. EPF/ETF still use their separate saved contribution basic.

For example, Basic Salary Rs. 65,000, one unpaid day at Rs. 2,600 and no other amounts gives earnings Rs. 65,000, unpaid leave / absence deduction Rs. 2,600 and net Rs. 62,400. Six shop-closed days do not add another deduction. The actual result also includes the paysheet's OT, other earnings and deductions.

Payslips and salary details label the saved full amount **Basic salary** and show the unpaid day count/rate. New snapshots record the salary basis and no-pay day/rate used. Existing saved calculations and paid/finalized sheets are not rewritten. An older Daily draft shows a notice linking to **View → Refresh draft salary calculation / Refresh Attendance & OT**, with a required reason; it must be refreshed before finalization under this rule. Draft regeneration also applies the new calculation.

No migration or live data change is performed. No tests were run, as requested; frontend assets were rebuilt for the user's manual checking.

## Compact A4 salary slip

The salary slip uses a compact layout on screen and for printing, with A4 portrait paper and 12 mm margins on all sides. Attendance stays in six columns, earnings/deductions and payment references stay in two columns, and the contribution/payment cards remain side by side in print regardless of screen breakpoints. Section padding, heading spacing, the net-pay banner and signature area are reduced. Long adjustment/debt/reference content can continue to another page rather than being clipped; all financial details remain available. The EPF/ETF salary-basic explanatory line is omitted from this slip; contribution amounts and deductions remain visible.

This presentation change was made locally without tests or PDF/browser verification, as requested. It does not alter payroll amounts or live data.

## Balanced A4 spacing and footer signatures

The A4 slip now uses a more readable 12 px print body with 1.4 line spacing, larger attendance cells, clearer section gaps and a restored navy net-pay banner. The 12 mm paper margins remain. The main details and signatures are separate flex-column sections; a 272 mm minimum printable height and automatic space above the footer keep signatures at the bottom on a normal A4 slip. The signature area reserves 12 mm of signing space and stays in document flow, so additional details can continue without a fixed footer overlapping them. The 80 mm receipt layout does not use the A4 minimum height. No payroll values or EPF/ETF explanatory text were changed or restored. This update was authored locally without tests or PDF/browser verification.


## Full-day absence and half-day deductions

Absence / No Pay Leave now deducts the staff daily salary; Half Day, Morning Half Day and Evening Half Day deduct exactly 50% of that daily salary. The saved Daily Salary takes precedence, with the existing salary-type fallback when it is zero. A separate legacy No Pay / Day amount or fixed half-day setting cannot override this rule. Staff forms explain the rule instead of offering a conflicting absence rate, and salary settings retain automatic half-day classification cutoffs but show the fixed 50% deduction rule.

An explicit half-day status applies the deduction even when a fingerprint is missing. Automatic classification still uses the enabled half-day rules and the staff-adjusted cutoff times; Early Leave alone is not silently reclassified as a half day. Half-day deductions replace late/early deductions for that day. Paid leave and shop-closed dates remain exempt; hourly staff use actual earnings without a second absence/half-day deduction. Explicit manual monetary overrides remain supported.

Salary generation rebuilds half-day deductions from the recorded statuses and current daily rate, rather than blindly summing older zero amounts. Existing attendance and saved paysheets are not rewritten by this code change. After deployment, use Recalculate All Attendance for unlocked rows, then View → Refresh Attendance & OT (with a reason) on the draft paysheet to synchronize its attendance details and totals. Finalized/paid periods remain locked. For a daily salary of Rs. 1,200, absence deducts Rs. 1,200 and a half day deducts Rs. 600. No tests, browser checks or live-server changes were performed.


## Configurable attendance payment policy (28 November 2026)

Salary & Attendance Settings defaults to a fee per late arrival / early departure, converted to a separate half-day deduction for every completed set of 3 within the staff member’s salary period. Late and early counters stay separate. The fee defaults to Rs. 50 and the threshold defaults to 15 minutes: for an 08:00–17:00 shift, arrival from 08:15 counts as late and departure at or before 16:45 counts as early. Exact cutoff times are included. A 09:00–18:00 shift inherits 09:15 and 17:45. Edit Staff provides nullable individual late/early cutoff times and fees, independent of the shift; blank inherits the company rule, while a fee of 0 explicitly overrides it. Cutoffs must fall within the staff shift.

At the default fee: 1 occurrence costs Rs. 50, 2 cost Rs. 100, and 3 replace those fees with one half day. Four cost one half day plus Rs. 50; six produce two separate half-day entries and zero occurrence fees. Daily attendance stores the provisional fee, while salary summaries calculate fees only for incomplete sets. Paysheet snapshots retain each converted group’s dates and waived fees, and payslips show the fees removed. Existing actual half-day attendance and shop-closed dates are excluded from these counters. Hourly staff use recorded hours without additional automatic fees or half-day deductions.

Migration `2026_11_28_000002_add_staff_attendance_fee_overrides` adds the four nullable staff fields and activates the revised 15-minute / Rs. 50 defaults. Apply it after uploading the updated application and views. Existing attendance and saved paysheets retain their amounts until explicitly recalculated. OT and holiday-work rules remain as described below.

Default OT pays Rs. 50 for every started 15-minute interval from scheduled finish, including the interval starting at finish itself: checkout 17:00–17:14 pays Rs. 50, 17:15–17:29 pays Rs. 100, 17:30–17:44 pays Rs. 150. Staff must arrive at or before their own scheduled start and have an actual checkout. Automatic checkouts and late arrivals earn no automatic OT. The amount, interval, grace, calculation type and rounding are configurable. Fixed interval mode takes precedence over individual hourly OT rates and advanced range tables; choose hourly mode to use those alternatives. Actual overtime minutes remain separate from paid interval minutes, so hourly regular pay does not lose rounded-up minutes.

Work on weekly closed days (Friday by default) and active company holidays adds Basic Salary / 25 per worked day. The divisor is configurable independently of the normal daily absence/half-day rate. Non-worked closed days receive no extra working-day pay and no absence penalty.

Migration `2026_11_28_000001_add_configurable_attendance_payment_rules` activates this policy for existing salary settings and adds occurrence counts and the holiday divisor. An untouched legacy 08:30 AM default becomes 08:00 AM; custom staff shifts are retained. Automatic single-day morning/evening half-day classification is disabled by default and can be enabled separately. Saved attendance and paysheet amounts are retained until explicitly recalculated; payments are never posted by the migration. Recalculate unlocked attendance and refresh the paysheet with a reason when applying the new policy to a previous period.
