# SplitMate — Project Proposal

**Project Title:** SplitMate — Shared Expense and Debt Tracker
**Developer:** Shahan Musthakim
**Date:** 2026-11-29
**Course:** University Final Project

---

## 1. Executive Summary

**SplitMate** is a web-based shared expense management application designed for roommates, university students, and small teams who regularly split costs. The application enables users to create expense groups, record shared expenses, automatically calculate each participant's share through equal splitting, track outstanding balances between members, and record settlements — providing a transparent and reliable alternative to manual expense tracking.

---

## 2. Problem Definition

### 2.1 The Problem

Groups of people who share expenses — whether splitting rent, buying groceries together, or sharing travel costs — face a common challenge: **accurately tracking who paid what and who owes whom.** Without a dedicated tool, groups resort to:

- Mental arithmetic (unreliable, often forgotten)
- Spreadsheets (tedious to maintain, error-prone, not shared in real time)
- Text messages and notes (scattered, inconsistent, no calculations)

These ad-hoc methods lead to:
- **Incorrect balances** due to arithmetic mistakes
- **Forgotten debts** when records are lost
- **Disputes** among group members
- **Awkward social situations** when debts are unresolved

### 2.2 The Solution

SplitMate provides a centralized, group-based expense tracker where:
- Every expense is recorded with who paid and who participated.
- Shares are calculated automatically with exact decimal precision.
- Outstanding balances are always up to date.
- Settlements are recorded and balances are updated atomically.
- All members of a group see the same transparent data.

---

## 3. Project Objectives

| # | Objective |
|---|---|
| O1 | Build a secure, functional web application using PHP OOP, MySQL, and modern frontend technologies. |
| O2 | Implement user authentication with proper password hashing and session management. |
| O3 | Enable group-based expense tracking with role-based access control (admin vs. member). |
| O4 | Implement equal expense splitting with correct handling of rounding remainders. |
| O5 | Calculate real-time net balances between group members. |
| O6 | Allow members to record settlements that update balances atomically. |
| O7 | Provide a responsive, mobile-friendly user interface. |
| O8 | Demonstrate proper security practices: prepared statements, CSRF protection, input validation, and authorization enforcement. |
| O9 | Maintain comprehensive project documentation. |

---

## 4. Scope

### 4.1 In Scope (MVP)

- User registration and authentication (signup, login, logout)
- User profile management
- Group creation, editing, and deletion
- Group member management (add / remove by admin)
- Expense recording with payer and participant selection
- Equal expense splitting with rounding remainder distribution
- Net balance calculation per group
- Settlement recording with validation
- Dashboard with summary statistics
- Spending charts using Chart.js
- CSV export of group expenses
- Responsive design for mobile and desktop
- CSRF protection on all state-changing endpoints
- Server-side authorization on all protected endpoints
- Client-side and server-side input validation

### 4.2 Out of Scope

- Unequal or percentage-based splitting
- Recurring expenses
- Expense categories and tags
- Receipt image uploads
- Multi-currency support
- Email notifications
- Real-time push notifications
- Debt simplification algorithms
- Password reset via email
- OAuth / social login
- Public REST API with token authentication
- Native mobile applications

---

## 5. Technology Stack

| Layer | Technology | Purpose |
|---|---|---|
| **Frontend** | HTML5, CSS3, JavaScript | Structure, styling, and interactivity |
| **CSS Framework** | Tailwind CSS | Responsive, utility-first styling |
| **Backend** | PHP 8+ (OOP) | Server-side logic, routing, and API endpoints |
| **Database** | MySQL | Persistent data storage |
| **Async Requests** | Fetch API | Client-server communication without page reloads |
| **Charts** | Chart.js | Visual spending summaries |
| **Local Environment** | XAMPP | Apache + MySQL + PHP development server |
| **Version Control** | Git + GitHub | Source code management and collaboration history |

---

## 6. Architecture Overview

### 6.1 Application Architecture

SplitMate follows an **MVC-inspired PHP OOP architecture**:

```
┌─────────────────────────────────────────────────┐
│                   Browser                        │
│  HTML/CSS/JS + Tailwind + Chart.js              │
│  Fetch API for async requests                   │
└──────────────────┬──────────────────────────────┘
                   │ HTTP Requests
┌──────────────────▼──────────────────────────────┐
│              PHP Router (index.php)              │
│  Parses URL → dispatches to Controller          │
└──────────────────┬──────────────────────────────┘
                   │
┌──────────────────▼──────────────────────────────┐
│              Controllers                         │
│  AuthController, GroupController,               │
│  ExpenseController, SettlementController        │
│  - Validate input                               │
│  - Check authorization                          │
│  - Call models                                  │
│  - Return views or JSON                         │
└──────────────────┬──────────────────────────────┘
                   │
┌──────────────────▼──────────────────────────────┐
│              Models                              │
│  User, Group, GroupMember, Expense,             │
│  ExpenseShare, Settlement                       │
│  - Encapsulate business logic                   │
│  - Execute database queries via PDO             │
│  - Use prepared statements exclusively          │
└──────────────────┬──────────────────────────────┘
                   │
┌──────────────────▼──────────────────────────────┐
│              MySQL Database                      │
│  Tables: users, groups, group_members,          │
│  expenses, expense_shares, settlements          │
└─────────────────────────────────────────────────┘
```

### 6.2 Key Design Decisions

