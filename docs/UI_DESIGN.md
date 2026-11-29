# SplitMate — UI/UX Design Plan

**Phase:** 3 — UI/UX Design
**Version:** 1.0 (plan, pending approval)
**Date:** 2026-11-29

---

## 1. Design Direction

| Principle | What it means in SplitMate |
|---|---|
| **Money first** | Amounts are the most prominent element on every financial screen. Large, tabular figures; labels second. |
| **Calm fintech** | White and slate surfaces, one brand color (indigo), green/red reserved strictly for money direction. |
| **Never color alone** | Every balance has a text label ("owes you" / "you owe") and a sign, so it reads correctly for color-blind users. |
| **Minimal motion** | Only hover/focus transitions (150 ms) and skeleton pulses. All disabled under `prefers-reduced-motion`. |
| **No decoration** | No gradients, illustrations limited to simple line icons in empty states. |
| **Consistent rhythm** | 4 px spacing grid; cards use the same padding, radius, and border everywhere. |

---

## 2. Design System

### 2.1 Color Palette (Tailwind defaults, contrast checked on white `#FFFFFF`)

| Role | Token | Hex | Contrast | Usage |
|---|---|---|---|---|
| Brand / primary | `indigo-600` | #4F46E5 | 6.3 : 1 ✅ | Primary buttons, active nav, links |
| Primary hover | `indigo-700` | #4338CA | 7.9 : 1 ✅ | Button hover |
| Primary tint | `indigo-50` | #EEF2FF | — | Active nav background, selected rows |
| Text — strong | `slate-900` | #0F172A | 17.9 : 1 ✅ | Headings, amounts |
| Text — body | `slate-700` | #334155 | 10.4 : 1 ✅ | Body text |
| Text — muted | `slate-500` | #64748B | 4.8 : 1 ✅ | Secondary labels, dates |
| Placeholder only | `slate-400` | #94A3B8 | 2.6 : 1 ⚠️ | Input placeholders / decorative icons only — never real text |
| Border | `slate-200` | #E2E8F0 | — | Card and table borders |
| App background | `slate-50` | #F8FAFC | — | Page background behind cards |
| **Owed to you** | `emerald-700` | #047857 | 5.5 : 1 ✅ | Positive balances (text) |
| Owed tint | `emerald-50` | #ECFDF5 | — | Positive badge background |
| **You owe** | `rose-700` | #BE123C | 6.3 : 1 ✅ | Negative balances, destructive actions |
| You-owe tint | `rose-50` | #FFF1F2 | — | Negative badge / error background |
| Warning | `amber-700` on `amber-50` | #B45309 | 5.0 : 1 ✅ | Pending status, warnings |
| Info | `sky-700` on `sky-50` | #0369A1 | 5.9 : 1 ✅ | Informational banners |

> `emerald-600` (3.8 : 1) is **not** used for text because it fails WCAG AA for normal-size text; `emerald-700` is used instead.

### 2.2 Typography

- **Font:** Inter (Google Fonts), fallback `ui-sans-serif, system-ui, sans-serif`.
- **All monetary figures** use `tabular-nums` so digits align in columns.

| Style | Tailwind classes | Use |
|---|---|---|
| Display | `text-4xl md:text-5xl font-semibold tracking-tight` | Landing hero only |
| H1 / page title | `text-2xl font-semibold tracking-tight text-slate-900` | Page headers |
| H2 / section | `text-lg font-semibold text-slate-900` | Card titles |
| H3 / sub-section | `text-base font-medium text-slate-900` | List group headers |
| Stat figure | `text-2xl md:text-3xl font-semibold tabular-nums` | Dashboard stat cards |
| Body | `text-sm text-slate-700` | Default app text (14 px) |
| Small / meta | `text-xs text-slate-500` | Dates, helper text |
| Overline | `text-xs font-medium uppercase tracking-wide text-slate-500` | Stat card labels, table headers |

### 2.3 Spacing, Radius, Elevation

- Page padding: `px-4 sm:px-6 lg:px-8`, max content width `max-w-6xl`.
- Card: `rounded-xl border border-slate-200 bg-white p-5 sm:p-6` (no heavy shadows; `shadow-sm` max).
- Vertical gaps between sections: `space-y-6`; inside cards `space-y-4`.
- Radius: `rounded-lg` (inputs, buttons), `rounded-xl` (cards, modals), `rounded-full` (badges, avatars).

