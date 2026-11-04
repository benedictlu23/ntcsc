---
name: ntcsc-project-context
description: >
    Complete project context for the NTCSC (cockfighting derby management system).
    Read this FIRST before any task to avoid re-scanning the codebase.
    Covers tech stack, directory map, database schema, core features, and conventions.
---

# NTCSC — Project Context Skill

> **Purpose:** Save tokens and prevent hallucinations when switching agents or starting new sessions.
> **Rule:** Do NOT re-scan the entire codebase on new tasks unless new changes or features are implemented.
> **Maintenance:** Whenever major updates, database migrations, or new features are added, update this file.

---

## 1. Project Overview & Tech Stack

| Layer            | Technology                                      | Version / Notes                                                                  |
| ---------------- | ----------------------------------------------- | -------------------------------------------------------------------------------- |
| **Framework**    | Laravel                                         | `^13.0` (via `tallstackui/starter-kit`)                                          |
| **PHP**          | PHP                                             | `^8.2`                                                                           |
| **Frontend**     | Livewire + Volt                                 | `livewire/livewire ^4.3`, `livewire/volt *`                                      |
| **UI Kit**       | TallStackUI                                     | `^4.0`, prefix `ts-`                                                             |
| **CSS**          | Tailwind CSS                                    | `^4.0.7` via Vite plugin `@tailwindcss/vite`                                     |
| **Build**        | Vite                                            | `^6.2` with `laravel-vite-plugin`                                                |
| **Database**     | MySQL                                           | `ntcsc` database, user `root`                                                    |
| **Auth**         | Laravel Breeze (session) + Sanctum (API tokens) | Session driver: `database`                                                       |
| **PDF**          | Spatie Laravel PDF + Browsershot + Puppeteer    | For schedule/entry exports                                                       |
| **Queue**        | Database driver                                 | `QUEUE_CONNECTION=database`                                                      |
| **Broadcasting** | Laravel Reverb + Laravel Echo                   | WebSocket real-time broadcast engine (`laravel/reverb ^1.12`)                    |
| **Dev Command**  | `composer dev`                                  | Runs `artisan serve`, `queue:listen`, `npm run dev`, `reverb:start` concurrently |
| **Testing**      | Pest `^5.0`                                     | With parallel and PHPStan `larastan/larastan ^3.1`                               |
| **Code Style**   | Laravel Pint                                    | Config in `pint.json`                                                            |

### Key Conventions

- **Livewire Layout:** Custom config — `'layout' => 'layouts::app'` (not the default `components.layouts.app`).
- **Legacy Model Binding:** Enabled — `'legacy_model_binding' => true` in `config/livewire.php`.
- **Volt Pages:** Blade files prefixed with `⚡` (e.g., `⚡derby-summary.blade.php`) inside `resources/views/components/<module>/`.
- **Service Layer Pattern:** All business logic lives in `app/Services/<Module>/`. Controllers and Livewire components call services.
- **Alert Trait:** All Livewire components use `App\Livewire\Traits\Alert` for TallStackUI Dialog notifications (`success`, `error`, `warning`, `info`, `question`).
- **Models are namespaced by domain:** `App\Models\Derby\Derby`, `App\Models\DerbyEntry\Entry`, etc.
- **Reference Codes:** Auto-generated: Derbies = `DBY-MMYY-##`, Schedules = `SCH-MMYY-##`.

---

## 2. Directory & Module Map

