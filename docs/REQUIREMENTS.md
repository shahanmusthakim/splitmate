# SplitMate — Requirements Specification

**Project:** SplitMate — Shared Expense and Debt Tracker
**Version:** 1.0
**Date:** 2026-11-29
**Author:** Shahan Musthakim

---

## 1. Problem Statement

When groups of people — roommates, university students, travel companions, or small teams — share everyday expenses, tracking who paid what and who owes whom quickly becomes confusing. Manual methods such as spreadsheets, text messages, or mental accounting are error-prone, inconsistent, and often lead to disputes or forgotten debts.

**SplitMate** solves this by providing a web application where users create expense groups, record member deposits into shared group funds, record shared group expenses and individual charges, automatically split costs equally among eligible participants, and monitor real-time group balances — all in a transparent, auditable, and easy-to-use interface.

---

## 2. Target Users

| User Segment | Scenario |
|---|---|
| **University students** | Splitting rent, utilities, groceries, and outing costs with housemates |
| **Roommates** | Tracking recurring shared bills and one-off purchases |
| **Small teams** | Sharing project-related expenses (supplies, meals, subscriptions) |
| **Friends on trips** | Tracking travel expenses among a temporary group |

**Common characteristics:**
- Comfortable with web applications
- Need a simple, no-setup solution (no app install required)
- Groups typically range from 2 to 15 members
- Expenses are in a single currency (MVP)

---

## 3. User Roles and Permissions

### 3.1 System-Level Roles

| Role | Description |
|---|---|
| **Guest** | Unauthenticated visitor. Can only view the landing page, register, or log in. |
| **Registered User** | Authenticated user. Can create groups, view their own groups, and manage their profile. |

### 3.2 Group-Level Roles (Updated for Fund Management System)

| Role | Assigned By | Permissions |
|---|---|---|
| **Group Admin** | System (auto-assigned to creator) or promoted by Admin | Full financial & group governance: record/edit/reverse deposits, group expenses, and individual charges; open/close/publish monthly periods; close/reopen group; manage members and roles |
| **Group Member** | Group Admin | **Strictly read-only financial access:** view shared Group Balance, total deposits/expenses, group expense & deposit history, monthly financial reports, notifications, CSV export, and their own individual fines/extra bills; receive notifications on updates |

### 3.3 Permission Matrix

| Action | Guest | Registered User (non-member) | Group Member | Group Admin |
|---|---|---|---|---|
| Register / Log in / Log out | ✅ | ✅ | ✅ | ✅ |
| Create a group | ❌ | ✅ | ✅ | ✅ |
| View group dashboard, deposits, expenses & balances | ❌ | ❌ | ✅ | ✅ |
| View monthly financial reports | ❌ | ❌ | ✅ *(private fines masked)* | ✅ |
| View own individual charges / fines | ❌ | ❌ | ✅ | ✅ |
| View another member's individual fines | ❌ | ❌ | ❌ | ✅ |
| Record / edit / reverse deposits | ❌ | ❌ | ❌ *(403)* | ✅ |
| Record / edit / reverse group expenses | ❌ | ❌ | ❌ *(403)* | ✅ |
| Record / edit / reverse individual charges | ❌ | ❌ | ❌ *(403)* | ✅ |
| Open / close / publish financial periods | ❌ | ❌ | ❌ *(403)* | ✅ |
| Close / reopen / edit / delete group or manage members | ❌ | ❌ | ❌ *(403)* | ✅ |
| Export group CSV archive | ❌ | ❌ | ✅ *(private fines masked)* | ✅ |
| Edit own profile | ❌ | ✅ | ✅ | ✅ |

---

## 4. Functional Requirements

### FR-01: User Registration
The system shall allow visitors to create an account by providing a full name, a unique email address, and a password.

### FR-02: User Login
The system shall authenticate users using their email and password, and create a secure server-side session upon success.

### FR-03: User Logout
The system shall destroy the user's session and redirect to the login page.

### FR-04: User Profile
The system shall allow authenticated users to view and update their display name.

