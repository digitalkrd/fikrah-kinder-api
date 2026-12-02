# Academic year locking

## Automatic activation rollover (schools 4 and 11)

Requesting activation through `POST /api/academic-years/update-status` now queues
`UpdateAcademicYearJob` with the exact school, year, source year and staff user.
The new year stays INACTIVE with `rollover_status: "pending"`; the old year stays
ACTIVE, and departments and leave balances are unchanged. Only a successful job
switches years, updates departments/leave balances, marks the request `completed`,
and locks the old year, together with student/subject/tuition changes in one
transaction. If PM2 is down, the request waits without switching years. Failure
rolls back all rollover/activation changes and marks the request `failed`; the
old year remains usable. A retried successful job cannot promote or add leave
balance twice.

The API's normal year responses and year-list dropdown expose `rollover_status`
(`null`, `pending`, `completed`, `failed`). Frontends should use the returned
`status_id` as the active-year state; the activation-request response means
pending, not active. Refresh/poll the year list to show completion or failure.
Repeated clicks while pending reuse the request without another queue row.
Pending years cannot be edited, locked, deactivated or deleted through these APIs.
Only one activation can be pending per school. First-year setup with no source
year remains synchronous because there is no rollover to perform.

Deploy the new `rollover_status` migration before serving the updated code. Queue
insertion and the pending flag commit atomically on the application database,
using the `database` connection and `academic-year-rollover` queue. The worker
cannot see the job until the request transaction commits. Keep
`DB_QUEUE_RETRY_AFTER=660` (greater than the job's 600-second timeout).

Configure one persistent server worker using Supervisor/systemd or your process
manager, with automatic restart:

```sh
php artisan queue:work database --queue=academic-year-rollover --tries=1 --timeout=600
```

After deployment run `php artisan config:cache` and `php artisan queue:restart`.
This worker is server setup, not a command an admin needs to run each year. The
manual rollover command remains available for deliberate recovery; failed jobs
still require investigation/retry. Activation now commits only inside the successful worker transaction; a worker
error leaves the old active year unchanged.
Already active years are not automatically rerun by this deployment; do not toggle
an already completed year simply to trigger a new rollover.

Deploy the code, run `php artisan migrate --force`, then restart queue workers
(`php artisan queue:restart`). The migration leaves all years unlocked. Existing
clients need no change for normal current-year work.

An authenticated school admin (`admin` or `super_admin`, assigned to the school's
staff, with `edit academic year` permission) can call:

```http
POST /api/academic-years/12/lock
Content-Type: application/json
Authorization: Bearer <token>

{"is_locked": true}
```

Use `false` to unlock temporarily for corrections, then lock again. The API refuses
to lock an active year; deactivate it first. Lock/unlock changes are logged. Year
list and detail responses expose `is_locked` so the frontend can disable editing.

For school 4, verify year 12 is the old inactive year and year 14 is the active new
year before locking year 12. Creating a new year or activating it does not
automatically lock another year. A successful rollover job locks the previous
year inside the same database transaction and records an audit log. A failed job
rolls back the lock along with the rollover. The target year stays unlocked, and
retries preserve an existing historical lock without duplicate lock logs. For an
already completed rollover, use the lock API; do not rerun rollover just to lock history.

Locked records remain readable through existing authorized historical queries.
Database triggers reject insert/update/delete (including soft deletes, restores,
changing an old record's year, bulk SQL, and queue writes) for academic contexts,
marks, activities, homework and academic attachments, attendance, assessments and
details, feedback, timetables, student/staff subject assignments, discounts,
year-linked finance, leave requests and notifications. Notification read receipts
remain usable. Shared student/staff profiles and master class/section/subject
records are not locked; this is not a snapshot of their names or attributes.
Yearless data and calendar-based salary/payment-schedule records have no academic
year link and are not covered by this lock.

API writes rejected by the lock return HTTP 409 with `data.code` equal to
`ACADEMIC_YEAR_LOCKED`. The frontend should show the message, not log the user out.
Authenticated API mutations run in a database transaction; a failed batch rolls
back its earlier database changes. File operations are not database transactions;
attachment deletions check the database guard before removing physical files.

Original charges, discounts and existing payments in a locked year cannot be
changed. A new plain payment (`debt_amount: 0`, positive `credit_amount`, no
discount) may still be appended. The existing student-fee transaction create API
accepts an optional `academic_year_id` to pay a previous year. It reuses that
student's original charge context for the chosen fee type and school; no current
year section setup is required. Without this parameter, payment assignment keeps
its current behavior. For example, add `"academic_year_id": 12` to a payment for
school 4's previous-year debt. Old and new debt remain included in total balance.

The database migration supports the project's PostgreSQL database and SQLite
regression tests. It intentionally fails on unsupported database drivers rather
than silently providing incomplete protection. The application database role must
be able to create trigger functions. Database owners can bypass/drop database
guards; these protect application writes, not privileged database administrators.

Verification:

```sh
vendor/bin/phpunit
# Optional: isolated PostgreSQL instance, Unix socket /tmp, database postgres.
# Creates and removes its own random test schemas; never target production.
ACADEMIC_LOCK_TEST_PG_PORT=55439 vendor/bin/phpunit tests/Feature/AcademicYearLockTest.php
```


## School 11 institute rollover

School 11 uses the next higher class sort within its department (sort gaps are
allowed), with explicit routes 62 -> 63 (stage 3 defaults to programming),
63 -> 64 (programming stage 4 -> 5), and 76 -> 75 (network stage 4 -> 5).
These routes and final-stage IDs are in `config/academic_year.php`. Classes
58, 59, 57, 74, 69, 64 and 75 are final stages: passing students in an institute
(`academic_kind = 3`) graduate with status 11 and receive no new enrollment or
annual tuition. Failed students repeat; missing marks do not count as passing.
Inactive and already graduated students are skipped for school 11.
School 11 uses only existing, non-deleted subjects for promotion requirements and
new enrollments. New contexts also exclude missing/deleted classes and sections;
historical records are left unchanged. Teacher assignments are copied only for
these available contexts. Missing teacher assignments must be configured by staff,
not inferred by the rollover.

Tuition uses exactly one `department_school_class_prices` row for the destination
department/class. Missing, invalid or duplicate prices abort the entire rollover;
there is no fixed-price fallback for school 11. School 4 retains its fixed fee.

Manual class edits retain the existing student-update behavior: subject assignment
is managed manually, and this rollover feature does not add automatic tuition
repricing or new transfer restrictions. Rollover itself still assigns destination
subjects and calculates the initial new-year tuition from the configured price.

The rollover holds the target-year lock and student locks, so its protected
read-then-create operations deliberately avoid Eloquent's per-row `firstOrCreate`
savepoints. Large PostgreSQL rollovers otherwise can exhaust shared lock memory.
Keep these operations inside the existing job transaction and locks.
