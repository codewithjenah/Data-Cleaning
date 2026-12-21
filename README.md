# Student Masterlist Validation

A Laravel application for reviewing and cleaning student masterlist workbooks. Uploads are processed by the application; the original upload is stored unchanged in private storage.

## Run locally with XAMPP on Windows

Install Git, PHP 8.3 or newer with `pdo_mysql` and the extensions required by Composer, Composer, Node.js 22.12 or newer, and XAMPP for MySQL. Apache is optional. If XAMPP bundles PHP 8.2, install a separate PHP 8.3+ runtime and put it first on PATH or pass its path to the setup script.

1. Accept the GitHub collaborator invitation and authenticate as the GitHub account that has access to the private repository. Open PowerShell and clone the project.

   ```powershell
   git clone https://github.com/codewithjenah/Data-Cleaning.git
   cd Data-Cleaning
   ```

2. Start **MySQL** in the XAMPP Control Panel. Run the setup script, then start the app.

   ```powershell
   .\setup-xampp.ps1
   .\setup-xampp.ps1 -Start
   ```

   Enter the local MySQL administrator password when prompted during setup. Press Enter if it is blank. The script defaults to `root` on `127.0.0.1:3306`. Use `-Admin` or `-Port` if your MySQL settings differ. If the script cannot find PHP 8.3+, pass `-PhpPath 'C:\php83\php.exe'` to both commands with your actual PHP path. If PowerShell blocks scripts, use `powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\setup-xampp.ps1` for setup and repeat with `-Start` to launch.