### FR-05: Create Group
The system shall allow authenticated users to create a new expense group with a name and optional description. The creator is automatically assigned the admin role.

### FR-06: View Groups
The system shall display all groups that the authenticated user belongs to.

### FR-07: Edit Group
The system shall allow the group admin to update the group name and description.

### FR-08: Delete Group
The system shall allow the group admin to delete a group. Deletion removes all associated members, deposits, expenses, expense shares, individual charges, periods, notifications, and audit history.

### FR-09: Add Group Member
The system shall allow the group admin to add existing registered users to the group by searching their email address.

### FR-10: Remove Group Member
The system shall allow the group admin to remove a member from the group. The admin cannot remove themselves.

### FR-11: View Group Members
The system shall display all members of a group to any group member.

### FR-12: Add Group Expense (Admin Only)
The system shall allow an authorized Group Admin to record a group expense specifying category, description, positive amount, expense date, source (`Group Balance` or optional individual member payer), and eligible participants on that date.

### FR-13: Equal Splitting
The system shall split each expense equally among the selected eligible participants and store the per-person share using exact integer-cent arithmetic (`DECIMAL(10,2)`).

### FR-14: View Expenses
The system shall display all active expenses for a group, including category, period tag, description, amount, source (`Group Balance` or payer), eligible participants, per-person share, and date.

### FR-15: View Balances
The system shall calculate and display the shared Group Balance (`Total Deposits - Total Group Expenses`), available pool balance, member net balances, and pairwise obligations.

### FR-16: Individual Expenses & Fines (Admin Only / Privacy Scoped)
The system shall allow an authorized Group Admin to record, edit, or reverse targeted single-member fines, penalties, or extra bills without altering the shared Group Balance, while masking other members' private charges from non-admin viewers.

### FR-17: Financial Periods & Notifications
The system shall support open/closed monthly financial periods, period reports, and transactional in-app notifications for group members.

### FR-18: Dashboard
The system shall provide a dashboard showing: total groups, total amount the user owes across all groups, total amount owed to the user, and recent activity.

### FR-19: Expense Charts
The system shall display visual charts (using Chart.js) summarizing group spending patterns.

### FR-20: CSV Export
The system shall allow group members to export group expenses as a CSV file.

---

## 5. Non-Functional Requirements

| ID | Category | Requirement |
|---|---|---|
| NFR-01 | **Performance** | Pages shall load within 2 seconds on a standard broadband connection. |
| NFR-02 | **Responsiveness** | The UI shall be fully usable on screens from 320px (mobile) to 1920px (desktop). |
| NFR-03 | **Security** | All database queries shall use PDO prepared statements. User input shall never be concatenated into SQL. |
| NFR-04 | **Security** | Passwords shall be stored using `password_hash()` with the default bcrypt algorithm. |
| NFR-05 | **Security** | All state-changing requests shall be protected with CSRF tokens. |
| NFR-06 | **Security** | Sessions shall use `httponly`, `secure` (when on HTTPS), and `samesite` cookie attributes. |
| NFR-07 | **Security** | All user-supplied output shall be escaped with `htmlspecialchars()` to prevent XSS. |
| NFR-08 | **Authorization** | Every server-side endpoint shall verify that the requesting user has permission to perform the action. |
| NFR-09 | **Data Integrity** | Monetary values shall use `DECIMAL(10,2)` in the database. PHP calculations shall use integer cents or `bcmath` to avoid floating-point errors. |
| NFR-10 | **Data Integrity** | Multi-step financial operations (deposits, expense creation with shares, individual charges, audit logging, and notifications) shall use database transactions. |
| NFR-11 | **Maintainability** | The codebase shall follow PHP OOP principles with separation of concerns (models, controllers, views). |
| NFR-12 | **Error Handling** | The application shall never expose database credentials, file paths, or stack traces to end users. |
| NFR-13 | **API Consistency** | All Fetch API endpoints shall return JSON with a consistent structure: `{ "success": true/false, "data": ..., "error": ... }`. |
| NFR-14 | **Browser Support** | The application shall work in the latest versions of Chrome, Firefox, Safari, and Edge. |

