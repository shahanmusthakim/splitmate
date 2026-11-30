# SplitMate — User Guide

Welcome to **SplitMate**, a shared expense and debt tracker for roommates, students, travel groups, and small teams.

> **Demo Login Shortcut (when seeded with `database/seed.sql`):**  
> Email: `alice@example.com` (or `bob@example.com`, `charlie@example.com`, `diana@example.com`)  
> Password: `Password123`

---

## 1. Signup (Creating an Account)

1. From the landing page (`/`), click **Create free account** (or **Sign up** in the top navigation bar) to open `/signup`.
2. Fill in the **Create your account** form:
   - **Full name:** `2`–`100` characters (letters, spaces, hyphens, apostrophes only).
   - **Email address:** Unique valid email address (used to log in and receive group invitations).
   - **Password:** Minimum `8` characters containing at least one uppercase letter, one lowercase letter, and one number. Watch the live checklist below the field update as each rule passes. You can click **Show** to toggle password visibility.
   - **Confirm password:** Must match your password.
3. Click **Create account** (form submit button) to register. SplitMate signs you in automatically and opens `/dashboard`.

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/01-signup.png`]**  
> Capture the `/signup` page showing the **Create your account** card and live password requirement checklist.

---

## 2. Login & Logout

1. Click **Log in** from the top navigation bar or landing page to open `/login`.
2. Enter your **Email address** and **Password** (click **Show** if needed to verify typing).
3. Click **Log in** to start an authenticated session and open `/dashboard`.
   - If either the email or password is incorrect, SplitMate shows a generic `Invalid email or password.` message without revealing whether an email exists.
4. To sign out safely at any time, click **Log out** in the top navigation bar (`POST /logout`).

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/02-login.png`]**  
> Capture the **Welcome back** login card at `/login` (using a test email like `alice@example.com`).

---

## 3. Dashboard

After signing in, click **Dashboard** in the top navigation bar (or visit `/dashboard`) to inspect real-time metrics across all groups where you are an active member:

- **Summary KPI Cards:**
  - **Total groups:** Number of active groups you belong to.
  - **You paid:** Total expenses paid by you across your groups.
  - **You owe:** Total net outstanding amount you currently owe to other members.
  - **Owed to you:** Total net amount other members currently owe you.
- **Interactive Charts (Chart.js):**
  - **Monthly expenses:** Grouped bar chart comparing **Your share** vs. **Paid by you**. Use the **6 months** / **12 months** toggle buttons at the top right to switch ranges.
  - **Spending by group:** Doughnut chart breaking down total shared spending across your groups.
- **Activity Lists:**
  - **Your balances:** Quick summary of who you owe and who owes you per group.
  - **Recent expenses:** Up to the 5 most recent expenses from your groups.
  - **Recent settlements:** Up to the 5 most recent confirmed settlements involving your groups.
- Click **Refresh** at any time to re-fetch live metrics without reloading the page, or click **+ New group** to start a new shared ledger. If you are not in any groups yet, an empty-state prompt displays **Create your first group**.

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/03-dashboard.png`]**  
> Capture `/dashboard` logged in as Alice or Bob showing all 4 KPI cards, both Chart.js charts populated, and the bottom activity lists.

---

## 4. Groups & Member Permissions

Open **Groups** in the top navigation bar (`/groups`) to browse your groups or create a new one.

### 4.1 Creating a Group
1. Click **New group** (or **+ New group** on the Dashboard) to open `/groups/create`.
2. Enter a **Group name** (`2`–`100` characters), an optional **Description** (`0`–`500` characters with live counter), and choose a **Currency** (`USD`, `EUR`, `GBP`, `BDT`, `INR`, `CAD`, `AUD`).
   - Note: Group currency is set once at creation and cannot be changed later.
3. Click **Create group**. You are automatically assigned the **Admin** role.

### 4.2 Adding Members, Changing Roles & Managing the Group (Admin Only)
1. Open a group from `/groups` to view `/groups/{id}`.
2. In the **Members** panel on the right:
   - **Add a member:** Enter a registered user's email address under **Add a registered user by email** and click **Add**.
   - **Promote / Demote:** Click **Make admin** or **Make member** under another member's row.
   - **Remove a member:** Click **Remove** and confirm. Historical expenses and settlements paid or shared by that member remain intact in group history.
   - Safeguard: A group must always retain at least one active admin; SplitMate blocks removing or demoting the last remaining admin.
3. Click **Edit group** in the group header to rename the group, update its description, or use the **Delete group** danger section (requires exact group-name confirmation and permanently deletes the group, expenses, splits, and settlements).

### 4.3 Leaving a Group
- Any member who wants to exit can click **Leave group** in the group header (admins must ensure another admin exists before leaving if they are the last admin). Former members lose access to the group, while historical ledger math stays accurate for remaining members.

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/04-groups.png`]**  
> Capture `/groups/1` (*Apartment 4B*) showing the group header, Balances card, and Members management sidebar.

---

## 5. Expenses (Recording, Splitting, Searching & Editing)

### 5.1 Adding & Splitting an Expense
1. On a group page (`/groups/{id}`), click **+ Add expense** (opens `/groups/{id}/expenses/create`).
2. Fill in the left-hand form:
   - **Description:** Short item label (`2`–`255` characters, e.g., `Weekly groceries`).
   - **Total amount:** Positive amount from `0.01` to `999,999.99` (up to 2 decimal places).
   - **Date:** Expense date (`YYYY-MM-DD`, defaults to today).
   - **Paid by:** Select which active group member paid the bill.
   - **Split equally between:** Check the active members sharing this cost (use **Select all** / **Clear** quick toggles; every participant must receive at least `0.01`).
