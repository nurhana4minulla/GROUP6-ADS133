# Prime Pool Peninsula | ADS133 Group 6

The public website and staff operations system use vanilla PHP, PDO, MySQL or MariaDB, vendored Bootstrap CSS, and plain JavaScript. The included project photographs and logos are from the supplied Prime Pool Peninsula materials.

## Run the demo on Windows with XAMPP

1. Install XAMPP with PHP 8.2 or later and start **MySQL** in the XAMPP Control Panel. XAMPP bundles MariaDB. For a standalone MySQL server, use MySQL 8.0.16 or later. Its default local port is 3306. Apache can remain off when using the PHP server below.
2. Clone this repository and open a PowerShell window in the cloned folder.

   ```powershell
   git clone https://github.com/nurhana4minulla/GROUP6-ADS133.git
   cd GROUP6-ADS133
   ```

3. If MySQL uses a different username, password or port, copy `config.example.php` to `config.local.php` and edit the local copy. The default is the standard local XAMPP root account with no password. Setup needs permission to create the project database and apply schema upgrades. For a deployed instance, use a restricted database account for the running app. The local file is ignored by Git.
4. Create a local demo database with company content, future appointment slots, and two test accounts. Keep the passwords printed by setup. Run the server in this same PowerShell window so it uses the demo database.

   ```powershell
   $env:PRIME_POOL_DATABASE = 'prime_pool_ads_demo'
   C:\xampp\php\php.exe scripts/setup.php --demo-accounts
   ```

