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

# Un morceau par ligne, continuations recollées, coupé aux ;, |, & et retours à la ligne ;
# seuls les morceaux qui commencent par `gh pr merge` sont visés, pas une commande qui le cite.
# Coupé aussi aux $( et aux backticks ; en tête, ôte (, {, !, \ et les mots-clés du shell.
cmd=${cmd//$'\\\n'/ }
morceaux=$(printf '%s\n' "$cmd" | sed -E 's/\$\(|`/\n/g' | tr ';|&' '\n\n\n' \
  | sed -E 's/^[[:space:]({!\\]*//; :m; s/^(if|then|elif|else|do|while|until)[[:space:]]+[[:space:]({!\\]*//; tm' \
  | grep -v '^$')
# gh appelé par son chemin, ou avec -R placé avant merge, reste un merge.
opt_repo='((-R|--repo)[=[:space:]][^[:space:]]+[[:space:]]+)?'
gh_merge="([^[:space:]]*/)?gh[[:space:]]+${opt_repo}pr[[:space:]]+${opt_repo}merge([[:space:]]|\$)"
# Précédé d'une variable (GH_REPO=…) ou d'un lanceur, le merge viserait ce que le hook ne voit pas.
lanceurs='env|command|exec|time|nohup|sudo|timeout|nice|stdbuf|xargs|eval|watch|bash|sh'
prefixe=$(printf '%s\n' "$morceaux" | grep -E \
  -e "^([A-Za-z_][A-Za-z0-9_]*=[^[:space:]]*[[:space:]]+)+$gh_merge" \
  -e "^($lanceurs)[[:space:]].*$gh_merge") \
  && refuse "écris \`gh pr merge\` en tête de commande, sans variable ni lanceur devant : $prefixe"
merges=$(printf '%s\n' "$morceaux" | grep -E "^$gh_merge") || exit 0

# Un cd, un git switch ou un export placé avant changerait la PR visée : le merge part seul.
[ "$(printf '%s\n' "$morceaux" | wc -l)" -eq 1 ] \
  || refuse "lance \`gh pr merge <numéro>\` seul, sans autre commande enchaînée : $cmd"

command -v gh >/dev/null 2>&1 || refuse "gh est absent — merge non contrôlé, donc refusé."

# gh juge la PR de la branche courante depuis le répertoire de la session, pas depuis le hook.
rep=$(printf '%s' "$entree" | jq -r '.cwd // empty')
[ -z "$rep" ] || cd "$rep" || refuse "répertoire de la session introuvable : $rep"

while IFS= read -r seg; do
  mots=$(printf '%s' "$seg" | xargs printf '%s\n' 2>/dev/null) \
    || refuse "commande illisible (guillemets ?) : $seg"
  mapfile -t args < <(printf '%s\n' "$mots")

  # PR visée : premier argument hors option après `merge` ; sans lui, gh prend la PR de la
  # branche courante. Avant `merge`, seul -R compte.
  sel=() repo=() i=0 vu_merge=0
  while [ $i -lt ${#args[@]} ]; do
    a=${args[$i]}
    if [ $vu_merge -eq 0 ]; then
      case "$a" in
        -R|--repo) repo=(-R "${args[$((i + 1))]:-}"); i=$((i + 1)) ;;
        --repo=*) repo=(-R "${a#--repo=}") ;;
        merge) vu_merge=1 ;;
      esac
      i=$((i + 1)); continue
    fi
    case "$a" in
      -R|--repo) repo=(-R "${args[$((i + 1))]:-}"); i=$((i + 1)) ;;
      --repo=*) repo=(-R "${a#--repo=}") ;;
      -b|--body|-F|--body-file|-t|--subject|-A|--author-email|--match-head-commit) i=$((i + 1)) ;;
      -*) ;;
      *) [ ${#sel[@]} -gt 0 ] || sel=("$a") ;;
    esac
    i=$((i + 1))
  done
  nom=${sel[0]:-de la branche courante}

  # Un hook tué par le timeout de settings.json ne bloquerait rien : gh est borné avant.
  base=$(timeout 20 gh pr view "${sel[@]}" "${repo[@]}" --json baseRefName --jq .baseRefName 2>&1) \
    || refuse "gh pr view $nom a échoué ou dépassé 20 s : $base"
  [ "$base" = preprod ] \
    || refuse "la PR $nom vise « $base », pas preprod. Seul preprod se merge depuis Claude Code."

  # gh pr checks sort en erreur dès qu'un check échoue ou attend : on juge le JSON, pas le code.
  checks=$(timeout 20 gh pr checks "${sel[@]}" "${repo[@]}" --json name,bucket 2>&1)
  [ $? -ne 124 ] || refuse "gh pr checks $nom a dépassé 20 s."
  rouges=$(printf '%s' "$checks" \
    | jq -r '.[] | select(.bucket != "pass" and .bucket != "skipping") | "\(.name) (\(.bucket))"' 2>/dev/null) \
    || refuse "checks de la PR $nom illisibles, donc pas de CI verte : $checks"
  [ "$(printf '%s' "$checks" | jq length)" -gt 0 ] || refuse "la PR $nom n'a aucun check : pas de CI verte."
  [ -z "$rouges" ] || refuse "la PR $nom a des checks ni verts ni skipping : ${rouges//$'\n'/, }."
done <<< "$merges"

exit 0
