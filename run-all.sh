#!/usr/bin/env bash
# Runs Performance Test Case Specification V1.15.0 (PERF-001 to PERF-007).
# Example: CONCERT_ID=14 ZONE_ID=40 ./run-all.sh --refresh-sessions
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
exec "$SCRIPT_DIR/run-k6.sh" "$@" all
