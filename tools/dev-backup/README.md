# DEV-only backup client and persistent private mount (#755 / #752)

The existing DEV application image is extended, not rebuilt from an unverified historical Compose configuration. No PHP/FPM settings, entrypoint, working directory, application code, database or ingress changes. The signed Debian package install is additive, not a general base-image security upgrade. Never use this DEV-specific image or snippet for production.

## Prepared image and operator deployment

On 2026-12-08 the active DEV container used local `rmarchiv_dev:latest` (image ID sha256:17a696316e2f16c67eb66a52145db9134264e1b11e81bb24ffd6373dd14e44ed), Debian 12, www-data 33:33. The actual live Compose labels identify project `rmarchiv_dev`, service `php`, config `/data/compose/16/v1/docker-compose.yml`, working directory `/data/compose/16/v1`. Neither this file nor its expected host-volume equivalent was accessible through the host tool. The historical deployment file is not proof of active configuration and must not be used to replace the stack. No Portainer API/volume access workaround, no direct container replacement.

A separate local image `rmarchiv_dev_backup:step-a` has already been built from the exact active base (image ID sha256:55d90b30697884c05f8716c66873b7b37970fa1146b2c6791d554d1f582e7998 at build time). The running service is unchanged. Before deploy, verify the existing base and prepared image IDs on the same Docker endpoint. If the base changed, review before rebuilding. To reproduce using the verified base:

```sh
docker build --build-arg BASE_IMAGE=rmarchiv_dev:latest -t rmarchiv_dev_backup:step-a /home/docker/rmarchiv/dev/web/tools/dev-backup
```

As the operator on the DEV Docker host only, first check that the new dedicated directory does not already exist. The parent .backups is root-owned 0700. If absent, create the child:

```sh
sudo install -d -o 33 -g 33 -m 0700 /home/docker/rmarchiv/dev/.backups/db-artisan
stat -c '%u:%g %a %F' /home/docker/rmarchiv/dev/.backups/db-artisan
```

Expected 33:33 700 directory. If already present, verify canonical path, ownership, permissions and contents without changing them. Do not recursively chown, copy or delete existing data. The bind mount target is outside /var/www and is not mounted into nginx.

Before deploy, record `docker inspect --format '{{.Id}}' rmarchiv_db_dev rmarchiv_nginx_dev` for the post-deploy comparison. In Portainer, open only the `rmarchiv_dev` stack. Preserve the existing Stack definition securely in Portainer for rollback (never paste it into chat, Git or public documentation). Merge only the `php` service changes from [compose.dev.override.yml](compose.dev.override.yml) into the existing definition. Do not replace the entire service or volumes list. Replace its image value, remove only its existing build key if present, set pull_policy never and append the single environment variable and bind mount. Keep all existing settings, networks, mounts, labels, secrets, DB and nginx service definitions exactly intact. Disable image repull. Do not use a redeploy operation that recreates or changes nginx/DB/proxy. If the Portainer deployment cannot preserve the other containers, stop and coordinate the safe php-only deployment with Marcel. If the Compose version does not support the long bind syntax or never-pull policy, do not silently fall back.

## Required post-deployment checks (no database writes)

```sh
docker exec -u 33:33 rmarchiv_web_dev /usr/bin/mariadb-dump --version
docker exec -u 33:33 rmarchiv_web_dev stat -c '%u:%g %a %F' /var/lib/rmarchiv/db-backups
docker exec -u 33:33 rmarchiv_web_dev php artisan config:show database_backup
docker inspect --format '{{range .Mounts}}{{println .Source .Destination .Type .RW}}{{end}}' rmarchiv_web_dev
docker inspect --format '{{range .Mounts}}{{println .Destination}}{{end}}' rmarchiv_nginx_dev
curl -sS -o /dev/null -w '%{http_code}\n' https://dev.rmarchiv.de/games
```

Require MariaDB dump client, 33:33 700, configured directory exactly /var/lib/rmarchiv/db-backups, correct RW bind source/target, no backup mount in nginx and HTTP 200. If config cache has a different path, do not run db:backup until corrected and reverified. Check that the existing DB and nginx identities did not change. No credentials in output.

For a real DEV HTTP denial probe, create an empty synthetic file as www-data with a fresh exclusive name:

```sh
docker exec -u 33:33 rmarchiv_web_dev mktemp /var/lib/rmarchiv/db-backups/rmarchiv-step-a-probe.XXXXXXXX.txt
```

Use the returned filename only. Check it exists on the host under the dedicated bind source and is 0600. Request both `https://dev.rmarchiv.de/var/lib/rmarchiv/db-backups/<filename>` and `https://dev.rmarchiv.de/db-backups/<filename>` with curl (GET, discard body, print status only). Require 403 or 404; 200/redirect/500 is not an accepted denial. Remove only that exact synthetic file using docker exec as 33:33, and verify absence on host. No SQL dumps or existing files used. If any check fails, roll back only the php image/mount/environment changes using the prior Portainer configuration and keep the private directory intact. No proxy edits. This is a runtime prerequisite, not a completed backup/restore or R1 proof. Do not run db:backup on the still-mixed-engine DEV database during step (a).

## Tests

CI tests the Compose fragment, builds the extension on an official PHP 8.4 Bookworm test base, executes the client, checks the private bind owner/mode, persistence across separate disposable containers and unrelated UID refusal, and checks real HTTP requests against a synthetic document root with the same UID as the backup owner. Existing actual isolated Artisan dump/restore fixture now uses the exact default backup directory instead of overriding config; artifact hash, mode, verification, restore and cleanup assertions remain. The isolated HTTP test is not a substitute for the live Portainer/nginx acceptance described above.

## Operator decision after actual rollout (2026-12-08)

Marcel accepts the Portainer recreation of all three DEV containers at 23:47:48 Europe/Berlin and the changed MariaDB image 10731763b027 (MariaDB 13.0.2). No rollback or restart requested. For the next separately authorized DEV deployment, Marcel should review and pin the approved MariaDB image by immutable registry digest rather than a floating tag. The currently observed digest is `mariadb@sha256:f4054da26e3a9dd6c8b5cc97363e544408b15c0fb369d7359c25dc04826eb6e1`. Record the reviewed digest and verify the DB/container identity, backup and restore plan before any future change. This is a recommendation only; no pin or stack edit performed by the agent.