```
ntcsc/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Auth/
│   │   │   │   ├── AuthenticatedSessionController.php   # Session login/logout (Breeze)
│   │   │   │   └── RegisteredUserController.php         # Registration (Breeze)
│   │   │   ├── AuthController.php                       # API token login/logout (Sanctum)
│   │   │   ├── Scoring/
│   │   │   │   └── DerbyScoringPdfController.php        # PDF export (standings & match results)
│   │   │   └── Api/
│   │   │       ├── DerbyApiController.php               # GET active derby, derby entries
│   │   │       └── Settings/
│   │   │           └── SystemParameterApiController.php  # GET derby types, cockfight categories
│   │   └── Requests/
│   │       └── Auth/                                     # (auth form requests)
│   ├── Livewire/
│   │   ├── Traits/
│   │   │   └── Alert.php                                # Reusable TallStackUI Dialog trait
│   │   ├── User/
│   │   │   └── Profile.php                              # Profile editing component
│   │   └── Users/
│   │       ├── Create.php                               # User CRUD - Create
│   │       ├── Update.php                               # User CRUD - Update
│   │       ├── Delete.php                               # User CRUD - Delete
│   │       └── Index.php                                # User CRUD - List (paginated)
│   ├── Models/
│   │   ├── User.php                                     # HasApiTokens, HasFactory, Notifiable
│   │   ├── Arena/
│   │   │   ├── ArenaQueueOverride.php                   # Jump-off queue overrides & pause audit
│   │   │   └── DerbyArenaState.php                      # Authoritative ring state (status, active/paused fight)
│   │   ├── Derby/
│   │   │   └── Derby.php                                # Main derby event
│   │   ├── DerbyEntry/
│   │   │   ├── Entry.php                                # Entry (team/participant)
│   │   │   ├── EntryDetail.php                          # Individual rooster (weight, wing_band, category)
│   │   │   └── AdjustmentLog.php                        # Audit trail for entry edits
│   │   ├── DerbyMatchUp/
│   │   │   ├── MatchUp.php                              # Fight pairing (LEFT vs RIGHT)
│   │   │   └── MatchDetail.php                          # Binds EntryDetail to a position in a match
│   │   ├── DerbySchedule/
│   │   │   ├── Schedule.php                             # Schedule header (date, time, game_per_hour, min_interval)
│   │   │   └── ScheduleDetail.php                       # Individual fight slot in a schedule
│   │   ├── Scoring/
│   │   │   ├── DerbyScoringRule.php                     # Derby scoring configuration & lock state
│   │   │   ├── DerbyResult.php                          # Official match result & fight status
│   │   │   └── DerbyResultLog.php                       # Immutable audit log for result actions
│   │   └── Settings/
│   │       └── SystemParameter.php                      # Key-value config (derby types, categories)
│   ├── Providers/
│   │   └── AppServiceProvider.php                       # Empty (default)
│   ├── Services/
│   │   ├── Arena/
│   │   │   └── ArenaQueueService.php                    # Pause fights, activate/cancel jump-off, resume, state resolution
│   │   ├── Derby/
│   │   │   └── DerbyService.php                         # Create, close derby; auto-reference gen
│   │   ├── Entry/
│   │   │   └── EntryService.php                         # Create/update entry + details + audit log
│   │   ├── Match/
│   │   │   └── MatchService.php                         # addToLeft/Right, backToLineup, swapPosition, validation
│   │   ├── Schedule/
│   │   │   └── ScheduleService.php                      # Create, autofill (solver), swap fights, move fights, set color,
│   │   │                                                #   reset, cancel, recalculate interval violations,
│   │   │                                                #   schedule/individual/blank export data, removeFromScheduleEntry
│   │   └── Scoring/
│   │       └── DerbyScoringService.php                  # Points calculation, standings engine, result recording,
│   │                                                    #   audit logging, arena data, derby finalization
│   └── View/
│       └── Components/
│           ├── AppLayout.php                            # Main authenticated layout
│           └── GuestLayout.php                          # Guest/login layout
├── config/
│   ├── livewire.php                                     # Custom layout path + legacy binding
│   ├── sanctum.php                                      # Sanctum config
│   └── blade-icons.php                                  # Blade Icons config
├── database/
│   ├── database.sqlite                                  # SQLite fallback (not primary)
│   ├── factories/
│   │   └── UserFactory.php
│   ├── migrations/                                      # See §3 below
│   └── seeders/
│       └── DatabaseSeeder.php                           # Creates 24 + 1 test users
├── resources/
│   ├── css/app.css                                      # Main CSS entry (Tailwind)
│   ├── js/app.js                                        # Main JS entry
│   ├── svg/                                             # SVG icons
│   └── views/
│       ├── auth/
│       │   ├── login.blade.php
│       │   └── register.blade.php
│       ├── components/                                  # Volt single-file components
│       │   ├── arena/
│       │   │   ├── ⚡arena-display.blade.php             # Ringside digital scoreboard (wire:poll.60s + Reverb)
│       │   │   ├── ⚡public-standings.blade.php          # Public standalone standings table
│       │   │   └── ⚡gallera-monitor.blade.php           # TV-broadcast gallera scoreboard (Wala, Meron & Dual views)
│       │   ├── derby/
│       │   │   └── ⚡derby-summary.blade.php            # Derby list + create form
│       │   ├── entries/
│       │   │   └── ⚡entries-tab.blade.php              # Entry CRUD with rooster details
│       │   ├── match/
│       │   │   └── ⚡match-tab.blade.php                # Match lineup (LEFT/RIGHT pairing)
│       │   ├── schedule/
│       │   │   ├── ⚡schedule-summary.blade.php          # Schedule list
│       │   │   ├── ⚡schedule-entries.blade.php          # Schedule fight grid + drag/assign + result buttons
│       │   │   └── ⚡schedule-tab.blade.php              # Schedule management tab
│       │   └── scoring/
│       │       ├── ⚡scoring-dashboard.blade.php        # Admin scoring hub, bouts list & quick actions
│       │       ├── ⚡standings-tab.blade.php            # Official standings table & tie-breaker views
│       │       ├── ⚡scoring-rules-modal.blade.php      # Scoring rules configuration modal
│       │       └── ⚡match-result-modal.blade.php       # Official fight result entry/correction modal
│       ├── dashboard.blade.php
│       ├── layouts/
│       │   ├── app.blade.php                            # Authenticated layout (includes Scoring menu)
│       │   ├── guest.blade.php                          # Guest layout
│       │   └── public-arena.blade.php                   # Fullscreen high-contrast ringside arena layout
│       ├── livewire/
│       │   ├── user/profile.blade.php                   # Profile edit form
│       │   └── users/
│       │       ├── index.blade.php                      # Users table
│       │       ├── create.blade.php                     # User create modal
│       │       └── update.blade.php                     # User update modal
│       ├── pdf/                                         # PDF export templates
│       │   ├── derby-schedule.blade.php                 # Full schedule export
│       │   ├── blank-derby-schedule.blade.php           # Blank schedule template
│       │   ├── entries-list.blade.php                   # Entries list export
│       │   ├── individual-schedule.blade.php            # Per-entry schedule export
│       │   ├── derby-standings.blade.php                # Official derby standings PDF export
│       │   └── derby-match-results.blade.php            # Official bouts & match results log PDF export
│       └── welcome.blade.php                            # Public landing page with derby ticker & live match
├── routes/
│   ├── web.php                                          # Web routes (auth-guarded + public arena)
│   ├── api.php                                          # API routes (no auth, except /user)
│   ├── auth.php                                         # Login/register/logout routes
│   └── console.php                                      # Console commands
├── composer.json
├── package.json
├── vite.config.js
└── .env
```

