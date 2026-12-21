# Leave App – Audit Report (point 1: 40x / 50x errors)

Method: static review of every controller, model, policy, service, mail class, migration, route and Blade view,
then execution on PHP 8.3 with an in-memory SQLite database. A smoke test opens every GET page as admin, HR, HOD,
managing partner and employee and fails on any 5xx; workflow tests post every state-changing form.
Findings marked **reproduced** failed against the untouched `master` code.

Note on environment: production is MySQL 8.4 / PHP 8.4 (see `resources/db/b_kelana_leave_live_clean.sql`).
Findings that only fail on SQLite are labelled *(SQLite only)*; they are still fixed so tests and local
development work, but production was not affected.

## 5xx errors

| # | Where | Cause | Effect | Fix |
|---|-------|-------|--------|-----|
| 1 | `LeaveCommentController` | Laravel 11 base `Controller` has no `AuthorizesRequests`; `$this->authorize()` undefined | 500 on every comment (**reproduced**) | trait added to base controller |
| 2 | route `leave-request.show` | controller method `show()` never written | 500 (**reproduced**) | `show()` + `show.blade.php` |
| 3 | `GET /assessor/export-leave` | `Excel` not imported; class `AssessorLeaveExport` does not exist | 500 (**reproduced**) | import + export class (HOD scoped to department) |
| 4 | admin reject / approve notifications | `LeaveAdminNotification` not imported; `catch (\Exception)` does not catch the resulting `Error` | 500 after rejecting an assessed request (**reproduced**) | import; mail blocks catch `\Throwable` |
| 5 | migrations vs live DB | `leave_type` enum has 3 values (live DB has 8) and `reason` is NOT NULL while the form allows empty | fresh install: 500 on Annual Leave / empty reason (**reproduced**) | migration `2026_12_19_000001` aligns schema (safe on live) |
| 6 | `LeaveRequestController` edit/update/destroy | `auth()->user()->employee` is null for admins/new users | 500 "member function on null" | `currentEmployee()` guard → 404 |
| 7 | `UserController`, `LeaveManageController`, `Employee` | raw `YEAR()` / `DATEDIFF()` SQL | 500 on SQLite *(SQLite only)* (**reproduced**) | portable PHP/Eloquent code |
| 8 | `ApplyPreAnnualEmergencyDeductions` command | calls non-existent `isAnnualLeaveEligible()` | command crashes | corrected to `isEligibleForAnnualLeave()` |
| 9 | `manageLeave.blade.php` | PHP `function getLeaveRequestCard()` declared inside the view | "Cannot redeclare" fatal when the view renders twice in one process (queue workers, Octane, tests) | wrapped in `function_exists` |
| 10 | deployment | `storage/` skeleton not in git | "Please provide a valid cache path" on a fresh clone | `.gitignore` skeleton added |
| 11 | `routes/web.php` | profile routes declared twice → duplicate route names | `php artisan route:cache` aborts on deploy | duplicates removed; test guards names |

## 4xx / logic errors

| # | Where | Problem | Fix |
|---|-------|---------|-----|
| 12 | status handling | DB enum is `Pending/Approved/Rejected`; code wrote and compared `'pending'`. MySQL returns `'Pending'`, so `=== 'pending'` checks, collection `->where('status','pending')` counts and `isPendingAssessment()` were silently wrong (**reproduced**) | status constants + normalising accessor/mutator; queries use canonical values |
| 13 | `LeaveRequestController@update` | `isDirty()` evaluated before `fill()` → never true, so changing dates never reset the HOD/MP assessment (employee could change dates after approval) (**reproduced**) | fill first, reset assessment chain; only pending requests editable |
| 14 | `LeaveManageController@approveLeave` | no status guard → double click adds days twice to the balance (**reproduced**) | only `Pending` can be approved; rejection of approved blocked |
| 15 | `app/Exceptions/Handler.php` | ignored by Laravel 11 → no friendly "file too large" (HTTP 413) | handler moved to `bootstrap/app.php` |
| 16 | missing error views | default framework pages | branded 401/403/404/419/429/500/503 pages |
| 17 | `PUT /admin/manage-employee/role/{id}` | role change was a **GET** link → CSRF / prefetch can promote a user | now `PATCH` |
| 18 | `GET /test-email` | public, unauthenticated | local/testing only and admin-protected |
| 19 | `ProfileController@destroy` | user delete violates `employees.user_id` FK (500) and would erase audit history | blocked for accounts with an employee record |
| 20 | calendar API message | read non-existent `$leave->leaveType` | uses `leave_type` |

## Roles

HR is now a role of its own (`hr`), separate from `admin`:

| Capability | employee | HOD (assessor) | managing partner | HR | admin |
|------------|:-:|:-:|:-:|:-:|:-:|
| apply for leave | ✔ | ✔ | ✔ | ✔ | ✔ |
| assess own department | | ✔ | | | |
| review HOD applications | | | ✔ | | |
| approve / reject / restore leave, comments, exports, reports | | | | ✔ | ✔ |
| view / onboard employees, edit employee profile | | | | ✔ | ✔ |
| block / unblock employees, change roles | | | | | ✔ |

HR and admin applications are finally approved by the managing partner (same rule that existed for admin).

## Verification

`php artisan test` → all tests green (see bundle 02). Against untouched `master`: 5 of 6 smoke tests and 10 of 34
workflow tests fail.

## Still open (addressed in later bundles)

Medical certificates are stored on the *public* disk and are not visible to the HOD (bundles 04); employees can
hard-delete a request (03); the server does not detect overlapping requests of the same employee (05);
`APP_DEBUG=true` in `.env.example` must be `false` in production.
