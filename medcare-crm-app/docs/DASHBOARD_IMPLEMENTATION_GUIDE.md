# AVAVA Studio OS — Dashboard Build Spec

**Stack:** React 19 · Vite 8 · TypeScript · plain CSS · PHP backend (JWT + Redis + RabbitMQ)
**Spec version:** 1.0 — 3 December 2026
**Audience:** an AI coding assistant (any model) or a developer. Follow it top to bottom.

---

## 0. READ THIS FIRST — rules for the AI model

You are building one screen ("Studio overview") of a SaaS dashboard plus the login page, the app shell, and the data layer that talks to a PHP backend. **Every file you need is written out in full in this document.** Your job is mostly to create the files exactly as shown, in the order shown, then run and verify.

Follow these rules strictly:

1. **Create every file exactly as written.** Do not "improve", shorten, rename, or reorder code. Do not leave out files.
2. **Do not install anything.** All packages are already installed by the developer (see §3). Never run `npm install`, `bun add`, `yarn add` or `pnpm add`. Never add a package that is not in the §3 table.
3. **Do not edit `src/styles/dashboard.css`.** It is supplied as a separate file and is the single source of truth for the look. Use only the class names it defines (they are listed in §9). No Tailwind, no CSS-in-JS, no inline `<style>` tags, no new CSS files.
4. **TypeScript rules (the Vite template enforces them):**
   - Type-only imports MUST use `import type { X }` or `import { type X }` (`verbatimModuleSyntax` is on).
   - No `enum`, no `namespace`, no constructor parameter properties (`erasableSyntaxOnly` is on).
   - No unused imports or variables (`noUnusedLocals` / `noUnusedParameters` are on).
   - Never use `any`.
5. **Library APIs you must use (these changed in 2025–2026; older examples on the internet are wrong):**
   - Routing package is **`react-router`** (v8). Do NOT use `react-router-dom`. `RouterProvider` is imported from **`react-router/dom`**; everything else (`createBrowserRouter`, `Link`, `NavLink`, `Navigate`, `Outlet`, `useLocation`, `useNavigate`, `useSearchParams`) from `react-router`.
   - `jwt-decode` v4 uses a **named** import: `import { jwtDecode } from 'jwt-decode'`.
   - `zod` is v4: `import { z } from 'zod'`. URL validation is `z.url(...)`.
   - `zustand` v5: never select an object literal (`useStore(s => ({ a: s.a, b: s.b }))`) — that causes an infinite re-render loop. Select one value per hook call, as the code below does.
   - TanStack Query v5: use `isPending` (not `isLoading`) for "no data yet"; `useMutation` exposes `isPending`, `variables`, `error`.
   - `lucide-react` v1 icon names: `House` (not `Home`), `Ellipsis` (not `MoreHorizontal`), `PanelLeftClose`, `LogOut`, etc. Use only the icons already imported in this document.
6. **Security rules (never break them):**
   - The JWT access token lives **only in memory** (the zustand auth store). Never write it to `localStorage`, `sessionStorage`, cookies set by JavaScript, or the URL.
   - The refresh token is an **httpOnly cookie** set by PHP. JavaScript never reads it.
   - The browser **never** connects to Redis and **never** speaks AMQP. Real-time messages come from RabbitMQ through the **Web STOMP** plugin (WebSocket). See §2.
   - Every API response is validated with zod before it reaches React.
   - Never use `dangerouslySetInnerHTML`. Never build HTML strings.
   - External links use `target="_blank" rel="noopener noreferrer"` and only `https:` URLs.
7. If something in this spec seems impossible (for example a package export does not exist), **stop and report the exact error** instead of guessing a workaround.

---

## 1. What we are building (visual description)

A dark, premium "studio" dashboard. Desktop reference viewport: **1470 × 761 CSS px** (MacBook Air). Font: **Urbanist** (variable, self-hosted). Colours: near-black navy background `#0f1218`, dark cards `#161b23`, light-cyan accent `#a8dde8`, white "solid" pills, one light-cyan card and one light-grey card.

### 1.1 Layout

```text
┌──────────┬──────────────────────────────────────────────────────────────────┐
│          │ TOPBAR  breadcrumb ................. search, user, theme,        │
│ SIDEBAR  │                                      RTL, bell                   │
│ 318 px   │ HEADER  Studio overview + dates ...... 3 status chips            │
│ rounded  │ ┌──────────────────┐ ┌──────────────────┐ ┌──────────────────┐   │
│ dark     │ │ CURRENT PROJECT  │ │ CAMPAIGN BUDGET  │ │ PROJECT LEAD     │   │
│ gradient │ │ tall b&w photo   │ │ light-cyan card  │ └──────────────────┘   │
│          │ │ "Product Launch" │ └──────────────────┘ ┌──────────────────┐   │
│          │ │                  │ ┌──────────────────┐ │ CALENDAR         │   │
│          │ │ 3 ring gauges    │ │ FILES & APPROVALS│ │ + AGENDA         │   │
│          │ │ (glass panel)    │ │ light-grey card  │ │                  │   │
│          │ └──────────────────┘ └──────────────────┘ └──────────────────┘   │
└──────────┴──────────────────────────────────────────────────────────────────┘
```

### 1.2 Sidebar (top to bottom)

1. **Brand row:** round black logo with 3 dots (two white, one cyan), wordmark "AVAVA" (thin, wide letter-spacing) with "STUDIO OS" underneath, and a small square "collapse sidebar" button on the right.
2. **Search pill:** magnifier icon, placeholder "Search or jump to...", a `⌘ K` chip (shows `Ctrl K` on Windows/Linux). `⌘K` / `Ctrl+K` focuses it.
3. **Section "GENERAL REPORTS" (count 2)**, a thin line, a chevron. Inside:
   - **Dashboards** (cyan icon tile, cyan count badge "4", chevron up) — the active group, with a 3 px cyan bar touching the sidebar's left edge. Its sub-menu box lists Overview 1 (active: lighter background + cyan dot on the right), Overview 2, Overview 3, Overview 4.
   - **E-Commerce** (outlined icon tile, outlined count "10", chevron down, collapsed).
4. **Section "APPS" (count 6)**, collapsed.
5. **Next review card** (light cyan, decorative ring top-right): "NEXT REVIEW · 15:00", "Creative direction", two tiny avatars, black "Join →" pill.
6. **User card:** avatar with green online dot, "Olivia Lane", "Studio manager", square log-out button.

### 1.3 Topbar

Breadcrumb pill (house icon + "Studio" › "Dashboards" › white pill "Overview 1"). Right side: round search button, light-grey user chip (avatar + "Hi, Olivia"), round theme toggle (moon + sun, the active one brighter), round "RTL" toggle, round **white** bell button with a small cyan dot when there are unread notifications.

### 1.4 Page header

"Studio overview" (≈49 px, regular weight) + the date range of the current work week (Mon–Sat) in grey. On the right three chips: "• 10 active projects" (cyan dot), "• 3 approvals" (amber dot), and a white pill "Review at 15:00".

### 1.5 Cards

- **Current project (tall, left column):** full-bleed black-and-white photo, dark gradient at the bottom. Top-left "CURRENT PROJECT" + white badge "On track". Top-right white round ↗ button. Bottom: "Product Launch" (≈40 px, light weight), "Strategy · Design · Delivery" (grey), and a frosted-glass panel with three ring gauges: **87 % Delivery, 72 % Capacity, 64 % Budget** (cyan arc on a dark track, number in the centre, label under).
- **Campaign budget (light-cyan card):** round wallet icon, "Total" / "**$48k**", ↗ link top-right. "Campaign budget" (≈28 px), "Atelier · Brand direction" + black badge "On plan". A 36 px pill progress bar: black fill = spent (64 %), the rest diagonal stripes. Bottom row: "Spent **$30.7k**" left, "Available **$17.3k**" right.
- **Files & approvals (light-grey card):** "Files & approvals" + black badge "0 / 3 approved", "View all →" right-aligned under it. Rows: white round file icon with type label (PDF/DOC/ZIP), name, grey meta "PDF · 12.4 MB · 3 Nov", outlined "Approve" pill, outlined round "···" button. Rows: Brand guidelines (PDF, 12.4 MB, 3 Nov), Campaign brief (DOC, 8.1 MB, 1 Nov), Asset library (ZIP, 246 MB, 28 Oct).
- **Project lead (dark card):** large grayscale avatar, "PROJECT LEAD", "Alex Reyes", "Creative director", white round message button.
- **Calendar (dark card):** "December 2026" with ‹ › round buttons, weekday initials M T W T F S S (Monday first), a 6-week grid (days outside the month are dim), **today filled cyan**. Below: "AGENDA · TODAY", "Creative direction review", "15:00 – 16:00 · Alex, Olivia, Jon", and a full-width white pill "Open full schedule →".

### 1.6 Behaviour

- Theme toggle switches dark ↔ light (`<html data-theme>`). RTL toggle mirrors the whole layout (`<html dir="rtl">`). Both are remembered in `localStorage` (preferences only, nothing sensitive).
- The collapse button shrinks the sidebar to an 84 px icon rail. Below 1024 px the sidebar becomes a slide-in drawer opened by a hamburger button; it closes on route change, backdrop click and `Escape`.
- Below 1280 px the grid becomes 2 columns (lead + calendar move under), below 768 px 1 column.
- Each card loads independently: grey shimmer skeleton while loading, a "Couldn't load … / Try again" card on error.
- "Approve" calls the API, shows "Approving…", then the list and the header counts refresh.
- Real-time events from RabbitMQ update the cards without reloading.
- Every route in the sidebar works; pages that are not built yet show a placeholder.

---

## 2. Architecture (how the frontend talks to the PHP backend)

```text
              ┌────────────────────────────────┐
              │ Browser  (React + Vite)        │
              │ axios · TanStack Query         │
              │ zustand (JWT kept in memory)   │
              │ @stomp/stompjs                 │
              └───────┬─────────────────▲──────┘
  HTTPS JSON          │                 │   WSS /ws  (STOMP over WebSocket)
  Bearer <JWT>        │                 │   CONNECT login=<userId>
  + refresh cookie    │                 │           passcode=<JWT>
                      ▼                 │
              ┌──────────────┐  AMQP  ┌─┴──────────────────────┐
              │   PHP API    │ ─────▶ │ RabbitMQ               │
              │              │ ◀───── │ + rabbitmq_web_stomp   │
              └───────┬──────┘  HTTP  │ + auth_backend_http    │
                      │               └────────────────────────┘
                      │
                      ▼
              ┌──────────────┐
              │    Redis     │  refresh tokens · JWT deny-list
              │  (private)   │  rate limits · cache
              └──────────────┘
```

*AMQP arrow:* PHP publishes events to RabbitMQ. *HTTP arrow:* RabbitMQ asks PHP "is this JWT / routing key allowed?" (HTTP auth backend). Only PHP talks to Redis.

**Why the libraries are what they are:**

| Concern | Library | Why |
|---|---|---|
| HTTP + JWT | `axios` | Interceptors attach `Authorization: Bearer`, and on `401` run **one** refresh request for all failed calls, then replay them. |
| Reading the JWT | `jwt-decode` | Reads the `exp` claim so the app refreshes *before* expiry. It does **not** verify the signature — only PHP does that. |
| Server state | `@tanstack/react-query` | Caching, loading/error states, retries, and cache updates from real-time events. |
| Real-time | `@stomp/stompjs` | STOMP over WebSocket to RabbitMQ's Web STOMP plugin. Auto-reconnect, heartbeats, fresh JWT on every reconnect. |
| Validation | `zod` | Validates env variables, every API response and every real-time message. |
| Client state | `zustand` | In-memory auth store (token never persisted) + persisted UI preferences. |
| Routing | `react-router` | Routes, protected routes, breadcrumbs, active links. |
| Icons | `lucide-react` | Thin line icons matching the design. |
| Font | `@fontsource-variable/urbanist` | Self-hosted font (no Google Fonts request, works with a strict CSP). |

**Redis is never reached from the browser.** Browsers cannot open raw TCP sockets, and exposing Redis to the internet would hand anyone your data. Redis stays behind PHP (details in §11.4). **RabbitMQ is only reached through the Web STOMP plugin** with a JWT, and its permissions limit each user to their own routing keys (§11.5).

**Mock mode:** with `VITE_USE_MOCKS=true` (default in development) the app uses built-in mock data and no backend is needed. Build the whole UI in mock mode first.

---

## 3. Prerequisites (already done by the developer — do NOT repeat)

The developer has already:

1. Created the project with `bun create vite` using the **React + TypeScript** template.
2. Installed these packages (versions checked on npmjs.com on 3 Dec 2026):

