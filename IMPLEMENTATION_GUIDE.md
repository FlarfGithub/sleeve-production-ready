# Sleeve - Ghid Complet de Implementare

> Historical notes. Do not run the old setup, database reset or API examples below. See the [current feature and integration guide](docs/integrations.md) and [setup](QUICK_START.md).

## 📋 Sumar Executiv

Acest document descrie implementarea completă a platformei Sleeve, integrând:
- ✅ Backend Laravel existent cu Jackpot Engine
- ✅ Frontend Vue.js cu design modern
- ✅ Sistem de autentificare complet (email verification, 2FA, CAPTCHA)
- ✅ Landing pages animate 3D
- ✅ Securitate la standarde enterprise

## 🏗️ Arhitectura Sistemului

### Backend Stack
- **Framework**: Laravel 13.17 (PHP 8.3+)
- **Database**: PostgreSQL 17 / SQLite (dev)
- **Queue**: Redis + Laravel Queue
- **Storage**: MinIO (S3-compatible)
- **Authentication**: Laravel Sanctum + 2FA
- **Email**: Laravel Mail + Queue

### Frontend Stack
- **Framework**: Vue 3.5+ (Composition API)
- **Build**: Vite 8.4+
- **Styling**: Tailwind CSS 4.3+
- **Icons**: Lucide Vue
- **3D Graphics**: Three.js (pentru landing animations)
- **Audio**: WaveSurfer.js

## 🔐 Sistemul de Autentificare - Implementare Completă

### 1. Database Migrations

**Fișier**: `2026_12_12_000002_add_email_verification_and_security.php`

Tabele create:
- `email_verification_tokens` - Token-uri pentru verificare email
- `two_factor_secrets` - Secret-uri TOTP pentru 2FA
- `login_attempts` - Tracking încercări de login (security)
- `active_sessions` - Sesiuni active utilizatori
- `oauth_connections` - Pentru viitor (Google, Spotify, Apple login)

Câmpuri adăugate la `users`:
- `email_verified` (boolean)
- `two_factor_enabled` (boolean)
- `password_changed_at` (timestamp)
- `account_locked` (boolean)
- `locked_until` (timestamp)
- `locale`, `timezone`
- `last_login_at`, `last_login_ip`

### 2. Backend Controllers

#### AuthController (`app/Http/Controllers/Auth/AuthController.php`)

**Endpoints principale:**

```php
POST /api/auth/register
- Rate limit: 3 încercări / 60 minute per IP
- Validare: nume (regex Unicode), email unic, parolă (12+ chars, mixed case, numbers, symbols)
- CAPTCHA: hCaptcha verification
- Generează token verificare email (64 chars random, expires 24h)
- Trimite email prin queue

POST /api/auth/login
- Rate limit: 5 încercări / 1 minut per email, 10 / minut per IP
- Verifică: credentials, cont blocat, email verificat
- 2FA flow: returnează temp_token dacă activat
- Logging: toate încercările (succes + fail) în `login_attempts`
- Returnează: Sanctum token

POST /api/auth/verify-2fa
- Validare: temp_token (cache 10 min) + cod TOTP 6 cifre
- Google2FA library pentru verificare
- Clear temp session după succes

POST /api/auth/verify-email
- Token unique de 64 caractere
- Expiră după 24h
- Update user: email_verified = true

POST /api/auth/resend-verification
- Rate limit: 3 / 60 minute per email
- Nu dezvăluie dacă user-ul există (security)

GET /api/auth/me (protejat)
- Returnează date utilizator autentificat

POST /api/auth/logout (protejat)
- Revocă token-ul Sanctum curent
```

**Securitate:**
- Password hashing: bcrypt (Laravel default)
- Rate limiting: Laravel RateLimiter
- CAPTCHA: hCaptcha integration
- Login attempts tracking
- IP-based blocking (10 failed per IP)
- Account locking după 5 încercări failed

### 3. Models

**User.php** (existent, actualizat):
```php
- Fillable: name, email, password
- Hidden: password, remember_token
- Casts: email_verified_at => datetime, password => hashed
- Relations: emailVerificationTokens(), loginAttempts(), activeSessions()
```

