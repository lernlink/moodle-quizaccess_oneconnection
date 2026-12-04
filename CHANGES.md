moodle-quizaccess_oneconnection
===============================

Changes
-------

### Unreleased

* 2026-12-04 - Improvement: Declare Moodle 5.0 to 5.2 as the supported versions of this branch in version.php and README.md, as Moodle 5.3 gets a release of its own.
* 2026-12-04 - Tests: Run Moodle Plugin CI against Moodle 5.0, 5.1 and 5.2 with the full Moodle Code Checker ruleset and add the PHPDoc and Grunt checks.
* 2026-12-04 - Bugfix: Keep the leading zero of the day in the file name of the exported table, e.g. 20261204 instead of 2026124.
* 2026-12-04 - Bugfix: Pass the escape character to fputcsv() explicitly. Relying on its default value is deprecated since PHP 8.4 and broke the CSV export of the 'Allow connection changes' page on sites which display PHP notices.
* 2026-12-04 - Cleanup: Describe in README.md where the 'Allow connection changes' page is really linked from.
* 2026-12-04 - Tests: Add PHPUnit and Behat tests.
* 2026-12-04 - Bugfix: Remove a use statement without effect from allowconnections.php. It raised a PHP warning which broke the first load of the 'Allow connection changes' page on sites which display PHP warnings.
* 2026-12-04 - Cleanup: Adopt the new Moodle Marketplace URL in README.md
* 2026-12-04 - Cleanup: Move the changelog from README.md to CHANGES.md.
* 2026-12-04 - Cleanup: Adhere to Moodle coding style, add the missing links to README.md and remove the German language file, as translations are maintained on lang.moodle.org - Thanks to Luca Bösch.

### 5.1.1

* 2026-03-02 - Bugfix: Namespace all CSS selectors to avoid global impact on quiz pages.
* 2026-03-02 - Bugfix: Migrate JavaScript to ES6 modules.

### 5.1.0

* 2025-12-16 - Feature: Add a comprehensive "Allow connection changes" management page.
* 2025-12-16 - Feature: Add bulk unlock actions for multiple students simultaneously.
* 2025-12-16 - Feature: Add advanced filtering options (by enrollment status, attempt state, user groups).
* 2025-12-16 - Feature: Add persistent audit logging with full change history.
* 2025-12-16 - Feature: Add CSV and Excel export functionality.
* 2025-12-16 - Feature: Add pagination, sorting, and initials bar for large courses.
* 2025-12-16 - Feature: Add the new capability `quizaccess/oneconnection:editenabled` to control access to the quiz setting.
* 2025-12-16 - Improvement: Enhance `quizaccess/oneconnection:allowchange` for connection management.
* 2025-12-16 - Improvement: Add a full German translation and AMOS translation toolkit support.
* 2025-12-16 - Improvement: Add a complete GDPR privacy provider implementation, an audit trail for all connection changes and Backup/Restore API support.
* 2025-12-16 - Improvement: Use SHA-256 hashing with salt for session fingerprints.
* 2025-12-16 - Improvement: Add new database tables for audit logging.
* 2025-12-16 - Improvement: Fulfil the ETH Zürich requirements: bulk action support for connection changes, visible change history for each attempt, all GUI texts in the AMOS translation toolkit, role-specific permission for editing the quiz setting.
* 2025-12-16 - Upgrade: Raise the minimum requirement to Moodle 5.0.