| Package | Version | Type |
|---|---|---|
| react / react-dom | ^19.3.1 | dependency |
| react-router | ^8.5.3 | dependency |
| @tanstack/react-query | ^5.108.4 | dependency |
| axios | ^1.21.1 | dependency |
| jwt-decode | ^4.0.0 | dependency |
| @stomp/stompjs | ^7.5.0 | dependency |
| zustand | ^5.1.0 | dependency |
| zod | ^4.6.7 | dependency |
| lucide-react | ^1.86.0 | dependency |
| @fontsource-variable/urbanist | ^5.2.7 | dependency |
| vite | ^8.4.1 | devDependency |
| @vitejs/plugin-react | ^6.3.0 | devDependency |
| typescript | ~6.0.3 | devDependency (6.x on purpose: ESLint's TypeScript plugin cannot run on TS 7.0 yet) |
| @types/react / @types/react-dom | ^19.3.0 | devDependency |
| @tanstack/react-query-devtools | ^5.107.1 | devDependency |

Packages that are **not** used on purpose: `react-router-dom` (merged into `react-router`), `date-fns`/`dayjs`/`moment` (native `Intl` is enough), `clsx` (a 3-line helper is included), any chart library (rings are plain SVG), any Redis or AMQP client (they cannot run in a browser).

---

## 4. Final folder structure

```
avava-dashboard/
├─ index.html                         (replace)
├─ vite.config.ts                     (replace)
├─ .env.example                       (new)
├─ .env.development                   (new)
├─ .env.production                    (new)
├─ public/
│  ├─ favicon.svg                     (new)
│  └─ images/                         (new — put your photos here, see Step 15)
│     ├─ project-cover.jpg
│     ├─ alex.jpg
│     └─ olivia.jpg
└─ src/
   ├─ main.tsx                        (replace)
   ├─ App.tsx                         (replace)
   ├─ router.tsx
   ├─ env.d.ts
   ├─ styles/
   │  └─ dashboard.css                (SUPPLIED FILE — copy as-is)
   ├─ config/env.ts
   ├─ lib/        cx.ts  format.ts  calendar.ts  queryClient.ts
   ├─ api/        schemas.ts  http.ts  mocks.ts  endpoints.ts
   ├─ auth/       authStore.ts  session.ts  RequireAuth.tsx
   ├─ realtime/   stompClient.ts  useRealtime.ts
   ├─ store/      uiStore.ts
   ├─ hooks/      queries.ts
   ├─ components/
   │  ├─ ui/         Avatar.tsx  ProgressRing.tsx  AsyncSlot.tsx  BrandMark.tsx
   │  ├─ layout/     navigation.ts  ThemeSync.tsx  Topbar.tsx  Sidebar.tsx  AppLayout.tsx
   │  └─ dashboard/  PageHeader.tsx  DashboardGrid.tsx  CurrentProjectCard.tsx  BudgetCard.tsx
   │                 FilesApprovalsCard.tsx  ProjectLeadCard.tsx  CalendarCard.tsx  NextReviewCard.tsx
   └─ pages/      DashboardPage.tsx  LoginPage.tsx  PlaceholderPage.tsx
```

---

## 5. Build steps

Work through Steps 1–16 in order. After Step 14 the app must compile.

### Step 1 — Clean the Vite template

Delete these template files if they exist (they are replaced or unused):

- `src/App.css`
- `src/index.css`
- `src/assets/react.svg` (and the empty `src/assets/` folder)
- `public/vite.svg`

Keep `package.json`, `tsconfig*.json`, `eslint.config.js`, `.gitignore`, `bun.lock` exactly as the template created them. **Do not edit any tsconfig file.**

Add these lines to `.gitignore` (keep the existing lines):

```gitignore
# local env files with real URLs/secrets
.env.local
.env.*.local
```

### Step 2 — Project config files

**`vite.config.ts`** (replace the whole file). The dev proxy lets the browser talk to one origin in development, so no CORS setup is needed locally. Change the two `target` URLs if your PHP server or RabbitMQ run elsewhere.

```ts
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// Dev server proxies so the browser talks to ONE origin (no CORS headaches in dev):
//   /api -> PHP backend          (http://localhost:8000/api/...)
//   /ws  -> RabbitMQ Web STOMP   (ws://localhost:15674/ws)
// Change the targets to match your machines.
export default defineConfig({
  plugins: [react()],
  server: {
    port: 5173,
    strictPort: true,
    proxy: {
      '/api': {
        target: 'http://localhost:8000',
        changeOrigin: true,
      },
      '/ws': {
        target: 'ws://localhost:15674',
        ws: true,
        changeOrigin: true,
      },
    },
  },
  build: {
    sourcemap: false,
    target: 'es2022',
  },
});
```

**`index.html`** (replace the whole file)

```html
<!doctype html>
<html lang="en" dir="ltr" data-theme="dark">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="color-scheme" content="dark light" />
    <meta name="referrer" content="strict-origin-when-cross-origin" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <title>AVAVA Studio OS</title>
  </head>
  <body>
    <div id="root"></div>
    <script type="module" src="/src/main.tsx"></script>
  </body>
</html>
```

**`.env.example`** (new — committed to git as documentation)

```ini
# Copy to .env.development / .env.production and adjust.
# Base URL of the PHP API. "/api" works with the Vite dev proxy (see vite.config.ts).
VITE_API_BASE_URL=/api
# RabbitMQ Web STOMP endpoint. "/ws" works with the Vite dev proxy.
# In production use the full URL, e.g. wss://mq.example.com/ws
VITE_WS_URL=/ws
# RabbitMQ virtual host
VITE_STOMP_VHOST=/
# true = use built-in mock data (no backend needed). NEVER true in production.
VITE_USE_MOCKS=false
```

**`.env.development`** (new — used by `bun run dev`; mocks ON)

```ini
VITE_API_BASE_URL=/api
VITE_WS_URL=/ws
VITE_STOMP_VHOST=/
VITE_USE_MOCKS=true
```

**`.env.production`** (new — used by `bun run build`; replace the example URLs with yours)

```ini
VITE_API_BASE_URL=https://api.example.com/api
VITE_WS_URL=wss://mq.example.com/ws
VITE_STOMP_VHOST=/
VITE_USE_MOCKS=false
```

> Every `VITE_*` value ends up inside the public JavaScript bundle. **Never put secrets** (JWT signing keys, Redis passwords, RabbitMQ passwords) in any `.env` file of the frontend.

**`public/favicon.svg`** (new)

```xml
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 42 42"><circle cx="21" cy="21" r="21" fill="#0b0e13"/><circle cx="25.5" cy="15.5" r="3.5" fill="#fff"/><circle cx="16.5" cy="21.5" r="3.5" fill="#fff"/><circle cx="25.5" cy="28.5" r="3.5" fill="#a8dde8"/></svg>
```

**`src/env.d.ts`** (new — types for the env variables)

```ts
/// <reference types="vite/client" />

// Typed environment variables (values come from .env.development / .env.production)
interface ImportMetaEnv {
  readonly VITE_API_BASE_URL: string;
  readonly VITE_WS_URL: string;
  readonly VITE_STOMP_VHOST: string;
  readonly VITE_USE_MOCKS: string;
}

interface ImportMeta {
  readonly env: ImportMetaEnv;
}
```

### Step 3 — Stylesheet

Create the folder `src/styles/` and copy the supplied **`dashboard.css`** into it: `src/styles/dashboard.css`. Do not change it. It is imported once in `src/main.tsx` (Step 14).

### Step 4 — Small utilities (`src/config`, `src/lib`)

**`src/config/env.ts`** — validates the env variables at startup.

```ts
import { z } from 'zod';

// Validates the VITE_* variables once at startup so a typo fails loudly.
const EnvSchema = z.object({
  VITE_API_BASE_URL: z.string().min(1),
  VITE_WS_URL: z.string().min(1),
  VITE_STOMP_VHOST: z.string().min(1),
  VITE_USE_MOCKS: z
    .enum(['true', 'false'])
    .optional()
    .transform((value) => value === 'true'),
});

const parsed = EnvSchema.safeParse(import.meta.env);

if (!parsed.success) {
  console.error('Invalid environment variables:', parsed.error.issues);
  throw new Error('Invalid environment variables. Check your .env files.');
}

export const env = parsed.data;

/** Turns "/ws" into "ws(s)://current-host/ws". Full ws:// or wss:// URLs are returned as-is. */
export function resolveWsUrl(url: string): string {
  if (url.startsWith('ws://') || url.startsWith('wss://')) {
    return url;
  }
  const protocol = window.location.protocol === 'https:' ? 'wss:' : 'ws:';
  return `${protocol}//${window.location.host}${url}`;
}
```

**`src/lib/cx.ts`** — joins class names.

```ts
/** Joins class names, skipping false / null / undefined / empty values. */
export function cx(...parts: Array<string | false | null | undefined>): string {
  return parts.filter(Boolean).join(' ');
}
```

**`src/lib/format.ts`** — money, file sizes, dates (native `Intl`, locale `en-GB` so dates read "Mon 30 Nov").

```ts
const LOCALE = 'en-GB';

/** 48000 -> "$48k", 30700 -> "$30.7k" */
export function formatMoneyCompact(amount: number, currency = 'USD'): string {
  const text = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency,
    notation: 'compact',
    minimumFractionDigits: 0,
    maximumFractionDigits: 1,
  }).format(amount);
  return text.replace(/(\d)K/, '$1k');
}

/** 13002342 -> "12.4 MB" */
export function formatFileSize(bytes: number): string {
  if (bytes < 1024) {
    return `${bytes} B`;
  }
  const units = ['KB', 'MB', 'GB', 'TB'];
  let value = bytes / 1024;
  let unitIndex = 0;
  while (value >= 1024 && unitIndex < units.length - 1) {
    value /= 1024;
    unitIndex += 1;
  }
  return `${value.toFixed(1)} ${units[unitIndex]}`;
}

/** "2026-11-03T10:00:00Z" -> "3 Nov" */
export function formatDayMonth(iso: string): string {
  return new Intl.DateTimeFormat(LOCALE, { day: 'numeric', month: 'short' }).format(new Date(iso));
}

/** "2026-12-03T07:00:00Z" -> "15:00" (in the user's time zone) */
export function formatTime(iso: string): string {
  return new Intl.DateTimeFormat(LOCALE, {
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  }).format(new Date(iso));
}

/** Date -> "Mon 30 Nov" */
export function formatWeekdayDayMonth(date: Date): string {
  return new Intl.DateTimeFormat(LOCALE, {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
  }).format(date);
}

/** (Mon 30 Nov 2026, Sat 5 Dec 2026) -> "Mon 30 Nov – Sat 5 Dec 2026" */
export function formatRangeLabel(from: Date, to: Date): string {
  return `${formatWeekdayDayMonth(from)} – ${formatWeekdayDayMonth(to)} ${to.getFullYear()}`;
}

/** "2026-11-30" -> local Date at midnight (avoids the UTC shift of new Date("2026-11-30")) */
export function parseDateOnly(value: string): Date {
  const [year, month, day] = value.split('-').map(Number);
  return new Date(year ?? 1970, (month ?? 1) - 1, day ?? 1);
}
```

**`src/lib/calendar.ts`** — month grid (always 42 cells, Monday first) and week range.

```ts
const LOCALE = 'en-GB';

export interface CalendarDay {
  key: string; // "2026-12-03"
  day: number; // 3
  inMonth: boolean;
  isToday: boolean;
}

export interface MonthRef {
  year: number;
  monthIndex: number; // 0 = January ... 11 = December
}

function pad(value: number): string {
  return String(value).padStart(2, '0');
}

/** Local date -> "YYYY-MM-DD" */
export function toDateKey(date: Date): string {
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** { year: 2026, monthIndex: 11 } -> "2026-12" (used as the API "month" param) */
export function toMonthKey(month: MonthRef): string {
  return `${month.year}-${pad(month.monthIndex + 1)}`;
}

export function shiftMonth(month: MonthRef, delta: number): MonthRef {
  const date = new Date(month.year, month.monthIndex + delta, 1);
  return { year: date.getFullYear(), monthIndex: date.getMonth() };
}

/** Always 42 cells (6 weeks), weeks start on Monday. */
export function buildMonthGrid(month: MonthRef, today: Date = new Date()): CalendarDay[] {
  const first = new Date(month.year, month.monthIndex, 1);
  const offset = (first.getDay() + 6) % 7; // Monday = 0 ... Sunday = 6
  const todayKey = toDateKey(today);

  return Array.from({ length: 42 }, (_, index) => {
    const date = new Date(month.year, month.monthIndex, 1 - offset + index);
    const key = toDateKey(date);
    return {
      key,
      day: date.getDate(),
      inMonth: date.getMonth() === month.monthIndex,
      isToday: key === todayKey,
    };
  });
}

/** ["M","T","W","T","F","S","S"] */
export function weekdayInitials(): string[] {
  const formatter = new Intl.DateTimeFormat(LOCALE, { weekday: 'narrow' });
  // 1 Jan 2024 was a Monday
  return Array.from({ length: 7 }, (_, index) => formatter.format(new Date(2024, 0, 1 + index)));
}

/** ["Monday", ...] for screen readers */
export function weekdayNames(): string[] {
  const formatter = new Intl.DateTimeFormat(LOCALE, { weekday: 'long' });
  return Array.from({ length: 7 }, (_, index) => formatter.format(new Date(2024, 0, 1 + index)));
}

/** "December 2026" */
export function formatMonthLabel(month: MonthRef): string {
  return new Intl.DateTimeFormat(LOCALE, { month: 'long', year: 'numeric' }).format(
    new Date(month.year, month.monthIndex, 1),
  );
}

/** "Thursday 3 December 2026" for aria-labels */
export function formatLongDate(key: string): string {
  const [year, month, day] = key.split('-').map(Number);
  return new Intl.DateTimeFormat(LOCALE, {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(new Date(year ?? 1970, (month ?? 1) - 1, day ?? 1));
}

/** Monday..Saturday of the week that contains `date` (matches "Mon 30 Nov – Sat 5 Dec"). */
export function getWorkWeek(date: Date): { start: Date; end: Date } {
  const offset = (date.getDay() + 6) % 7;
  const start = new Date(date.getFullYear(), date.getMonth(), date.getDate() - offset);
  const end = new Date(start.getFullYear(), start.getMonth(), start.getDate() + 5);
  return { start, end };
}
```

**`src/lib/queryClient.ts`** — one shared TanStack Query client.

```ts
import { QueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';

export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 30_000,
      gcTime: 5 * 60_000,
      refetchOnWindowFocus: true,
      // Retry network/5xx errors twice, never retry 4xx (401/403/404/422...)
      retry: (failureCount, error) => {
        if (isAxiosError(error)) {
          const status = error.response?.status ?? 0;
          if (status >= 400 && status < 500) {
            return false;
          }
        }
        return failureCount < 2;
      },
    },
    mutations: {
      retry: false,
    },
  },
});
```

### Step 5 — API layer (`src/api`)

**`src/api/schemas.ts`** — zod schemas = the contract with PHP. The JSON in §11 matches these exactly.

```ts
import { z } from 'zod';

// Every API response is validated with these schemas before React sees it.
// If the PHP backend sends something unexpected you get a clear error instead of a broken UI.

// ---------- People & auth ----------
export const PersonSchema = z.object({
  id: z.string(),
  name: z.string(),
  avatarUrl: z.string().nullable(),
});
export type Person = z.infer<typeof PersonSchema>;

export const UserSchema = PersonSchema.extend({
  firstName: z.string(),
  role: z.string(),
});
export type User = z.infer<typeof UserSchema>;

export const LoginResponseSchema = z.object({
  accessToken: z.string().min(10),
  user: UserSchema,
});
export type LoginResponse = z.infer<typeof LoginResponseSchema>;

export const RefreshResponseSchema = z.object({
  accessToken: z.string().min(10),
});

// ---------- Dashboard summary (header chips + sidebar counts + next review) ----------
export const NextReviewSchema = z.object({
  title: z.string(),
  startsAt: z.string(), // ISO 8601 with offset, e.g. "2026-12-03T15:00:00+08:00"
  endsAt: z.string(),
  joinUrl: z.url({ protocol: /^https$/ }).nullable(), // only https links are accepted
  participants: z.array(PersonSchema),
});
export type NextReview = z.infer<typeof NextReviewSchema>;

export const NavCountsSchema = z.object({
  generalReports: z.number().int().nonnegative(),
  dashboards: z.number().int().nonnegative(),
  ecommerce: z.number().int().nonnegative(),
  apps: z.number().int().nonnegative(),
});
export type NavCounts = z.infer<typeof NavCountsSchema>;

export const DashboardSummarySchema = z.object({
  activeProjects: z.number().int().nonnegative(),
  pendingApprovals: z.number().int().nonnegative(),
  unreadNotifications: z.number().int().nonnegative(),
  nextReview: NextReviewSchema.nullable(),
  navCounts: NavCountsSchema,
});
export type DashboardSummary = z.infer<typeof DashboardSummarySchema>;

// ---------- Current project (hero card + project lead card) ----------
export const ProjectStatusSchema = z.enum(['on_track', 'at_risk', 'off_track']);
export type ProjectStatus = z.infer<typeof ProjectStatusSchema>;

const Percent = z.number().min(0).max(100);

export const ProjectSchema = z.object({
  id: z.string(),
  title: z.string(),
  tags: z.array(z.string()),
  status: ProjectStatusSchema,
  coverUrl: z.string().nullable(),
  metrics: z.object({
    delivery: Percent,
    capacity: Percent,
    budget: Percent,
  }),
  lead: PersonSchema.extend({ role: z.string() }),
});
export type Project = z.infer<typeof ProjectSchema>;

// ---------- Budget ----------
export const BudgetStatusSchema = z.enum(['on_plan', 'at_risk', 'over_budget']);
export type BudgetStatus = z.infer<typeof BudgetStatusSchema>;

export const BudgetSchema = z.object({
  id: z.string(),
  title: z.string(),
  client: z.string(),
  scope: z.string(),
  status: BudgetStatusSchema,
  currency: z.string().length(3), // ISO 4217, e.g. "USD"
  total: z.number().nonnegative(),
  spent: z.number().nonnegative(),
});
export type Budget = z.infer<typeof BudgetSchema>;

// ---------- Files & approvals ----------
export const FileTypeSchema = z.enum(['pdf', 'doc', 'zip', 'img', 'other']);
export const FileStatusSchema = z.enum(['pending', 'approved', 'rejected']);

export const FileItemSchema = z.object({
  id: z.string(),
  name: z.string(),
  type: FileTypeSchema,
  sizeBytes: z.number().int().nonnegative(),
  uploadedAt: z.string(),
  status: FileStatusSchema,
});
export type FileItem = z.infer<typeof FileItemSchema>;

export const FilesApprovalsSchema = z.object({
  total: z.number().int().nonnegative(),
  approved: z.number().int().nonnegative(),
  items: z.array(FileItemSchema),
});
export type FilesApprovals = z.infer<typeof FilesApprovalsSchema>;

// ---------- Calendar ----------
export const CalendarEventSchema = z.object({
  id: z.string(),
  title: z.string(),
  startsAt: z.string(),
  endsAt: z.string(),
  attendees: z.array(z.string()),
});
export type CalendarEvent = z.infer<typeof CalendarEventSchema>;

export const CalendarEventListSchema = z.array(CalendarEventSchema);

// ---------- Realtime (RabbitMQ Web STOMP) messages ----------
export const RealtimeEventSchema = z.discriminatedUnion('type', [
  z.object({ type: z.literal('file.updated'), payload: FileItemSchema }),
  z.object({ type: z.literal('budget.updated'), payload: BudgetSchema }),
  z.object({ type: z.literal('project.updated'), payload: ProjectSchema }),
  z.object({ type: z.literal('summary.changed'), payload: z.object({}).optional() }),
  z.object({ type: z.literal('calendar.changed'), payload: z.object({ month: z.string() }) }),
]);
export type RealtimeEvent = z.infer<typeof RealtimeEventSchema>;
```

**`src/api/http.ts`** — axios instance with JWT handling. Key points: access token from memory, cookies sent for refresh, **single-flight refresh** (five parallel `401`s cause one `/auth/refresh` call), replay of the failed request, logout when refresh fails.

```ts
import axios, { type AxiosError, type InternalAxiosRequestConfig } from 'axios';
import { env } from '../config/env';
import { isTokenExpiringSoon, useAuthStore } from '../auth/authStore';
import { RefreshResponseSchema } from './schemas';