**LoginAttempt.php** (NOU):
```php
- Tracking: email, ip, user_agent, successful, failure_reason, attempted_at
- Scopes: recent(15 min), failedAttempts(), forEmail(), forIp()
```

**EmailVerificationToken.php** (NOU):
```php
- Fields: user_id, token (64 chars), expires_at, verified_at
- Methods: isExpired(), isVerified()
```

### 4. Mail

**EmailVerificationMail.php**:
```php
- Mailable queued
- Template: emails.verify-email (Blade)
- Link: {frontend_url}/verify-email?token={token}
- Expiry: 24 ore
```

### 5. Routes

**api.php** - Adaugă la fișierul existent:

```php
// Public auth routes
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:3,60');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1');
    Route::post('/verify-2fa', [AuthController::class, 'verify2FA'])
        ->middleware('throttle:5,1');
    Route::post('/verify-email', [AuthController::class, 'verifyEmail'])
        ->middleware('throttle:10,1');
    Route::post('/resend-verification', [AuthController::class, 'resendVerification'])
        ->middleware('throttle:3,60');
});

// Protected auth routes
Route::prefix('auth')->middleware(['auth:sanctum', 'verified'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
});
```

## 🎨 Frontend - Componente Vue 3

### 1. Landing Page (`Landing.vue`)

**Features:**
- Hero section cu parallax scrolling
- 3D animated background (canvas-based)
- Floating cards animație
- Features grid cu hover effects
- Testimonials section
- CTA section cu gradient
- Video modal pentru demo
- Responsive design

**Animații:**
```javascript
- Scroll-based transforms pentru floating cards
- Canvas 3D background (Three.js sau custom)
- Smooth transitions pe hover
- Gradient text animations
```

**Secțiuni:**
1. Hero: title + subtitle + CTA + stats
2. Features: 3 card-uri principale (Studio, Jackpot AI, Analytics)
3. How It Works: 4 steps cu connectors
4. Social Proof: 3 testimoniale
5. Final CTA: call to action principal

### 2. LoginForm.vue

**Features:**
- Email + password inputs cu validare
- Show/hide password toggle
- Remember me checkbox
- 2FA flow separat (6-digit code input)
- CAPTCHA integration (hCaptcha)
- Error handling granular
- Loading states
- Link către forgot password

**UX:**
- Real-time validation feedback
- Icon indicators (eye, lock, mail)
- Smooth transitions
- Accessible (aria labels, keyboard nav)

### 3. RegisterForm.vue

**Features:**
- Full name + email + password + confirm
- Real-time password strength indicator (5 levels)
- Password requirements checklist (live updates)
- Email validation indicator
- Terms & conditions checkbox
- CAPTCHA integration
- Loading states
- Switch to login link

**Password Strength:**
```javascript
Score 0-4 based on:
- Length >= 12 chars
- Mixed case (a-z + A-Z)
- Numbers (0-9)
- Special characters
Visual: progress bar + color + label
Colors: red → orange → yellow → green
```

### 4. Design Language

**Colors:**
```css
Primary: #fc5024 (Orange/Red)
Secondary: #ffd60a (Yellow)
Success: #10b981 (Green)
Error: #ef4444 (Red)
Background: #0a0a0a → #1a1a1a (Gradient dark)
Text: #ffffff (opacity variants)
```

**Typography:**
```css
Font: Manrope Variable (from @fontsource-variable)
Sizes: 0.75rem → 5rem (clamp responsive)
Weights: 400 (regular), 600 (semibold), 700 (bold), 800 (extrabold)
```

**Spacing:**
```css
Grid gaps: 1rem, 2rem, 4rem
Padding: 1rem → 8rem (sections)
Border radius: 12px (inputs), 16px (cards), 20px (sections)
```

**Effects:**
```css
Backdrop blur: 20px
Box shadows: 0 8px 24px rgba(252, 80, 36, 0.4)
Transitions: 0.2s → 0.3s ease
Hover transforms: translateY(-2px to -4px)
```

