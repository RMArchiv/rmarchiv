#!/usr/bin/env bash
set -euo pipefail

# The PHPUnit bootstrap enforces the isolated checkout/DB guard.
cd "$(dirname "$0")/.."
exec php vendor/bin/phpunit --filter 'Tests\\SmokeTest|Tests\\ExampleTest' "$@"
