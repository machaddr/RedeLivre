#!/usr/bin/env bash
# Compatibility for operators who bookmarked the original install command.
set -euo pipefail
exec bash "$(dirname "$0")/setup.sh" "$@"