---

## 3. Database Schema & Migrations

### 3.1 Tables (in migration order)

#### `users` (Laravel default)

| Column                  | Type       | Notes          |
| ----------------------- | ---------- | -------------- |
| id                      | bigint PK  | Auto-increment |
| name                    | string     |                |
| email                   | string     | Unique         |
| email_verified_at       | timestamp  | Nullable       |
| password                | string     | Hashed         |
| remember_token          | string     |                |
| created_at / updated_at | timestamps |                |

#### `screens` (migration: `module.php`)

| Column         | Type      | Notes                 |
| -------------- | --------- | --------------------- |
| id             | bigint PK |                       |
| screen_name    | string    | e.g. "Derby", "Entry" |
| description    | string    | Nullable              |
| has_validation | boolean   | Default `false`       |

#### `system_parameters`

| Column      | Type         | Notes                                  |
| ----------- | ------------ | -------------------------------------- |
| id          | bigint PK    |                                        |
| screen_id   | FK → screens | Cascade delete                         |
| key         | string       | e.g. `DERBY_TYPE`, `CATEGORY`          |
| value       | string       | e.g. "International", "COCK", "STAG 1" |
| description | string       | Nullable                               |
| status      | enum         | `ACTIVE` / `INACTIVE`                  |

> **Screen IDs:** `1` = Derby screen (DERBY_TYPE), `2` = Entry screen (CATEGORY)

#### `derbies`

| Column      | Type                   | Notes                           |
| ----------- | ---------------------- | ------------------------------- |
| id          | bigint PK              |                                 |
| reference   | string                 | Unique, auto-gen `DBY-MMYY-##`  |
| title       | string                 |                                 |
| description | text                   | Nullable                        |
| schedule    | timestamp              | Nullable                        |
| type_id     | FK → system_parameters | Nullable, null on delete        |
| status      | enum                   | `OPEN` / `CANCELLED` / `CLOSED` |
| max_entry   | integer                | Default `0`                     |
| created_by  | FK → users             | Nullable, null on delete        |

#### `entries`

| Column     | Type         | Notes                                |
| ---------- | ------------ | ------------------------------------ |
| id         | bigint PK    |                                      |
| entry_name | string       | Team/participant name                |
| owner      | string       | Owner name                           |
| place      | text         | Nullable                             |
| category   | string       | Nullable (added via alter migration) |
| status     | enum         | `ACTIVE` / `INACTIVE`                |
| derby_id   | FK → derbies | Cascade delete                       |
| created_by | FK → users   | Cascade delete                       |

#### `entry_details`

| Column    | Type         | Notes                                                         |
| --------- | ------------ | ------------------------------------------------------------- |
| id        | bigint PK    |                                                               |
| entry_id  | FK → entries | Cascade delete                                                |
| weight    | string       | Nullable                                                      |
| wing_band | string       | Nullable                                                      |
| category  | string       | Nullable (added via alter migration), defaults `COCK` in code |

#### `matches`