const baseConfig = {
  baseURL: env.VITE_API_BASE_URL,
  // Sends the httpOnly refresh-token cookie. The cookie is set by PHP, JS can never read it.
  withCredentials: true,
  timeout: 15_000,
  headers: {
    Accept: 'application/json',
    // Simple CSRF guard: PHP rejects cookie-authenticated requests without this header.
    'X-Requested-With': 'XMLHttpRequest',
  },
};

/** Main API client. Adds "Authorization: Bearer <jwt>" and refreshes the token on 401. */
export const http = axios.create(baseConfig);

/** Bare client used only for /auth/refresh so the interceptors cannot loop. */
const refreshClient = axios.create(baseConfig);

// ---- Single-flight refresh: 5 parallel 401s trigger ONE refresh call ----
let refreshPromise: Promise<string> | null = null;

export function refreshAccessToken(): Promise<string> {
  if (!refreshPromise) {
    refreshPromise = refreshClient
      .post('/auth/refresh')
      .then((response) => {
        const { accessToken } = RefreshResponseSchema.parse(response.data);
        useAuthStore.getState().setAccessToken(accessToken);
        return accessToken;
      })
      .finally(() => {
        refreshPromise = null;
      });
  }
  return refreshPromise;
}

// ---- Request: attach the access token (refresh first if it is about to expire) ----
http.interceptors.request.use(async (config) => {
  let token = useAuthStore.getState().accessToken;

  if (token && isTokenExpiringSoon()) {
    try {
      token = await refreshAccessToken();
    } catch {
      // Ignore here; the 401 handler below will log the user out.
    }
  }

  if (token) {
    config.headers.set('Authorization', `Bearer ${token}`);
  }
  return config;
});

// ---- Response: on 401 refresh once and replay the request ----
type RetriableConfig = InternalAxiosRequestConfig & { _retry?: boolean };

http.interceptors.response.use(
  (response) => response,
  async (error: AxiosError) => {
    const original = error.config as RetriableConfig | undefined;

    if (error.response?.status === 401 && original && !original._retry) {
      original._retry = true;
      try {
        const token = await refreshAccessToken();
        original.headers.set('Authorization', `Bearer ${token}`);
        return http(original);
      } catch (refreshError) {
        useAuthStore.getState().clearSession(); // RequireAuth redirects to /login
        return Promise.reject(refreshError);
      }
    }

    return Promise.reject(error);
  },
);

/** Human-readable message for any API error (never shows raw server internals). */
export function getErrorMessage(error: unknown): string {
  if (axios.isAxiosError(error)) {
    if (!error.response) {
      return 'Cannot reach the server. Check your connection.';
    }
    const data: unknown = error.response.data;
    if (data && typeof data === 'object' && 'message' in data && typeof data.message === 'string') {
      return data.message;
    }
    return `Request failed (${error.response.status}).`;
  }
  return 'Something went wrong.';
}
```

**`src/api/mocks.ts`** — mock backend used when `VITE_USE_MOCKS=true`.

```ts
import type {
  Budget,
  CalendarEvent,
  DashboardSummary,
  FileItem,
  FilesApprovals,
  Person,
  Project,
  User,
} from './schemas';

// Mock data used when VITE_USE_MOCKS=true, so the UI can be built without the PHP backend.
// Image paths point to /public/images/*. Missing images fall back to initials / a gradient.

const delay = (ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms));

function todayAt(hours: number, minutes = 0, dayOffset = 0): string {
  const now = new Date();
  return new Date(
    now.getFullYear(),
    now.getMonth(),
    now.getDate() + dayOffset,
    hours,
    minutes,
  ).toISOString();
}

const alex: Person = { id: 'u_alex', name: 'Alex Reyes', avatarUrl: '/images/alex.jpg' };
const olivia: Person = { id: 'u_olivia', name: 'Olivia Lane', avatarUrl: '/images/olivia.jpg' };

export const mockUser: User = {
  ...olivia,
  firstName: 'Olivia',
  role: 'Studio manager',
};

let files: FileItem[] = [
  {
    id: 'f_brand',
    name: 'Brand guidelines',
    type: 'pdf',
    sizeBytes: 13_002_342,
    uploadedAt: '2026-11-03T10:00:00Z',
    status: 'pending',
  },
  {
    id: 'f_brief',
    name: 'Campaign brief',
    type: 'doc',
    sizeBytes: 8_493_466,
    uploadedAt: '2026-11-01T09:30:00Z',
    status: 'pending',
  },
  {
    id: 'f_assets',
    name: 'Asset library',
    type: 'zip',
    sizeBytes: 257_949_696,
    uploadedAt: '2026-10-28T16:45:00Z',
    status: 'pending',
  },
];

function filesSnapshot(): FilesApprovals {
  return {
    total: files.length,
    approved: files.filter((file) => file.status === 'approved').length,
    items: files,
  };
}

export const mockApi = {
  async login(email: string, password: string): Promise<{ accessToken: string; user: User }> {
    await delay(400);
    if (!email || password.length < 4) {
      throw new Error('Email or password is incorrect.');
    }
    return { accessToken: 'mock-access-token', user: mockUser };
  },

  async getMe(): Promise<User> {
    await delay(150);
    return mockUser;
  },

  async getDashboardSummary(): Promise<DashboardSummary> {
    await delay(300);
    return {
      activeProjects: 10,
      pendingApprovals: files.filter((file) => file.status === 'pending').length,
      unreadNotifications: 1,
      nextReview: {
        title: 'Creative direction',
        startsAt: todayAt(15),
        endsAt: todayAt(16),
        joinUrl: 'https://meet.example.com/creative-direction',
        participants: [alex, olivia],
      },
      navCounts: { generalReports: 2, dashboards: 4, ecommerce: 10, apps: 6 },
    };
  },

  async getCurrentProject(): Promise<Project> {
    await delay(350);
    return {
      id: 'p_launch',
      title: 'Product Launch',
      tags: ['Strategy', 'Design', 'Delivery'],
      status: 'on_track',
      coverUrl: '/images/project-cover.jpg',
      metrics: { delivery: 87, capacity: 72, budget: 64 },
      lead: { ...alex, role: 'Creative director' },
    };
  },

  async getCurrentBudget(): Promise<Budget> {
    await delay(300);
    return {
      id: 'b_atelier',
      title: 'Campaign budget',
      client: 'Atelier',
      scope: 'Brand direction',
      status: 'on_plan',
      currency: 'USD',
      total: 48_000,
      spent: 30_700,
    };
  },

  async getFilesApprovals(): Promise<FilesApprovals> {
    await delay(300);
    return filesSnapshot();
  },

  async approveFile(fileId: string): Promise<FileItem> {
    await delay(500);
    const file = files.find((item) => item.id === fileId);
    if (!file) {
      throw new Error('File not found');
    }
    const updated: FileItem = { ...file, status: 'approved' };
    files = files.map((item) => (item.id === fileId ? updated : item));
    return updated;
  },

  async getCalendarEvents(month: string): Promise<CalendarEvent[]> {
    await delay(250);
    const now = new Date();
    const currentMonth = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
    if (month !== currentMonth) {
      return [];
    }
    return [
      {
        id: 'e_review',
        title: 'Creative direction review',
        startsAt: todayAt(15),
        endsAt: todayAt(16),
        attendees: ['Alex', 'Olivia', 'Jon'],
      },
      {
        id: 'e_shoot',
        title: 'Lookbook photo shoot',
        startsAt: todayAt(9, 30, 2),
        endsAt: todayAt(13, 0, 2),
        attendees: ['Mia', 'Jon'],
      },
      {
        id: 'e_launch',
        title: 'Launch readiness check',
        startsAt: todayAt(11, 0, 6),
        endsAt: todayAt(12, 0, 6),
        attendees: ['Alex', 'Olivia'],
      },
    ];
  },
};
```

**`src/api/endpoints.ts`** — the only object components use to fetch data.

```ts
import type { z } from 'zod';
import { env } from '../config/env';
import { http } from './http';
import { mockApi } from './mocks';
import {
  BudgetSchema,
  CalendarEventListSchema,
  DashboardSummarySchema,
  FileItemSchema,
  FilesApprovalsSchema,
  LoginResponseSchema,
  ProjectSchema,
  UserSchema,
} from './schemas';

/** GET + validate with a zod schema. */
async function getJson<T>(url: string, schema: z.ZodType<T>, params?: Record<string, string>): Promise<T> {
  const response = await http.get<unknown>(url, { params });
  return schema.parse(response.data);
}

/** Real PHP backend. All paths are relative to VITE_API_BASE_URL (e.g. /api). */
const realApi = {
  async login(email: string, password: string) {
    const response = await http.post<unknown>('/auth/login', { email, password });
    return LoginResponseSchema.parse(response.data);
  },

  getMe: () => getJson('/auth/me', UserSchema),

  getDashboardSummary: (from: string, to: string) =>
    getJson('/dashboard/summary', DashboardSummarySchema, { from, to }),

  getCurrentProject: () => getJson('/projects/current', ProjectSchema),

  getCurrentBudget: () => getJson('/budgets/current', BudgetSchema),

  getFilesApprovals: () => getJson('/files/approvals', FilesApprovalsSchema),

  async approveFile(fileId: string) {
    const response = await http.post<unknown>(`/files/${encodeURIComponent(fileId)}/approve`);
    return FileItemSchema.parse(response.data);
  },

  getCalendarEvents: (month: string) => getJson('/calendar/events', CalendarEventListSchema, { month }),
};

export type Api = typeof realApi;

/** Use this everywhere. Switches to mock data when VITE_USE_MOCKS=true. */
export const api: Api = env.VITE_USE_MOCKS ? mockApi : realApi;
```

### Step 6 — Authentication (`src/auth`)

**`src/auth/authStore.ts`** — in-memory session store.

```ts
import { create } from 'zustand';
import { jwtDecode, type JwtPayload } from 'jwt-decode';
import type { User } from '../api/schemas';

// SECURITY: the access token lives ONLY in memory (this store).
// It is never written to localStorage/sessionStorage, so an XSS bug cannot read it from storage.
// After a page reload the session is restored with the httpOnly refresh cookie (see session.ts).

export type AuthStatus = 'unknown' | 'authenticated' | 'anonymous';

interface AuthState {
  status: AuthStatus;
  accessToken: string | null;
  /** Token expiry in ms since epoch, read from the JWT "exp" claim. */
  expiresAt: number | null;
  user: User | null;
  setAccessToken: (token: string) => void;
  setSession: (token: string, user: User) => void;
  clearSession: () => void;
}

/** Reads "exp" from the JWT. This does NOT verify the signature - only the PHP backend can do that. */
function readExpiry(token: string): number | null {
  try {
    const { exp } = jwtDecode<JwtPayload>(token);
    return typeof exp === 'number' ? exp * 1000 : null;
  } catch {
    return null;
  }
}

export const useAuthStore = create<AuthState>()((set) => ({
  status: 'unknown',
  accessToken: null,
  expiresAt: null,
  user: null,
  setAccessToken: (token) => set({ accessToken: token, expiresAt: readExpiry(token) }),
  setSession: (token, user) =>
    set({ status: 'authenticated', accessToken: token, expiresAt: readExpiry(token), user }),
  clearSession: () => set({ status: 'anonymous', accessToken: null, expiresAt: null, user: null }),
}));

/** True when the token expires within `marginMs` (default 30 s). */
export function isTokenExpiringSoon(marginMs = 30_000): boolean {
  const { expiresAt } = useAuthStore.getState();
  return expiresAt !== null && expiresAt - Date.now() < marginMs;
}
```

**`src/auth/session.ts`** — restore / login / logout.

```ts
import { env } from '../config/env';
import { api } from '../api/endpoints';
import { http, refreshAccessToken } from '../api/http';
import { queryClient } from '../lib/queryClient';
import { disconnectRealtime } from '../realtime/stompClient';
import { useAuthStore } from './authStore';

/** Called once on app start: uses the httpOnly refresh cookie to get a new access token. */
export async function restoreSession(): Promise<void> {
  const { setSession, clearSession } = useAuthStore.getState();

  if (env.VITE_USE_MOCKS) {
    const user = await api.getMe();
    setSession('mock-access-token', user);
    return;
  }

  try {
    const token = await refreshAccessToken();
    const user = await api.getMe();
    setSession(token, user);
  } catch {
    clearSession();
  }
}

export async function login(email: string, password: string): Promise<void> {
  const { accessToken, user } = await api.login(email, password);
  useAuthStore.getState().setSession(accessToken, user);
}

export async function logout(): Promise<void> {
  try {
    if (!env.VITE_USE_MOCKS) {
      // PHP: revoke the refresh token in Redis + clear the cookie
      await http.post('/auth/logout');
    }
  } finally {
    disconnectRealtime();
    queryClient.clear();
    useAuthStore.getState().clearSession();
  }
}
```

**`src/auth/RequireAuth.tsx`** — route guard.

```tsx
import { Navigate, Outlet, useLocation } from 'react-router';
import { useAuthStore } from './authStore';

/** Protects every route inside it. Shows a spinner while the session is being restored. */
export function RequireAuth() {
  const status = useAuthStore((state) => state.status);
  const location = useLocation();

  if (status === 'unknown') {
    return (
      <div className="boot-screen" aria-busy="true" aria-live="polite">
        <span className="spinner" />
        <span className="sr-only">Loading your workspace…</span>
      </div>
    );
  }

  if (status === 'anonymous') {
    return <Navigate to="/login" replace state={{ from: location.pathname }} />;
  }

  return <Outlet />;
}
```

### Step 7 — Real-time via RabbitMQ Web STOMP (`src/realtime`)

**`src/realtime/stompClient.ts`**

```ts
import { Client, type IMessage, type StompSubscription } from '@stomp/stompjs';
import { env, resolveWsUrl } from '../config/env';
import { refreshAccessToken } from '../api/http';
import { isTokenExpiringSoon, useAuthStore } from '../auth/authStore';
import { RealtimeEventSchema, type RealtimeEvent } from '../api/schemas';

// Browser <-> RabbitMQ over WebSocket using the RabbitMQ "Web STOMP" plugin.
// The browser NEVER talks AMQP and NEVER talks to Redis directly.
//
// Auth: the JWT access token is sent as the STOMP "passcode". RabbitMQ checks it with
// either rabbitmq_auth_backend_http (asks your PHP app) or rabbitmq_auth_backend_oauth2.
//
// Destinations used (topic exchange "dashboard.events"):
//   /exchange/dashboard.events/user.<userId>.#   -> events for this user
//   /exchange/dashboard.events/studio.#          -> studio-wide events

const EXCHANGE = 'dashboard.events';
const SAFE_ID = /^[A-Za-z0-9_-]{1,64}$/;

let client: Client | null = null;
let subscriptions: StompSubscription[] = [];

async function getFreshToken(): Promise<string> {
  const { accessToken } = useAuthStore.getState();
  if (accessToken && !isTokenExpiringSoon()) {
    return accessToken;
  }
  return refreshAccessToken();
}

function parseMessage(message: IMessage): RealtimeEvent | null {
  try {
    const result = RealtimeEventSchema.safeParse(JSON.parse(message.body));
    return result.success ? result.data : null;
  } catch {
    return null;
  }
}

/**
 * Connects (or reconnects) and subscribes. Returns a cleanup function.
 * Subscriptions are re-created on every reconnect inside onConnect.
 */
