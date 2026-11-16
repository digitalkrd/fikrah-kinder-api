# Academic year locking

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
