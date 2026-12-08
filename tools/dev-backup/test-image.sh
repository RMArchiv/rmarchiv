#!/usr/bin/env bash
# Disposable GitHub Actions only. No DEV mount, DB, or production container.
set -euo pipefail
test "${GITHUB_ACTIONS:-}" = true
test "${RMARCHIV_TEST_ISOLATED:-}" = 1
test -n "${RUNNER_TEMP:-}"
docker compose -f tools/dev-backup/compose.dev.override.yml config --format json | jq -e '
  (.services | keys) == ["php"] and
  .services.php.image == "rmarchiv_dev_backup:step-a" and
  .services.php.pull_policy == "never" and
  .services.php.environment.RMARCHIV_DB_BACKUP_DIRECTORY == "/var/lib/rmarchiv/db-backups" and
  (.services.php.volumes | length) == 1 and
  .services.php.volumes[0].type == "bind" and
  .services.php.volumes[0].source == "/home/docker/rmarchiv/dev/.backups/db-artisan" and
  .services.php.volumes[0].target == "/var/lib/rmarchiv/db-backups" and
  .services.php.volumes[0].bind.create_host_path != true
' >/dev/null
# Compose may omit an explicit false from its normalized JSON.
grep -Fxq '          create_host_path: false' tools/dev-backup/compose.dev.override.yml
dir=$(mktemp -d "$RUNNER_TEMP/rm-backup-mount.XXXXXXXX")
name=rmarchiv-backup-mount-ci
image=rmarchiv-dev-backup-ci
cleanup() {
  docker rm -f "$name" >/dev/null 2>&1 || true
  sudo rm -f "$dir/private/probe.txt" "$dir/public/probe.txt" "$dir/http-body"
  sudo rmdir "$dir/private" "$dir/public" "$dir"
}
trap cleanup EXIT
mkdir "$dir/public"
chmod 0755 "$dir" "$dir/public"
sudo install -d -m 0700 -o 33 -g 33 "$dir/private"
printf 'public-control\n' > "$dir/public/probe.txt"
chmod 0644 "$dir/public/probe.txt"
docker build --build-arg BASE_IMAGE=php:8.4-fpm-bookworm -t "$image" tools/dev-backup
mount="type=bind,src=$dir/private,dst=/var/lib/rmarchiv/db-backups"
docker run --rm --network none --user 33:33 --mount "$mount" "$image" /usr/bin/mariadb-dump --version
docker run --rm --network none --user 33:33 --mount "$mount" "$image" php -r '
$p="/var/lib/rmarchiv/db-backups";
if (realpath($p)!==$p || fileowner($p)!==33 || filegroup($p)!==33 || (fileperms($p)&0777)!==0700 || posix_geteuid()!==33) exit(1);
umask(0077);
if (file_put_contents("$p/probe.txt","synthetic-private-backup-marker")!==31 || (fileperms("$p/probe.txt")&0777)!==0600) exit(1);
'
docker run --rm --network none --user 33:33 --mount "$mount" "$image" php -r '
if (file_get_contents("/var/lib/rmarchiv/db-backups/probe.txt")!=="synthetic-private-backup-marker") exit(1);
'
docker run --rm --network none --user 65534:65534 --mount "$mount" "$image" php -r '
if (is_readable("/var/lib/rmarchiv/db-backups/probe.txt")) exit(1);
'
# Same UID as the backup owner: HTTP must fail because of the document-root
# boundary, not because a different OS user lacks read permission.
docker run -d --name "$name" --user 33:33 --mount "$mount" \
  --mount "type=bind,src=$dir/public,dst=/var/www/public,readonly" \
  -p 127.0.0.1::8077 "$image" php -S 0.0.0.0:8077 -t /var/www/public
port=$(docker port "$name" 8077/tcp)
[[ "$port" =~ ^127\.0\.0\.1:[0-9]+$ ]]
url="http://$port"
for attempt in $(seq 1 20); do
  if curl -fsS --noproxy '*' "$url/probe.txt" -o "$dir/http-body"; then break; fi
  sleep 1
done
test "$(cat "$dir/http-body")" = public-control
for path in /var/lib/rmarchiv/db-backups/probe.txt /db-backups/probe.txt /../../var/lib/rmarchiv/db-backups/probe.txt /%2e%2e/%2e%2e/var/lib/rmarchiv/db-backups/probe.txt; do
  code=$(curl -sS --noproxy '*' --path-as-is -o "$dir/http-body" -w '%{http_code}' "$url$path")
  case "$code" in 400|403|404) ;; *) exit 1 ;; esac
  if grep -Fq 'synthetic-private-backup-marker' "$dir/http-body"; then exit 1; fi
done
echo 'DEV backup image client, private mount owner/mode, persistence, outsider refusal and isolated HTTP boundary PASS.'