## 🔗 Integrare Frontend ↔ Backend

### 1. API Client

**Fișier**: `frontend/src/api/client.ts`

```typescript
class ApiClient {
  private baseUrl = '/api';
  private token: string | null = null;

  setToken(token: string) {
    this.token = token;
    localStorage.setItem('auth_token', token);
  }

  async request(endpoint: string, options?: RequestInit) {
    const headers = {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      ...(this.token && { 'Authorization': `Bearer ${this.token}` }),
      ...options?.headers,
    };

    const response = await fetch(`${this.baseUrl}${endpoint}`, {
      ...options,
      headers,
    });

    if (response.status === 401) {
      this.token = null;
      localStorage.removeItem('auth_token');
      window.location.href = '/login';
    }

    const data = await response.json();
    if (!response.ok) throw new Error(data.message);
    return data;
  }

  // Auth methods
  async register(data: RegisterData) {
    return this.request('/auth/register', {
      method: 'POST',
      body: JSON.stringify(data),
    });
  }

  async login(data: LoginData) {
    const response = await this.request('/auth/login', {
      method: 'POST',
      body: JSON.stringify(data),
    });
    if (response.token) this.setToken(response.token);
    return response;
  }

  async logout() {
    await this.request('/auth/logout', { method: 'POST' });
    this.token = null;
    localStorage.removeItem('auth_token');
  }

  async me() {
    return this.request('/auth/me');
  }
}

export const api = new ApiClient();
```

### 2. Auth Store (Pinia sau Composable)

**Fișier**: `frontend/src/composables/useAuth.ts`

```typescript
import { ref, computed } from 'vue';

const user = ref<User | null>(null);
const token = ref<string | null>(localStorage.getItem('auth_token'));

export function useAuth() {
  const isAuthenticated = computed(() => !!user.value && !!token.value);

  async function checkAuth() {
    if (!token.value) return false;
    
    try {
      const response = await api.me();
      user.value = response.user;
      return true;
    } catch {
      user.value = null;
      token.value = null;
      return false;
    }
  }

  async function login(credentials: LoginData) {
    const response = await api.login(credentials);
    user.value = response.user;
    token.value = response.token;
  }

  async function logout() {
    await api.logout();
    user.value = null;
    token.value = null;
  }

  return {
    user,
    isAuthenticated,
    checkAuth,
    login,
    logout,
  };
}
```

### 3. Protected Routes

**Fișier**: `frontend/src/router.ts` (dacă folosești Vue Router)

```typescript
router.beforeEach(async (to, from, next) => {
  const { checkAuth, isAuthenticated } = useAuth();
  
  if (to.meta.requiresAuth && !isAuthenticated.value) {
    await checkAuth();
    
    if (!isAuthenticated.value) {
      return next({ name: 'login', query: { redirect: to.fullPath } });
    }
  }
  
  next();
});
```

## 📧 Email Templates

### Verificare Email

**Fișier**: `backend/resources/views/emails/verify-email.blade.php`

```blade
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background-color: #f5f5f5;
            margin: 0;
            padding: 0;
        }
        .container {
            max-width: 600px;
            margin: 40px auto;
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .header {
            background: linear-gradient(135deg, #fc5024 0%, #ffd60a 100%);
            padding: 40px;
            text-align: center;
        }
        .header h1 {
            margin: 0;
            color: white;
            font-size: 32px;
            font-weight: 700;
        }
        .content {
            padding: 40px;
        }
        .button {
            display: inline-block;
            padding: 16px 32px;
            background: #fc5024;
            color: white;
            text-decoration: none;
            border-radius: 12px;
            font-weight: 600;
            margin: 20px 0;
        }
        .footer {
            padding: 20px 40px;
            background: #f9f9f9;
            text-align: center;
            color: #666;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>✨ Sleeve</h1>
        </div>
        <div class="content">
            <h2>Bun venit, {{ $user->name }}!</h2>
            <p>Mulțumim că te-ai alăturat platformei Sleeve. Pentru a-ți activa contul, te rugăm să verifici adresa de email.</p>
            
            <a href="{{ $verificationUrl }}" class="button">
                Verifică Email
            </a>
            
            <p style="color: #666; font-size: 14px;">
                Acest link expiră la {{ $expiresAt }}.
            </p>
            
            <p style="color: #666; font-size: 14px;">
                Dacă nu ai creat acest cont, poți ignora acest email.
            </p>
        </div>
        <div class="footer">
            <p>© {{ date('Y') }} Sleeve. Toate drepturile rezervate.</p>
        </div>
    </div>
</body>
</html>
```