3. Open [http://127.0.0.1:8000](http://127.0.0.1:8000). On a fresh database, choose **Create an account** and register the first administrator. Leave the server running and open a second PowerShell window in the project folder to approve and promote that account.

   ```powershell
   php artisan app:make-admin your-email@example.com
   ```

   Replace the email with the one you registered. Use the full path to PHP 8.3+ if `php -v` shows PHP 8.2. Sign in with that account to approve additional staff accounts.

For a fresh install with a trusted account backup, use `.\setup-xampp.ps1 -ImportAccounts` in step 2. A fresh clone starts without local accounts, student workbooks, or the HEI lookup workbook. See [Transfer accounts](#transfer-accounts) to restore accounts and [Workbook workflow](#workbook-workflow) to supply the HEI lookup file.

Setup downloads dependencies, creates datacleaning and its local datacleaning_app user, saves a random DB password in .env, generates a missing APP_KEY, runs migrations and builds assets. It preserves an existing key and reuses the configured DB password on repeat runs. Back up existing installations before switching. Never commit .env. On later launches start XAMPP MySQL and run only `.\setup-xampp.ps1 -Start`. Open http://127.0.0.1:8000. To use another port, run `.\setup-xampp.ps1 -Start -WebPort 8001` and open http://127.0.0.1:8001. The launcher enables PHP OPcache when available for this server only. Restart the server after editing .env.

### Transfer accounts

With PHP 8.3+ on PATH run these commands on the source and destination respectively. Skip the second command if you imported during setup.

```powershell
php artisan accounts:export
php artisan accounts:import
```

Export writes a timestamped .dcaccounts file under storage/app/private and a separate .dckey file in your user home directory. Keep them private and transfer them separately. Enter the two full paths without quotes during import. Both commands also accept a positional backup path and `--key-file=PATH`. New exports require unused filenames. Only import trusted files because they can create administrators.

Restore requires an empty users table. It preserves passwords, roles, approvals and account status. Sessions, remember tokens, password reset tokens, avatars, audit logs and workbook files stay on the source PC. Later changes do not sync. If the key is lost, export again on the source PC.

### Troubleshooting

- For connection errors verify XAMPP MySQL is running and the port matches. For an existing database user restore its matching local .env. Setup does not reset existing passwords.
- If setup warns about anonymous grants, ask the local administrator to review public test database permissions. The installer grants rights on datacleaning only and leaves other applications' grants untouched.
- If PHP defaults to XAMPP 8.2 use the installer’s PHP detection or pass -PhpPath. For standalone Artisan commands use the full path to PHP 8.3+. Automated tests require pdo_sqlite and use in-memory SQLite.
- If migration or build fails, correct the reported error and rerun setup. Never run migrate:fresh on an existing installation.


For workbook uploads up to 20 MB, set `upload_max_filesize = 20M` and `post_max_size = 24M` in the PHP configuration used by the web server, then restart the server.

## Staff access

The root page is a public introduction. **Create an account** submits a staff access request. An administrator must approve the account before the staff member can sign in and access workbook pages. To bootstrap the first administrator, register their account and run `php artisan app:make-admin their-email@example.com`.

Passwords are stored as one-way hashes, not reversible encrypted text. Signed-in users can upload a private JPG, PNG, or WebP profile image up to 2 MB from **Profile**.

Password reset emails require a working mail configuration. For local development, Laravel's `log` mailer writes reset links to `storage/logs/laravel.log`; configure a trusted mail provider before using password resets in production.

## Workbook workflow

1. Upload an `.xlsx` workbook (maximum 20 MB). The first worksheet is scanned for a header row. Required headers are Student ID No., LRN, Sex, Birthdate, Year Level, Contact Number, and Email. Birthdates must be valid calendar dates in `YYYY-MM-DD` format. Optional fields include PhilSys ID No., 4P's ID No., Student Name, Student Profile, HEI UIID, and HEI / Institution. Legacy `HEI UII` headers are also recognized. If an HEI UUID column is present in the source, it is retained unchanged in the downloaded masterlist but is not part of system validation.
2. Review every flagged record from the validation dashboard. Search by Student ID or student name, filter by issue category, and open a single record for focused review. Field warnings update as you type; save changes to recalculate record status and workbook-wide duplicates. Contact Numbers are stored as 10 digits starting with `9`; an 11-digit `09...` value is standardized by removing its leading zero. Safe standardizations and prescribed placeholders are recorded in the audit trail. Missing or invalid required values, incomplete identifiers, and duplicate Student IDs or actual LRNs must be resolved manually.
3. Use the provided HEI repository only to fill a blank HEI UIID when the school name has an exact, unique match. A UIID without an institution name is cleared and recorded in the audit log; a supplied UIID is preserved when a school name is present. Unmatched or ambiguous UIIDs stay blank for manual review. The review system calls this field `HEI UIID`, while the downloaded workbook keeps its source column heading and position. HEI UUIDs, if supplied in the source, are passed through unchanged and are not reviewed or validated by this system.
4. The **Audit trail** page shows recorded field changes and their reasons. The **Export** page reports the current validation result, blocks unresolved records, and lists successful downloads recorded for the active workbook session. Download is enabled only after a second validation pass confirms that every record is fully validated and at least one student record exists. The downloaded workbook preserves the source worksheets, layout, and formatting; only saved edits and logged safe standardizations change mapped values. Missing required fields are appended when needed. If the source splits a student's name across adjacent blank-header columns, the full name is shown in review and in the internal audit record without changing the source name columns. The original uploaded file remains unchanged in private storage; audit and export history remain in the private review state and no report sheets are added to the downloaded workbook.
5. Use **Reset and discard workbook** when finished to remove that job's private working files.

Unavailable LRNs are set to the accepted `0` placeholder and recorded in the audit log. `0` is not treated as an actual LRN and is excluded from LRN uniqueness checks. Student IDs, Sex, and Year Level are never invented. Duplicate student records are flagged, not merged or replaced.
Blank Sex fields are filled only when Student Profile contains exactly `MALE` or `FEMALE`; ambiguous values stay flagged for manual verification. School names are not filled from the repository.
The official HEI lookup workbook belongs at `storage/app/private/hei-repository.xlsx` and must contain `HEI UIID` and `HEI Name` columns. Numeric UIIDs are matched without leading zeroes, so `03100` matches `3100`; school-name matching ignores case and repeated whitespace but otherwise requires an exact, unique repository name. Unmatched or conflicting name matches leave a blank UIID for manual review; the application never guesses.