export function connectRealtime(userId: string, onEvent: (event: RealtimeEvent) => void): () => void {
  if (!SAFE_ID.test(userId)) {
    console.warn('Realtime disabled: unsafe user id for a routing key.');
    return () => undefined;
  }

  disconnectRealtime();

  const stomp: Client = new Client({
    brokerURL: resolveWsUrl(env.VITE_WS_URL),
    reconnectDelay: 5_000,
    heartbeatIncoming: 10_000,
    heartbeatOutgoing: 10_000,
    // Runs before EVERY (re)connect, so an expired token is refreshed first.
    beforeConnect: async () => {
      try {
        const token = await getFreshToken();
        stomp.connectHeaders = {
          login: userId,
          passcode: token,
          host: env.VITE_STOMP_VHOST,
        };
      } catch {
        // Refresh failed = user is logged out. Stop reconnecting.
        await stomp.deactivate();
      }
    },
    onConnect: () => {
      const handler = (message: IMessage) => {
        const event = parseMessage(message);
        if (event) {
          onEvent(event);
        }
      };
      subscriptions = [
        stomp.subscribe(`/exchange/${EXCHANGE}/user.${userId}.#`, handler),
        stomp.subscribe(`/exchange/${EXCHANGE}/studio.#`, handler),
      ];
    },
    onStompError: (frame) => {
      console.warn('Realtime error:', frame.headers['message'] ?? 'unknown');
    },
    debug: () => undefined, // set to console.log while debugging
  });

  client = stomp;
  stomp.activate();

  return () => {
    if (client === stomp) {
      disconnectRealtime();
    }
  };
}

export function disconnectRealtime(): void {
  for (const subscription of subscriptions) {
    try {
      subscription.unsubscribe();
    } catch {
      // connection already closed
    }
  }
  subscriptions = [];
  if (client) {
    void client.deactivate();
    client = null;
  }
}
```

**`src/realtime/useRealtime.ts`** — turns events into React Query cache updates.

```ts
import { useEffect } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { env } from '../config/env';
import { useAuthStore } from '../auth/authStore';
import { queryKeys } from '../hooks/queries';
import { connectRealtime } from './stompClient';

/** Mount ONCE (in AppLayout). Keeps React Query caches in sync with RabbitMQ events. */
export function useRealtime(): void {
  const queryClient = useQueryClient();
  const userId = useAuthStore((state) => state.user?.id ?? null);

  useEffect(() => {
    if (!userId || env.VITE_USE_MOCKS) {
      return;
    }

    return connectRealtime(userId, (event) => {
      switch (event.type) {
        case 'file.updated':
          void queryClient.invalidateQueries({ queryKey: queryKeys.files });
          void queryClient.invalidateQueries({ queryKey: queryKeys.summaryRoot });
          break;
        case 'budget.updated':
          queryClient.setQueryData(queryKeys.budget, event.payload);
          break;
        case 'project.updated':
          queryClient.setQueryData(queryKeys.project, event.payload);
          break;
        case 'summary.changed':
          void queryClient.invalidateQueries({ queryKey: queryKeys.summaryRoot });
          break;
        case 'calendar.changed':
          void queryClient.invalidateQueries({ queryKey: queryKeys.calendar(event.payload.month) });
          break;
      }
    });
  }, [userId, queryClient]);
}
```

### Step 8 — UI preferences store (`src/store`)

**`src/store/uiStore.ts`**

```ts
import { create } from 'zustand';
import { createJSONStorage, persist } from 'zustand/middleware';

// UI preferences only (theme, direction, sidebar). Nothing sensitive is stored here.

export type Theme = 'dark' | 'light';
export type Direction = 'ltr' | 'rtl';

interface UiState {
  theme: Theme;
  dir: Direction;
  sidebarCollapsed: boolean;
  mobileNavOpen: boolean;
  /** Open/closed state of sidebar sections & groups, by id. Missing id = use its default. */
  openSections: Record<string, boolean>;
  toggleTheme: () => void;
  toggleDir: () => void;
  toggleSidebar: () => void;
  setMobileNav: (open: boolean) => void;
  setSectionOpen: (id: string, open: boolean) => void;
}

export const useUiStore = create<UiState>()(
  persist(
    (set) => ({
      theme: 'dark',
      dir: 'ltr',
      sidebarCollapsed: false,
      mobileNavOpen: false,
      openSections: {},
      toggleTheme: () => set((state) => ({ theme: state.theme === 'dark' ? 'light' : 'dark' })),
      toggleDir: () => set((state) => ({ dir: state.dir === 'ltr' ? 'rtl' : 'ltr' })),
      toggleSidebar: () => set((state) => ({ sidebarCollapsed: !state.sidebarCollapsed })),
      setMobileNav: (open) => set({ mobileNavOpen: open }),
      setSectionOpen: (id, open) =>
        set((state) => ({ openSections: { ...state.openSections, [id]: open } })),
    }),
    {
      name: 'avava-ui',
      storage: createJSONStorage(() => localStorage),
      // mobileNavOpen is NOT persisted (drawer always starts closed)
      partialize: (state) => ({
        theme: state.theme,
        dir: state.dir,
        sidebarCollapsed: state.sidebarCollapsed,
        openSections: state.openSections,
      }),
    },
  ),
);

/** Read + toggle helper for one collapsible section/group. */
export function useSectionOpen(id: string, defaultOpen: boolean): [boolean, () => void] {
  const open = useUiStore((state) => state.openSections[id] ?? defaultOpen);
  const setSectionOpen = useUiStore((state) => state.setSectionOpen);
  return [open, () => setSectionOpen(id, !open)];
}
```

### Step 9 — Data hooks (`src/hooks`)

**`src/hooks/queries.ts`**

```ts
import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '../api/endpoints';
import { getWorkWeek, toDateKey } from '../lib/calendar';

export const queryKeys = {
  summaryRoot: ['dashboard-summary'] as const,
  summary: (from: string, to: string) => ['dashboard-summary', from, to] as const,
  project: ['project-current'] as const,
  budget: ['budget-current'] as const,
  files: ['files-approvals'] as const,
  calendar: (month: string) => ['calendar-events', month] as const,
};

/** The Monday..Saturday range shown in the page header. Stable for the whole session. */
export function useWorkWeek() {
  const [week] = useState(() => {
    const { start, end } = getWorkWeek(new Date());
    return { start, end, from: toDateKey(start), to: toDateKey(end) };
  });
  return week;
}

export function useDashboardSummary() {
  const { from, to } = useWorkWeek();
  return useQuery({
    queryKey: queryKeys.summary(from, to),
    queryFn: () => api.getDashboardSummary(from, to),
  });
}

export function useCurrentProject() {
  return useQuery({ queryKey: queryKeys.project, queryFn: api.getCurrentProject });
}

export function useCurrentBudget() {
  return useQuery({ queryKey: queryKeys.budget, queryFn: api.getCurrentBudget });
}

export function useFilesApprovals() {
  return useQuery({ queryKey: queryKeys.files, queryFn: api.getFilesApprovals });
}

export function useCalendarEvents(month: string) {
  return useQuery({
    queryKey: queryKeys.calendar(month),
    queryFn: () => api.getCalendarEvents(month),
    placeholderData: (previous) => previous, // keep old month visible while the next loads
  });
}

export function useApproveFile() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (fileId: string) => api.approveFile(fileId),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: queryKeys.files });
      void queryClient.invalidateQueries({ queryKey: queryKeys.summaryRoot });
    },
  });
}
```

### Step 10 — Small UI components (`src/components/ui`)

**`src/components/ui/Avatar.tsx`**

```tsx
import { useState } from 'react';
import { cx } from '../../lib/cx';

interface AvatarProps {
  name: string;
  src?: string | null;
  size?: 'xs' | 'sm' | 'md' | 'lg' | 'xl';
  grayscale?: boolean;
  status?: 'online' | 'offline';
  className?: string;
}

function initialsOf(name: string): string {
  return name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part.charAt(0).toUpperCase())
    .join('');
}

/** Round photo with initials fallback (used when src is empty or the image fails to load). */
export function Avatar({ name, src, size = 'md', grayscale = false, status, className }: AvatarProps) {
  const [failed, setFailed] = useState(false);
  const showImage = Boolean(src) && !failed;

  return (
    <span className={cx('avatar', `avatar--${size}`, grayscale && 'avatar--grayscale', className)} title={name}>
      {showImage ? (
        <img src={src ?? undefined} alt="" loading="lazy" decoding="async" onError={() => setFailed(true)} />
      ) : (
        <span aria-hidden="true">{initialsOf(name)}</span>
      )}
      {status && <span className={cx('avatar__status', `avatar__status--${status}`)} />}
      <span className="sr-only">{name}</span>
    </span>
  );
}
```

**`src/components/ui/ProgressRing.tsx`** — 72 px SVG ring.

```tsx
interface ProgressRingProps {
  value: number; // 0..100
  label: string;
  size?: number;
  stroke?: number;
}

/** Circular percentage gauge used in the "Current project" card. */
export function ProgressRing({ value, label, size = 72, stroke = 7 }: ProgressRingProps) {
  const clamped = Math.round(Math.min(100, Math.max(0, value)));
  const radius = (size - stroke) / 2;
  const circumference = 2 * Math.PI * radius;
  const offset = circumference * (1 - clamped / 100);
  const center = size / 2;

  return (
    <div className="metric">
      <div
        className="progress-ring"
        style={{ width: size, height: size }}
        role="img"
        aria-label={`${label}: ${clamped}%`}
      >
        <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} aria-hidden="true">
          <circle className="progress-ring__track" cx={center} cy={center} r={radius} strokeWidth={stroke} fill="none" />
          <circle
            className="progress-ring__value"
            cx={center}
            cy={center}
            r={radius}
            strokeWidth={stroke}
            fill="none"
            strokeDasharray={circumference}
            strokeDashoffset={offset}
          />
        </svg>
        <span className="progress-ring__label" aria-hidden="true">
          {clamped}%
        </span>
      </div>
      <span className="metric__label">{label}</span>
    </div>
  );
}
```

**`src/components/ui/AsyncSlot.tsx`** — skeleton / error / content wrapper.

```tsx
import type { ReactNode } from 'react';
import { cx } from '../../lib/cx';

type SkeletonKind = 'hero' | 'budget' | 'files' | 'lead' | 'calendar';

interface QueryLike<T> {
  data: T | undefined;
  isPending: boolean;
  isError: boolean;
  refetch: () => unknown;
}

interface AsyncSlotProps<T> {
  query: QueryLike<T>;
  skeleton: SkeletonKind;
  label: string;
  children: (data: T) => ReactNode;
}

/** Shows a skeleton while loading, a retry card on error, otherwise renders children(data). */
export function AsyncSlot<T>({ query, skeleton, label, children }: AsyncSlotProps<T>) {
  const { data } = query;

  if (query.isPending) {
    return (
      <div className={cx('card', 'skeleton', `skeleton--${skeleton}`)} aria-busy="true">
        <span className="sr-only">Loading {label}…</span>
      </div>
    );
  }

  if (query.isError || data === undefined) {
    return (
      <div className="card card-state" role="alert">
        <p className="card-state__title">Couldn’t load {label}</p>
        <p className="card-state__text">Check your connection and try again.</p>
        <button type="button" className="btn btn--outline btn--sm" onClick={() => void query.refetch()}>
          Try again
        </button>
      </div>
    );
  }

  return <>{children(data)}</>;
}
```

**`src/components/ui/BrandMark.tsx`**

```tsx
/** Round black logo with three dots. */
export function BrandMark() {
  return (
    <span className="brand-mark" aria-hidden="true">
      <span className="brand-mark__dot brand-mark__dot--1" />
      <span className="brand-mark__dot brand-mark__dot--2" />
      <span className="brand-mark__dot brand-mark__dot--3" />
    </span>
  );
}
```

### Step 11 — App shell (`src/components/layout`)

**`src/components/layout/navigation.ts`** — sidebar items and breadcrumbs (edit this file to add menu items).

```ts
import {
  CalendarDays,
  FolderOpen,
  Gauge,
  ListChecks,
  MessageSquare,
  Settings,
  ShoppingBag,
  Users,
  type LucideIcon,
} from 'lucide-react';
import type { NavCounts } from '../../api/schemas';

export interface NavLinkItem {
  to: string;
  label: string;
}

export interface NavGroupItem {
  id: string;
  label: string;
  icon: LucideIcon;
  countKey: keyof NavCounts;
  countTone: 'accent' | 'outline';
  links: NavLinkItem[];
}

export interface NavAppItem {
  to: string;
  label: string;
  icon: LucideIcon;
}

export interface Crumb {
  label: string;
  to?: string;
}

/** "General reports" section */
export const reportGroups: NavGroupItem[] = [
  {
    id: 'dashboards',
    label: 'Dashboards',
    icon: Gauge,
    countKey: 'dashboards',
    countTone: 'accent',
    links: [
      { to: '/dashboards/overview-1', label: 'Overview 1' },
      { to: '/dashboards/overview-2', label: 'Overview 2' },
      { to: '/dashboards/overview-3', label: 'Overview 3' },
      { to: '/dashboards/overview-4', label: 'Overview 4' },
    ],
  },
  {
    id: 'ecommerce',
    label: 'E-Commerce',
    icon: ShoppingBag,
    countKey: 'ecommerce',
    countTone: 'outline',
    links: [
      { to: '/ecommerce/orders', label: 'Orders' },
      { to: '/ecommerce/products', label: 'Products' },
      { to: '/ecommerce/customers', label: 'Customers' },
      { to: '/ecommerce/invoices', label: 'Invoices' },
    ],
  },
];

/** "Apps" section */
export const appLinks: NavAppItem[] = [
  { to: '/calendar', label: 'Calendar', icon: CalendarDays },
  { to: '/files', label: 'Files', icon: FolderOpen },
  { to: '/messages', label: 'Messages', icon: MessageSquare },
  { to: '/tasks', label: 'Tasks', icon: ListChecks },
  { to: '/clients', label: 'Clients', icon: Users },
  { to: '/settings', label: 'Settings', icon: Settings },
];

const extraPages: Record<string, string> = {
  '/search': 'Search',
  '/notifications': 'Notifications',
  '/projects': 'Projects',
  '/budgets': 'Budgets',
};

/** Builds the topbar breadcrumb for the current URL. */
export function getBreadcrumbs(pathname: string): Crumb[] {
  const root: Crumb = { label: 'Studio', to: '/' };

  for (const group of reportGroups) {
    const link = group.links.find((item) => pathname.startsWith(item.to));
    if (link) {
      return [root, { label: group.label, to: group.links[0]?.to }, { label: link.label }];
    }
  }

  const app = appLinks.find((item) => pathname.startsWith(item.to));
  if (app) {
    return [root, { label: 'Apps' }, { label: app.label }];
  }

  const extra = Object.keys(extraPages).find((prefix) => pathname.startsWith(prefix));
  if (extra) {
    return [root, { label: extraPages[extra] ?? 'Page' }];
  }

  return [root, { label: 'Not found' }];
}
```

**`src/components/layout/ThemeSync.tsx`**

```tsx
import { useEffect } from 'react';
import { useUiStore } from '../../store/uiStore';

/** Copies theme + direction from the UI store onto <html data-theme dir>. Renders nothing. */
export function ThemeSync() {
  const theme = useUiStore((state) => state.theme);
  const dir = useUiStore((state) => state.dir);

  useEffect(() => {
    const root = document.documentElement;
    root.dataset.theme = theme;
    root.dir = dir;
  }, [theme, dir]);

  return null;
}
```

**`src/components/layout/Topbar.tsx`**

```tsx
import { Link } from 'react-router';
import { Bell, ChevronRight, House, Menu, Moon, Search, Sun } from 'lucide-react';
import type { User } from '../../api/schemas';
import { cx } from '../../lib/cx';
import { useUiStore } from '../../store/uiStore';
import { Avatar } from '../ui/Avatar';
import type { Crumb } from './navigation';

interface TopbarProps {
  user: User;
  crumbs: Crumb[];
  unreadNotifications: number;
}

/** Opens the sidebar search (drawer on mobile, expands a collapsed sidebar on desktop). */
function openSearch() {
  const ui = useUiStore.getState();
  if (window.matchMedia('(max-width: 1023px)').matches) {
    ui.setMobileNav(true);
  } else if (ui.sidebarCollapsed) {
    ui.toggleSidebar();
  }
  window.setTimeout(() => document.getElementById('sidebar-search')?.focus(), 60);
}