## 🔒 Securitate - Best Practices Implementate

### 1. Authentication Security

✅ **Password Requirements:**
- Minim 12 caractere
- Mixed case (lowercase + uppercase)
- Cel puțin o cifră
- Cel puțin un simbol special
- Verificare pwned passwords (Laravel's uncompromised rule)

✅ **Rate Limiting:**
- Register: 3 încercări / 60 min per IP
- Login: 5 încercări / minut per email, 10 / minut per IP
- Email verification: 10 / minut
- Resend verification: 3 / 60 min

✅ **CAPTCHA:**
- hCaptcha integration pe register + login
- Protecție împotriva bot-urilor
- Fallback pentru development (dev-token)

✅ **Session Management:**
- Sanctum tokens cu expirare
- Active sessions tracking
- Revoke all sessions capability

✅ **Account Protection:**
- Email verification obligatorie
- Account locking după 5 failed attempts
- Temporary lock (exponential backoff)
- Login attempts logging (IP, user agent, timestamp)

### 2. Database Security

✅ **SQL Injection Prevention:**
- Laravel Eloquent ORM (parameterized queries)
- Query builder cu bindings
- Never raw SQL cu user input

✅ **Data Protection:**
- Passwords: bcrypt hashing
- 2FA secrets: encryption (Laravel encrypt())
- Sensitive data: encrypted at rest

✅ **Indexes:**
- Performance: composite indexes pe frequently queried columns
- Security: prevent timing attacks prin consistent query times

### 3. API Security

✅ **Headers:**
```php
// CORS configuration
'allowed_origins' => [env('FRONTEND_URL')],
'allowed_methods' => ['GET', 'POST', 'PUT', 'DELETE'],
'allowed_headers' => ['Content-Type', 'Authorization', 'Accept'],
'exposed_headers' => [],
'max_age' => 0,
'supports_credentials' => true,
```

✅ **CSRF Protection:**
- Sanctum: cookie-based pentru SPA
- Double submit cookie pattern
- SameSite=Strict cookies

✅ **XSS Prevention:**
- Vue automatic escaping
- CSP headers (Content Security Policy)
- No innerHTML usage, doar textContent

✅ **Input Validation:**
- Server-side validation (Laravel Request)
- Client-side validation (Vue + native)
- Sanitization (strip tags, trim)

### 4. Infrastructure Security

✅ **HTTPS:**
- TLS 1.3 only în production
- HSTS headers
- Secure cookies (HttpOnly, Secure, SameSite)

✅ **Environment:**
- .env fișiere nu sunt în git
- Secrets în environment variables
- Different keys per environment

✅ **Logging:**
- Login attempts (success + failures)
- Security events (account locks, password changes)
- API requests cu rate limiting
- Error logs (fără sensitive data)

## 📦 Deployment Checklist

### Backend Setup

```bash
# 1. Clone repository
git clone <repo-url>
cd sleeve/backend

# 2. Install dependencies
composer install --no-dev --optimize-autoloader

# 3. Environment setup
cp .env.example .env
php artisan key:generate

# 4. Configure .env
# - Database (PostgreSQL)
# - Redis (queue + cache)
# - MinIO / S3 (storage)
# - Mail (SMTP)
# - hCaptcha keys
# - Frontend URL (CORS)

# 5. Database migration
php artisan migrate --force

# 6. Storage link
php artisan storage:link

# 7. Queue worker (supervisor)
php artisan queue:work --tries=3 --timeout=300

# 8. Schedule (cron)
* * * * * cd /path-to-project && php artisan schedule:run >> /dev/null 2>&1

# 9. Optimize
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### Frontend Setup

```bash
# 1. Navigate to frontend
cd sleeve/frontend

# 2. Install dependencies
pnpm install

# 3. Environment setup
# Create .env.production
VITE_API_URL=https://api.sleeve.ro
VITE_HCAPTCHA_SITEKEY=your-sitekey

# 4. Build for production
pnpm build

# 5. Deploy to CDN or static hosting
# Output: dist/
```

### Production Requirements

**Server:**
- Ubuntu 22.04 LTS / 24.04 LTS
- PHP 8.3-FPM
- Nginx 1.24+
- PostgreSQL 17
- Redis 7.2+
- Supervisor (queue workers)

**Services:**
- MinIO / AWS S3 (media storage)
- SMTP (email sending)
- hCaptcha account

**Monitoring:**
- Laravel Telescope (dev/staging only!)
- Laravel Horizon (queue monitoring)
- Error tracking (Sentry, Bugsnag)
- Uptime monitoring

## 🧪 Testing

### Backend Tests

```bash
# Unit tests
php artisan test --testsuite=Unit

# Feature tests
php artisan test --testsuite=Feature

# Auth tests specifically
php artisan test --filter=Auth
```

**Test Coverage:**
- Registration flow (success, validation, rate limiting)
- Login flow (success, failures, 2FA, rate limiting)
- Email verification (valid token, expired, invalid)
- Password reset
- 2FA enable/disable
- Session management

### Frontend Tests

```bash
# Component tests
pnpm test

# E2E tests (Playwright / Cypress)
pnpm test:e2e
```

**Test Scenarios:**
- User registration happy path
- Login with wrong credentials
- 2FA flow
- Form validation
- API error handling
- Responsive design

## 📊 Analytics & Monitoring

### Events to Track

**Authentication:**
- Registration attempts (success/failure reasons)
- Email verification rate
- Login attempts
- 2FA adoption rate
- Password reset requests

**User Behavior:**
- Page views
- Feature usage (Studio, Jackpot, Tickets)
- Conversion funnel (visit → register → verify → first release)
- Session duration

**Performance:**
- API response times
- Page load times
- Queue job processing times
- Database query performance

### Tools

- **Laravel Telescope**: Dev/staging debugging
- **Laravel Horizon**: Queue monitoring dashboard
- **Google Analytics 4**: User behavior
- **Sentry**: Error tracking
- **New Relic / DataDog**: APM

## 🚀 Roadmap - Next Features

### Phase 1: MVP ✅ (Current)
- ✅ Authentication system
- ✅ Email verification
- ✅ 2FA support
- ✅ Landing page
- ✅ Existing Jackpot features

### Phase 2: Enhanced UX (Q1 2027)
- [ ] OAuth login (Google, Spotify, Apple)
- [ ] Progressive Web App (PWA)
- [ ] Dark/Light theme toggle
- [ ] Multi-language (EN, RO)
- [ ] Onboarding flow

### Phase 3: Advanced Features (Q2 2027)
- [ ] Team collaboration
- [ ] Advanced analytics dashboard
- [ ] A/B testing platform
- [ ] Custom branding
- [ ] API for third-party integrations

### Phase 4: Scale (Q3 2027)
- [ ] Microservices architecture
- [ ] CDN integration
- [ ] Multi-region deployment
- [ ] Enterprise features
- [ ] White-label solution

## 📞 Support & Documentation

### Developer Resources

- **API Documentation**: `/docs/api` (Swagger/OpenAPI)
- **Component Library**: `/docs/components` (Storybook)
- **Architecture Diagrams**: `/docs/architecture`
- **Security Policy**: `/docs/security`

### Contact

- **Email**: dev@sleeve.ro
- **GitHub Issues**: https://github.com/sleeve/sleeve/issues
- **Discord**: https://discord.gg/sleeve

---

**Versiune document**: 1.0.0  
**Data**: 2026-12-13  
**Autor**: Claude (AI Assistant)  
**Status**: Ready for Implementation ✨