### 2.4 Buttons

| Variant | Classes (summary) | Use |
|---|---|---|
| Primary | `bg-indigo-600 text-white hover:bg-indigo-700` | Main action per screen (one only) |
| Secondary | `bg-white border border-slate-300 text-slate-700 hover:bg-slate-50` | Cancel, secondary actions |
| Ghost | `text-slate-600 hover:bg-slate-100` | Icon buttons, table actions |
| Danger | `bg-rose-600 text-white hover:bg-rose-700` | Delete group, remove member (always behind confirmation) |
| Link | `text-indigo-600 hover:underline` | Inline navigation |

- Sizes: `sm` (h-8), `md` (h-10, default), `lg` (h-11, landing/auth). Mobile tap targets ≥ 44 px.
- States: `focus-visible:ring-2 ring-indigo-500 ring-offset-2`, `disabled:opacity-50 disabled:cursor-not-allowed`.
- **Loading:** label replaced by spinner + "Saving…", button disabled, `aria-busy="true"` — prevents double submission of expenses/settlements.

### 2.5 Form Inputs

- Label always visible above the field (`text-sm font-medium text-slate-700`) — never placeholder-only.
- Input: `h-10 rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500`.
- Helper text below in `text-xs text-slate-500`.
- **Error state:** `border-rose-500`, message in `text-xs text-rose-700` with an icon, `aria-invalid="true"`, `aria-describedby` → message id.
- **Money input:** currency prefix ("$") inside the field, `inputmode="decimal"`, right-aligned tabular digits, blocks more than 2 decimals.
- **Participant picker:** checkbox list with avatar + name, "Select all" toggle, live count.
- Required fields marked with `*` and `aria-required`.

### 2.6 Cards

| Card | Contents |
|---|---|
| **Stat card** | Overline label, large figure, small context line ("across 2 groups"). Colored left accent only for owe/owed cards. |
| **Group card** | Group name, member avatars (max 4 + "+N"), your net balance in the group with label. Whole card is a link. |
| **Balance row card** | Avatar, name, "owes you $20.88" / "you owe $6.03", optional "Settle" button. |
| **Section card** | Title + optional action in header, content, optional "View all" footer link. |

### 2.7 Tables

- Desktop (`md+`): semantic `<table>` with `<th scope="col">`, overline header style, `divide-y divide-slate-200`, row hover `bg-slate-50`, amounts right-aligned.
- Mobile (`< md`): same data rendered as **stacked list items** (description + amount on line 1, payer/date on line 2). No horizontal scrolling for primary data.
- Columns for expenses: Date · Description · Paid by · Split between · Amount · Your share.

### 2.8 Badges

`inline-flex rounded-full px-2 py-0.5 text-xs font-medium`

| Badge | Colors |
|---|---|
| Admin | `bg-indigo-50 text-indigo-700` |
| Member | `bg-slate-100 text-slate-700` |
| Inactive | `bg-slate-100 text-slate-500` (with "Inactive" text) |
| Confirmed | `bg-emerald-50 text-emerald-700` |
| Pending | `bg-amber-50 text-amber-700` |
| Settled up | `bg-slate-100 text-slate-600` |
| Owes you / You owe | emerald / rose tints |

### 2.9 Navigation

- **Desktop (`lg+`):** fixed left sidebar (w-64): logo, nav items (Dashboard, Groups, Settlements, Profile), "New group" button, user menu at bottom (name, email, Log out).
- **Tablet & mobile (`< lg`):** top bar (logo, page title, avatar menu) + **bottom tab bar** with 4 icons + labels. Active tab in indigo with `aria-current="page"`.
- Group pages show a **breadcrumb**: Groups / Apartment 4B.
- "Skip to main content" link as the first focusable element.

### 2.10 Modal Dialogs

- Centered panel `max-w-md rounded-xl bg-white p-6` over `bg-slate-900/50` backdrop; on mobile it becomes a bottom sheet (full width, rounded top).
- `role="dialog"`, `aria-modal="true"`, `aria-labelledby` → title.
- Focus moves into the modal, is trapped while open, and returns to the trigger on close. `Esc` and backdrop click close it (except while saving).
- Used for: **Record settlement**, **Add member**, **Confirm remove member**, **Confirm delete group**.

### 2.11 Loading, Empty and Error States