| Column       | Type         | Notes                          |
| ------------ | ------------ | ------------------------------ |
| id           | bigint PK    |                                |
| match_number | integer      | Nullable, sequential per derby |
| derby_id     | FK → derbies | Cascade delete                 |
| status       | enum         | `MATCHED` / `UNMATCHED`        |
| remarks      | string       | Nullable                       |
| **Index**    |              | `(derby_id, match_number)`     |

#### `match_details`

| Column       | Type               | Notes            |
| ------------ | ------------------ | ---------------- |
| id           | bigint PK          |                  |
| match_id     | FK → matches       | Cascade delete   |
| entry_dtl_id | FK → entry_details | Cascade delete   |
| position     | enum               | `LEFT` / `RIGHT` |

#### `schedules`

| Column        | Type         | Notes                                 |
| ------------- | ------------ | ------------------------------------- |
| id            | bigint PK    |                                       |
| reference     | string       | Unique, auto-gen `SCH-MMYY-##`        |
| derby_id      | FK → derbies | Cascade delete                        |
| schedule_date | date         |                                       |
| schedule_time | time         |                                       |
| game_per_hour | integer      | Used to calc seconds between fights   |
| min_interval  | integer      | Min gap between fights for same entry |
| remarks       | text         | Nullable                              |
| status        | enum         | `OPEN` / `CLOSED` / `CANCELLED`       |

#### `schedule_details`

| Column       | Type           | Notes                                                  |
| ------------ | -------------- | ------------------------------------------------------ |
| id           | bigint PK      |                                                        |
| fight_number | integer        | Sequential slot number                                 |
| schedule_id  | FK → schedules | Cascade delete                                         |
| match_id     | FK → matches   | Nullable, cascade delete                               |
| start_date   | date           |                                                        |
| start_time   | time           |                                                        |
| highlight    | string         | Nullable (`red` = interval violation, or manual color) |
| **Index**    |                | `(fight_number, schedule_id)`                          |

#### `adjustment_logs`

| Column      | Type         | Notes                                            |
| ----------- | ------------ | ------------------------------------------------ |
| id          | bigint PK    |                                                  |
| entry_id    | FK → entries | Cascade delete                                   |
| derby_id    | FK → derbies | Nullable, set null on delete                     |
| user_id     | FK → users   | Nullable, set null on delete                     |
| action      | string       | Default `ENTRY_ADJUSTMENT`                       |
| field_name  | string       | Nullable, comma-separated list of changed fields |
| old_values  | json         | Nullable, full snapshot before edit              |
| new_values  | json         | Nullable, full snapshot after edit               |
| description | text         | Nullable, human-readable change list             |
| ip_address  | string       | Nullable                                         |

#### `derby_scoring_rules`

| Column             | Type         | Notes                                                    |
| ------------------ | ------------ | -------------------------------------------------------- |
| id                 | bigint PK    |                                                          |
| derby_id           | FK → derbies | Unique, cascade delete                                   |
| points_win         | decimal(4,2) | Default `1.00` (Philippine standard)                     |
| points_draw        | decimal(4,2) | Default `0.50` (Tabla / BDL)                             |
| points_loss        | decimal(4,2) | Default `0.00`                                           |
| points_cancel      | decimal(4,2) | Default `0.00`                                           |
| tie_breaker_method | enum         | `CO_CHAMPIONS` (default), `FASTEST_KILL`, `HEAD_TO_HEAD` |
| allow_draws        | boolean      | Default `true`                                           |
| is_locked          | boolean      | Default `false`, locks scoring once derby is finalized   |
| locked_at          | timestamp    | Nullable                                                 |
| locked_by          | FK → users   | Nullable, set null on delete                             |

#### `derby_results`

| Column                 | Type                  | Notes                                                                      |
| ---------------------- | --------------------- | -------------------------------------------------------------------------- |
| id                     | bigint PK             |                                                                            |
| derby_id               | FK → derbies          | Cascade delete                                                             |
| schedule_detail_id     | FK → schedule_details | Unique, cascade delete                                                     |
| match_id               | FK → matches          | Cascade delete                                                             |
| status                 | enum                  | `DRAFT`, `CONFIRMED`, `CORRECTED`, `DISPUTED`, `VOIDED`                    |
| winner_position        | enum                  | Nullable, `LEFT`, `RIGHT`, `DRAW`, `CANCELLED`, `NO_CONTEST`, `CARRY_OVER` |
| winning_entry_id       | FK → entries          | Nullable, set null on delete                                               |
| fight_duration_seconds | integer               | Nullable, duration in seconds for fastest-kill tie-breaking                |
| recorded_by            | FK → users            | Set null on delete                                                         |
| confirmed_by           | FK → users            | Nullable, set null on delete                                               |
| confirmed_at           | timestamp             | Nullable                                                                   |
| notes                  | text                  | Nullable                                                                   |
| **Index**              |                       | `(derby_id, status)`                                                       |

#### `derby_result_logs`

