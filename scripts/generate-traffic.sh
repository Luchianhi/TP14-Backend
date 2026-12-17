#!/usr/bin/env bash
# LAB14 - Génère du trafic (normal + erreurs) sur les 3 API (Git Bash / WSL / Linux / macOS)
# Usage : ./scripts/generate-traffic.sh [iterations] [error_every]
ITERATIONS=${1:-200}
ERROR_EVERY=${2:-10}
BASES=("http://localhost:8080" "http://localhost:3001" "http://localhost:8000")
ROUTES=("/api/hello" "/api/products" "/api/report" "/api/users" "/api/slow")

for ((i = 1; i <= ITERATIONS; i++)); do
  for base in "${BASES[@]}"; do
    route=${ROUTES[$((RANDOM % ${#ROUTES[@]}))]}
    if (( ERROR_EVERY > 0 && i % ERROR_EVERY == 0 )); then route="/api/error"; fi
    code=$(curl -s -o /dev/null -w "%{http_code}" "$base$route")
    printf "[%4d] %-24s %-14s -> %s\n" "$i" "$base" "$route" "$code"
  done
done
