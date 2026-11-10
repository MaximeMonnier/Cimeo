# Invariants de revue

<!--
Règles de revue propres à Cimeo, hors CLAUDE.md. L'agent kickster:revue lit ce fichier après
CLAUDE.md ; un invariant violé par le diff est 🔴 et rend « NE PAS POUSSER ».
Une puce par invariant, avec son origine et la commande qui le vérifie.
-->

## Correction
- Un `LIKE` construit depuis une saisie l'échappe par `addcslashes($x, '\\%_')`, comme dans
  `app/Repository/*` (ancien agent `revue` local). Vérifier :
  `git diff origin/preprod...HEAD -U0 -- app | grep -E '^\+[^+]' | grep -i -E '\blike\b' | grep -v addcslashes`,
  puis chaque ligne sortie : constante, ou variable échappée par `addcslashes` dans la même fonction.
- Une prop Inertia lue par une page, ou nommée dans `only`, est fournie par l'`Inertia::render`
  du contrôleur (ancien agent `revue` local). Vérifier :
  `git diff origin/preprod...HEAD -U0 -- resources/js/pages | grep -n -o -E 'only: \[[^]]*\]'`,
  puis chaque nom par `git grep -n` dans `app/Http/Controllers`.
- Une clé de cache passe par `App\Support\CacheKeys`, jamais en texte, et une clé lue est écrite
  sous le même nom, par un `remember` ou une commande `*:warm` (ancien agent `revue` local).
  Vérifier, sortie vide : `git diff origin/preprod...HEAD -U0 -- app | grep -E '^\+[^+]' | grep -E "Cache::[a-zA-Z]+\(['\"]"`,
  puis chaque `CacheKeys::<NOM>` du diff par `git grep -n -F 'CacheKeys::<NOM>' -- app`.

## Duplication

## Sécurité

## Performance

## Bonnes pratiques
- Un diff qui touche `docker-compose.prod.yml`, `deploy.sh` ou `.github/workflows/` se déroule
  cas par cas : PR vers preprod, merge dans main (`deploy.yml` puis `deploy.sh`), services `app`,
  `scheduler` et `queue` (ancre `&worker-env`) (ancien agent `revue-plan` local). Vérifier :
  `git diff --name-only origin/preprod...HEAD -- docker-compose.prod.yml deploy.sh .github/workflows`.