| Column           | Type               | Notes                                                                                                                 |
| ---------------- | ------------------ | --------------------------------------------------------------------------------------------------------------------- |
| id               | bigint PK          |                                                                                                                       |
| derby_result_id  | FK → derby_results | Cascade delete                                                                                                        |
| derby_id         | FK → derbies       | Cascade delete                                                                                                        |
| user_id          | FK → users         | Nullable, set null on delete                                                                                          |
| action           | string             | e.g. `RESULT_RECORDED`, `RESULT_CONFIRMED`, `RESULT_CORRECTED`, `RESULT_DISPUTED`, `RESULT_VOIDED`, `DERBY_FINALIZED` |
| previous_payload | json               | Nullable, snapshot of result before update                                                                            |
| new_payload      | json               | Nullable, snapshot of result after update                                                                             |
| reason           | text               | Nullable, reason for correction or dispute                                                                            |
| ip_address       | string             | Nullable                                                                                                              |

#### `derby_arena_states`

| Column                    | Type                       | Notes                                                               |
| ------------------------- | -------------------------- | ------------------------------------------------------------------- |
| id                        | bigint PK                  |                                                                     |
| derby_id                  | FK → derbies               | Unique, cascade delete                                              |
| active_schedule_detail_id | FK → schedule_details      | Nullable, set null on delete                                        |
| paused_schedule_detail_id | FK → schedule_details      | Nullable, set null on delete                                        |
| active_jump_off_id        | FK → arena_queue_overrides | Nullable, set null on delete                                        |
| operational_status        | enum / string              | `SEQUENTIAL_ACTIVE`, `PAUSED`, `JUMP_OFF_ACTIVE`, `READY_TO_RESUME` |
| pause_reason              | text                       | Nullable, mandatory when pausing                                    |
| updated_by                | FK → users                 | Nullable, set null on delete                                        |

#### `arena_queue_overrides`

| Column                      | Type                  | Notes                              |
| --------------------------- | --------------------- | ---------------------------------- |
| id                          | bigint PK             |                                    |
| derby_id                    | FK → derbies          | Cascade delete                     |
| schedule_id                 | FK → schedules        | Cascade delete                     |
| paused_schedule_detail_id   | FK → schedule_details | Nullable, set null on delete       |
| jump_off_schedule_detail_id | FK → schedule_details | Cascade delete                     |
| status                      | enum / string         | `ACTIVE`, `COMPLETED`, `CANCELLED` |
| pause_reason                | text                  | Nullable                           |
| jump_off_reason             | text                  | Nullable                           |
| cancellation_reason         | text                  | Nullable                           |
| created_by                  | FK → users            | Nullable, set null on delete       |
| cancelled_by                | FK → users            | Nullable, set null on delete       |
| activated_at                | timestamp             | Nullable                           |
| completed_at                | timestamp             | Nullable                           |
| cancelled_at                | timestamp             | Nullable                           |

### 3.2 Entity Relationship Diagram

```mermaid
erDiagram
    users ||--o{ derbies : "created_by"
    users ||--o{ entries : "created_by"
    users ||--o{ adjustment_logs : "user_id"
    users ||--o{ derby_scoring_rules : "locked_by"
    users ||--o{ derby_results : "recorded_by / confirmed_by"
    users ||--o{ derby_result_logs : "user_id"
    screens ||--o{ system_parameters : "screen_id"
    system_parameters ||--o{ derbies : "type_id"
    derbies ||--o{ entries : "derby_id"
    derbies ||--o{ matches : "derby_id"
    derbies ||--o{ schedules : "derby_id"
    derbies ||--o{ adjustment_logs : "derby_id"
    derbies ||--|| derby_scoring_rules : "derby_id"
    derbies ||--o{ derby_results : "derby_id"
    derbies ||--o{ derby_result_logs : "derby_id"
    derbies ||--|| derby_arena_states : "derby_id"
    derbies ||--o{ arena_queue_overrides : "derby_id"
    entries ||--o{ entry_details : "entry_id"
    entries ||--o{ adjustment_logs : "entry_id"
    entries ||--o{ derby_results : "winning_entry_id"
    entry_details ||--o{ match_details : "entry_dtl_id"
    matches ||--o{ match_details : "match_id"
    matches ||--o{ schedule_details : "match_id"
    matches ||--o{ derby_results : "match_id"
    schedules ||--o{ schedule_details : "schedule_id"
    schedule_details ||--|| derby_results : "schedule_detail_id"
    schedule_details ||--o{ arena_queue_overrides : "jump_off_schedule_detail_id"
    derby_results ||--o{ derby_result_logs : "derby_result_id"
    arena_queue_overrides ||--o| derby_arena_states : "active_jump_off_id"
```

---

## 4. Core Features & Workflows

### 4.1 Derby Management