---

## 6. Main Use Cases

### UC-01: Register Account

| Field | Detail |
|---|---|
| **Actor** | Guest |
| **Precondition** | User is not logged in |
| **Main Flow** | 1. Guest navigates to the registration page. 2. Guest enters full name, email, and password. 3. System validates inputs. 4. System creates the account with a hashed password. 5. System redirects to login page with a success message. |
| **Alternate Flow** | 3a. Email already registered → system displays an error. 3b. Validation fails → system displays specific error messages. |
| **Postcondition** | A new user record exists in the database. |

### UC-02: Log In

| Field | Detail |
|---|---|
| **Actor** | Registered User |
| **Precondition** | User has an account |
| **Main Flow** | 1. User enters email and password. 2. System verifies credentials. 3. System creates a session. 4. System redirects to the dashboard. |
| **Alternate Flow** | 2a. Invalid credentials → system displays a generic error ("Invalid email or password"). |
| **Postcondition** | User has an active session. |

### UC-03: Create Group

| Field | Detail |
|---|---|
| **Actor** | Registered User |
| **Precondition** | User is logged in |
| **Main Flow** | 1. User clicks "Create Group." 2. User enters group name and optional description. 3. System creates the group. 4. System assigns the creator as group admin. 5. System redirects to the group detail page. |
| **Alternate Flow** | 3a. Validation fails → system displays errors. |
| **Postcondition** | A new group exists with the creator as admin and sole member. |

### UC-04: Add Member to Group

| Field | Detail |
|---|---|
| **Actor** | Group Admin |
| **Precondition** | User is admin of the group |
| **Main Flow** | 1. Admin enters the email of a registered user. 2. System verifies the user exists and is not already a member. 3. System adds the user to the group as a member. 4. System displays updated member list. |
| **Alternate Flow** | 2a. Email not found → system displays error. 2b. User is already a member → system displays error. |
| **Postcondition** | The user is now a member of the group. |

### UC-05: Remove Member from Group

| Field | Detail |
|---|---|
| **Actor** | Group Admin |
| **Precondition** | User is admin of the group; target is not the admin |
| **Main Flow** | 1. Admin clicks "Remove" on a member. 2. System confirms the action. 3. System removes the member from the group. |
| **Alternate Flow** | 2a. Admin tries to remove themselves → system prevents it. 2b. Member leaves voluntarily or is removed with historical records → system preserves `membership_history` and financial audit history. |
| **Postcondition** | The user is no longer a member of the group. |

### UC-06: Add Expense

| Field | Detail |
|---|---|
| **Actor** | Group Member |
| **Precondition** | User is a member of the group |
| **Main Flow** | 1. User clicks "Add Expense." 2. User enters description, total amount, selects the payer, and selects participants. 3. System validates inputs. 4. System splits the amount equally among participants. 5. System stores the expense and individual shares in a transaction. 6. System displays the updated expense list. |
| **Alternate Flow** | 3a. Amount is zero or negative → error. 3b. No participants selected → error. 3c. Payer is not a group member → error. |
| **Postcondition** | Expense and shares are recorded. Balances are affected. |

### UC-07: View Balances

| Field | Detail |
|---|---|
| **Actor** | Group Member |
| **Precondition** | User is a member of the group |
| **Main Flow** | 1. User navigates to the group dashboard/balance section. 2. System computes shared balance (`Total Deposits - Total Group Expenses`), pool funds, and net member contributions dynamically. 3. System displays each member's deposits, shares, and net balance. |
| **Postcondition** | None (read-only). |

### UC-08: Manage Deposits & Individual Charges (Admin Only)

| Field | Detail |
|---|---|
| **Actor** | Group Admin |
| **Precondition** | User is admin of an active (open) group |
| **Main Flow** | 1. Admin selects a member and submits a deposit or targeted individual fine/extra bill. 2. System validates positive decimal amount, date, and active membership. 3. System locks the group row inside a transaction, inserts the record, writes an `audit_logs` snapshot, and notifies the affected member. |
| **Alternate Flow** | 2a. Amount is zero/negative or non-admin submits → rejected (`422` / `403`). 2b. Group is closed → rejected (`409`). |
| **Postcondition** | Deposit increases Group Balance (individual charges remain isolated per member). |

