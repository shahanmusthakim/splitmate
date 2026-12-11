# SplitMate — Authentication & Google OAuth 2.0 Guide

SplitMate supports **Email/Password** authentication alongside **Google OAuth 2.0 (Authorization Code Flow)** using `google/apiclient`.

---

## 1. Architecture Overview

| Component | Purpose |
|---|---|
| [AuthController.php](file:///c:/xampp/htdocs/SplitMate/app/Controllers/AuthController.php) | Email/Password signup, login, logout |
| [GoogleAuthController.php](file:///c:/xampp/htdocs/SplitMate/app/Controllers/GoogleAuthController.php) | `GET /auth/google`, `GET /auth/google/callback`, `POST /profile/google/connect`, `POST /profile/google/disconnect` |
| [AuthService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/AuthService.php) | Registration, bcrypt login, profile updates, password change & initial password set for OAuth users |
| [GoogleOAuthService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/GoogleOAuthService.php) | One-time OAuth `state` CSRF validation, ID token verification orchestration, conflict checks, linking/unlinking |
| [GoogleApiClientAdapter.php](file:///c:/xampp/htdocs/SplitMate/app/Services/GoogleApiClientAdapter.php) | `google/apiclient` (`Google\Client`) wrapper (`openid`, `email`, `profile`; `verifyIdToken()`) |
| [OAuthAccount.php](file:///c:/xampp/htdocs/SplitMate/app/Models/OAuthAccount.php) | PDO model for `oauth_accounts` (`UNIQUE(provider, provider_user_id)`, `UNIQUE(user_id, provider)`) |

---

## 2. Account Linking & Role Preservation Rules

1. **New Google User:** If `email_verified === true`, no `oauth_accounts` link exists for `sub`, and no `users` row has that email, SplitMate creates a `users` record (`password_hash = NULL`) and `oauth_accounts` record inside a database transaction, then logs the user in.
2. **Existing Linked Google User:** Matched strictly by immutable `(provider='google', provider_user_id=sub)` — never by email alone.
3. **Existing Email/Password Account Conflict:** If a `users` row already uses that email without a Google link, SplitMate **does not silently merge** accounts. The user is prompted to log in with Email/Password and connect Google from **Profile**.
4. **Profile Connect / Disconnect:**
   - Authenticated users can link or unlink Google via CSRF-protected `POST` forms on `/profile`.
   - One Google identity (`sub`) cannot be linked to multiple SplitMate accounts (`uk_oauth_provider_user`).
   - Users without a local password (`password_hash IS NULL`) cannot disconnect Google until they set a local password on `/profile`.
5. **Role Preservation:** New Google users receive no Group Admin privileges. Existing Admin and Member roles in `group_members` and all financial records remain intact.

---

## 3. Google Cloud Console Setup

1. Open **Google Cloud Console** → **APIs & Services** → **OAuth consent screen**.
   - Select **External** (or Internal), set App Name to **SplitMate**, and add scopes: `openid`, `.../auth/userinfo.email`, `.../auth/userinfo.profile`.
   - While in **Testing** mode, add your test Gmail accounts under **Test users**.
2. Open **Credentials** → **Create Credentials** → **OAuth client ID** → **Web application**.
3. Configure **Authorized JavaScript origins** and **Authorized redirect URIs** to match your environment **exactly**:
   - **Local PHP CLI server (`php -S 127.0.0.1:8000 -t public`):**
     - Origin: `http://127.0.0.1:8000`
     - Redirect URI: `http://127.0.0.1:8000/auth/google/callback`
   - **Local XAMPP Apache (subfolder):**
     - Origin: `http://localhost`
     - Redirect URI: `http://localhost/SplitMate/public/auth/google/callback`
   - **Production (e.g., Vercel):**
     - Origin: `https://your-domain.vercel.app`
     - Redirect URI: `https://your-domain.vercel.app/auth/google/callback`
4. Add credentials to `.env` (never commit `.env`):

```dotenv
SESSION_SAMESITE=Lax
GOOGLE_CLIENT_ID=your-client-id.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=your-client-secret
GOOGLE_REDIRECT_URI=http://127.0.0.1:8000/auth/google/callback
```

> **Note on `SESSION_SAMESITE=Lax`:** `Lax` blocks cross-site `POST` CSRF requests while allowing top-level `GET` redirects from `accounts.google.com` to retain the session cookie needed for OAuth `state` verification and authenticated Profile linking.

---

## 4. Security Controls Summary

- OAuth `state` generated with `random_bytes(32)`, stored with 10-minute TTL and mode (`auth` vs `link` + `user_id`), verified with `hash_equals()`, and consumed once.
- Google ID token signature (`RS256` JWKS), `aud`, `iss`, and `exp` verified via `Google\Client::verifyIdToken()`.
- Google access tokens and refresh tokens are **never** stored in the database or session.
- `Auth::login()` regenerates the PHP session ID and rotates the CSRF token.
- [Logger.php](file:///c:/xampp/htdocs/SplitMate/app/Core/Logger.php) redacts `client_secret`, `id_token`, `access_token`, `refresh_token`, `code`, and `state`.