- **CRUD:** Create derby with auto-generated reference, close derby.
- **Service:** `DerbyService::createDerby()`, `DerbyService::closeDerby()`.
- **Statuses:** `OPEN` → `CLOSED` / `CANCELLED`.
- **Types:** Stored in `system_parameters` where `key = 'DERBY_TYPE'` and `screen_id = 1`.

### 4.2 Entry Management

- **Create Entry:** Creates header (`entries`) + multiple rooster details (`entry_details`).
- **Update Entry:** Compares field-by-field, logs all changes to `adjustment_logs` with old/new snapshots.
- **Categories:** `COCK`, `STAG`, `STAG 1`, `STAG 2`, `BULLSTAG`. Stored in `system_parameters` (`key = 'CATEGORY'`, `screen_id = 2`).
- **Service:** `EntryService::createEntry()`, `EntryService::updateEntry()`.

### 4.3 Match Lineup

- **Pairing System:** Each match has exactly 2 slots: `LEFT` and `RIGHT`, each holding one `entry_detail`.
- **Auto-slot Finding:** `addToLeft()` / `addToRight()` find the first UNMATCHED fight missing that position, or create a new match.
- **Validation Rules** (`validateMatchPairing`):
    1. **Self-Match Block:** Same entry ID, name, or owner → blocked.
    2. **Duplicate Match Block:** Same two entries already matched in this derby → blocked.
    3. **Category Lock:** Cross-category blocked, EXCEPT `STAG 1` vs `STAG 2` (and `STAG` vs either).
- **Operations:** `backToLineup()` (delete match, re-sequence), `swapPosition()` (swap LEFT↔RIGHT).
- **Service:** `MatchService`.

### 4.4 Schedule Management

- **Create Schedule:** Auto-generates N fight slots based on match count, calculates start times using `game_per_hour`.
- **Assign Fights:** `addToSchedule()` assigns a match to a fight slot (with auto-dedup across slots).
- **Autofill Algorithm** (`autofillSchedule()` → `solveVacantSlots()`):
    - Greedy solver with 50 randomized passes.
    - Respects `min_interval` constraint (minimum gap between fights for same entry).
    - Sorts by category priority: STAG 1 → STAG 2 → STAG → BULLSTAG → COCK.
    - Preserves manually-assigned (fixed) slots.
    - Evaluates schedule quality by violation count + spacing score.
- **Interval Violations:** `recalculateIntervalViolations()` marks violating slots with `highlight = 'red'`.
- **Operations:** `swapFights()`, `moveFight()`, `setColor()`, `resetSchedule()`, `cancelSchedule()`, `removeFromScheduleEntry()`.
- **PDF Exports:** `getScheduleExportData()`, `getBlankScheduleExportData()`, `getIndividualScheduleData()`.
- **Service:** `ScheduleService` (largest service, ~1050 lines).

### 4.5 User Management

- Standard Livewire CRUD: `Users\Index`, `Users\Create`, `Users\Update`, `Users\Delete`.
- Profile editing: `User\Profile` (name + password change).

### 4.6 Authentication

- **Web:** Laravel Breeze session-based (login, register, logout).
- **API:** Sanctum token auth via `AuthController::login()` / `logout()`.
- **Stateful Domains:** `localhost`, `127.0.0.1`, `127.0.0.1:8000`.

### 4.7 Derby Scoring & Arena Module

- **Philippine Standard Rules Alignment:**
    - Official scoring standard (FIGBA / Bakbakan / World Slasher Cup): Win = 1.0 point, Draw (Tabla / BDL) = 0.5 points, Loss = 0.0 points, Cancel/No Contest = 0.0 points.
    - Official tie-breaker standard: `CO_CHAMPIONS` (Shared Rank, official PH standard for derbies). Also supports `FASTEST_KILL` (using `fight_duration_seconds`) and `HEAD_TO_HEAD`.
    - Configurable per-derby via `derby_scoring_rules` and `⚡scoring-rules-modal.blade.php`.
- **Match Result Lifecycle:**
    - Statuses: `DRAFT` → `CONFIRMED` / `CORRECTED` / `DISPUTED` / `VOIDED`.
    - Recording & Confirmation: Quick recording modal (`⚡match-result-modal.blade.php`) or fast action in schedule entries grid.
    - Dispute / Correction: Mandatory reasons recorded to audit trail (`derby_result_logs`).
- **Audit Logging & Security:**
    - Every write, confirmation, correction, dispute, or void action logs before/after snapshots and user IP to `derby_result_logs`.
    - Public endpoints and live displays strictly omit audit logs, draft/disputed internal states, user emails, and passwords.