export function Topbar({ user, crumbs, unreadNotifications }: TopbarProps) {
  const theme = useUiStore((state) => state.theme);
  const dir = useUiStore((state) => state.dir);
  const mobileNavOpen = useUiStore((state) => state.mobileNavOpen);
  const toggleTheme = useUiStore((state) => state.toggleTheme);
  const toggleDir = useUiStore((state) => state.toggleDir);
  const setMobileNav = useUiStore((state) => state.setMobileNav);

  return (
    <header className="topbar">
      <button
        type="button"
        className="icon-btn topbar__menu"
        aria-label="Open menu"
        aria-controls="app-sidebar"
        aria-expanded={mobileNavOpen}
        onClick={() => setMobileNav(true)}
      >
        <Menu size={19} />
      </button>

      <nav className="breadcrumb" aria-label="Breadcrumb">
        <ol className="breadcrumb__list">
          {crumbs.map((crumb, index) => {
            const isLast = index === crumbs.length - 1;
            const icon = index === 0 ? <House size={17} /> : null;
            return (
              <li key={`${crumb.label}-${index}`} className="breadcrumb__item">
                {isLast ? (
                  <span className="breadcrumb__current" aria-current="page">
                    {icon}
                    {crumb.label}
                  </span>
                ) : crumb.to ? (
                  <Link to={crumb.to} className="breadcrumb__link">
                    {icon}
                    {crumb.label}
                  </Link>
                ) : (
                  <span className="breadcrumb__link">{crumb.label}</span>
                )}
                {!isLast && <ChevronRight size={15} className="breadcrumb__sep icon-flip-rtl" />}
              </li>
            );
          })}
        </ol>
      </nav>

      <div className="topbar__actions">
        <button type="button" className="icon-btn" aria-label="Search" onClick={openSearch}>
          <Search size={19} />
        </button>

        <div className="user-chip">
          <Avatar name={user.name} src={user.avatarUrl} size="md" />
          <span className="user-chip__text">Hi, {user.firstName}</span>
        </div>

        <button
          type="button"
          className="icon-btn theme-toggle"
          onClick={toggleTheme}
          aria-label={theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'}
        >
          <Moon size={17} className={cx('theme-toggle__icon', theme === 'dark' && 'is-active')} />
          <Sun size={17} className={cx('theme-toggle__icon', theme === 'light' && 'is-active')} />
        </button>

        <button
          type="button"
          className="icon-btn icon-btn--text"
          onClick={toggleDir}
          aria-pressed={dir === 'rtl'}
          aria-label="Toggle RTL layout"
        >
          RTL
        </button>

        <Link
          to="/notifications"
          className="icon-btn icon-btn--solid"
          aria-label={
            unreadNotifications > 0 ? `Notifications, ${unreadNotifications} unread` : 'Notifications'
          }
        >
          <Bell size={19} />
          {unreadNotifications > 0 && <span className="icon-btn__dot" />}
        </Link>
      </div>
    </header>
  );
}
```

**`src/components/dashboard/NextReviewCard.tsx`** (used by the sidebar, so create it now)

```tsx
import { ArrowRight } from 'lucide-react';
import type { NextReview } from '../../api/schemas';
import { formatTime } from '../../lib/format';
import { Avatar } from '../ui/Avatar';

interface NextReviewCardProps {
  review: NextReview;
}

/** Cyan card at the bottom of the sidebar. */
export function NextReviewCard({ review }: NextReviewCardProps) {
  return (
    <section className="review-card" aria-label="Next review">
      <p className="review-card__eyebrow">
        <bdi>Next review · {formatTime(review.startsAt)}</bdi>
      </p>
      <h3 className="review-card__title">{review.title}</h3>
      <div className="review-card__footer">
        <div className="avatar-stack">
          {review.participants.slice(0, 4).map((person) => (
            <Avatar key={person.id} name={person.name} src={person.avatarUrl} size="xs" />
          ))}
        </div>
        {review.joinUrl && (
          <a className="btn btn--dark btn--sm" href={review.joinUrl} target="_blank" rel="noopener noreferrer">
            Join
            <ArrowRight size={15} className="icon-flip-rtl" />
          </a>
        )}
      </div>
    </section>
  );
}
```

**`src/components/layout/Sidebar.tsx`**

```tsx
import { useEffect, useRef, type FormEvent, type ReactNode } from 'react';
import { NavLink, useLocation, useNavigate } from 'react-router';
import { ChevronDown, LogOut, PanelLeftClose, Search } from 'lucide-react';
import type { NavCounts, NextReview, User } from '../../api/schemas';
import { cx } from '../../lib/cx';
import { useSectionOpen, useUiStore } from '../../store/uiStore';
import { Avatar } from '../ui/Avatar';
import { BrandMark } from '../ui/BrandMark';
import { NextReviewCard } from '../dashboard/NextReviewCard';
import { appLinks, reportGroups, type NavGroupItem } from './navigation';

interface SidebarProps {
  user: User;
  counts: NavCounts | null;
  nextReview: NextReview | null;
  onSearch: (query: string) => void;
  onLogout: () => void;
}

const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.userAgent);

export function Sidebar({ user, counts, nextReview, onSearch, onLogout }: SidebarProps) {
  const collapsed = useUiStore((state) => state.sidebarCollapsed);
  const toggleSidebar = useUiStore((state) => state.toggleSidebar);
  const searchRef = useRef<HTMLInputElement>(null);

  // Cmd+K / Ctrl+K focuses the search box
  useEffect(() => {
    function onKeyDown(event: KeyboardEvent) {
      if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        if (useUiStore.getState().sidebarCollapsed) {
          useUiStore.getState().toggleSidebar();
        }
        window.setTimeout(() => searchRef.current?.focus(), 30);
      }
    }
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, []);

  function handleSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (collapsed) {
      toggleSidebar();
      window.setTimeout(() => searchRef.current?.focus(), 30);
      return;
    }
    const query = searchRef.current?.value.trim() ?? '';
    if (query) {
      onSearch(query);
    }
  }

  return (
    <aside id="app-sidebar" className="sidebar" aria-label="Sidebar">
      <div className="sidebar__brand">
        <BrandMark />
        <span className="brand-text">
          <span className="brand-text__name">Avava</span>
          <span className="brand-text__sub">Studio OS</span>
        </span>
        <button
          type="button"
          className="sidebar__collapse"
          onClick={toggleSidebar}
          aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
          aria-expanded={!collapsed}
        >
          <PanelLeftClose size={16} className="icon-flip-rtl" />
        </button>
      </div>

      <form className="sidebar-search" role="search" onSubmit={handleSearch}>
        <button type="submit" className="sidebar-search__submit" aria-label="Search">
          <Search size={17} />
        </button>
        <input
          id="sidebar-search"
          ref={searchRef}
          className="sidebar-search__input"
          type="search"
          name="q"
          placeholder="Search or jump to..."
          aria-label="Search or jump to"
          autoComplete="off"
          maxLength={100}
        />
        <kbd className="kbd">{isMac ? '⌘ K' : 'Ctrl K'}</kbd>
      </form>

      <nav className="sidebar__nav" aria-label="Main">
        <NavSection id="general-reports" label="General reports" count={counts?.generalReports} defaultOpen>
          {reportGroups.map((group) => (
            <NavGroup key={group.id} group={group} count={counts?.[group.countKey]} />
          ))}
        </NavSection>

        <NavSection id="apps" label="Apps" count={counts?.apps} defaultOpen={false}>
          {appLinks.map((app) => {
            const Icon = app.icon;
            return (
              <NavLink key={app.to} to={app.to} className="nav-link" title={app.label}>
                <span className="nav-item__icon">
                  <Icon size={16} />
                </span>
                <span className="nav-link__label">{app.label}</span>
              </NavLink>
            );
          })}
        </NavSection>
      </nav>

      <div className="sidebar__footer">
        {nextReview && <NextReviewCard review={nextReview} />}

        <div className="sidebar-user">
          <Avatar name={user.name} src={user.avatarUrl} size="lg" status="online" />
          <div className="sidebar-user__text">
            <span className="sidebar-user__name">{user.name}</span>
            <span className="sidebar-user__role">{user.role}</span>
          </div>
          <button type="button" className="sidebar-user__logout" onClick={onLogout} aria-label="Log out">
            <LogOut size={16} className="icon-flip-rtl" />
          </button>
        </div>
      </div>
    </aside>
  );
}

// ---------------------------------------------------------------------------

interface NavSectionProps {
  id: string;
  label: string;
  count: number | undefined;
  defaultOpen: boolean;
  children: ReactNode;
}

function NavSection({ id, label, count, defaultOpen, children }: NavSectionProps) {
  const [open, toggle] = useSectionOpen(id, defaultOpen);
  const bodyId = `nav-section-${id}`;

  return (
    <div className="nav-section" data-open={open}>
      <button
        type="button"
        className="nav-section__header"
        aria-expanded={open}
        aria-controls={bodyId}
        onClick={toggle}
      >
        <span className="nav-section__label">{label}</span>
        {count !== undefined && <span className="count-badge count-badge--muted">{count}</span>}
        <span className="nav-section__rule" aria-hidden="true" />
        <ChevronDown size={16} className="nav-section__chevron" />
      </button>
      <div id={bodyId} className="nav-section__body">
        {children}
      </div>
    </div>
  );
}

// ---------------------------------------------------------------------------

interface NavGroupProps {
  group: NavGroupItem;
  count: number | undefined;
}

function NavGroup({ group, count }: NavGroupProps) {
  const location = useLocation();
  const navigate = useNavigate();
  const collapsed = useUiStore((state) => state.sidebarCollapsed);
  const isActive = group.links.some((link) => location.pathname.startsWith(link.to));
  const [open, toggle] = useSectionOpen(`group-${group.id}`, isActive);
  const Icon = group.icon;
  const listId = `nav-group-${group.id}`;

  function handleClick() {
    const firstLink = group.links[0];
    if (collapsed && firstLink) {
      navigate(firstLink.to); // collapsed sidebar: icon jumps straight to the first page
      return;
    }
    toggle();
  }

  return (
    <div className="nav-group" data-open={open} data-active={isActive}>
      <button
        type="button"
        className="nav-item"
        aria-expanded={open}
        aria-controls={listId}
        onClick={handleClick}
        title={group.label}
      >
        <span className="nav-item__icon">
          <Icon size={17} />
        </span>
        <span className="nav-item__label">{group.label}</span>
        {count !== undefined && (
          <span className={cx('count-badge', `count-badge--${group.countTone}`)}>{count}</span>
        )}
        <ChevronDown size={16} className="nav-item__chevron" />
      </button>

      <ul id={listId} className="subnav">
        {group.links.map((link) => (
          <li key={link.to}>
            <NavLink to={link.to} className="subnav__link">
              <span className="subnav__bullet" aria-hidden="true" />
              {link.label}
            </NavLink>
          </li>
        ))}
      </ul>
    </div>
  );
}
```

**`src/components/layout/AppLayout.tsx`**

```tsx
import { useEffect } from 'react';
import { Outlet, useLocation, useNavigate } from 'react-router';
import { useAuthStore } from '../../auth/authStore';
import { logout } from '../../auth/session';
import { useDashboardSummary } from '../../hooks/queries';
import { useRealtime } from '../../realtime/useRealtime';
import { useUiStore } from '../../store/uiStore';
import { getBreadcrumbs } from './navigation';
import { Sidebar } from './Sidebar';
import { Topbar } from './Topbar';

/** Sidebar + topbar frame around every signed-in page. */
export function AppLayout() {
  const user = useAuthStore((state) => state.user);
  const sidebarCollapsed = useUiStore((state) => state.sidebarCollapsed);
  const mobileNavOpen = useUiStore((state) => state.mobileNavOpen);
  const setMobileNav = useUiStore((state) => state.setMobileNav);
  const summary = useDashboardSummary();
  const location = useLocation();
  const navigate = useNavigate();

  useRealtime();

  // Close the mobile drawer after navigating
  useEffect(() => {
    setMobileNav(false);
  }, [location.pathname, setMobileNav]);

  // Escape closes the mobile drawer
  useEffect(() => {
    if (!mobileNavOpen) {
      return;
    }
    function onKeyDown(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        setMobileNav(false);
      }
    }
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [mobileNavOpen, setMobileNav]);

  if (!user) {
    return null; // RequireAuth guarantees a user; this only satisfies TypeScript
  }

  async function handleLogout() {
    await logout();
    navigate('/login', { replace: true });
  }

  return (
    <div
      className="app-shell"
      data-sidebar={sidebarCollapsed ? 'collapsed' : 'expanded'}
      data-mobile-nav={mobileNavOpen ? 'open' : 'closed'}
    >
      <a href="#main-content" className="skip-link">
        Skip to content
      </a>

      <Sidebar
        user={user}
        counts={summary.data?.navCounts ?? null}
        nextReview={summary.data?.nextReview ?? null}
        onSearch={(query) => navigate(`/search?q=${encodeURIComponent(query)}`)}
        onLogout={() => void handleLogout()}
      />

      <div className="sidebar-backdrop" aria-hidden="true" onClick={() => setMobileNav(false)} />

      <div className="main">
        <Topbar
          user={user}
          crumbs={getBreadcrumbs(location.pathname)}
          unreadNotifications={summary.data?.unreadNotifications ?? 0}
        />
        <main id="main-content" className="main__content" tabIndex={-1}>
          <Outlet />
        </main>
      </div>
    </div>
  );
}
```

### Step 12 — Dashboard cards (`src/components/dashboard`)

**`src/components/dashboard/PageHeader.tsx`**

```tsx
import { Link } from 'react-router';
import type { DashboardSummary } from '../../api/schemas';
import { formatTime } from '../../lib/format';

interface PageHeaderProps {
  title: string;
  rangeLabel: string;
  summary: DashboardSummary | undefined;
}

function plural(count: number, singular: string, pluralWord: string): string {
  return `${count} ${count === 1 ? singular : pluralWord}`;
}

/** "Studio overview  Mon 30 Nov – Sat 5 Dec 2026        • 10 active projects  • 3 approvals  [Review at 15:00]" */
export function PageHeader({ title, rangeLabel, summary }: PageHeaderProps) {
  return (
    <section className="page-header" aria-labelledby="page-title">
      <div className="page-header__titles">
        <h1 id="page-title" className="page-title">
          {title}
        </h1>
        <p className="page-subtitle">
          <bdi>{rangeLabel}</bdi>
        </p>
      </div>

      {summary ? (
        <ul className="status-chips">
          <li className="chip">
            <span className="chip__dot chip__dot--info" aria-hidden="true" />
            <bdi>{plural(summary.activeProjects, 'active project', 'active projects')}</bdi>
          </li>
          <li className="chip">
            <span className="chip__dot chip__dot--warning" aria-hidden="true" />
            <bdi>{plural(summary.pendingApprovals, 'approval', 'approvals')}</bdi>
          </li>
          {summary.nextReview && (
            <li>
              <Link to="/calendar" className="chip chip--solid">
                <bdi>Review at {formatTime(summary.nextReview.startsAt)}</bdi>
              </Link>
            </li>
          )}
        </ul>
      ) : (
        <ul className="status-chips" aria-hidden="true">
          <li className="skeleton skeleton--chip" />
          <li className="skeleton skeleton--chip" />
          <li className="skeleton skeleton--chip" />
        </ul>
      )}
    </section>
  );
}
```

**`src/components/dashboard/DashboardGrid.tsx`**

```tsx
import type { ReactNode } from 'react';

interface DashboardGridProps {
  hero: ReactNode;
  budget: ReactNode;
  files: ReactNode;
  lead: ReactNode;
  calendar: ReactNode;
}

/**
 * 3 columns on desktop:  [hero] [budget + files] [lead + calendar]
 * 2 columns < 1280px (side column moves below), 1 column < 768px. See dashboard.css section 10 + 19.
 */
export function DashboardGrid({ hero, budget, files, lead, calendar }: DashboardGridProps) {
  return (
    <div className="dashboard-grid">
      <div className="dashboard-col dashboard-col--hero">{hero}</div>
      <div className="dashboard-col dashboard-col--main">
        {budget}
        {files}
      </div>
      <div className="dashboard-col dashboard-col--side">
        {lead}
        {calendar}
      </div>
    </div>
  );
}
```

**`src/components/dashboard/CurrentProjectCard.tsx`**

```tsx
import { useState } from 'react';
import { Link } from 'react-router';
import { ArrowUpRight } from 'lucide-react';
import type { Project, ProjectStatus } from '../../api/schemas';
import { cx } from '../../lib/cx';
import { ProgressRing } from '../ui/ProgressRing';

const STATUS_LABEL: Record<ProjectStatus, string> = {
  on_track: 'On track',
  at_risk: 'At risk',
  off_track: 'Off track',
};

