# CI infrastructure correction — #844 apt source isolation

11.12.2026. Run 48820781423, verify job, step `Actual private Artisan database backup and independent restore` failed before running the PHP backup fixture. `apt-get update -qq` attempted the unrelated Microsoft Ubuntu 24.04 feed and received HTTP 403, then apt reported that repository unsigned. No PHP backup assertion ran. This is a runner package provisioning failure, not an application test failure.

## Correction
Workflow step now requires `/etc/apt/sources.list.d/ubuntu.sources` and runs both apt update and install with `Dir::Etc::sourcelist` explicitly set to that signed official Ubuntu deb822 file and `Dir::Etc::sourceparts=-`. This excludes third-party feeds only for this ephemeral runner step. Package signature verification remains enabled. It still installs `mariadb-client` and explicitly checks `/usr/bin/mariadb-dump`, `/usr/bin/mariadb` and `/usr/bin/gzip` before the unchanged actual backup/restore proof. No test skipped or weakened.

## Scope
CI-only workflow. No DEV, production, proxy, application runtime or database changes. New full 4-job CI required before closing #844 and before accepting #837/#840 commits. Issue #844 tracks the external feed failure.