- **Standings Engine (`DerbyScoringService::calculateStandings`):**
    - Computes wins, draws, losses, cancellations, total points, total fight duration, and win rates.
    - Applies tie-breaking logic (Co-Champions shared rank vs Fastest Kill duration).
    - Standings views available in administrative hub (`⚡standings-tab.blade.php`) and public portal (`⚡public-standings.blade.php`).
- **Derby Finalization & Locking:**
    - `finalizeDerby($derbyId, $userId)` validates all scheduled fights have confirmed results, then locks the derby (`is_locked = true`).
    - `assertDerbyNotLocked()` guard prevents any subsequent result mutations once finalized.
- **Real-Time Ringside Arena Display (`⚡arena-display.blade.php`):**
    - Fullscreen high-contrast dark layout (`layouts/public-arena.blade.php`) with TV broadcast aesthetic.
    - Real-time instant push synchronization via **Laravel Reverb WebSockets** (`App\Events\Scoring\DerbyScoringUpdated` on public channel `derby.{id}` using `ShouldBroadcastNow`) with a 15-second background heartbeat fallback.
    - Current live bout card with rooster category, weight, wing band, and entry names; on-deck and upcoming fight queue; live top standings ticker.
- **Public Landing Page Portal (`welcome.blade.php`):**
    - Branded dark arena home page with live derby selector, active fight ticker, real-time match card, top 5 leaderboard, and Reverb Echo live channel synchronization.
- **PDF Reports (`DerbyScoringPdfController`):**
    - Official Standings PDF (`/scoring/export-standings-pdf/{derbyId}`) and Official Match Results Log (`/scoring/export-results-pdf/{derbyId}`).
    - Supports browser HTML preview mode via `?html=1` query parameter.

### 4.8 Arena Queue Management (Paused Fights, Jump-Off Queue & Carry Over Outcome)

- **Controlled Jump-Off Queue:**
    - Allows an upcoming scheduled fight to temporarily take ring priority while a current scheduled fight is paused (e.g., cock injury, handler delay, equipment check).
    - Preserves all scheduled pairing numbers and slot order without destructive schedule renumbering.
    - Operational Statuses:
        - `SEQUENTIAL_ACTIVE`: Standard sequential order active.
        - `PAUSED`: Current fight held in ring queue with mandatory documented reason.
        - `JUMP_OFF_ACTIVE`: Priority jump-off fight is actively running in the ring while paused fight remains on hold.
        - `READY_TO_RESUME`: Jump-off fight completed and certified; paused fight is flagged ready to resume immediately.
    - Automated Lifecycle: When an active jump-off fight result is confirmed in `confirmResult()`, `handleResultConfirmed()` automatically transitions the arena state to `READY_TO_RESUME` and completes the override record.
    - Operator Controls: Livewire scoring hub provides instant actions (`Pause`, `Activate Jump-Off`, `Cancel Jump-Off`, `Resume Fight`) with modal validations and audit tracking (`updated_by`, `cancelled_by`).
- **Official Result Outcome: CARRY OVER:**
    - Official Philippine derby match result status for fights postponed or carried over to a later session.
    - Standings engine awards **0.00 points** to both entries.
    - Does NOT increment wins, losses, or draws.
    - Distinct badge and logging in standings tables, bouts tables, gallera monitor, and PDF match result logs.

---

## 5. Routes Summary

### Web Routes

| Route                                     | Type       | Handler                                                             | Name                           |
| ----------------------------------------- | ---------- | ------------------------------------------------------------------- | ------------------------------ |
| `/`                                       | View       | `welcome` (Public portal with live derby ticker & match)            | `welcome`                      |
| `/arena/{derbyId?}`                       | Volt       | `arena.arena-display` (Ringside digital scoreboard)                 | `public.arena`                 |
| `/public-standings/{derbyId}`             | Volt       | `arena.public-standings` (Public standings board)                   | `public.standings`             |
| `/gallera-monitor/{derbyId?}`             | Volt       | `arena.gallera-monitor` (TV Gallera dual/single monitor scoreboard) | `gallera-monitor`              |
| `/dashboard`                              | View       | `dashboard` (Auth required)                                         | `dashboard`                    |
| `/users`                                  | Livewire   | `Users\Index` (Auth required)                                       | `users.index`                  |
| `/user/profile`                           | Livewire   | `User\Profile` (Auth required)                                      | `user.profile`                 |
| `/derby/derby-summary`                    | Volt       | `derby.derby-summary` (Auth required)                               | `derby-summary`                |
| `/derby/derby-create`                     | Volt       | `derby.derby-create` (Auth required)                                | `derby-create`                 |
| `/entries/entries-tab`                    | Volt       | `entries.entries-tab` (Auth required)                               | `entries-tab`                  |
| `/matchup/match-tab`                      | Volt       | `match.match-tab` (Auth required)                                   | `match-tab`                    |
| `/schedule/schedule-summary`              | Volt       | `schedule.schedule-summary` (Auth required)                         | `schedule-summary`             |
| `/schedule/schedule-entries/{id}`         | Volt       | `schedule.schedule-entries` (Auth required)                         | `schedule-entries`             |
| `/scoring/scoring-dashboard`              | Volt       | `scoring.scoring-dashboard` (Auth required)                         | `scoring-dashboard`            |
| `/scoring/standings-tab`                  | Volt       | `scoring.standings-tab` (Auth required)                             | `standings-tab`                |
| `/scoring/export-standings-pdf/{derbyId}` | Controller | `DerbyScoringPdfController@exportStandings` (Auth required)         | `scoring.export-standings-pdf` |
| `/scoring/export-results-pdf/{derbyId}`   | Controller | `DerbyScoringPdfController@exportResults` (Auth required)           | `scoring.export-results-pdf`   |