| Decision | Rationale |
|---|---|
| PDO with prepared statements | Prevents SQL injection universally |
| `password_hash()` / `password_verify()` | Industry-standard bcrypt hashing |
| Integer-cent arithmetic for splitting | Avoids floating-point rounding errors |
| CSRF tokens per session | Prevents cross-site request forgery |
| Server-side authorization checks | UI can be bypassed; server is the authority |
| Database transactions for financial ops | Ensures expense+shares and settlement+balance updates are atomic |
| Tailwind CSS via CDN | No build tooling required; keeps project simple |
| Fetch API (not jQuery) | Native browser API; no extra dependencies |

---

## 7. Core Workflow

```
Register → Login → Create Group → Add Members → Add Expenses
                                                      │
                                        ┌─────────────▼─────────────┐
                                        │  Equal Split Calculation   │
                                        │  (integer-cent precision)  │
                                        └─────────────┬─────────────┘
                                                      │
                                        ┌─────────────▼─────────────┐
                                        │   View Net Balances        │
                                        │   (who owes whom)          │
                                        └─────────────┬─────────────┘
                                                      │
                                        ┌─────────────▼─────────────┐
                                        │   Record Settlements       │
                                        │   (validated, atomic)      │
                                        └─────────────┬─────────────┘
                                                      │
                                        ┌─────────────▼─────────────┐
                                        │   Updated Balances         │
                                        │   Dashboard & Charts       │
                                        └───────────────────────────┘
```

---

## 8. User Roles

| Role | Scope | Key Permissions |
|---|---|---|
| **Guest** | System | View landing page, register, log in |
| **Registered User** | System | Create groups, view own dashboard, manage profile |
| **Group Admin** | Per-group | Manage members, edit/delete group, all member permissions |
| **Group Member** | Per-group | View expenses, add expenses, view balances, record settlements |

---

## 9. Development Phases

| Phase | Title | Key Deliverables |
|---|---|---|
| 1 | Requirements and Planning | REQUIREMENTS.md, PROPOSAL.md |
| 2 | Database and ERD | ERD diagram, SQL schema, sample data |
| 3 | UI/UX Design | Responsive layouts, Tailwind component patterns |
| 4 | Project Foundation | Folder structure, config, DB class, router |
| 5 | Authentication | Signup, login, logout, sessions, profile, CSRF |
| 6 | Groups and Members | Group CRUD, member management, permissions |
| 7 | Expenses and Splitting | Expense creation, equal splitting, share storage |
| 8 | Balances and Settlements | Balance calculation, settlement recording |
| 9 | Advanced Features | Dashboard, Chart.js, CSV export |
| 10 | Testing and Security | Functional tests, permission tests, mobile QA |
| 11 | Documentation and GitHub | Final docs, code walkthrough, polished README |

---

## 10. Security Measures

| Measure | Implementation |
|---|---|
| SQL Injection Prevention | PDO prepared statements for every query |
| XSS Prevention | `htmlspecialchars()` on all user-generated output |
| CSRF Protection | Per-session tokens validated on all POST/PUT/DELETE requests |
| Password Security | `password_hash()` with bcrypt; `password_verify()` for login |
| Session Security | `httponly`, `samesite=Strict` flags; `session_regenerate_id()` on login |
| Authorization | Server-side group membership and role checks on every protected endpoint |
| Error Handling | Generic user-facing messages; detailed server-side logging |
| Input Validation | Dual-layer: JavaScript (UX) + PHP (enforcement) |

---

## 11. Deliverables

| Deliverable | Description |
|---|---|
| Working application | Fully functional SplitMate deployed on XAMPP |
| Source code on GitHub | 30+ meaningful commits with conventional commit messages |
| README.md | Project overview, setup instructions, and screenshots |
| AI_LOG.md | Log of AI-assisted features with prompts, outputs, and modifications |
| docs/PROPOSAL.md | This document |
| docs/REQUIREMENTS.md | Detailed requirements specification |
| docs/TECHNICAL_DOCUMENTATION.md | Architecture, database design, and API documentation |
| docs/USER_GUIDE.md | End-user guide with screenshots |
| docs/CODE_WALKTHROUGH.md | Key code explanations for the examiner |

---

## 12. Constraints and Assumptions

### Constraints
- The project must run on XAMPP (Apache + MySQL + PHP) without additional server software.
- No external PHP frameworks (e.g., Laravel, Symfony) are permitted.
- No JavaScript frameworks (e.g., React, Vue) are permitted.
- The developer must implement at least one feature independently without AI assistance.

### Assumptions
- Users have access to a modern web browser (Chrome, Firefox, Safari, or Edge).
- All expenses are in a single currency.
- Group sizes are small (2–15 members).
- The application runs in a local development environment (not deployed to production hosting).

---

## 13. Success Criteria

The project is successful when:

1. ✅ A user can register, log in, and log out securely.
2. ✅ A user can create a group and add registered users as members.
3. ✅ A group member can record an expense and the system splits it equally.
4. ✅ The system correctly calculates net balances including rounding remainder distribution.
5. ✅ A member can record a settlement and the balance updates correctly.
6. ✅ All authorization rules are enforced on the server (not just in the UI).
7. ✅ The application is responsive on mobile and desktop.
8. ✅ At least 30 meaningful commits are present on GitHub.
9. ✅ Documentation is complete and accurate.
10. ✅ At least one feature was implemented independently by the developer.
