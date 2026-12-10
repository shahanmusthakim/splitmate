# SplitMate — Database Design Documentation

**Project:** SplitMate — Shared Expense and Debt Tracker
**Version:** 1.0
**Date:** 2026-11-29
**Engine:** MySQL 8+ with InnoDB

---

## 1. Overview

SplitMate uses a normalized relational database with **13 InnoDB tables** (upgraded cleanly from the initial 6-table schema via [database/migrate.php](file:///c:/xampp/htdocs/SplitMate/database/migrate.php)). The design prioritizes:

- **Data integrity** — foreign keys, unique constraints, and `CHECK` constraints across all monetary and date columns.
- **Financial precision** — `DECIMAL(10,2)` (plus integer cents in PHP services) for all monetary values, never `FLOAT` or `DOUBLE`.
- **Non-destructive history & auditability** — `RESTRICT` on user references, soft-reversals (`status = 'reversed'`) for deposits/expenses/individual bills, `membership_history` stints, and `audit_logs` before/after JSON snapshots.
- **Calculated balances** — no stored balance column; shared balances (`Total Deposits - Total Group Expenses`) and member net debts are computed directly from active deposits, expenses, splits, and confirmed settlements.

---

## 2. Entity-Relationship Diagram

```
┌──────────────┐
│    users     │
│──────────────│
│ PK id        │
│    full_name │
│    email (U) │
│    password  │
│    created_at│
│    updated_at│
└──────┬───────┘
       │
       │ 1
       │
       ├──────────────────────────────────────────────────────────┐
       │                                                          │
       │ M                                                        │ M
┌──────▼───────┐         ┌──────────────────┐          ┌──────────▼─────────┐
│group_members │         │     groups       │          │    expenses        │
│──────────────│         │──────────────────│          │────────────────────│
│ PK id        │    M    │ PK id            │   1      │ PK id              │
│ FK group_id  ├────────►│    name          │◄─────────┤ FK group_id        │
│ FK user_id   │         │    description   │          │ FK paid_by  → users│
│    role      │         │ FK created_by    │          │    description     │
│    status    │         │    currency_code │          │    amount          │
│    joined_at │         │    created_at    │          │    expense_date    │
│              │         │                  │          │ FK created_by→users│
│ UK(group,usr)│         └──────────────────┘          │    created_at      │
└──────────────┘                                       └─────────┬──────────┘
                                                                 │ 1
                                                                 │
                                                                 │ M
                                                       ┌─────────▼──────────┐
                                                       │  expense_splits    │
                                                       │────────────────────│
                                                       │ PK id              │
                                                       │ FK expense_id      │
                                                       │ FK user_id → users │
                                                       │    amount          │
                                                       │                    │
                                                       │ UK(expense,user)   │
                                                       └────────────────────┘

┌──────────────────────┐
│    settlements       │
│──────────────────────│
│ PK id                │
│ FK group_id → groups │
│ FK paid_by  → users  │
│ FK paid_to  → users  │
│    amount            │
│    settlement_date   │
│ FK created_by→ users │
│    status            │
│    created_at        │
│                      │
│ CHK(paid_by≠paid_to) │
└──────────────────────┘
```

---

## 3. Table Descriptions

### 3.1 `users`

Stores registered user accounts. Email is the unique login identifier.

| Column | Type | Constraints | Description |
|---|---|---|---|
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT | Unique user identifier |
| `full_name` | VARCHAR(100) | NOT NULL | User's display name |
| `email` | VARCHAR(255) | NOT NULL, UNIQUE | Login email — one account per email |
| `password_hash` | VARCHAR(255) | NOT NULL | Bcrypt hash from `password_hash()` |
| `created_at` | TIMESTAMP | NOT NULL, DEFAULT CURRENT_TIMESTAMP | Account creation time |
| `updated_at` | TIMESTAMP | NOT NULL, DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP | Last profile update |

**Why VARCHAR(255) for password_hash?** Bcrypt produces a 60-character string, but PHP's `password_hash()` documentation recommends 255 characters to accommodate future algorithm upgrades.

---

### 3.2 `groups`

Stores expense groups. The table name `groups` is a MySQL reserved word, so **all SQL queries must use backticks**: `` `groups` ``.

| Column | Type | Constraints | Description |
|---|---|---|---|
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT | Unique group identifier |
| `name` | VARCHAR(100) | NOT NULL | Group display name |
| `description` | VARCHAR(500) | NULL | Optional group description |
| `created_by` | INT UNSIGNED | NOT NULL, FK → `users.id` | The user who created this group |
| `currency_code` | CHAR(3) | NOT NULL, DEFAULT 'USD' | ISO 4217 currency code |
| `created_at` | TIMESTAMP | NOT NULL, DEFAULT CURRENT_TIMESTAMP | Group creation time |

**Design note:** `currency_code` is stored per group to allow different groups to use different currencies. The MVP defaults to USD and does not implement multi-currency conversion.

---

### 3.3 `group_members`

Junction table linking users to groups with roles and membership status.

| Column | Type | Constraints | Description |
|---|---|---|---|
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT | Surrogate primary key |
| `group_id` | INT UNSIGNED | NOT NULL, FK → `groups.id` CASCADE | The group |
| `user_id` | INT UNSIGNED | NOT NULL, FK → `users.id` RESTRICT | The user |
| `role` | ENUM('admin', 'member') | NOT NULL, DEFAULT 'member' | Group-level role |
| `status` | ENUM('active', 'inactive') | NOT NULL, DEFAULT 'active' | Membership status |
| `joined_at` | TIMESTAMP | NOT NULL, DEFAULT CURRENT_TIMESTAMP | When the user joined |

**Unique constraint:** `(group_id, user_id)` — prevents a user from being added to the same group twice.

**Why `status` instead of deleting rows?** When a member leaves or is removed, their `status` changes to `inactive`. This preserves the membership record while still allowing the system to identify them in historical expense data.

---

### 3.4 `expenses`

Stores each shared expense recorded within a group.

| Column | Type | Constraints | Description |
|---|---|---|---|
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT | Unique expense identifier |
| `group_id` | INT UNSIGNED | NOT NULL, FK → `groups.id` CASCADE | The group this expense belongs to |
| `paid_by` | INT UNSIGNED | NOT NULL, FK → `users.id` RESTRICT | The member who paid |
| `description` | VARCHAR(255) | NOT NULL | What the expense was for |
| `amount` | DECIMAL(10,2) | NOT NULL, CHECK > 0 | Total expense amount |
| `expense_date` | DATE | NOT NULL | When the expense occurred |
| `created_by` | INT UNSIGNED | NOT NULL, FK → `users.id` RESTRICT | Who recorded this expense |
| `created_at` | TIMESTAMP | NOT NULL, DEFAULT CURRENT_TIMESTAMP | Record creation time |

**Why both `paid_by` and `created_by`?** The person who records the expense might not be the person who paid. For example, the group admin might record an expense that was paid by another member.

**CHECK constraint:** `amount > 0` enforces positive amounts at the database level.

---

### 3.5 `expense_splits`

Stores the calculated share for each participant of an expense.

| Column | Type | Constraints | Description |
|---|---|---|---|
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT | Surrogate primary key |
| `expense_id` | INT UNSIGNED | NOT NULL, FK → `expenses.id` CASCADE | The parent expense |
| `user_id` | INT UNSIGNED | NOT NULL, FK → `users.id` RESTRICT | The participant |
| `amount` | DECIMAL(10,2) | NOT NULL, CHECK > 0 | This participant's share |

**Unique constraint:** `(expense_id, user_id)` — each participant appears only once per expense.

**Invariant:** The sum of all `expense_splits.amount` for a given `expense_id` must equal `expenses.amount` for that expense. This is enforced in application code, not by a database constraint.

---

### 3.6 `settlements`

Records payments made between group members to settle debts.

| Column | Type | Constraints | Description |
|---|---|---|---|
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT | Unique settlement identifier |
| `group_id` | INT UNSIGNED | NOT NULL, FK → `groups.id` CASCADE | The group context |
| `paid_by` | INT UNSIGNED | NOT NULL, FK → `users.id` RESTRICT | The debtor paying off a balance |
| `paid_to` | INT UNSIGNED | NOT NULL, FK → `users.id` RESTRICT | The creditor receiving payment |
| `amount` | DECIMAL(10,2) | NOT NULL, CHECK > 0 | Settlement amount |
| `settlement_date` | DATE | NOT NULL | When the settlement occurred |
| `created_by` | INT UNSIGNED | NOT NULL, FK → `users.id` RESTRICT | Who recorded this settlement |
| `status` | ENUM('confirmed', 'pending') | NOT NULL, DEFAULT 'confirmed' | Settlement status |
| `created_at` | TIMESTAMP | NOT NULL, DEFAULT CURRENT_TIMESTAMP | Record creation time |

**CHECK constraint:** `paid_by != paid_to` — a user cannot settle a debt with themselves.

**Why `status`?** The MVP uses only 'confirmed', but the column exists for a future approval workflow where the recipient confirms receipt of payment.

---

## 4. Relationships and Cardinality

| Relationship | Cardinality | Description |
|---|---|---|
| `users` → `groups` | One-to-Many | A user can create many groups. A group has one creator. |
| `users` ↔ `groups` (via `group_members`) | Many-to-Many | A user can belong to many groups. A group can have many members. |
| `groups` → `expenses` | One-to-Many | A group has many expenses. An expense belongs to one group. |
| `expenses` → `expense_splits` | One-to-Many | An expense has many splits (one per participant). A split belongs to one expense. |
| `users` → `expense_splits` | One-to-Many | A user can have many expense splits across different expenses. |
| `users` → `expenses` (paid_by) | One-to-Many | A user can pay for many expenses. Each expense has one payer. |
| `groups` → `settlements` | One-to-Many | A group has many settlements. A settlement belongs to one group. |
| `users` → `settlements` (paid_by) | One-to-Many | A user can make many settlement payments. |
| `users` → `settlements` (paid_to) | One-to-Many | A user can receive many settlement payments. |

---

## 5. Foreign Key Deletion Behavior

| Table | Foreign Key | References | ON DELETE | Rationale |
|---|---|---|---|---|
| `groups` | `created_by` | `users.id` | RESTRICT | Cannot delete a user who created groups |
| `group_members` | `group_id` | `groups.id` | CASCADE | Deleting a group removes memberships (BR-09) |
| `group_members` | `user_id` | `users.id` | RESTRICT | Cannot delete a user with memberships |
| `expenses` | `group_id` | `groups.id` | CASCADE | Deleting a group removes expenses (BR-09) |
| `expenses` | `paid_by` | `users.id` | RESTRICT | Cannot delete a user with expense records |
| `expenses` | `created_by` | `users.id` | RESTRICT | Cannot delete a user who created expenses |
| `expense_splits` | `expense_id` | `expenses.id` | CASCADE | Deleting an expense removes its splits |
| `expense_splits` | `user_id` | `users.id` | RESTRICT | Cannot delete a user with split records |
| `settlements` | `group_id` | `groups.id` | CASCADE | Deleting a group removes settlements (BR-09) |
| `settlements` | `paid_by` | `users.id` | RESTRICT | Cannot delete a user with settlement records |
| `settlements` | `paid_to` | `users.id` | RESTRICT | Cannot delete a user with settlement records |
| `settlements` | `created_by` | `users.id` | RESTRICT | Cannot delete a user who created settlements |

**Summary:** Users are protected from deletion (RESTRICT on all references). Groups cascade all associated data when deleted.

---

## 6. Indexes

| Table | Index | Columns | Purpose |
|---|---|---|---|
| `users` | `uk_users_email` | `email` (UNIQUE) | Fast login lookup; enforces uniqueness |
| `group_members` | `uk_group_members_group_user` | `group_id, user_id` (UNIQUE) | Prevent duplicate membership; fast group member queries |
| `group_members` | `idx_group_members_user` | `user_id` | "Find all groups for a user" |
| `expenses` | `idx_expenses_group` | `group_id` | "Find all expenses in a group" |
| `expenses` | `idx_expenses_paid_by` | `paid_by` | "Find all expenses paid by a user" |
| `expense_splits` | `uk_expense_splits_expense_user` | `expense_id, user_id` (UNIQUE) | Prevent duplicate splits; fast per-expense queries |
| `expense_splits` | `idx_expense_splits_user` | `user_id` | "Find all splits for a user" (balance calculation) |
| `settlements` | `idx_settlements_group` | `group_id` | "Find all settlements in a group" |
| `settlements` | `idx_settlements_group_users` | `group_id, paid_by, paid_to` | Balance queries between two users in a group |

---

## 7. Equal Splitting and Rounding Algorithm

### Problem

When a monetary amount does not divide evenly among participants, floating-point division produces inaccurate results. For example, `100.00 / 3 = 33.333...` cannot be stored in `DECIMAL(10,2)`.

### Solution: Integer-Cent Arithmetic

All splitting calculations are performed in **integer cents** to avoid floating-point errors:

```
Input:  total = $100.00, participants = 3

Step 1: Convert to cents
         total_cents = 10000

Step 2: Calculate base share
         base_share = floor(10000 / 3) = 3333

Step 3: Calculate remainder
         remainder = 10000 % 3 = 1

Step 4: Distribute remainder
         Participant 1: 3333 + 1 = 3334 cents → $33.34
         Participant 2: 3333     = 3333 cents → $33.33
         Participant 3: 3333     = 3333 cents → $33.33

Step 5: Verify
         3334 + 3333 + 3333 = 10000 cents = $100.00 ✓
```

### Rules

1. Convert the total amount to integer cents: `total_cents = round(amount * 100)`.
2. Compute base share: `base = floor(total_cents / count)`.
3. Compute remainder: `remainder = total_cents % count`.
4. The first `remainder` participants (in selection order) receive `base + 1` cents.
5. The remaining participants receive `base` cents.
6. The sum of all shares always equals the original total exactly.

### Additional Examples

| Total | Participants | Shares | Sum |
|---|---|---|---|
| \$100.00 | 3 | \$33.34, \$33.33, \$33.33 | \$100.00 |
| \$10.00 | 3 | \$3.34, \$3.33, \$3.33 | \$10.00 |
| \$10.01 | 4 | \$2.51, \$2.50, \$2.50, \$2.50 | \$10.01 |
| \$1.00 | 3 | \$0.34, \$0.33, \$0.33 | \$1.00 |
| \$50.00 | 2 | \$25.00, \$25.00 | \$50.00 |
| \$7.77 | 2 | \$3.89, \$3.88 | \$7.77 |

---

## 8. Balance Calculation Strategy

### Recommendation: Calculate Dynamically, Do Not Store

Balances are **not stored** as a column in any table. Instead, they are **computed on the fly** from `expense_splits` and `settlements`.

### Why Not Store Balances?

| Approach | Pros | Cons |
|---|---|---|
| **Stored balance column** | Fast reads | Stale data risk; requires transactional updates on every expense/settlement; race conditions on concurrent writes; additional complexity |
| **Calculated on the fly** ✅ | Always accurate; single source of truth; no synchronization bugs | Slightly more computation per request |

For SplitMate's scale (2–15 members per group, hundreds of expenses at most), the computational cost of calculating balances dynamically is negligible. The correctness guarantee is far more valuable.

### Balance Calculation Query Logic

To compute "how much does User A owe User B in a group":

```sql
-- Step 1: What A owes B from expenses
-- (A participated in expenses that B paid for)
SELECT COALESCE(SUM(es.amount), 0)
FROM expense_splits es
JOIN expenses e ON es.expense_id = e.id
WHERE e.group_id = :group_id
  AND e.paid_by = :user_b
  AND es.user_id = :user_a
  AND es.user_id != e.paid_by;    -- exclude payer's own share

-- Step 2: What B owes A from expenses
-- (B participated in expenses that A paid for)
SELECT COALESCE(SUM(es.amount), 0)
FROM expense_splits es
JOIN expenses e ON es.expense_id = e.id
WHERE e.group_id = :group_id
  AND e.paid_by = :user_a
  AND es.user_id = :user_b
  AND es.user_id != e.paid_by;

-- Step 3: What A already settled with B
SELECT COALESCE(SUM(amount), 0)
FROM settlements
WHERE group_id = :group_id
  AND paid_by = :user_a
  AND paid_to = :user_b
  AND status = 'confirmed';

-- Step 4: What B already settled with A
SELECT COALESCE(SUM(amount), 0)
FROM settlements
WHERE group_id = :group_id
  AND paid_by = :user_b
  AND paid_to = :user_a
  AND status = 'confirmed';

-- Net: A owes B = (Step1 - Step2) - (Step3 - Step4)
-- If positive: A owes B
-- If negative: B owes A
```

---

## 9. Validation: Payer and Participants Must Be Group Members

The database schema alone cannot enforce that `expenses.paid_by` and `expense_splits.user_id` are members of the expense's group, because this requires a cross-table constraint (checking `group_members` based on `expenses.group_id`).

### Application-Level Enforcement

Before inserting an expense, the PHP application must:

1. **Verify the payer is an active member:**
   ```sql
   SELECT COUNT(*) FROM group_members
   WHERE group_id = :group_id AND user_id = :paid_by AND status = 'active';
   ```

2. **Verify every participant is an active member:**
   ```sql
   SELECT COUNT(*) FROM group_members
   WHERE group_id = :group_id AND user_id IN (:participant_ids) AND status = 'active';
   ```
   The count must equal the number of participant IDs submitted.

3. **Reject the request** if any check fails — before beginning the database transaction.

### Why Not a Database Trigger?

MySQL triggers could enforce this, but they add hidden complexity, are harder to debug, and make the codebase harder to understand for a university project. Explicit PHP validation is clearer and more maintainable.

---

## 10. Validating Settlements Against Outstanding Debt

Before recording a settlement, the application must verify that:

1. **Both users are active members** of the specified group.
2. **An outstanding debt exists** from the payer to the recipient.
3. **The settlement amount does not exceed** the outstanding balance.

### Settlement Validation Process

```
1. BEGIN TRANSACTION

2. Calculate outstanding balance (payer owes recipient):
   a. Sum of expense shares where payer participated in
      expenses paid by recipient (in this group)
   b. Minus: Sum of expense shares where recipient participated
      in expenses paid by payer (in this group)
   c. Minus: Sum of confirmed settlements already paid by payer
      to recipient (in this group)
   d. Plus: Sum of confirmed settlements already paid by
      recipient to payer (in this group)
   e. Result = net outstanding balance

3. IF settlement_amount > outstanding_balance:
      ROLLBACK
      Return error: "Amount exceeds outstanding balance"

4. IF outstanding_balance <= 0:
      ROLLBACK
      Return error: "No outstanding debt to settle"

5. INSERT the settlement record

6. COMMIT
```

### Using SELECT ... FOR UPDATE

To prevent concurrent settlements from both exceeding the outstanding balance, the balance calculation query should use `SELECT ... FOR UPDATE` within the transaction. This locks the relevant rows until the transaction completes:

```sql
-- Lock expense_splits rows for the two users in this group
SELECT es.amount, e.paid_by, es.user_id
FROM expense_splits es
JOIN expenses e ON es.expense_id = e.id
WHERE e.group_id = :group_id
  AND ((e.paid_by = :user_a AND es.user_id = :user_b)
    OR (e.paid_by = :user_b AND es.user_id = :user_a))
FOR UPDATE;

-- Lock settlement rows for the two users in this group
SELECT amount, paid_by, paid_to
FROM settlements
WHERE group_id = :group_id
  AND ((paid_by = :user_a AND paid_to = :user_b)
    OR (paid_by = :user_b AND paid_to = :user_a))
  AND status = 'confirmed'
FOR UPDATE;
```

This ensures that if two users try to record settlements simultaneously, one transaction waits until the other completes.

---

## 11. Transaction Requirements

The following operations **must** use database transactions:

| Operation | Why |
|---|---|
| **Create expense with splits** | The expense and all its splits must be inserted atomically. If any split INSERT fails, the expense must also be rolled back. |
| **Record settlement** | The balance must be verified and the settlement inserted within the same transaction to prevent race conditions. |
| **Delete group** | Foreign key CASCADE handles this automatically, but the operation is still a single atomic DELETE. |

### Transaction Pattern (PHP)

```
1. $pdo->beginTransaction()
2. Perform validation queries
3. Perform INSERT/UPDATE statements
4. $pdo->commit()

If any step throws an exception:
   $pdo->rollBack()
   Return error to user
```

---

## 12. Reserved Word Warning

The table name `groups` is a **MySQL reserved word**. All SQL queries that reference this table must use backticks:

```sql
-- ✅ Correct
SELECT * FROM `groups` WHERE `id` = :id;

-- ❌ Will cause a syntax error
SELECT * FROM groups WHERE id = :id;
```

This applies to all JOIN clauses, INSERT statements, and any query that references the `groups` table.

---

## 13. Files Delivered

| File | Description |
|---|---|
| `database/schema.sql` | Complete 13-table MySQL/MariaDB InnoDB DDL with constraints, indexes, and foreign keys |
| `database/seed.sql` | Realistic demo data with users, groups, expenses, and settlements |
| `database/schema.dbml` | DBML specification covering all tables for [dbdiagram.io](https://dbdiagram.io) |
| `database/migrate.php` | Idempotent `INFORMATION_SCHEMA` migration script preserving and backfilling existing data |
| `database/migrations/` | Versioned SQL upgrade scripts (`2026_12_10_group_deposits.sql`, `2026_12_10_major_upgrade.sql`) |
| `docs/DATABASE_DESIGN.md` | This document (see also Section 3 of `docs/TECHNICAL_DOCUMENTATION.md` for full column reference of all 13 tables) |

---

## 14. Upgrade Tables Added for Group Fund & Period Management

In addition to the 6 foundational tables (`users`, `groups`, `group_members`, `expenses`, `expense_splits`, `settlements`), the Major Upgrade introduces:
- **`group_deposits`** (`id`, `group_id`, `user_id`, `financial_period_id`, `amount`, `payment_method`, `note`, `deposit_date`, `status` `active`/`reversed`, audit timestamps/actors/reason)
- **`individual_expenses`** (`id`, `group_id`, `user_id`, `financial_period_id`, `expense_type` `fine`/`penalty`/`extra_bill`/`custom`, `description`, `amount`, `expense_date`, `status` `active`/`reversed`, audit fields)
- **`financial_periods`** (`id`, `group_id`, `period_key` `YYYY-MM`, `label`, `start_date`, `end_date`, `status` `open`/`closed`, `published_at`/`published_by`, `closed_at`/`closed_by`, `created_by`)
- **`membership_history`** (`id`, `group_id`, `user_id`, `role`, `effective_from`, `effective_to`, `added_by`, `removed_by`, `note`) enforcing late-joiner expense eligibility without retroactive billing
- **`audit_logs`** (`id`, `group_id`, `actor_user_id`, `entity_type`, `entity_id`, `action`, `target_user_id`, `before_state`, `after_state`, `reason`, `created_at`)
- **`notifications`** (`id`, `user_id`, `group_id`, `notification_type`, `title`, `message`, `related_entity_type`, `related_entity_id`, `is_read`, `read_at`, `created_at`)
- **`sessions`** (`id`, `payload`, `last_activity`) supporting optional database-backed sessions on serverless hosts