### API Routes

| Route                           | Method | Handler                                               | Name                        |
| ------------------------------- | ------ | ----------------------------------------------------- | --------------------------- |
| `/api/user`                     | GET    | Closure (Sanctum)                                     | —                           |
| `/api/derby/active-derby-types` | GET    | `SystemParameterApiController@getActiveDerbyTypes`    | `api.active.derby-types`    |
| `/api/cockfights/categories`    | GET    | `SystemParameterApiController@getCockfightCategories` | `api.cockfights.categories` |
| `/api/derby/active-derby`       | GET    | `DerbyApiController@getActiveDerby`                   | `api.active.derby`          |
| `/api/derby/derby-entries`      | GET    | `DerbyApiController@getDerbyEntries`                  | `api.derby.entries`         |

---

## 6. Important Patterns & Conventions

### Service Injection

Services are constructor-injected with Eloquent models (e.g., `DerbyService` takes `Derby $derbyModel`). They wrap all writes in `DB::transaction()`.

### Volt Single-File Components

Located at `resources/views/components/<module>/⚡<name>.blade.php`. These contain both PHP logic and Blade template in a single file. Routed via `Volt::route()`.

### TallStackUI Integration

- All UI components use the `ts-` prefix (set in `.env` as `TALLSTACKUI_PREFIX="ts-"`).
- Dialogs via `Alert` trait methods: `$this->success()`, `$this->error()`, `$this->warning()`.

### Match Number Sequencing

- Uses `MAX(match_number)` to prevent duplicate numbers when matches are deleted.
- `backToLineup()` re-sequences remaining matches with a raw SQL `UPDATE`.

### Schedule Autofill Solver

- 50-pass greedy randomized algorithm.
- Balances between entries with more remaining fights and spacing quality.
- Fixed (manually assigned) slots are preserved; only vacant slots are filled.

### PDF Generation

- Uses `spatie/laravel-pdf` + `spatie/browsershot` + `puppeteer`.
- Templates in `resources/views/pdf/`.
- Data preparation methods: `getScheduleExportData()`, `getBlankScheduleExportData()`, `getIndividualScheduleData()`, `getStandingsPdfData()`, `getMatchResultsPdfData()`.

### Real-Time WebSockets (Laravel Reverb) & High-Concurrency Caching

- **Reverb WebSockets:** Dispatches `DerbyScoringUpdated` on public channel `derby.{derbyId}` on any scoring mutation (`RECORDED`, `CONFIRMED`, `CORRECTED`, `DISPUTED`, `VOIDED`, `RULES_UPDATED`, `FINALIZED`).
- **In-Memory Caching Layer (`Cache::remember`):**
    - Standings: `derby_standings_{derbyId}_{category}` (300s TTL).
    - Dashboard Summary: `derby_dashboard_summary_{derbyId}` (300s TTL).
    - Arena Data: `derby_arena_data_{derbyId}` (300s TTL).
    - Published List: `derby_published_list` (300s TTL).
- **Instant Invalidation:** Handled automatically in `broadcastUpdate()` via `$this->clearDerbyScoringCache($derbyId)`.
- **Thundering Herd Prevention (Client Jitter):**
    - Public Arena (`⚡arena-display.blade.php`) & Public Standings (`⚡public-standings.blade.php`): 0–800ms random delay before `$wire.$refresh()`.
    - Welcome portal (`welcome.blade.php`): 0–1000ms random delay before reload.
    - Fallback polling relaxed from 15s to 60s.
    - Admin Scoring Dashboard (`⚡scoring-dashboard.blade.php`): 0ms instant refresh for pit operators.

---

## 7. Maintenance Rules

1. **Do NOT re-scan the entire codebase** on new tasks unless new changes or features are implemented.
2. **Update this file** whenever:
    - New database migrations are added.
    - New models, services, or controllers are created.
    - Routes are added or changed.
    - Major architectural decisions are made.
3. **Last Updated:** 2026-10-27.