| State | Pattern |
|---|---|
| **Page/section loading** | Skeleton blocks (`bg-slate-200 animate-pulse motion-reduce:animate-none`) matching the final layout shape. |
| **Action loading** | Button spinner + disabled (see 2.4). |
| **Empty** | Centered line icon, one-sentence explanation, one primary action. E.g. "No expenses yet — Add the first expense". |
| **Field error** | Inline under field (see 2.5). |
| **Form error** | Rose banner at top of form summarizing the problem, focus moved to it. |
| **Request failed** | Toast (bottom-right desktop, top on mobile), `role="status"`/`aria-live="polite"`, auto-dismiss 5 s; errors stay until dismissed. |
| **Forbidden (403)** | Full card: "You don't have access to this group" + "Back to groups". |
| **Not found (404)** | Dedicated page (see §4.11). |

---

## 3. Information Architecture

```mermaid
flowchart LR
    L["Landing"] --> S["Signup"]
    L --> LG["Login"]
    S --> LG
    LG --> D["Dashboard"]
    D --> GL["Groups list"]
    D --> SH["Settlement history"]
    D --> P["Profile"]
    GL --> GC["Create group"]
    GC --> GD["Group details"]
    GL --> GD
    GD --> AE["Add expense"]
    GD --> SM["Settle modal"]
    GD --> AM["Add member modal"]
    AE --> GD
```

---

## 4. Page Layouts

> **Demo perspective:** prototypes are shown as **Bob Smith** (from `seed.sql`). Bob is a *member* of "Apartment 4B" and *admin* of "Weekend Trip", and he both owes and is owed money, so every state is visible.

### 4.1 Public Landing Page
- Top nav: logo · "Log in" (secondary) · "Sign up" (primary).
- Hero: headline "Split shared expenses without the awkward math", one-line subtext, two CTAs.
- Static product preview card (a mini balance list rendered in HTML, not an image).
- 3 feature blocks: Groups · Equal splits to the cent · Settle up.
- "How it works" 3 numbered steps.
- Footer: project name, university project note, GitHub link.

### 4.2 Signup / 4.3 Login
- Centered card `max-w-sm` on `slate-50`, logo above.
- Signup: Full name, Email, Password (show/hide toggle + live requirement checklist), Confirm password, "Create account".
- Login: Email, Password, "Log in"; generic error banner "Invalid email or password."
- Footer link to the other page. Client-side validation on blur and submit, matching REQUIREMENTS §8.

### 4.4 Dashboard

```
Desktop (lg+)
┌──────────┬────────────────────────────────────────────────────────┐
│ SplitMate│  Good evening, Bob                    [+ Add expense ▾] │
│          │                                                        │
│ ▣ Dash   │ ┌─────────┐ ┌─────────┐ ┌──────────┐ ┌──────────┐      │
│ ▢ Groups │ │ GROUPS  │ │YOU PAID │ │ YOU OWE  │ │OWED TO YOU│     │
│ ▢ Settle │ │   2     │ │ $150.40 │ │ $75.54   │ │ $20.88   │      │
│ ▢ Profile│ └─────────┘ └─────────┘ └──────────┘ └──────────┘      │
│          │ ┌───────────────────────────────┐ ┌──────────────────┐ │
│[New group│ │ Monthly spending (bar chart)  │ │ Your balances    │ │
│          │ │  Jun Jul Aug Sep Oct Nov      │ │ Alice  you owe … │ │
│          │ └───────────────────────────────┘ │ Diana  you owe … │ │
│          │ ┌───────────────────────────────┐ │ Charlie owes you │ │
│ Bob Smith│ │ Recent expenses (5)  View all │ └──────────────────┘ │
│ Log out  │ ├───────────────────────────────┤ ┌──────────────────┐ │
│          │ │ ...                           │ │Recent settlements│ │
└──────────┴─┴───────────────────────────────┴─┴──────────────────┴─┘

Mobile (< md): single column in this order —
stat cards (2×2 grid) → Your balances → Monthly chart → Recent expenses
→ Recent settlements → bottom tab bar
```

**Metric definitions** (so the backend in Phase 9 matches the UI exactly):