### UC-09: View Dashboard

| Field | Detail |
|---|---|
| **Actor** | Registered User |
| **Precondition** | User is logged in |
| **Main Flow** | 1. User navigates to the dashboard. 2. System displays: number of groups, total expenses/deposits summary, net owed/owed-to-user figures, spending charts, recent expenses, and your fines/extra bills. |
| **Postcondition** | None (read-only). |

---

## 7. Business Rules

### BR-01: Equal Splitting Only (MVP)
In the MVP, all expenses are split equally among selected participants. Unequal or percentage-based splits are deferred to future versions.

### BR-02: Rounding Remainder Distribution
When an amount does not divide evenly, the system uses the following algorithm:
1. Calculate the base share: `floor(total_cents / participant_count)`.
2. Calculate the remainder: `total_cents % participant_count`.
3. The first `remainder` participants (in the order they were selected) each receive `base_share + 1` cent.
4. The remaining participants receive `base_share` cents.

**Example:** \$100.00 split among 3 participants:
- Total in cents: 10000
- Base share: 10000 ÷ 3 = 3333 cents (\$33.33)
- Remainder: 10000 % 3 = 1 cent
- Participant 1: \$33.34, Participant 2: \$33.33, Participant 3: \$33.33
- Sum: \$33.34 + \$33.33 + \$33.33 = \$100.00 ✓

### BR-03: Group Access Control
Only active members of a group can view or interact with that group's shared data (deposits, expenses, balances, monthly reports, member list); only Group Admins can perform financial mutations.

### BR-04: Group Fund & Individual Charge Separation
- `Current Group Balance = Total Deposits - Total Group Expenses`.
- Shared group expenses paid from Group Balance cannot exceed available pool deposits.
- Individual fines, penalties, and extra bills apply strictly to one selected member and do not reduce shared Group Balance.

### BR-05: Group Admin Privileges
- The group creator is automatically the admin.
- Only the admin can add or remove members.
- Only the admin can edit or delete the group.
- The admin cannot remove themselves from the group.

### BR-06: Expense Rules
- An expense must have a positive amount greater than zero.
- An expense must have at least one participant.
- The payer must be a current member of the group.
- All selected participants must be current members of the group.
- An expense belongs to exactly one group.

### BR-07: Monetary Precision
- All monetary values are stored as `DECIMAL(10,2)` in the database.
- All splitting calculations are performed in integer cents to avoid floating-point errors.
- Final values are converted back to decimal for storage and display.

### BR-08: User Account Rules
- Each email address can only be associated with one account.
- Passwords must be hashed before storage; plaintext passwords are never stored.
- A user can be a member of multiple groups simultaneously.

### BR-09: Data Cascade on Group Deletion
When a group is deleted, all associated data is removed: memberships, membership history, deposits, expenses, expense shares, individual charges, financial periods, notifications, and audit logs.

---

## 8. Input Validation Rules

### 8.1 Registration

| Field | Rules |
|---|---|
| **Full name** | Required. 2–100 characters. Letters, spaces, hyphens, and apostrophes only. |
| **Email** | Required. Valid email format. Must be unique in the system. Maximum 255 characters. |
| **Password** | Required. Minimum 8 characters. Must contain at least one uppercase letter, one lowercase letter, and one digit. |

### 8.2 Login

| Field | Rules |
|---|---|
| **Email** | Required. Valid email format. |
| **Password** | Required. Non-empty. |

### 8.3 Group

| Field | Rules |
|---|---|
| **Group name** | Required. 2–100 characters. |
| **Description** | Optional. Maximum 500 characters. |

### 8.4 Expense

