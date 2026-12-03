# Approved GUI completion checklist

Status legend: **B** backend/service functional, **F** existing functional form/table, **V** approved visual layout complete, **A** browser acceptance recorded. This checklist is deliberately conservative; a screen is not marked complete without V and A.

| Approved area | Real route | B | F | V | A | Remaining difference |
|---|---|---|---|---|---|---|
| Business overview | `/admin/overview` | yes | yes | yes | desktop/mobile | none recorded |
| Hall calendar | `/admin/hall-calendar` | yes | yes | day tiles + table | pending final | mock month grid not complete |
| Booking proposals | `/admin/booking-proposals` | yes | yes | pagehead/table | pending | mock filters/dialogs |
| Reservations | `/admin/reservations` | yes | yes | table workspace | targeted tests | detail panel parity |
| Customers | `/admin/customers` | yes | yes | pagehead/table/detail | browser + feature test | mock filter chips |
| Finance review | `/admin/finance-review` | yes | yes | yes | PostgreSQL regressions | mock analytics parity not complete |
| Invoice panel | reservation detail | yes | yes | partial | tests | mock invoice detail layout |
| Approvals | `/admin/approval-center` | yes | yes | pagehead | pending | delegation/dialog parity |
| Approval settings | `/admin/approval-settings` | yes | yes | partial | limits saved | Telegram layout |
| Inventory | `/admin/hall-inventory` | yes | yes | workflow workspace | phase12 + variance CSV | mock tab parity/browser final |
| Staff | `/admin/staff-management` | yes | yes | directory/editor/invitations | feature tests | mock responsive polish |
| Website CMS | `/admin/website` | yes | yes | partial | editor e2e | gallery/media parity |
| Hall programs | `/admin/hall-programs` | yes | yes | partial | pending | mock program cards |
| Pricing tiers | `/admin/guest-pricing` | yes | yes | partial | pending | package/price dialogs |
| Hall photos | `/admin/hall-photos` | yes | yes | thumbnail selection cards | exact-SHA browser pending | final mock comparison |
| Payment settings | `/admin/payment-settings` | yes | yes | provider cards + manual preview | PHP/Livewire CI pending | exact mock comparison and desktop/mobile acceptance |
| Email settings | `/admin/email-settings` | yes | yes | partial | tests | delivery log layout |
| Security | `/admin/security-settings` | yes | yes | partial | trusted flow | mock policy cards |
| Licensing | `/admin/licensing` | yes | yes | partial | pending | license timeline layout |
| Audit | `/admin/audit-history` | yes | yes | partial | pending | filter/export parity |
| Support | `/admin/hafzatech-support` | yes | yes | partial | pending | threaded inbox layout |
| Event operations | `/admin/event-operations` | yes | yes | partial | pending | mock checklist layout |
| Setup wizard | `/admin/venue-setup` | yes | yes | two-column shell | wizard spec | field-group parity |
| Installer start | `/install` | yes | yes | readiness + owner form | feature tests | full mock field polish |
| Public homepage | published host | yes | CMS | hero image | pending | section-level mock parity |
| Public booking | `/book` | yes | yes | approved shell | desktop/mobile | later-step visual parity |
| Central dashboard | `/staff/home` | yes | existing | sidebar shell | central tests | inner page layouts |
| Central customers | `/staff/customers/directory` | yes | existing | searchable directory table | three widths at 7dfacbd | customer detail parity |
| Central plans | `/staff/plans` | yes | existing | partial | central tests | plan editor parity |
| Central staff/audit | `/staff/staff`, `/staff/audit` | yes | existing | partial | central tests | permission matrix parity |

## Honest overall position

Backend workflows, authorization, financial controls and the principal public booking, VenueDesk dashboard, reservations, calendar, wizard shell and Central navigation are implemented. The detailed screen-by-screen mock comparison remains OPEN. The connected fresh-database journey passed at `7dfacbd` in run `47033780721`; this is functional evidence, not full GUI acceptance.

## Distinct Central screen follow-on

The renewal queue, vendor invoice directory, payment evidence review and designer
credit settings now have separate authenticated read routes. They reuse the
existing customer/role-authorized services. Edits remain protected POST actions.
New route/foreign-role/no-GET-business-mutation checks and 1280/768/360 browser
captures require the follow-on commit's full CI before acceptance.