| Card | Definition | Bob's demo value |
|---|---|---|
| Total groups | Active memberships | 2 |
| Total amount paid | Sum of `expenses.amount` where you are `paid_by` | \$150.40 |
| Outstanding (you owe) | Sum of positive pairwise balances you owe, all groups | \$75.54 |
| Owed to you | Sum of positive pairwise balances others owe you, all groups | \$20.88 |
| Monthly spending | Sum of **your share** (`expense_splits.amount`) per month, last 6 months | Chart |

### 4.5 Groups List
- Header: "Groups" + "New group" (primary).
- Responsive grid of group cards: 1 col mobile, 2 col `md`, 3 col `xl`.
- Each card: name, member avatars, role badge, "You owe \$67.71" / "You are owed \$14.85" / "Settled up".
- Empty state: "You're not in any groups yet" + "Create your first group".

### 4.6 Create Group
- Single card form `max-w-lg`: Group name*, Description (textarea with live 0/500 counter), Currency (select, USD default — display only in MVP).
- Info note: "You'll be the admin. You can add members after creating the group."
- Actions: Cancel (secondary) · Create group (primary).

### 4.7 Group Details

```
Desktop (lg+)
Groups / Weekend Trip
┌───────────────────────────────────────────────────────────────────┐
│ Weekend Trip  [Admin]                [Settle up] [+ Add expense]  │
│ Beach trip expenses — gas, hotel, and food · 3 members · USD     │
└───────────────────────────────────────────────────────────────────┘
┌────────────────────────────────────────┐ ┌────────────────────────┐
│ Expenses     [Search…]                 │ │ Your balances          │
│ Date   Description  Paid by  Amt  Share│ │ Alice  you owe $61.67 ▸│
│ Nov 24 Dinner…      Diana   78.50 26.17│ │ Diana  you owe  $7.84 ▸│
│ Nov 23 Hotel…       Alice  240.00 80.00│ ├────────────────────────┤
│ Nov 23 Gas…         You     55.00 18.34│ │ Members      [+ Add]   │
└────────────────────────────────────────┘ │ Bob (you)   Admin      │
                                           │ Alice       Member  ✕  │
┌────────────────────────────────────────┐ │ Diana       Member  ✕  │
│ Settlements in this group              │ └────────────────────────┘
└────────────────────────────────────────┘

Mobile: header → action buttons (full width, side by side)
→ tabs [Expenses | Balances | Members | Settlements]
```

- **Admin-only UI** (Add member, remove ✕, Edit/Delete group in a "⋯" menu) is hidden for members. *The server will enforce this independently in Phase 6.*
- Each balance row you owe has a "Settle" shortcut that opens the modal pre-filled.

**Record settlement modal**
- Pay to: select listing **only members you owe**, each showing the outstanding amount.
- Amount: pre-filled with the full outstanding amount; helper "Max \$61.67". Client blocks 0, negatives, >2 decimals, and values above the max.
- Date: defaults to today.
- Summary line: "Bob pays Alice \$61.67 · remaining after: \$0.00".
- Buttons: Cancel · Record settlement (loading state).

### 4.8 Add Expense (full page, `?group=` context)
- Breadcrumb back to group.
- Fields: Description*, Amount* (money input), Date* (default today), Paid by* (select of active members, defaults to you), Split between* (checkbox list, all selected by default).
- **Live split preview** (right column on desktop, below on mobile): shows each participant's share using the integer-cent rule from DATABASE_DESIGN §7, e.g. \$100.00 / 3 → \$33.34, \$33.33, \$33.33, with a "Total \$100.00 ✓" check line.
- Actions: Cancel · Save expense.

### 4.9 Settlement History
- Header: "Settlements" + group filter select ("All groups", per group) + direction filter (All / Paid by me / Paid to me).
- Desktop table: Date · Group · From → To · Amount · Status. Mobile: stacked list.
- Rows involving you phrased as "You paid Alice" / "Charlie paid you".
- Empty state: "No settlements yet".

### 4.10 User Profile
- Card 1 — Profile: avatar initials, Full name (editable), Email (read-only in MVP), "Member since".
- Card 2 — Summary: groups count, total paid, settlements made.
- Save changes button with success toast. (Password change is out of MVP scope per REQUIREMENTS §10.2.)

### 4.11 404 Page
- Centered: "404" overline, "Page not found", short text, "Go to dashboard" (primary) and "Back to home" (link). Works without the app shell so it can be shown to guests too.

---

## 5. Responsive Breakpoints

