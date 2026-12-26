# Local setup and verification

Follow [the project guide](README.md) for installation and [Manage records](docs/MANAGE-RECORDS.md) for account and worker management.

## Verification

With the local server running, `python3 -m unittest discover -s tests -v` runs portal and data tests.
PHP and mysql must be available on PATH. Import tests currently require a local mysql root account
without a password and permission to create/drop their own randomly named test databases.
Workflow tests create and clean up fixture records. API tests write demo telemetry.
Run these only against a development database, not the public site.
