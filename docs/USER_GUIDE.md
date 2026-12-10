# SplitMate — User Guide

Welcome to **SplitMate**, a Group Deposit, Expense, Individual Charge, and Fund Management System built for hostels, student messes, roommates, tours, and small teams.

> **Demo Login Tip:** If seeded with `database/seed.sql`, demo accounts use password `Password123` (e.g., `alice@example.com`, `bob@example.com`, `charlie@example.com`, `diana@example.com`).

---

## 1. Signup & Login
1. Visit `/signup` (or click **Sign up** / **Create free account**).
2. Enter **Full name** (`2`–`100` chars), unique **Email address**, and strong **Password** (`8+` chars with uppercase, lowercase, and digit — verified live by the requirement checklist).
3. Submit **Create account** to sign in and open `/dashboard`, or sign in anytime via `/login` (`Invalid email or password.` is shown generically on failed attempts). Click **Log out** in the top bar to end your session safely.

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/01-signup-login.png`]**  
> Capture `/signup` showing the password checklist and `/login`.

---

## 2. Global Dashboard (`/dashboard`) & In-App Notifications
After logging in, `/dashboard` displays cross-group analytics via `GET /api/dashboard`:
- **5 Summary KPI Cards:** **Total groups**, **Paid & Deposited**, **You owe**, **Owed to you**, and **Fines & Extra Bills** (your personal individual charges across groups).
- **Interactive Charts (Chart.js 4.4.7):** Toggle between **6 months** and **12 months** on the **Monthly expenses** grouped bar chart and inspect the **Spending by group** doughnut chart.
- **Activity Lists:** **Your balances**, **Recent expenses**, **Recent settlements**, and **Your fines & extra bills**.

### Notification Bell & Inbox (`/notifications`)
- Click the **Notification Bell** icon in the top navigation bar to load recent unread/read alerts (`GET /api/notifications`), mark individual alerts read, or click **Mark all read**.
- Click **View all** to open the full `/notifications` inbox. Members receive real-time alerts whenever a group admin records/edits/reverses deposits, group expenses, personal fines/bills, publishes a monthly report, or closes/reopens a group.

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/02-dashboard-notifications.png`]**  
> Capture `/dashboard` showing KPI cards, charts, fines panel, and open header Notification Bell dropdown.

---

## 3. Groups: Types, Roles, Late Joiners & Lifecycle (`/groups`)

### 3.1 Creating a Group (`/groups/create`)
- Choose **Group name**, optional **Description**, **Currency** (`USD`, `EUR`, `GBP`, `BDT`, `INR`, `CAD`, `AUD`), **Group type**:
  - **One-Time Group** (`one_time`) — e.g., university tour, picnic, or event (with **Start date** and optional **End date**).
  - **Monthly Group** (`monthly`) — e.g., hostel, mess, or shared apartment organized around monthly financial cycles.

### 3.2 Group Roles (`Admin` vs Read-Only `Member`)
- **Group Admin:** Full financial and group governance (deposits, shared expenses, individual fines/bills, settlements, financial periods, closing/reopening the group, adding/removing members, promoting/demoting roles).
- **Group Member:** Displays a **Member Read-Only Access** banner on `/groups/{id}` — can view shared Group Balance, total deposits/expenses, deposit and expense histories, monthly reports, audit logs, CSV exports, and their **own** individual fines/extra bills (other members' individual fines are masked as `Private`).

### 3.3 Adding Members & Effective Join Dates (Late-Joiner Rule)
In the **Members** sidebar (`Admin` only):
- Enter the registered user's **email** and choose **Join effective date** (`effective_from`, minimum = group `start_date`).
- SplitMate preserves every join/leave interval in `membership_history`. Members who join after an earlier expense date cannot be billed for older expenses.

### 3.4 Closing & Reopening a Group (`Edit group`)
- Admins can click **Edit group** -> **Close group** once an event or tour ends. Closed groups display a **Closed (Read-only)** banner blocking all financial writes and membership changes until an Admin clicks **Reopen group**.

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/03-group-dashboard.png`]**  
> Capture `/groups/{id}` showing the Group Financial Dashboard KPI cards, Category bars, and Member-wise Deposit & Charge Summary.

---

## 4. Group Financial Dashboard & Member Deposits (`/groups/{id}`)
1. **Group Financial Dashboard:** Filter by **All periods** or a specific month (`?period_id=...`) to view **Total Deposit**, **Total Group Expense**, **Individual Expenses**, **Current Group Balance** (`Deposits - Group Expenses`), **Total Members**, **Spending by Category**, and expandable **Member-wise Deposit History**.
2. **Adding / Editing / Reversing Member Deposits (Admin Only):**
   - In **Group Balance & Deposits**, select **Member**, enter **Amount**, **Deposit Date**, optional **Payment Method** (`Cash`, `Bank Transfer`, `Mobile Wallet / bKash`, `Card`, `Check`, `Other`), and optional **Note**, then click **Add deposit**.
   - Click **Edit** or **Reverse** under an active deposit to adjust details or soft-reverse (requires non-overdrawing pool balance; saves audit trail & notifies the affected member).

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/04-deposits-individual.png`]**  
> Capture the Group Balance & Deposits section alongside Individual Expenses, Fines & Extra Bills.