| Breakpoint | Width | Layout behavior |
|---|---|---|
| Base (mobile) | < 640 px | Single column, bottom tab bar, stacked list instead of tables, modals as bottom sheets |
| `sm` | ≥ 640 px | Stat cards 2×2, wider forms |
| `md` | ≥ 768 px | Tables appear, group grid 2 columns |
| `lg` | ≥ 1024 px | Sidebar appears, bottom bar hidden, 2-column page layouts (main + aside) |
| `xl` | ≥ 1280 px | Group grid 3 columns, stat cards in one row |

Tested target widths: **360, 768, 1024, 1440 px**.

---

## 6. Accessibility Checklist

- WCAG AA contrast for all text (see §2.1).
- Every input has a `<label>`; errors linked with `aria-describedby`.
- Visible focus ring on all interactive elements (`focus-visible`).
- Modals: focus trap, `Esc` to close, focus returned to trigger.
- Toasts announced with `aria-live`.
- Money direction conveyed by text + sign, not color only.
- Semantic landmarks: `<header>`, `<nav>`, `<main>`, `<aside>`; tables with `scope`.
- `prefers-reduced-motion` respected.

---

## 7. Prototype Plan (after approval)

Static HTML + Tailwind + vanilla JS only. No PHP, no MySQL.

```
prototype/
├── index.html            Landing
├── signup.html
├── login.html
├── dashboard.html
├── groups.html
├── group-create.html
├── group.html            Group details (?id=1 or ?id=2)
├── expense-add.html      (?group=1)
├── settlements.html
├── profile.html
├── 404.html
├── components.html       Living style guide of the design system
└── assets/
    ├── css/app.css       Small custom rules (focus, reduced motion)
    └── js/
        ├── tailwind-config.js   Theme config (font, tokens)
        ├── mock-data.js         Data mirroring seed.sql (amounts in integer cents)
        ├── ui.js                Shared: app shell, money format, modal, toast, validation
        └── pages/*.js           One small script per page
```

- **Sample data** mirrors `database/seed.sql` so prototype numbers match the database. The monthly chart adds Jun–Oct values marked *prototype-only* because the seed only contains November.
- **Icons:** inline SVG (Heroicons, MIT licence) — no icon library dependency.
- **Chart:** Chart.js via CDN on the dashboard only.
- **Shared shell:** rendered by `ui.js` so the sidebar/tab bar is defined once; in Phase 4 it becomes a PHP layout partial.

### From prototype to application (Phase 4+)

The prototypes are a design artifact, not application code. In Phase 4 they are converted into the approved project structure:

| Prototype | Becomes |
|---|---|
| `prototype/*.html` page markup | `views/<feature>/*.php` templates |
| App shell rendered by `ui.js` | `views/layouts/app.php` |
| Repeated blocks (stat card, empty state, modal, flash) | `views/partials/*.php` |
| `404.html` | `views/errors/404.php` (plus 403 / 500) |
| `assets/css`, `assets/js` | `public/assets/css`, `public/assets/js` |
| `mock-data.js` | Removed — real data comes from PHP / JSON endpoints |

`prototype/` is kept until Phase 11, then either kept as a design reference or removed.

---

## 8. Approved Decisions

| Decision | Choice |
|---|---|
| Tailwind delivery | Play CDN for static prototypes (Phase 3); standalone Tailwind CLI build (no Node.js) from Phase 4 |
| Demo perspective | Bob Smith (`bob@example.com`) from `seed.sql` |
| Monthly chart data | Jun–Oct values are prototype-only mock data; November matches `seed.sql` |
| Font | Inter via Google Fonts, system font fallback |
| Icons | Inline SVG (Heroicons, MIT) |
| Prototype location | Top-level `prototype/` folder |

### Proposed Phase 3 commits

| # | Commit |
|---|---|
| 1 | `docs(ui): add UI/UX design plan and design system` |
| 2 | `style(ui): add design tokens, shared app shell and style guide` |
| 3 | `style(ui): add landing, signup and login prototypes` |
| 4 | `style(ui): add dashboard prototype with monthly spending chart` |
| 5 | `style(ui): add groups list and create group prototypes` |
| 6 | `style(ui): add group details prototype with settlement modal` |
| 7 | `style(ui): add expense form prototype with live split preview` |
| 8 | `style(ui): add settlement history, profile and 404 prototypes` |