3. Watch the **Split preview** panel on the right update in real time before saving:
   - Equal splits are calculated to exact cents (`integer_cents / participant_count`), and any indivisible `+1` cent remainder is assigned to the first selected participants in list order so splits always sum to the exact total.
4. Click **Save expense**.

### 5.2 Searching, Filtering & Pagination
On the group detail page (`/groups/{id}`), use the filter bar above the expense list:
- **Search expenses...:** Filter by expense description keyword.
- **All payers dropdown:** Filter expenses paid by a specific member.
- **From date picker:** Filter expenses from a start date onward.
- Click **Filter** to apply (or **Clear** to reset). Groups display up to 8 expenses per page with **Previous** / **Next** pagination controls.

### 5.3 Editing & Deleting Expenses
- **Permission Rule:** Only the **group admin** or the **member who created the expense** can edit or delete an expense.
- Click **Edit** on an authorized expense row to modify details and click **Update expense** to recalculate equal splits, or click **Delete** to remove it (recomputing group balances automatically).

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/05-expenses.png`]**  
> Capture `/groups/{id}/expenses/create` showing the expense fields alongside the **Split preview** breakdown.

---

## 6. Settlements (Balances & Recording Payments)

### 6.1 Viewing Group Balances
In the right sidebar of `/groups/{id}`, the **Balances** panel displays:
- Your personal net badge (**You owe ...**, **Owed ...**, or **Settled up**).
- Active pairwise obligations (*"You owe Alice Johnson $6.03"*, *"Charlie Davis owes you $20.88"*).
- Expand **Member net balances** to view every member's individual net position (which always sums to zero across the group).

### 6.2 Recording a Settlement
1. Click **Settle up** in the group header, or click **Settle** directly beside a person you owe in the **Balances** panel to open the **Record settlement** modal.
2. Choose the recipient in **Pay to** (defaults to the person selected, pre-filling the full owed balance).
3. Enter a partial or full **Amount** (cannot exceed the current maximum owed shown beneath the field) and **Date**.
4. Review the live preview line (*"You pay ... · remaining after: ..."*), then click **Record settlement**.
   - SplitMate locks the group ledger on the server, re-checks the current debt, rejects overpayments or duplicate submissions, and records the payment as **Confirmed**.

### 6.3 Global Settlement History (`/settlements`)
1. Click **Settlements** in the top navigation bar to view confirmed/pending settlements across all of your groups.
2. Filter by **Group** (`All groups` or a specific group) and **Direction** (`All settlements`, `Paid by me`, or `Paid to me`), then click **Apply**.

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/06-settlements.png`]**  
> Capture the open **Record settlement** modal inside a group (and optionally `/settlements` filtered history).

---

## 7. Profile & Password Management

1. Click your name in the top navigation bar to open `/profile`.
2. **Edit Profile Card:** Update your **Full name** and click **Save changes**. Your **Email address** is shown read-only and cannot be changed.
3. **Change Password Card:** Enter your **Current password**, a new strong password in **New password** (`8+` chars, uppercase, lowercase, digit), confirm it in **Confirm new password**, and click **Update password** to save your new credentials safely.

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/07-profile.png`]**  
> Capture `/profile` showing the initials avatar badge, **Edit Profile**, and **Change password** cards.

---

## 8. CSV Export

1. Open any group (`/groups/{id}`) where you are an active member.
2. Click **Export CSV** in the group header (`GET /groups/{id}/export`).
3. Your browser downloads a UTF-8 BOM spreadsheet-ready CSV named `splitmate-{group-slug}-{YYYY-MM-DD}.csv` (for example, `splitmate-apartment-4b-2026-11-30.csv`).
4. The file contains every expense and settlement in that group sorted newest-first with these columns:
   `Type`, `Date`, `Description`, `Amount`, `Currency`, `Paid By`, `Participants / Paid To`, `Per-Person Share / Status`.
5. Security highlights of exports:
   - Only active group members can export a group; non-members receive `403 Forbidden`.
   - User emails and internal password hashes are excluded.
   - Untrusted text cells beginning with spreadsheet formula characters (`=`, `+`, `-`, `@`, tab, carriage return) are neutralized automatically to prevent CSV formula injection in Excel or Google Sheets.

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/08-csv-export.png`]**  
> Capture the downloaded `.csv` file opened cleanly in Microsoft Excel, LibreOffice Calc, or Google Sheets.

---

## 9. Dark Mode *(Pending Independent Developer Implementation)*

> **Status Notice:** User-specific dark mode is the developer's designated **independently implemented feature** (without AI-generated code). As of the Phase 10/11 repository audit (`2026-11-30`), no dark mode UI control, CSS theme variables, JavaScript toggle, or database preference column exists in the codebase yet (`views/layouts/main.php`, `public/assets/css/app.css`, `database/schema.sql`). This section will be finalized once the developer's implementation is added to the repository.

**Planned User Workflow (to be completed with actual implementation details):**
1. **Toggle Location:** *(Developer to confirm exact button/switch location — e.g., header navigation bar or `/profile` preference card.)*
2. **Switching Themes:** *(Developer to confirm how light/dark switching updates CSS variables and persists across page reloads and logout/login sessions.)*

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/09-dark-mode.png`]**  
> Capture the live application after switching to Dark Mode (showing header toggle and dark-themed dashboard/group page) once implemented.