const STATUS_BADGE: Record<ProjectStatus, string> = {
  on_track: 'badge--light',
  at_risk: 'badge--warning',
  off_track: 'badge--danger',
};

interface CurrentProjectCardProps {
  project: Project;
}

/** Tall black & white photo card with 3 progress rings. */
export function CurrentProjectCard({ project }: CurrentProjectCardProps) {
  const [imageFailed, setImageFailed] = useState(false);
  const showImage = Boolean(project.coverUrl) && !imageFailed;

  return (
    <article className="card project-hero" aria-labelledby="project-title">
      {showImage ? (
        <img
          className="project-hero__media"
          src={project.coverUrl ?? undefined}
          alt=""
          decoding="async"
          onError={() => setImageFailed(true)}
        />
      ) : (
        <div className="project-hero__media project-hero__media--fallback" aria-hidden="true" />
      )}

      <div className="project-hero__top">
        <div className="project-hero__label">
          <span className="eyebrow">Current project</span>
          <span className={cx('badge', STATUS_BADGE[project.status])}>{STATUS_LABEL[project.status]}</span>
        </div>
        <Link
          to={`/projects/${encodeURIComponent(project.id)}`}
          className="circle-btn circle-btn--lg"
          aria-label={`Open ${project.title}`}
        >
          <ArrowUpRight size={19} className="icon-flip-rtl" />
        </Link>
      </div>

      <div className="project-hero__bottom">
        <h2 id="project-title" className="project-hero__title">
          {project.title}
        </h2>
        <p className="project-hero__tags">{project.tags.join(' · ')}</p>
        <div className="metrics-panel">
          <ProgressRing value={project.metrics.delivery} label="Delivery" />
          <ProgressRing value={project.metrics.capacity} label="Capacity" />
          <ProgressRing value={project.metrics.budget} label="Budget" />
        </div>
      </div>
    </article>
  );
}
```

**`src/components/dashboard/BudgetCard.tsx`**

```tsx
import { Link } from 'react-router';
import { ArrowUpRight, Wallet } from 'lucide-react';
import type { Budget, BudgetStatus } from '../../api/schemas';
import { formatMoneyCompact } from '../../lib/format';

const STATUS_LABEL: Record<BudgetStatus, string> = {
  on_plan: 'On plan',
  at_risk: 'At risk',
  over_budget: 'Over budget',
};

interface BudgetCardProps {
  budget: Budget;
}

/** Light-cyan card: total, title, striped progress bar, spent / available. */
export function BudgetCard({ budget }: BudgetCardProps) {
  const available = Math.max(0, budget.total - budget.spent);
  const percent = budget.total > 0 ? Math.min(100, (budget.spent / budget.total) * 100) : 0;
  const money = (value: number) => formatMoneyCompact(value, budget.currency);

  return (
    <article className="card card--accent budget-card" aria-labelledby="budget-title">
      <header className="budget-card__head">
        <span className="icon-tile" aria-hidden="true">
          <Wallet size={19} />
        </span>
        <div className="budget-card__total">
          <span className="stat-label">Total</span>
          <span className="stat-value">{money(budget.total)}</span>
        </div>
        <Link to="/budgets/current" className="budget-card__link" aria-label="Open budget details">
          <ArrowUpRight size={19} className="icon-flip-rtl" />
        </Link>
      </header>

      <div>
        <h2 id="budget-title" className="budget-card__title">
          {budget.title}
        </h2>
        <p className="budget-card__meta">
          <span>
            {budget.client} · {budget.scope}
          </span>
          <span className="badge badge--dark">{STATUS_LABEL[budget.status]}</span>
        </p>
      </div>

      <div
        className="budget-bar"
        role="progressbar"
        aria-label="Budget spent"
        aria-valuemin={0}
        aria-valuemax={100}
        aria-valuenow={Math.round(percent)}
      >
        <span className="budget-bar__fill" style={{ width: `${percent}%` }} />
      </div>

      <footer className="budget-card__foot">
        <div>
          <span className="stat-label">Spent</span>
          <span className="stat-value">{money(budget.spent)}</span>
        </div>
        <div className="text-end">
          <span className="stat-label">Available</span>
          <span className="stat-value">{money(available)}</span>
        </div>
      </footer>
    </article>
  );
}
```

**`src/components/dashboard/FilesApprovalsCard.tsx`**

```tsx
import { Link } from 'react-router';
import { ArrowRight, Ellipsis, FileText } from 'lucide-react';
import type { FileItem, FilesApprovals } from '../../api/schemas';
import { cx } from '../../lib/cx';
import { formatDayMonth, formatFileSize } from '../../lib/format';

const FILE_LABEL: Record<FileItem['type'], string> = {
  pdf: 'PDF',
  doc: 'DOC',
  zip: 'ZIP',
  img: 'IMG',
  other: 'FILE',
};

interface FilesApprovalsCardProps {
  data: FilesApprovals;
  approvingId: string | null;
  error: string | null;
  onApprove: (fileId: string) => void;
}

/** Light-grey card listing files waiting for approval. */
export function FilesApprovalsCard({ data, approvingId, error, onApprove }: FilesApprovalsCardProps) {
  return (
    <article className="card card--light files-card" aria-labelledby="files-title">
      <header className="files-card__head">
        <h2 id="files-title" className="card-title">
          Files &amp; approvals
        </h2>
        <span className="badge badge--dark">
          <bdi>
            {data.approved} / {data.total} approved
          </bdi>
        </span>
      </header>

      <div className="files-card__toolbar">
        <Link to="/files" className="link-arrow">
          View all
          <ArrowRight size={16} className="icon-flip-rtl" />
        </Link>
      </div>

      {error && (
        <p className="files-card__error" role="alert">
          {error}
        </p>
      )}

      {data.items.length === 0 ? (
        <p className="files-card__empty">No files waiting for approval.</p>
      ) : (
        <ul className="file-list">
          {data.items.map((file) => {
            const label = FILE_LABEL[file.type];
            const isApproved = file.status === 'approved';
            const isRejected = file.status === 'rejected';
            const isBusy = approvingId === file.id;

            return (
              <li key={file.id} className="file-row">
                <span className="file-icon" aria-hidden="true">
                  <FileText size={15} />
                  <span className="file-icon__ext">{label}</span>
                </span>

                <div className="file-row__body">
                  <p className="file-row__name">
                    <bdi>{file.name}</bdi>
                  </p>
                  <p className="file-row__meta">
                    <bdi>
                      {label} · {formatFileSize(file.sizeBytes)} · {formatDayMonth(file.uploadedAt)}
                    </bdi>
                  </p>
                </div>

                <button
                  type="button"
                  className={cx('btn', 'btn--sm', isApproved ? 'btn--dark' : 'btn--outline')}
                  disabled={isApproved || isRejected || isBusy}
                  aria-busy={isBusy}
                  onClick={() => onApprove(file.id)}
                  aria-label={isApproved ? `${file.name} approved` : `Approve ${file.name}`}
                >
                  {isApproved ? 'Approved' : isRejected ? 'Rejected' : isBusy ? 'Approving…' : 'Approve'}
                </button>

                <Link
                  to={`/files/${encodeURIComponent(file.id)}`}
                  className="btn btn--sm btn--outline btn--icon"
                  aria-label={`More actions for ${file.name}`}
                >
                  <Ellipsis size={15} />
                </Link>
              </li>
            );
          })}
        </ul>
      )}
    </article>
  );
}
```

**`src/components/dashboard/ProjectLeadCard.tsx`**

```tsx
import { MessageCircle } from 'lucide-react';
import type { Project } from '../../api/schemas';
import { Avatar } from '../ui/Avatar';

interface ProjectLeadCardProps {
  lead: Project['lead'];
  onMessage: () => void;
}

/** Dark card: grayscale avatar, "PROJECT LEAD", name, role, white message button. */
export function ProjectLeadCard({ lead, onMessage }: ProjectLeadCardProps) {
  return (
    <article className="card lead-card" aria-labelledby="lead-name">
      <Avatar name={lead.name} src={lead.avatarUrl} size="xl" grayscale />
      <div className="lead-card__body">
        <span className="eyebrow eyebrow--muted">Project lead</span>
        <h2 id="lead-name" className="lead-card__name">
          {lead.name}
        </h2>
        <p className="lead-card__role">{lead.role}</p>
      </div>
      <button type="button" className="circle-btn circle-btn--lg" onClick={onMessage} aria-label={`Message ${lead.name}`}>
        <MessageCircle size={18} />
      </button>
    </article>
  );
}
```

**`src/components/dashboard/CalendarCard.tsx`**

```tsx
import { useMemo, useState } from 'react';
import { Link } from 'react-router';
import { ArrowRight, ChevronLeft, ChevronRight } from 'lucide-react';
import type { CalendarEvent } from '../../api/schemas';
import {
  buildMonthGrid,
  formatLongDate,
  formatMonthLabel,
  shiftMonth,
  toDateKey,
  toMonthKey,
  weekdayInitials,
  type MonthRef,
} from '../../lib/calendar';
import { cx } from '../../lib/cx';
import { formatTime } from '../../lib/format';

interface CalendarCardProps {
  month: MonthRef;
  events: CalendarEvent[];
  isFetching: boolean;
  onMonthChange: (month: MonthRef) => void;
}

const WEEKDAYS = weekdayInitials();

/** Month grid (Monday first) + agenda for the selected day. */
export function CalendarCard({ month, events, isFetching, onMonthChange }: CalendarCardProps) {
  const [today] = useState(() => new Date()); // read the clock once (keeps render pure)
  const todayKey = toDateKey(today);
  const [selectedKey, setSelectedKey] = useState(todayKey);
  const days = useMemo(() => buildMonthGrid(month, today), [month, today]);

  const eventsByDay = useMemo(() => {
    const map = new Map<string, CalendarEvent[]>();
    for (const event of events) {
      const key = toDateKey(new Date(event.startsAt));
      map.set(key, [...(map.get(key) ?? []), event]);
    }
    return map;
  }, [events]);

  const selectedEvents = eventsByDay.get(selectedKey) ?? [];
  const agendaLabel = selectedKey === todayKey ? 'Today' : formatLongDate(selectedKey);
  const firstOfMonthKey = `${toMonthKey(month)}-01`;

  function selectDay(key: string, inMonth: boolean) {
    setSelectedKey(key);
    if (!inMonth) {
      onMonthChange(shiftMonth(month, key < firstOfMonthKey ? -1 : 1));
    }
  }

  return (
    <article className="card calendar-card" aria-labelledby="calendar-title" aria-busy={isFetching}>
      <header className="calendar-card__head">
        <h2 id="calendar-title" className="calendar-card__month" aria-live="polite">
          {formatMonthLabel(month)}
        </h2>
        <div className="calendar-card__nav">
          <button
            type="button"
            className="icon-btn icon-btn--sm"
            aria-label="Previous month"
            onClick={() => onMonthChange(shiftMonth(month, -1))}
          >
            <ChevronLeft size={16} className="icon-flip-rtl" />
          </button>
          <button
            type="button"
            className="icon-btn icon-btn--sm"
            aria-label="Next month"
            onClick={() => onMonthChange(shiftMonth(month, 1))}
          >
            <ChevronRight size={16} className="icon-flip-rtl" />
          </button>
        </div>
      </header>

      <div className="calendar-grid">
        {WEEKDAYS.map((initial, index) => (
          <span key={`weekday-${index}`} className="calendar-grid__weekday" aria-hidden="true">
            {initial}
          </span>
        ))}

        {days.map((day) => {
          const count = eventsByDay.get(day.key)?.length ?? 0;
          const isSelected = day.key === selectedKey;
          const label = [
            formatLongDate(day.key),
            day.isToday ? 'today' : null,
            count > 0 ? `${count} ${count === 1 ? 'event' : 'events'}` : null,
          ]
            .filter(Boolean)
            .join(', ');

          return (
            <div key={day.key} className="calendar-grid__cell">
              <button
                type="button"
                className={cx(
                  'calendar-day',
                  !day.inMonth && 'calendar-day--outside',
                  day.isToday && 'calendar-day--today',
                  isSelected && !day.isToday && 'calendar-day--selected',
                  count > 0 && !day.isToday && 'calendar-day--has-event',
                )}
                aria-pressed={isSelected}
                aria-label={label}
                onClick={() => selectDay(day.key, day.inMonth)}
              >
                {day.day}
              </button>
            </div>
          );
        })}
      </div>

      <section className="agenda" aria-labelledby="agenda-title">
        <p id="agenda-title" className="eyebrow eyebrow--muted">
          Agenda · {agendaLabel}
        </p>

        {selectedEvents.length === 0 ? (
          <p className="agenda__empty">Nothing scheduled.</p>
        ) : (
          <ul className="agenda__list">
            {selectedEvents.slice(0, 3).map((event) => (
              <li key={event.id} className="agenda__item">
                <p className="agenda__title">
                  <bdi>{event.title}</bdi>
                </p>
                <p className="agenda__meta">
                  <bdi>
                    {formatTime(event.startsAt)} – {formatTime(event.endsAt)} · {event.attendees.join(', ')}
                  </bdi>
                </p>
              </li>
            ))}
          </ul>
        )}

        <Link to="/calendar" className="btn btn--solid btn--block">
          Open full schedule
          <ArrowRight size={16} className="icon-flip-rtl" />
        </Link>
      </section>
    </article>
  );
}
```

### Step 13 — Pages (`src/pages`)

**`src/pages/DashboardPage.tsx`**

```tsx
import { useState } from 'react';
import { useNavigate } from 'react-router';
import { getErrorMessage } from '../api/http';
import {
  useApproveFile,
  useCalendarEvents,
  useCurrentBudget,
  useCurrentProject,
  useDashboardSummary,
  useFilesApprovals,
  useWorkWeek,
} from '../hooks/queries';
import { toMonthKey, type MonthRef } from '../lib/calendar';
import { formatRangeLabel } from '../lib/format';
import { AsyncSlot } from '../components/ui/AsyncSlot';
import { BudgetCard } from '../components/dashboard/BudgetCard';
import { CalendarCard } from '../components/dashboard/CalendarCard';
import { CurrentProjectCard } from '../components/dashboard/CurrentProjectCard';
import { DashboardGrid } from '../components/dashboard/DashboardGrid';
import { FilesApprovalsCard } from '../components/dashboard/FilesApprovalsCard';
import { PageHeader } from '../components/dashboard/PageHeader';
import { ProjectLeadCard } from '../components/dashboard/ProjectLeadCard';

/** Route: /dashboards/overview-1  ("Studio overview") */
export function DashboardPage() {
  const navigate = useNavigate();
  const { start, end } = useWorkWeek();
  const summary = useDashboardSummary();
  const project = useCurrentProject();
  const budget = useCurrentBudget();
  const files = useFilesApprovals();
  const approve = useApproveFile();

  const [month, setMonth] = useState<MonthRef>(() => {
    const now = new Date();
    return { year: now.getFullYear(), monthIndex: now.getMonth() };
  });
  const calendar = useCalendarEvents(toMonthKey(month));

  return (
    <>
      <PageHeader title="Studio overview" rangeLabel={formatRangeLabel(start, end)} summary={summary.data} />

      <DashboardGrid
        hero={
          <AsyncSlot query={project} skeleton="hero" label="current project">
            {(data) => <CurrentProjectCard project={data} />}
          </AsyncSlot>
        }
        budget={
          <AsyncSlot query={budget} skeleton="budget" label="budget">
            {(data) => <BudgetCard budget={data} />}
          </AsyncSlot>
        }
        files={
          <AsyncSlot query={files} skeleton="files" label="files">
            {(data) => (
              <FilesApprovalsCard
                data={data}
                approvingId={approve.isPending ? (approve.variables ?? null) : null}
                error={approve.isError ? getErrorMessage(approve.error) : null}
                onApprove={(fileId) => approve.mutate(fileId)}
              />
            )}
          </AsyncSlot>
        }
        lead={
          <AsyncSlot query={project} skeleton="lead" label="project lead">
            {(data) => (
              <ProjectLeadCard
                lead={data.lead}
                onMessage={() => navigate(`/messages?to=${encodeURIComponent(data.lead.id)}`)}
              />
            )}
          </AsyncSlot>
        }
        calendar={
          <CalendarCard
            month={month}
            events={calendar.data ?? []}
            isFetching={calendar.isFetching}
            onMonthChange={setMonth}
          />
        }
      />
    </>
  );
}
```

**`src/pages/LoginPage.tsx`**

```tsx
import { useState, type FormEvent } from 'react';
import { Navigate, useLocation, useNavigate } from 'react-router';
import { isAxiosError } from 'axios';
import { env } from '../config/env';
import { getErrorMessage } from '../api/http';
import { useAuthStore } from '../auth/authStore';
import { login } from '../auth/session';
import { BrandMark } from '../components/ui/BrandMark';

