#!/usr/bin/env bash
# PreToolUse Bash : refuse `gh pr merge` si la base de la PR n'est pas preprod, ou si un check
# n'est ni vert ni `skipping`. Tient lieu de protection de branche (HTTP 403 sur ce dépôt).
# Dans le doute (outil absent, appel gh en échec, commande illisible), le hook refuse : sortie en 2.
set -uo pipefail

refuse() { echo "✗ garde-merge : $1" >&2; exit 2; }

command -v jq >/dev/null 2>&1 || refuse "jq est absent — merge non contrôlé, donc refusé."

entree=$(cat)
cmd=$(printf '%s' "$entree" | jq -r '.tool_input.command // empty') || refuse "entrée du hook illisible."
[ -n "$cmd" ] || exit 0

# Un morceau par ligne, coupé aux ;, |, & et retours à la ligne ; seuls les morceaux qui
# commencent par `gh pr merge` sont visés, pas une commande qui ne fait que le citer.
morceaux=$(printf '%s\n' "$cmd" | tr ';|&' '\n\n\n' | sed -E 's/^[[:space:]({]*//')
gh_merge='gh[[:space:]]+pr[[:space:]]+merge([[:space:]]|$)'
# Précédé d'une variable (GH_REPO=…) ou d'un lanceur, le merge viserait ce que le hook ne voit pas.
prefixe=$(printf '%s\n' "$morceaux" \
  | grep -E "^([A-Za-z_][A-Za-z0-9_]*=[^[:space:]]*[[:space:]]+|(env|command|exec|time|nohup|sudo)[[:space:]]+)+$gh_merge") \
  && refuse "écris \`gh pr merge\` en tête de commande, sans variable ni lanceur devant : $prefixe"
merges=$(printf '%s\n' "$morceaux" | grep -E "^$gh_merge") || exit 0

command -v gh >/dev/null 2>&1 || refuse "gh est absent — merge non contrôlé, donc refusé."

# gh juge la PR de la branche courante depuis le répertoire de la session, pas depuis le hook.
rep=$(printf '%s' "$entree" | jq -r '.cwd // empty')
[ -z "$rep" ] || cd "$rep" || refuse "répertoire de la session introuvable : $rep"
cd_avant=$(printf '%s\n' "$morceaux" | grep -cE '^(cd|pushd)([[:space:]]|$)')

while IFS= read -r seg; do
  mots=$(printf '%s' "$seg" | xargs printf '%s\n' 2>/dev/null) \
    || refuse "commande illisible (guillemets ?) : $seg"
  mapfile -t args < <(printf '%s\n' "$mots" | tail -n +4)

  # PR visée : premier argument hors option ; sans lui, gh prend la PR de la branche courante.
  sel=() repo=() i=0
  while [ $i -lt ${#args[@]} ]; do
    a=${args[$i]}
    case "$a" in
      -R|--repo) repo=(-R "${args[$((i + 1))]:-}"); i=$((i + 1)) ;;
      --repo=*) repo=(-R "${a#--repo=}") ;;
      -b|--body|-F|--body-file|-t|--subject|-A|--author-email|--match-head-commit) i=$((i + 1)) ;;
      -*) ;;
      *) [ ${#sel[@]} -gt 0 ] || sel=("$a") ;;
    esac
    i=$((i + 1))
  done
  [ ${#sel[@]} -gt 0 ] || [ "$cd_avant" -eq 0 ] \
    || refuse "après un cd, nomme la PR : \`gh pr merge <numéro>\`."
  nom=${sel[0]:-de la branche courante}

  base=$(gh pr view "${sel[@]}" "${repo[@]}" --json baseRefName --jq .baseRefName 2>&1) \
    || refuse "gh pr view $nom a échoué : $base"
  [ "$base" = preprod ] \
    || refuse "la PR $nom vise « $base », pas preprod. Seul preprod se merge depuis Claude Code."

  # gh pr checks sort en erreur dès qu'un check échoue ou attend : on juge le JSON, pas le code.
  checks=$(gh pr checks "${sel[@]}" "${repo[@]}" --json name,bucket 2>&1)
  rouges=$(printf '%s' "$checks" \
    | jq -r '.[] | select(.bucket != "pass" and .bucket != "skipping") | "\(.name) (\(.bucket))"' 2>/dev/null) \
    || refuse "checks de la PR $nom illisibles, donc pas de CI verte : $checks"
  [ "$(printf '%s' "$checks" | jq length)" -gt 0 ] || refuse "la PR $nom n'a aucun check : pas de CI verte."
  [ -z "$rouges" ] || refuse "la PR $nom a des checks ni verts ni skipping : ${rouges//$'\n'/, }."
done <<< "$merges"

exit 0