| Field | Rules |
|---|---|
| **Description** | Required. 2–255 characters. |
| **Amount** | Required. Positive number. Maximum 2 decimal places. Minimum \$0.01. Maximum \$999,999.99. |
| **Payer** | Required. Must be a current group member ID. |
| **Participants** | Required. At least one. All must be current group member IDs. |

### 8.5 Deposit & Individual Charge

| Field | Rules |
|---|---|
| **Member** | Required. Must be an active member of the group. |
| **Amount** | Required. Positive decimal number (`DECIMAL(10,2)` > 0). |
| **Date** | Required (`YYYY-MM-DD`). For closed groups or closed periods, mutations are blocked (`409`). |

---

## 9. Error Scenarios

### 9.1 Authentication Errors

| Scenario | System Response |
|---|---|
| Register with an existing email | "An account with this email already exists." |
| Register with weak password | "Password must be at least 8 characters with one uppercase letter, one lowercase letter, and one digit." |
| Login with wrong credentials | "Invalid email or password." (Generic message — never reveal which field is wrong.) |
| Access a protected page without logging in | Redirect to login page. |
| Session expires during use | Redirect to login page with message: "Your session has expired. Please log in again." |

### 9.2 Authorization Errors

| Scenario | System Response |
|---|---|
| Non-member tries to view a group | "You do not have access to this group." (HTTP 403) |
| Non-admin tries to add a member | "You do not have permission to perform this action." (HTTP 403) |
| Non-admin tries to delete a group | "You do not have permission to perform this action." (HTTP 403) |

### 9.3 Business Logic Errors

| Scenario | System Response |
|---|---|
| Add a user who is already a group member | "This user is already a member of this group." |
| Add a user by email that doesn't exist | "No registered user found with this email." |
| Admin tries to remove themselves | "The group admin cannot be removed from the group." |
| Pool expense exceeds available group deposits | System blocks overdraft and prompts Admin to record deposits or mark optional out-of-pocket payer. |
| Expense with zero or negative amount | "Expense amount must be greater than zero." |
| Expense with no participants selected | "At least one participant must be selected." |
| Non-admin sends deposit, expense, or fine write request | "You do not have permission to perform this action." (HTTP 403) |

### 9.4 System Errors

| Scenario | System Response |
|---|---|
| Database connection failure | "Something went wrong. Please try again later." (Log details server-side.) |
| Transaction failure during expense creation | Roll back all changes. Display: "Failed to save the expense. Please try again." |
| Unexpected server error | "An unexpected error occurred." (Log the actual error server-side.) |
| CSRF token mismatch | "Invalid request. Please refresh the page and try again." |

---

## 10. MVP Features vs. Future Features

### 10.1 MVP (This Project)

| Feature | Phase |
|---|---|
| User registration and login | Phase 5 |
| Secure sessions and logout | Phase 5 |
| User profile (view and edit name) | Phase 5 |
| Create, edit, delete groups | Phase 6 |
| Add and remove group members | Phase 6 |
| Add expenses with equal splitting | Phase 7 |
| View group expenses | Phase 7 |
| Calculate net balances & shared pool fund balance | Group Fund Ledger |
| Manage member deposits, individual charges & monthly periods | Group Fund Upgrade |
| Dashboard with summary | Phase 9 |
| Spending charts (Chart.js) | Phase 9 |
| CSV export of expenses | Phase 9 |
| CSRF protection | Phase 5+ |
| Input validation (client + server) | All phases |
| Responsive mobile + desktop UI | Phase 3+ |

### 10.2 Future Features (Out of Scope for MVP)

| Feature | Reason for Deferral |
|---|---|
| Unequal / percentage-based splitting | Adds complexity; equal split covers the core use case |
| Recurring expenses | Requires scheduling logic |
| Expense categories and tags | Nice-to-have, not essential |
| Receipt image upload | Requires file handling and storage |
| Multi-currency support | Requires exchange rate management |
| Email notifications | Requires mail server configuration |
| In-app real-time notifications | Requires WebSocket or polling infrastructure |
| Debt simplification algorithm | Optimization; MVP shows raw pairwise balances |
| Group admin transfer | Edge case; can be handled manually |
| Account deletion | Requires careful cascade logic |
| Password reset via email | Requires email infrastructure |
| OAuth / social login | Adds third-party dependency |
| Public API with token auth | Beyond MVP scope |
| Expense editing / deletion by members | Adds audit complexity; MVP allows only admins to manage |