/** Only allow redirects to paths inside this app (blocks open-redirects like "//evil.com"). */
function safeRedirect(state: unknown): string {
  if (state && typeof state === 'object' && 'from' in state && typeof state.from === 'string') {
    const from = state.from;
    if (from.startsWith('/') && !from.startsWith('//') && from !== '/login') {
      return from;
    }
  }
  return '/';
}

export function LoginPage() {
  const status = useAuthStore((state) => state.status);
  const navigate = useNavigate();
  const location = useLocation();
  const [error, setError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const redirectTo = safeRedirect(location.state);

  if (status === 'authenticated') {
    return <Navigate to={redirectTo} replace />;
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const email = String(form.get('email') ?? '').trim();
    const password = String(form.get('password') ?? '');

    setSubmitting(true);
    setError(null);
    try {
      await login(email, password);
      navigate(redirectTo, { replace: true });
    } catch (err) {
      const badCredentials =
        isAxiosError(err) && (err.response?.status === 401 || err.response?.status === 422);
      if (badCredentials) {
        setError('Email or password is incorrect.');
      } else if (env.VITE_USE_MOCKS && err instanceof Error) {
        setError(err.message);
      } else {
        setError(getErrorMessage(err));
      }
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <main className="auth-page">
      <form className="auth-card" onSubmit={(event: FormEvent<HTMLFormElement>) => void handleSubmit(event)}>
        <div className="auth-card__brand">
          <BrandMark />
          <span className="brand-text">
            <span className="brand-text__name">Avava</span>
            <span className="brand-text__sub">Studio OS</span>
          </span>
        </div>

        <div>
          <h1 className="auth-card__title">Welcome back</h1>
          <p className="auth-card__subtitle">Sign in to your studio workspace.</p>
        </div>

        {error && (
          <p className="form-error" role="alert">
            {error}
          </p>
        )}

        <label className="field">
          <span className="field__label">Email</span>
          <input
            className="input"
            type="email"
            name="email"
            autoComplete="username"
            required
            maxLength={254}
            aria-invalid={error ? true : undefined}
          />
        </label>

        <label className="field">
          <span className="field__label">Password</span>
          <input
            className="input"
            type="password"
            name="password"
            autoComplete="current-password"
            required
            minLength={4}
            maxLength={200}
            aria-invalid={error ? true : undefined}
          />
        </label>

        <button type="submit" className="btn btn--primary btn--block" disabled={submitting}>
          {submitting ? 'Signing in…' : 'Sign in'}
        </button>

        {env.VITE_USE_MOCKS && (
          <p className="text-muted">Mock mode: any email and a password of 4+ characters works.</p>
        )}
      </form>
    </main>
  );
}
```

**`src/pages/PlaceholderPage.tsx`**

```tsx
import { Link, useLocation, useSearchParams } from 'react-router';
import { getBreadcrumbs } from '../components/layout/navigation';

/** Used for every route that is in the navigation but not built yet. */
export function PlaceholderPage() {
  const location = useLocation();
  const [searchParams] = useSearchParams();
  const crumbs = getBreadcrumbs(location.pathname);
  const title = crumbs[crumbs.length - 1]?.label ?? 'Page';
  const query = searchParams.get('q');

  return (
    <section className="placeholder-page">
      <h1 className="page-title">{title}</h1>
      <p className="placeholder-page__text">
        {query
          ? `Results for “${query}” will appear here.`
          : 'This page is part of the navigation but has not been built yet.'}
      </p>
      <Link to="/dashboards/overview-1" className="btn btn--solid">
        Back to overview
      </Link>
    </section>
  );
}
```

### Step 14 — Router, App, entry point

**`src/router.tsx`**

```tsx
import { createBrowserRouter, Navigate } from 'react-router';
import { RequireAuth } from './auth/RequireAuth';
import { AppLayout } from './components/layout/AppLayout';
import { DashboardPage } from './pages/DashboardPage';
import { LoginPage } from './pages/LoginPage';
import { PlaceholderPage } from './pages/PlaceholderPage';

export const router = createBrowserRouter([
  { path: '/login', element: <LoginPage /> },
  {
    element: <RequireAuth />,
    children: [
      {
        element: <AppLayout />,
        children: [
          { index: true, element: <Navigate to="/dashboards/overview-1" replace /> },
          { path: 'dashboards/overview-1', element: <DashboardPage /> },
          { path: '*', element: <PlaceholderPage /> },
        ],
      },
    ],
  },
]);
```

**`src/App.tsx`** (replace the template file)

```tsx
import { QueryClientProvider } from '@tanstack/react-query';
import { ReactQueryDevtools } from '@tanstack/react-query-devtools';
import { RouterProvider } from 'react-router/dom';
import { queryClient } from './lib/queryClient';
import { router } from './router';
import { ThemeSync } from './components/layout/ThemeSync';

export function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <ThemeSync />
      <RouterProvider router={router} />
      {/* Devtools are automatically removed from production builds */}
      <ReactQueryDevtools initialIsOpen={false} />
    </QueryClientProvider>
  );
}
```

**`src/main.tsx`** (replace the template file)

```tsx
import '@fontsource-variable/urbanist';
import './styles/dashboard.css';

import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { App } from './App';
import { restoreSession } from './auth/session';

// Try to restore the session from the httpOnly refresh cookie before the first protected render.
void restoreSession();

const rootElement = document.getElementById('root');
if (!rootElement) {
  throw new Error('Root element #root not found in index.html');
}

createRoot(rootElement).render(
  <StrictMode>
    <App />
  </StrictMode>,
);
```

### Step 15 — Images

Put three images in `public/images/` (any JPG works; use your own licensed photos):

| File | Used for | Suggested size |
|---|---|---|
| `project-cover.jpg` | Current project card (shown black & white by CSS) | 900 × 1400 portrait |
| `alex.jpg` | Project lead + review participants | 256 × 256 square |
| `olivia.jpg` | Signed-in user | 256 × 256 square |

If an image is missing the UI falls back automatically (initials in avatars, a grey gradient in the project card). With the real backend these URLs come from PHP (`avatarUrl`, `coverUrl`).

### Step 16 — Run and verify

```bash
bun run dev       # http://localhost:5173  (mock mode)
bun run build     # type-check (tsc -b) + production build into dist/
bun run preview   # serve the production build locally
bun run lint      # optional
```

In mock mode any email + a 4+ character password logs in; the session is restored on reload. Then walk through the checklist in §12.

---

## 6. Data flow cheat-sheet

| UI element | Hook | API function | PHP endpoint | Real-time event that updates it |
|---|---|---|---|---|
| Header chips, sidebar counts, next review, bell dot | `useDashboardSummary` | `getDashboardSummary(from, to)` | `GET /api/dashboard/summary?from&to` | `summary.changed`, `file.updated` |
| Current project + Project lead | `useCurrentProject` | `getCurrentProject()` | `GET /api/projects/current` | `project.updated` |
| Campaign budget | `useCurrentBudget` | `getCurrentBudget()` | `GET /api/budgets/current` | `budget.updated` |
| Files & approvals | `useFilesApprovals` | `getFilesApprovals()` | `GET /api/files/approvals` | `file.updated` |
| Approve button | `useApproveFile` | `approveFile(id)` | `POST /api/files/{id}/approve` | — |
| Calendar + agenda | `useCalendarEvents(month)` | `getCalendarEvents('2026-12')` | `GET /api/calendar/events?month=2026-12` | `calendar.changed` |
| Login / session | `login`, `restoreSession`, `logout` | `login`, `getMe` | `/api/auth/login`, `/refresh`, `/me`, `/logout` | — |

---

## 7. Authentication flow (what happens, in order)

1. **App start** → `restoreSession()` calls `POST /api/auth/refresh`. The browser sends the httpOnly refresh cookie automatically (`withCredentials: true`). If PHP answers `200 { accessToken }`, the app calls `GET /api/auth/me` and the user is signed in. Otherwise status becomes `anonymous` and `RequireAuth` redirects to `/login`.
2. **Login** → `POST /api/auth/login { email, password }` → `200 { accessToken, user }` + `Set-Cookie` refresh cookie.
3. **Every request** → `Authorization: Bearer <accessToken>`. If the token expires in under 30 s it is refreshed first.
4. **`401` response** → one refresh for all pending requests, then each failed request is replayed once. If refresh fails → session cleared → login page.
5. **Real-time** → before every (re)connect the STOMP client takes a fresh token and sends it as `passcode`.
6. **Logout** → `POST /api/auth/logout` (PHP revokes the refresh token in Redis and clears the cookie), WebSocket closed, query cache cleared.

---

## 8. Responsive & theming rules (already implemented in the CSS)

| Width | Layout |
|---|---|
| ≥ 1600 px | 3 columns, slightly larger gaps |
| 1280–1599 px | 3 columns (reference design) |
| 1024–1279 px | 2 columns; project lead + calendar side by side under the others |
| 768–1023 px | Sidebar becomes a drawer (hamburger in topbar), 2 columns |
| < 768 px | 1 column; breadcrumb shows only the current page; "Hi, Olivia" text hidden |
| < 480 px | RTL button and the "···" file buttons hidden |

- Theme: `document.documentElement.dataset.theme = 'dark' | 'light'` (done by `ThemeSync`).
- Direction: `document.documentElement.dir = 'ltr' | 'rtl'`. All CSS uses logical properties (`margin-inline-start`, `inset-inline-end`, …). Arrows/chevrons that must mirror carry the class `icon-flip-rtl`. Mixed text + numbers are wrapped in `<bdi>` so they keep their order in RTL.
- `prefers-reduced-motion` disables animations; `forced-colors` keeps borders visible.

---

## 9. CSS class reference (from `dashboard.css`)

Use these class names exactly. Modifiers use `--`, children use `__`.

| Area | Classes |
|---|---|
| Shell | `app-shell` (`data-sidebar="expanded\|collapsed"`, `data-mobile-nav="open\|closed"`), `main`, `main__content`, `sidebar-backdrop`, `skip-link` |
| Sidebar | `sidebar`, `sidebar__brand`, `brand-mark`, `brand-mark__dot--1/2/3`, `brand-text`, `brand-text__name`, `brand-text__sub`, `sidebar__collapse`, `sidebar-search`, `sidebar-search__submit`, `sidebar-search__input`, `kbd`, `sidebar__nav`, `nav-section` (`data-open`), `nav-section__header`, `nav-section__label`, `nav-section__rule`, `nav-section__chevron`, `nav-section__body`, `nav-group` (`data-open`, `data-active`), `nav-item`, `nav-item__icon`, `nav-item__label`, `nav-item__chevron`, `nav-link`, `nav-link__label`, `subnav`, `subnav__link`, `subnav__bullet`, `sidebar__footer`, `review-card`, `review-card__eyebrow`, `review-card__title`, `review-card__footer`, `sidebar-user`, `sidebar-user__text`, `sidebar-user__name`, `sidebar-user__role`, `sidebar-user__logout` |
| Topbar | `topbar`, `topbar__menu`, `breadcrumb`, `breadcrumb__list`, `breadcrumb__item`, `breadcrumb__link`, `breadcrumb__current`, `breadcrumb__sep`, `topbar__actions`, `user-chip`, `user-chip__text`, `theme-toggle`, `theme-toggle__icon` (+`is-active`) |
| Header | `page-header`, `page-header__titles`, `page-title`, `page-subtitle`, `status-chips`, `chip`, `chip--solid`, `chip__dot`, `chip__dot--info/warning/success` |
| Grid | `dashboard-grid`, `dashboard-col`, `dashboard-col--hero/main/side` |
| Atoms | `card`, `card--accent`, `card--light`, `card-title`, `eyebrow`, `eyebrow--muted`, `badge`, `badge--light/dark/warning/danger`, `count-badge`, `count-badge--muted/accent/outline`, `btn`, `btn--sm/block/primary/solid/dark/outline/ghost/icon`, `icon-btn`, `icon-btn--solid/text/sm`, `icon-btn__dot`, `circle-btn`, `circle-btn--lg`, `link-arrow`, `avatar`, `avatar--xs/sm/md/lg/xl`, `avatar--grayscale`, `avatar__status`, `avatar__status--online`, `avatar-stack`, `icon-tile`, `stat-label`, `stat-value`, `text-end`, `text-muted`, `sr-only`, `icon-flip-rtl` |
| Project card | `project-hero`, `project-hero__media`, `project-hero__media--fallback`, `project-hero__top`, `project-hero__label`, `project-hero__bottom`, `project-hero__title`, `project-hero__tags`, `metrics-panel`, `metric`, `metric__label`, `progress-ring`, `progress-ring__track`, `progress-ring__value`, `progress-ring__label` |
| Budget card | `budget-card`, `budget-card__head`, `budget-card__total`, `budget-card__link`, `budget-card__title`, `budget-card__meta`, `budget-bar`, `budget-bar__fill`, `budget-card__foot` |
| Files card | `files-card`, `files-card__head`, `files-card__toolbar`, `files-card__error`, `files-card__empty`, `file-list`, `file-row`, `file-icon`, `file-icon__ext`, `file-row__body`, `file-row__name`, `file-row__meta` |
| Lead card | `lead-card`, `lead-card__body`, `lead-card__name`, `lead-card__role` |
| Calendar | `calendar-card`, `calendar-card__head`, `calendar-card__month`, `calendar-card__nav`, `calendar-grid`, `calendar-grid__weekday`, `calendar-grid__cell`, `calendar-day`, `calendar-day--outside/today/selected/has-event`, `agenda`, `agenda__list`, `agenda__item`, `agenda__title`, `agenda__meta`, `agenda__empty` |
| States | `skeleton`, `skeleton--hero/budget/files/lead/calendar/chip`, `card-state`, `card-state__title`, `card-state__text`, `boot-screen`, `spinner`, `placeholder-page`, `placeholder-page__text` |
| Login | `auth-page`, `auth-card`, `auth-card__brand`, `auth-card__title`, `auth-card__subtitle`, `field`, `field__label`, `input`, `form-error` |

**Design tokens** (CSS variables in `:root`, overridden in `[data-theme="light"]`): `--bg-app`, `--bg-sidebar`, `--bg-surface`, `--text`, `--text-muted`, `--text-dim`, `--accent` (`#a8dde8`), `--solid-bg`, `--card-accent-bg`, `--card-light-bg`, `--radius-*`, `--space-*`, `--sidebar-w` (318 px), `--control-h` (48 px), `--grid-gap` (25 px), `--card-pad` (24 px), `--font-sans`. To re-brand, change tokens only.

---

## 10. How to extend (patterns to copy)

**Add a new page** (example `/dashboards/overview-2`):

1. Create `src/pages/Overview2Page.tsx` exporting `function Overview2Page()`; start it with `<PageHeader … />` and a grid of cards.
2. In `src/router.tsx` add `{ path: 'dashboards/overview-2', element: <Overview2Page /> }` **above** the `'*'` route.
3. The link already exists in `navigation.ts`.

**Add a new card backed by the API:**

1. Add a zod schema + type in `schemas.ts`.
2. Add the function to `realApi` **and** `mockApi` (same name and return type).
3. Add a `useXxx()` hook in `hooks/queries.ts` with a new entry in `queryKeys`.
4. Create the card component (props in, JSX out, no fetching inside).
5. Render it in the page through `<AsyncSlot query={…} skeleton="…" label="…">{(data) => <XxxCard data={data} />}</AsyncSlot>`.
6. If PHP will push updates, add a variant to `RealtimeEventSchema` and a `case` in `useRealtime.ts`.

**Add a sidebar link:** edit the arrays in `src/components/layout/navigation.ts` (icon from `lucide-react`).

---

## 11. Backend contract (for the PHP developer)

All paths are relative to `VITE_API_BASE_URL` (e.g. `https://api.example.com/api`). JSON everywhere (`Content-Type: application/json; charset=utf-8`). Dates are ISO-8601 **with offset** (`2026-12-03T15:00:00+08:00`). Money is a number in major units + a 3-letter currency.