---

## 5. Categorized Group Expenses & Splitting (`/groups/{id}/expenses/create`)
Only **Group Admins** in active groups can click **+ Add expense**, **Edit**, or **Reverse** shared expenses:
1. Enter **Description**, **Amount**, **Expense Date**, **Category** (`food`, `electricity`, `gas`, `internet`, `rent`, `transportation`, `maintenance`, `supplies`, `other`), and **Paid from / Paid by** (`Group Balance` default or optional out-of-pocket member).
2. Watch the **Split equally between** list check `/api/groups/{id}/eligible-members?date=YYYY-MM-DD`: any late-joining member whose `effective_from` is after `expense_date` is automatically disabled with a **Joined after date** badge so they cannot be retroactively split into prior costs.
3. Inspect the cent-exact **Split preview** on the right and click **Save expense**.
4. Filter group expenses on `/groups/{id}` by keyword, **Category**, source (`Group Balance` or member), period, or start date.

---

## 6. Individual Expenses, Fines, Penalties & Extra Bills
In the **Individual Expenses, Fines & Extra Bills** card on `/groups/{id}`:
- **Admins** select a single **Member**, **Type** (`Extra bill`, `Fine`, `Penalty`, `Custom charge`), **Amount**, **Date**, and **Description**, and can later **Edit** or **Reverse** charges with an optional reason.
- **Privacy Rule:** Charges apply strictly to the selected member, never divide among other members or reduce Group Balance, notify that member, and remain hidden from unrelated non-admin members (`Private`).

---

## 7. Monthly Financial Cycles & Published Reports (`/groups/{id}/periods/{periodId}`)
- Under **Monthly Financial Cycles & Reports**, Admins can click **+ Open cycle** (`YYYY-MM`), inspect or close/reopen individual periods, and click **Publish** / **Publish Report & Notify Members** to notify active group members.
- Click **View report ->** to open `/groups/{id}/periods/{periodId}`, displaying Period Total Deposits, Group Expenses, Net Balance, Individual Charges, and **Membership Window** badges (`Full month` vs `Partial (from YYYY-MM-DD)`).

---

## 8. Settlements (`/settlements` & Admin Modal) & CSV Export
- **Settlements:** In **Balances**, active pairwise debts appear alongside **Admin-only** **Settle up** / **Settle** controls allowing the Admin to settle any debtor-to-creditor balance with overpayment validation and double-submit protection. All members can inspect settlement history on `/settlements`.
- **CSV Export:** Click **Export CSV** in a group header (`GET /groups/{id}/export`) to download a spreadsheet-safe UTF-8 BOM CSV containing deposits, categorized expenses, visible individual charges (masked for non-admins), and settlements, with formula-injection neutralization.

---

## 9. Profile & Dark Mode Status
- Manage your name and password at `/profile`.
- **Dark Mode Notice:** User-specific Dark Mode is designated as the developer's independent (non-AI) feature and is not yet present in the current codebase (`views/layouts/main.php`, `public/assets/css/app.css`).