---

## 11. Potential Security Risks

| Risk | Threat | Mitigation |
|---|---|---|
| **SQL Injection** | Attacker crafts malicious SQL through input fields | PDO prepared statements with parameterized queries for every query. Never concatenate user input. |
| **Cross-Site Scripting (XSS)** | Attacker injects JavaScript through expense descriptions or names | Escape all output with `htmlspecialchars($value, ENT_QUOTES, 'UTF-8')`. |
| **Cross-Site Request Forgery (CSRF)** | Attacker tricks a logged-in user into performing unintended actions | Generate and validate a unique CSRF token for every state-changing request. |
| **Insecure Direct Object Reference (IDOR)** | User manipulates IDs in the URL to access another group's data | Server-side authorization check on every request: verify the user is a member of the requested group. |
| **Brute Force Login** | Attacker tries many password combinations | Generic error messages (don't reveal if email exists). Consider rate limiting in future. |
| **Session Hijacking** | Attacker steals session cookie | Use `httponly`, `secure`, `samesite=Strict` cookie flags. Regenerate session ID on login. |
| **Session Fixation** | Attacker forces a known session ID | Call `session_regenerate_id(true)` after successful login. |
| **Password Exposure** | Database breach exposes passwords | Use `password_hash()` with bcrypt. Never store plaintext. |
| **Information Leakage** | Error messages reveal internal details | Display generic user-facing errors. Log detailed errors server-side only. Disable `display_errors` in production. |
| **Mass Assignment** | Attacker submits extra form fields to modify unintended data | Whitelist expected fields on the server. Ignore unexpected input. |
| **Decimal Precision Attacks** | Attacker submits amounts with many decimal places | Validate maximum 2 decimal places. Reject amounts like \$10.999. |

---

## 12. Acceptance Criteria

### AC-01: User Registration

- **Given** a guest visits the registration page,
  **when** they submit a valid name, unique email, and strong password,
  **then** an account is created and they are redirected to the login page with a success message.

- **Given** a guest submits an email that is already registered,
  **when** the form is submitted,
  **then** the system displays: "An account with this email already exists."

- **Given** a guest submits a password shorter than 8 characters,
  **when** the form is submitted,
  **then** the system rejects the input and displays the password requirements.

### AC-02: User Login and Logout

- **Given** a registered user enters correct credentials,
  **when** the form is submitted,
  **then** a session is created and the user is redirected to the dashboard.

- **Given** a user enters incorrect credentials,
  **when** the form is submitted,
  **then** the system displays: "Invalid email or password."

- **Given** a logged-in user clicks logout,
  **when** the action is processed,
  **then** the session is destroyed and the user is redirected to the login page.

### AC-03: Create Group

- **Given** a logged-in user,
  **when** they submit a valid group name,
  **then** a group is created and the user is set as admin and sole member.

### AC-04: Add Member

- **Given** a group admin enters the email of a registered user who is not in the group,
  **when** the request is submitted,
  **then** the user is added as a group member.

- **Given** a group admin enters the email of a user already in the group,
  **when** the request is submitted,
  **then** the system displays: "This user is already a member of this group."

- **Given** a non-admin member tries to add a member (by crafting a request),
  **when** the server processes the request,
  **then** the server rejects it with HTTP 403.

### AC-05: Add Expense with Equal Splitting

- **Given** a group member adds an expense of \$100.00 with 3 participants,
  **when** the expense is saved,
  **then** shares are \$33.34, \$33.33, \$33.33 (totaling \$100.00 exactly).

- **Given** a group member submits an expense with amount \$0 or negative,
  **when** the form is submitted,
  **then** the system rejects it with a validation error.

- **Given** a non-member crafts a request to add an expense to a group,
  **when** the server processes the request,
  **then** the server rejects it with HTTP 403.

### AC-06: View Balances

- **Given** group members have recorded deposits and group expenses,
  **when** a member views the group dashboard/balance section,
  **then** `Current Group Balance = Total Deposits - Total Group Expenses` and member net figures match `deposits + out-of-pocket paid - shares`.

- **Given** deposits equal group expenses with no out-of-pocket spending,
  **when** a member views the group balance,
  **then** the group balance shows \$0.00.

### AC-07: Deposit & Individual Charge Isolation

- **Given** an Admin records a deposit of \$100.00 for Member A,
  **when** the transaction commits,
  **then** Group Balance increases by \$100.00 and Member A receives a notification.

- **Given** an Admin records an individual fine of \$25.00 for Member A,
  **when** the transaction commits,
  **then** Group Balance remains unchanged, Member A sees the charge, and other regular group members cannot view Member A's private fine.

### AC-08: Dashboard

- **Given** a logged-in user with memberships in multiple groups,
  **when** they view the dashboard,
  **then** they see: total groups, total they owe, total owed to them, and recent activity.

### AC-09: CSV Export

- **Given** a group member clicks "Export CSV,"
  **when** the file is generated,
  **then** it contains all group expenses with columns: date, description, amount, payer, participants, and per-person share.

### AC-10: Authorization Enforcement

- **Given** a user is not a member of Group X,
  **when** they attempt to access any Group X endpoint (view, add deposit, add expense, export),
  **then** the server returns HTTP 403 regardless of how the request was made.

---

## 9. Major Upgrade Requirements (Group Deposit, Fund Management & Period Rules)

### 9.1 Group Types & Read-Only Closure (`FR-21`)
- Every group must specify `group_type` (`one_time` for tours/picnics/events or `monthly` for hostels/messes/shared apartments) and `start_date` (plus optional `end_date`).
- Group Admins may close finished groups (`status = 'closed'`), blocking all financial mutations and membership edits (`HTTP 409`) until explicitly reopened.

### 9.2 Member Deposit Management (`FR-22`)
- Group Admins record member deposits (`group_deposits`) with member, positive `DECIMAL(10,2)` amount, `deposit_date`, resolved `financial_period_id`, optional `payment_method`, and optional note.
- Editing or soft-reversing deposits cannot overdraw funds already spent from Group Balance, writes an `audit_logs` entry, and dispatches a transactional notification to the affected member.

### 9.3 Individual Expenses, Fines & Extra Bills (`FR-23`)
- Group Admins can record, edit, and reverse targeted single-member charges (`fine`, `penalty`, `extra_bill`, `custom`) in `individual_expenses`.
- Individual charges never split across other members, never deduct from shared Group Balance, preserve audit history, notify only the targeted member, and are hidden from other non-admin members across UI views, JSON APIs, audit logs, monthly reports, and CSV exports.

### 9.4 Late-Joining Member Rule & Partial-Month Billing (`FR-24`)
- Member join and removal dates are stored chronologically in `membership_history` (`effective_from`, `effective_to`).
- Any expense dated prior to a member's `effective_from` excludes them automatically (`ExpenseService::create/update` & `/api/groups/{id}/eligible-members`). Late joiners are never automatically billed for earlier expenses; agreed catch-up amounts are entered separately as explicit deposits or individual charges.
- Monthly reports (`FinancialPeriodService::report`) compute `is_partial_month` (`first_from > period_start OR last_to < period_end`) so partial-month members are clearly flagged and never assumed liable for a full month's costs.

### 9.5 Financial Dashboards, Soft-Reversal & Transactional Notifications (`FR-25`)
- Shared Group Balance equals `SUM(active group_deposits.amount) - SUM(active group expenses.amount)`; `reversed` records are excluded from balances and dashboards while preserved permanently in SQL and `audit_logs`.
- Financial writes insert user-targeted notifications into `notifications` inside the same database transaction (`Database::transaction()`), surfacing unread counts in the header bell popover and `/notifications` inbox.
