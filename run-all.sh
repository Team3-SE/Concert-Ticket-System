#!/usr/bin/env bash
# Runs the renumbered Performance Test Case Specification (PERF-001 to PERF-007).
# Example: CONCERT_ID=123 ZONE_ID=456 ./run-all.sh --refresh-sessions
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
exec "$SCRIPT_DIR/run-k6.sh" "$@" all