5. Start the application and open [the company website](http://127.0.0.1:8096/) or [staff sign-in](http://127.0.0.1:8096/admin.php).

   ```powershell
   C:\xampp\php\php.exe -d upload_max_filesize=8M -d post_max_size=10M -S 127.0.0.1:8096 -t public
   ```

Use the local PHP executable for your installation if it is in a different location. It needs PDO MySQL, mbstring and sessions. Live gateway delivery also uses cURL. For an Apache deployment, use `public/` as the document root. The demo keeps its UI assets in this checkout, so it works offline once the code is cloned and the local database is running.

### Test accounts

| Email | Access |
| --- | --- |
| `demo.owner@example.test` | Staff operations and the Accounts screen |
| `demo.staff@example.test` | Bookings, projects, content, and messaging tools |

The setup command prints a different random password for each account on each new database. Rerunning it keeps the existing passwords. If you forget one, open a second PowerShell window in the repo, select the same database with `$env:PRIME_POOL_DATABASE = 'prime_pool_ads_demo'`, and run `C:\xampp\php\php.exe scripts/reset.php demo.owner@example.test` or substitute the staff email. Enter the code on the staff sign-in page.

Already cloned the repo? After `git pull`, back up the database and rerun the setup command for your installation before starting the app. The upgrade preserves IDs and existing passwords. Use fictional clients and projects in the demo database. The demo account setup enables simulated messaging only. To apply schema upgrades to an existing regular installation, rerun setup with its owner email. To create a regular installation, use `php scripts/setup.php admin@example.test` with your regular database configuration and omit the demo flag.

### Presentation flow

- Open the company site, browse services and projects, and book an open appointment with a fictional client. The slot is booked immediately, a `PMO-CRF-YYYY-MM-DD-0001` reference code is generated, and confirmation + day-before reminder messages are queued.
- Sign in as staff and open **Manage Appointments**. Search for the generated `PMO-CRF-` reference code (historical `PSA-` and `CRF-` lookups also work in Manage Appointments, History, and Projects).
- Print from the appointment page or select multiple records in Manage Appointments. Choose **Save as PDF** in the browser’s print dialog.
- Use **Availability** to browse the monthly calendar, then select a date to see its slots. Search for a time, client or reference code within the displayed month. Use **Create single slot** or **Create bulk slots**, and edit, block, or reopen slots as needed. Repeating a series preserves existing slots and their availability settings.
- **Notifications** in the staff sidebar shows actionable alerts with counts: new bookings (24h), today's meetings, past meetings without an outcome, proceeding clients ready for a pool project, upcoming site visits (today & tomorrow), and recent cancellations awaiting rebooking (14d), plus a quick link to **Messages** (also in the sidebar) for the SMS/Viber delivery log and templates.
- Run the message worker after booking to show the simulated confirmation. Before recording a meeting, test **Emergency cancellation** (choose whether to release or block the slot). Cancelling generates a one-time `rebook_token` and queues an SMS/Viber message with the cancellation reason and rebooking link. Open that link to show the auto-filled booking form and submit a new date/time to create a linked `PMO-CRF-` appointment and expire the token.
- Record a meeting as **Inquiry only** or **Wants to proceed**. Recording a meeting stops outstanding appointment notifications. If a site inspection is needed, record the agreed date and time to schedule a day-before `site_reminder`.
- For a proceeding client, create an **Ongoing** pool project (triggering an automatic message), then update it to **Completed** once finished (triggering the final message). Start date must be on or after the recorded meeting day, and completion date must be strictly after the start date (and on or after any scheduled site visit, unless the visit is cancelled under **Update project**). While a project is ongoing or completed, meeting details are locked.
- Add student links through **Website CMS → Team portfolios → Add team member**. Enter the name and portfolio URL, then save as Published to display it on About Us. Bio and photo are optional. For an existing database, rerun setup first.
- In **Website CMS**, create a portfolio item, upload a JPEG, PNG or WebP, publish it, then open the public portfolio. Unpublish it to show the public visibility rule.
- Run the worker below and open the [message delivery log and templates](http://127.0.0.1:8096/admin.php?tab=messages) as a signed-in staff member. The sidebar's Notifications page is for staff reminders. Instant messages will show **Simulated** in the demo. Future reminders stay queued until due.

```powershell
C:\xampp\php\php.exe scripts/messages.php
C:\xampp\php\php.exe tests/smoke.php
C:\xampp\php\php.exe tests/database.php
```

If you run the worker or database check from a second PowerShell window, set `PRIME_POOL_DATABASE` there to the same demo database before running those commands.

### Live messaging configuration

Demo mode is the default and records simulations without contacting a provider. Databases initialized with demo accounts stay in simulation mode. To enable real delivery, set `message_mode` to `live`, configure an HTTPS `message_gateway` URL and a bearer `message_token` in `config.local.php`. The worker sends JSON with `channel` (`sms` or `viber`), `to` (international mobile number), and `text`, plus an `Idempotency-Key` header. A successful HTTP response records gateway acceptance. Configure the gateway to translate this contract to your chosen provider and to honor the idempotency key. Schedule the worker every minute using Windows Task Scheduler or an equivalent scheduler. Reminders target 9:00 a.m. Philippine time on the preceding calendar day. A reminder expires at midnight before the scheduled day, so a missed run will not send a stale day-before notice. Preferred contact is recorded on the form; automated notifications use Viber if selected and SMS otherwise.

### PHP API

Base URL `http://127.0.0.1:8096/api.php`. Responses use `{"data": ...}` or `{"error": "..."}`. Call `GET ?resource=session` for a session cookie and CSRF token. Preserve the cookie and send the token in `X-CSRF-Token` for writes. Login with `POST ?resource=session` and JSON `email` and `password`, then use the new CSRF token returned after login.

| Resource | Operations |
| --- | --- |
| company, service, portfolio, team | Public GET for published items. Staff GET with `manage=1`, POST to create, PATCH with `id` to edit selected fields, DELETE with `id` to remove |
| availability | Public GET for open future slots |
| rebook | Public GET with `token` to fetch pre-filled details for an unused one-time rebooking token |
| booking | Public POST with `slot_id`, `client_kind`, `client_name`, `mobile`, `contact_method`, `site_area`, `project_type`, `nature`, conditional fields, and optional `rebook_token` |
| slots | Staff GET, POST or PATCH by `id` with `starts_at` (local `YYYY-MM-DDTHH:mm`) and `is_open` (`"1"` or `"0"`) |
| requests | Staff GET by `id` or list of active booked appointments (`q`, `date`, `period`, `page`). PATCH by `id` with `action` of `meeting` or `cancel` with `reason` and `slot_action` (`"release"` or `"block"`). Send `previous_slot` to detect stale changes. |
| history | Staff GET for closed appointments (Cancelled, Inquiry only, and Converted to project) with `q`, `date`, `outcome`, `period`, `page` |
| projects | Staff GET. POST/PATCH with the originating request `id`, `project_status`, `started_on` and optionally `completed_on`, `project_notes` |
| messages | Staff GET for queued/sent messages (optional `request_id`) |

The worker expires unreviewed requests once their appointment time passes. Requests and paginated staff screens use 50 rows per page. Slots and projects API lists use 200 per page. The first page is 1. Only the owner can disable or reactivate staff. Access changes revoke existing sessions and reset codes.

For company, service, and portfolio writes send `title`, `slug`, `description`, `published` (`"1"` or `"0"`) and optional `category`, `location`, `project_date` and `sort_order`. For `team` entries send `title`, `external_url`, `published`, and optional `description` and `sort_order`. Example public checks:

```powershell
curl.exe "http://127.0.0.1:8096/api.php?resource=portfolio"
curl.exe "http://127.0.0.1:8096/api.php?resource=availability"
```

For a full HTTP workflow check, use a disposable database, set `PRIME_POOL_TEST_PASSWORD` in your terminal and run `php tests/workflow.php http://127.0.0.1:8096 demo.owner@example.test`. The check writes fictional requests and projects.

The [database design](docs/database.md) describes the EER model, workload, keys, cardinalities, functional dependencies, and normalization through BCNF and 4NF. [Asset provenance](docs/assets.md) identifies the supplied company materials used in the site.