**Error format** for any 4xx/5xx: `{ "message": "Human readable, safe to show" }`. Never include stack traces or SQL.

### 11.1 Auth endpoints

| Method & path | Request | Success response | Notes |
|---|---|---|---|
| `POST /auth/login` | `{ "email": "...", "password": "..." }` | `200 { "accessToken": "<JWT>", "user": User }` + refresh cookie | `401` on bad credentials. Rate-limit per IP + email in Redis. |
| `POST /auth/refresh` | *(no body — cookie)* | `200 { "accessToken": "<JWT>" }` + **rotated** refresh cookie | `401` if missing / expired / revoked. |
| `POST /auth/logout` | *(no body)* | `204` | Delete refresh token from Redis, expire the cookie, deny-list the access token `jti`. |
| `GET /auth/me` | — | `200 User` | Requires Bearer token. |

`User`:

```json
{ "id": "u_olivia", "name": "Olivia Lane", "firstName": "Olivia", "role": "Studio manager", "avatarUrl": "https://cdn.example.com/avatars/olivia.jpg" }
```

**Access token (JWT):** lifetime 10–15 min. Claims: `sub` (user id), `exp`, `iat`, `jti`, optional `roles`. Sign with RS256/EdDSA (or HS256 with a long random secret kept only on the server). Verify signature, `exp`, `iss`, `aud` on every request; reject `alg: none`.

**Refresh cookie** (set by PHP only):

```
Set-Cookie: refresh_token=<opaque random 256-bit value>; HttpOnly; Secure; SameSite=Strict; Path=/api/auth; Max-Age=1209600
```

Use an opaque random token (not a JWT) and store only its hash in Redis.

**CSRF:** the refresh/logout routes use a cookie, so require the header `X-Requested-With: XMLHttpRequest` (the frontend always sends it) **and** check that `Origin` is your frontend origin.

**CORS** (only needed when the API is on a different origin than the frontend):

```
Access-Control-Allow-Origin: https://app.example.com      (exact origin, never *)
Access-Control-Allow-Credentials: true
Access-Control-Allow-Headers: Authorization, Content-Type, X-Requested-With
Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS
Vary: Origin
```

### 11.2 Dashboard endpoints (all require `Authorization: Bearer`)

`GET /dashboard/summary?from=2026-11-30&to=2026-12-05`

```json
{
  "activeProjects": 10,
  "pendingApprovals": 3,
  "unreadNotifications": 1,
  "nextReview": {
    "title": "Creative direction",
    "startsAt": "2026-12-03T15:00:00+08:00",
    "endsAt": "2026-12-03T16:00:00+08:00",
    "joinUrl": "https://meet.example.com/creative-direction",
    "participants": [
      { "id": "u_alex", "name": "Alex Reyes", "avatarUrl": "https://cdn.example.com/avatars/alex.jpg" },
      { "id": "u_olivia", "name": "Olivia Lane", "avatarUrl": null }
    ]
  },
  "navCounts": { "generalReports": 2, "dashboards": 4, "ecommerce": 10, "apps": 6 }
}
```

`nextReview` may be `null`. `joinUrl` must be `https:` or `null` (anything else is rejected by the frontend).

`GET /projects/current`

```json
{
  "id": "p_launch",
  "title": "Product Launch",
  "tags": ["Strategy", "Design", "Delivery"],
  "status": "on_track",
  "coverUrl": "https://cdn.example.com/projects/launch.jpg",
  "metrics": { "delivery": 87, "capacity": 72, "budget": 64 },
  "lead": { "id": "u_alex", "name": "Alex Reyes", "avatarUrl": "https://cdn.example.com/avatars/alex.jpg", "role": "Creative director" }
}
```

`status`: `on_track` | `at_risk` | `off_track`. Metrics are 0–100.

`GET /budgets/current`

```json
{ "id": "b_atelier", "title": "Campaign budget", "client": "Atelier", "scope": "Brand direction",
  "status": "on_plan", "currency": "USD", "total": 48000, "spent": 30700 }
```

`status`: `on_plan` | `at_risk` | `over_budget`. "Available" is computed by the frontend.

`GET /files/approvals`

```json
{
  "total": 3,
  "approved": 0,
  "items": [
    { "id": "f_brand", "name": "Brand guidelines", "type": "pdf", "sizeBytes": 13002342, "uploadedAt": "2026-11-03T10:00:00+08:00", "status": "pending" },
    { "id": "f_brief", "name": "Campaign brief", "type": "doc", "sizeBytes": 8493466, "uploadedAt": "2026-11-01T09:30:00+08:00", "status": "pending" },
    { "id": "f_assets", "name": "Asset library", "type": "zip", "sizeBytes": 257949696, "uploadedAt": "2026-10-28T16:45:00+08:00", "status": "pending" }
  ]
}
```

`type`: `pdf` | `doc` | `zip` | `img` | `other`. `status`: `pending` | `approved` | `rejected`.

`POST /files/{id}/approve` → `200` with the updated file object (same shape as one `items` entry). `403` if the user may not approve, `409` if already approved.

`GET /calendar/events?month=2026-12`

```json
[
  { "id": "e_review", "title": "Creative direction review", "startsAt": "2026-12-03T15:00:00+08:00",
    "endsAt": "2026-12-03T16:00:00+08:00", "attendees": ["Alex", "Olivia", "Jon"] }
]
```

### 11.3 Authorization rules PHP must enforce

- Every endpoint checks that the user may see that project / budget / file (never trust ids from the client).
- Validate `from`, `to` (`YYYY-MM-DD`) and `month` (`YYYY-MM`) with strict regexes; reject anything else with `422`.
- Rate-limit `/auth/login` and `/auth/refresh`.

### 11.4 Redis usage (server-side only)

| Key pattern | Value | TTL | Purpose |
|---|---|---|---|
| `refresh:{sha256(token)}` | `{ userId, familyId, createdAt }` | 14 days | Valid refresh tokens. On refresh: delete old key, create new (rotation). If an already-used token comes back → delete the whole family (theft detection). |
| `jwt:deny:{jti}` | `1` | until the access token's `exp` | Logged-out / revoked access tokens. Checked on every request and by the RabbitMQ auth endpoint. |
| `ratelimit:login:{ip}:{email}` | counter | 15 min | Brute-force protection. |
| `cache:summary:{userId}:{from}:{to}` | JSON | 30–60 s | Optional cache; delete it when you publish `summary.changed`. |

Protect Redis with a password/ACL user, bind it to the private network only, and enable TLS if it crosses hosts.

### 11.5 RabbitMQ (real-time)

**Plugins:**

```bash
rabbitmq-plugins enable rabbitmq_web_stomp rabbitmq_auth_backend_http
```

**`rabbitmq.conf`** (HTTP auth backend = RabbitMQ asks your PHP app whether a login is valid):

```ini
# Web STOMP listens on 15674, endpoint path /ws (defaults)
web_stomp.tcp.port = 15674

# Try PHP first (browser users), then RabbitMQ's internal users (the PHP publisher account)
auth_backends.1 = http
auth_backends.2 = internal

auth_http.http_method   = post
auth_http.user_path     = http://php-internal:8000/internal/rabbitmq/user
auth_http.vhost_path    = http://php-internal:8000/internal/rabbitmq/vhost
auth_http.resource_path = http://php-internal:8000/internal/rabbitmq/resource
auth_http.topic_path    = http://php-internal:8000/internal/rabbitmq/topic
```

These `/internal/rabbitmq/*` routes must only be reachable from the RabbitMQ host (not from the internet). Each returns the plain-text body `allow` or `deny`:

- **user**: receives `username` (the user id sent as STOMP `login`) and `password` (the JWT). Allow only if the JWT signature and `exp` are valid, `sub === username`, and `jti` is not in `jwt:deny:*`.
- **vhost**: allow only the vhost from `VITE_STOMP_VHOST`.
- **resource**: allow `read` on exchange `dashboard.events`; allow `configure`/`write`/`read` on queues whose name starts with `stomp-subscription-` (the temporary queues Web STOMP creates for each subscription); deny everything else (no `write` to exchanges — browsers never publish).
- **topic**: allow `read` only when the routing key pattern is `user.{username}.#` or `studio.#`.

Check the RabbitMQ "HTTP auth backend" and "Web STOMP" documentation for your RabbitMQ version for the exact request fields.

**Exchange & routing keys** (PHP declares and publishes):

| Exchange | Type | Routing key | When |
|---|---|---|---|
| `dashboard.events` | `topic`, durable | `user.{userId}.files` | a file for that user changed |
| | | `user.{userId}.budget` | budget changed |
| | | `user.{userId}.project` | project changed |
| | | `user.{userId}.summary` | counts changed |
| | | `studio.calendar` | calendar changed (everyone) |

**Message body** (JSON, `content_type: application/json`), must match `RealtimeEventSchema`:

```json
{ "type": "file.updated", "payload": { "id": "f_brand", "name": "Brand guidelines", "type": "pdf", "sizeBytes": 13002342, "uploadedAt": "2026-11-03T10:00:00+08:00", "status": "approved" } }
{ "type": "budget.updated", "payload": { "...": "full Budget object" } }
{ "type": "project.updated", "payload": { "...": "full Project object" } }
{ "type": "summary.changed" }
{ "type": "calendar.changed", "payload": { "month": "2026-12" } }
```

**PHP publishing example** (`php-amqplib`, run in your PHP backend, not in the browser):

```php
<?php
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

$connection = new AMQPStreamConnection('rabbitmq', 5672, getenv('RABBIT_USER'), getenv('RABBIT_PASS'));
$channel = $connection->channel();
$channel->exchange_declare('dashboard.events', 'topic', false, true, false);

$event = ['type' => 'file.updated', 'payload' => $fileArray];
$message = new AMQPMessage(json_encode($event, JSON_THROW_ON_ERROR), [
    'content_type'  => 'application/json',
    'delivery_mode' => AMQPMessage::DELIVERY_MODE_NON_PERSISTENT,
]);
$channel->basic_publish($message, 'dashboard.events', "user.{$userId}.files");

$channel->close();
$connection->close();
```

### 11.6 Production reverse proxy (nginx example)

```nginx
server {
  listen 443 ssl http2;
  server_name app.example.com;

  root /var/www/avava-dashboard/dist;
  index index.html;

  # Single-page app: unknown paths -> index.html
  location / {
    try_files $uri /index.html;
  }

  # Long cache for hashed assets
  location /assets/ {
    add_header Cache-Control "public, max-age=31536000, immutable";
    try_files $uri =404;
  }

  # PHP API on the same origin (then VITE_API_BASE_URL=/api and no CORS is needed)
  location /api/ {
    proxy_pass http://php-backend:8000;
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto https;
  }

  # RabbitMQ Web STOMP (then VITE_WS_URL=/ws)
  location /ws {
    proxy_pass http://rabbitmq:15674/ws;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_read_timeout 120s;
  }

  add_header Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: https://cdn.example.com; font-src 'self'; connect-src 'self' wss://app.example.com; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'" always;
  add_header Strict-Transport-Security "max-age=63072000; includeSubDomains" always;
  add_header X-Content-Type-Options "nosniff" always;
  add_header Referrer-Policy "strict-origin-when-cross-origin" always;
  add_header Permissions-Policy "camera=(), microphone=(), geolocation=()" always;
}
```

With this setup, set in `.env.production`: `VITE_API_BASE_URL=/api` and `VITE_WS_URL=/ws`. Replace `https://cdn.example.com` with the host that serves your images.

---

## 12. Acceptance checklist

Compare with the reference screenshot at a 1470 px wide window.

**Visual**

- [ ] Sidebar 318 px wide, rounded, dark gradient; "Dashboards" row has cyan icon tile, cyan "4" badge, cyan edge bar; "Overview 1" highlighted with cyan dot.
- [ ] E-Commerce row (outlined "10") and the "APPS 6" header are visible above the cyan "Next review" card.
- [ ] Topbar: breadcrumb pill with white current item; search, user chip, moon/sun, RTL, white bell with cyan dot.
- [ ] Title, date range and three chips fit on one row at 1470 px.
- [ ] Three equal columns; the project card is as tall as the other two columns.
- [ ] Project card: B&W photo, "CURRENT PROJECT" + "On track", ↗ button, "Product Launch", rings 87 / 72 / 64.
- [ ] Budget card: "$48k", "Campaign budget", black "On plan" badge, bar ~64 % black + stripes, "$30.7k" / "$17.3k".
- [ ] Files card: "0 / 3 approved", three rows with Approve + "···".
- [ ] Calendar: "December 2026", Monday-first grid starting with a dim "30", today in a cyan circle, agenda "Creative direction review 15:00 – 16:00 · Alex, Olivia, Jon", white "Open full schedule" button.

**Behaviour**

- [ ] Moon/sun toggles light theme; RTL toggle mirrors everything; both survive a reload.
- [ ] Collapse button → icon rail; clicking an icon in the rail navigates.
- [ ] At < 1024 px a hamburger opens the drawer; backdrop click, `Escape` and navigation close it.
- [ ] `⌘K` / `Ctrl+K` focuses search; submitting goes to `/search?q=…`.
- [ ] Approve → "Approving…" → "Approved"; header "approvals" count and "x / 3 approved" update.
- [ ] Calendar ‹ › change month; clicking a day updates the agenda; clicking a dim day jumps month.
- [ ] Log out → login page; logging in returns to the page you came from.
- [ ] Throttle the network in DevTools: skeletons appear, then content.

**Security**

- [ ] DevTools → Application → Local Storage contains only `avava-ui` (theme/dir/sidebar). No token anywhere.
- [ ] With the real backend: refresh cookie is `HttpOnly; Secure; SameSite=Strict`.
- [ ] Network tab: API calls carry `Authorization: Bearer …` and `X-Requested-With`.
- [ ] Production build (`bun run build`) contains no `.env` secrets and no React Query Devtools.

---

## 13. Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| `Invalid environment variables` on start | `.env.development` missing or misspelled key | Recreate it from Step 2. Restart `bun run dev` after editing env files. |
| `X is a type and must be imported using a type-only import` | `verbatimModuleSyntax` | Use `import type { X }` exactly as in this spec. |
| `Module 'react-router' has no exported member 'RouterProvider'` | Wrong import | `import { RouterProvider } from 'react-router/dom'`. |
| `Cannot find module 'react-router-dom'` | Old tutorial code | Use `react-router` only. |
| `jwt_decode is not a function` / no default export | Old jwt-decode API | `import { jwtDecode } from 'jwt-decode'`. |
| "Maximum update depth exceeded" / "getSnapshot should be cached" | zustand selector returns a new object | One value per `useUiStore((s) => s.x)` call. |
| Icon import error from `lucide-react` | Old icon name | `House`, `Ellipsis`, `PanelLeftClose`, `LogOut`… (see the imports in this spec). |
| Infinite redirect between `/` and `/login` | `/auth/refresh` returns 200 without `accessToken`, or `/auth/me` fails | Fix the PHP response shape (§11.1). |
| Every request is `401` even after login | PHP does not read the `Authorization` header (Apache strips it) | Apache: `SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1` or `CGIPassAuth On`. |
| Refresh cookie not sent | Different origins without CORS credentials, or cookie `Path`/`SameSite` mismatch | Prefer same-origin via proxy (§11.6); otherwise exact CORS origin + `Allow-Credentials: true`. |
| `Realtime error: Access refused` | RabbitMQ auth endpoint denied the JWT or the routing key | Check the four `/internal/rabbitmq/*` answers and the topic rule `user.{id}.#`. |
| WebSocket fails in dev | RabbitMQ not on `localhost:15674` | Change the `/ws` proxy target in `vite.config.ts`, or keep `VITE_USE_MOCKS=true`. |
| ESLint crashes after upgrading to TypeScript 7 | typescript-eslint does not support TS 7.0 yet | Keep `typescript@~6.0.3` until typescript-eslint announces TS 7 support. |
| Fonts look different | Urbanist not imported | `import '@fontsource-variable/urbanist';` must be the first line of `main.tsx`. |
| Photo/avatars missing | Files not in `public/images/` | Add them (Step 15) or return real URLs from PHP. |

---

## 14. Definition of done

- `bun run build` finishes with **zero** TypeScript errors.
- Every item in §12 is checked.
- No file outside §4 was created, no package outside §3 was added, `dashboard.css` is unchanged.
- With `VITE_USE_MOCKS=false` and the PHP backend from §11 running, login, refresh, approve and real-time updates all work.
