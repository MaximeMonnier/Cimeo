#!/usr/bin/env bash
# PostToolUse Edit|Write : lint du seul fichier touché, en mode vérification, dans son conteneur.
# Un outil absent n'est pas sauté : le hook sort en 2 et le nomme.
set -uo pipefail

command -v jq >/dev/null 2>&1 || { echo "✗ lint-fichier : jq est absent — aucun contrôle n'a tourné." >&2; exit 2; }

file=$(jq -r '.tool_input.file_path // empty') || exit 0
[ -n "$file" ] || exit 0

root="${CLAUDE_PROJECT_DIR:-$PWD}"
case "$file" in
  /*) abs="$file" ;;
  *)  abs="$root/$file" ;;
esac
[ -f "$abs" ] || exit 0
case "$abs" in
  "$root"/*) rel="${abs#"$root"/}" ;;
  *) exit 0 ;;
esac

# Service docker compose et binaire, relatif à /var/www (montage de ./).
case "$rel" in
  vendor/*|node_modules/*|resources/js/ziggy.js) exit 0 ;;
  *.php)        service=app;  outil=(vendor/bin/pint --test) ;;
  *.ts|*.tsx)   service=node; outil=(node_modules/.bin/eslint) ;;
  *) exit 0 ;;
esac

command -v docker >/dev/null 2>&1 \
  || { echo "✗ lint-fichier : docker est absent — $rel n'a PAS été contrôlé." >&2; exit 2; }

cd "$root" || exit 2
docker compose exec -T "$service" test -x "${outil[0]}" >/dev/null 2>&1 \
  || { echo "✗ lint-fichier : ${outil[0]} introuvable dans le conteneur '$service' (arrêté ?) — $rel n'a PAS été contrôlé. Lancer : docker compose up -d" >&2; exit 2; }

avant=$(cksum < "$abs")
out=$(docker compose exec -T "$service" "${outil[@]}" "$rel" 2>&1)
rc=$?

if [ "$avant" != "$(cksum < "$abs")" ]; then
  reecrit="$rel vient d'être RÉÉCRIT sur disque : relis-le avant toute nouvelle édition."
else
  reecrit=""
fi

if [ $rc -ne 0 ]; then
  printf '✗ lint-fichier : %s en écart (%s, code %s). Les écarts peuvent être antérieurs à ta modification : ne corrige que ce que tu as touché.\n%s\n%s\n' \
    "$rel" "${outil[*]}" "$rc" "$out" "$reecrit" >&2
  exit 2
fi

[ -n "$reecrit" ] || exit 0
jq -n --arg m "$reecrit" '{hookSpecificOutput:{hookEventName:"PostToolUse",additionalContext:$m}}'
exit 0
