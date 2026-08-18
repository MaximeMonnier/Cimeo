---
name: tester-navigateur
description: >
  Lance l'application Cimeo dans un VRAI navigateur et la pilote pour vérifier qu'une modification
  fonctionne à l'écran. À utiliser quand une vérification statique ne suffit pas : hydratation depuis
  l'URL, F5 / bouton retour, état React après navigation Inertia, clic sur un menu, filtre appliqué,
  formulaire soumis, rendu d'un tableau ou d'une carte — bref, tout ce qui ne se prouve pas avec
  `tsc` ni avec une requête serveur. Fournit la recette d'installation (hors dépôt), la connexion,
  l'URL interne, le contournement CORS/CSP du mode dev Vite, et le nettoyage.
allowed-tools: Read, Write, Edit, Bash
---

# Tester dans un navigateur — Cimeo

But : **voir la page**, pas déduire son comportement. `tsc`, `php -l` et une requête serveur
prouvent que le code compile et que le backend répond — ils ne prouvent pas ce que React affiche
après une navigation Inertia.

> Cas réel qui a motivé cette skill : Laravel renvoie `familles[0]=x` dans `page.url` là où le front
> émet `familles[]=x`. Le typecheck passait, le serveur répondait juste, les données en base étaient
> parfaites — et les filtres ne s'appliquaient pas. Plusieurs allers-retours à auditer le code
> d'Inertia pour un bug qu'un navigateur montrait immédiatement.

---

## 1. Pré-vol — l'outil est-il déjà là ?

```bash
docker compose exec -T node sh -lc 'test -d /opt/pw/node_modules/playwright && echo PRESENT || echo ABSENT'
```

**ABSENT** → installer (≈ 2 min, ~115 Mo + dépendances apt) :

```bash
docker compose exec -T node sh -lc 'mkdir -p /opt/pw && cd /opt/pw && npm init -y >/dev/null \
  && npm i playwright && npx playwright install --with-deps chromium'
```

⚠️ **Installer dans `/opt/pw`, JAMAIS dans le projet.** Un `npm i -D playwright` à la racine
modifierait `package.json` / `package-lock.json` : l'outil de test partirait en production et
atterrirait chez les collègues. Vérifier après coup :
`git status --short package.json package-lock.json` doit être **vide**.

⚠️ Survit aux redémarrages du conteneur, **pas** à un `docker compose down` + recréation.
Re-vérifier le pré-vol à chaque session plutôt que supposer.

---

## 2. Les quatre choses qui font échouer un premier essai

| Piège | Symptôme | Recette |
|---|---|---|
| **Mode dev Vite = cross-origin** | Page blanche, `body.innerText` vide, `input` introuvable, erreurs CORS/CSP en console | La page vient de `http://nginx`, les assets de `http://localhost:5173`. Desserrer **dans le navigateur de test uniquement** : `chromium.launch({ args: ['--disable-web-security'] })` + `newContext({ bypassCSP: true })`. **Ne jamais** toucher la config Vite ni le CSP applicatif, ni supprimer `public/hot` — c'est le HMR d'une autre session |
| **URL externe injoignable** | `ECONNREFUSED` sur `localhost:8080` | Depuis le conteneur `node`, l'app est sur **`http://nginx`** (réseau `laravelnet`). `localhost:8080` n'existe que sur l'hôte |
| **La connexion « ne marche pas »** | Après le submit, on est toujours sur `/login` | Le formulaire est **Inertia (XHR)**, pas une navigation : `waitForNavigation` se résout trop tôt. Cliquer puis **attendre** (`waitForLoadState('networkidle')` + `waitForTimeout`) |
| **Toutes les routes sont derrière `auth`** | 302 vers `/login` | Créer un utilisateur de test dédié, **et le supprimer à la fin** (§5) |
| **Graphe sous la ligne de flottaison** | Un axe recharts ne rend **aucun** `<text>` → toute assertion « ne contient pas X » passe **à vide**, en vert | `ResponsiveContainer` mesure 0 tant que le conteneur n'est pas visible. `await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight))` puis attendre, **avant** de lire. Et asserter d'abord que la liste est NON VIDE |

---

## 3. Utilisateur de test

```bash
docker compose exec -T app sh -lc 'php artisan tinker --execute="
App\Models\User::updateOrCreate([\"email\"=>\"pw-test@cimeo.local\"],
  [\"name\"=>\"PW Test\",\"password\"=>bcrypt(\"pw-test-1234\")]);
"'
```

⚠️ Ne pas réutiliser le compte réel de l'utilisateur : le test crée et supprime des données.

---

## 4. Squelette de script

À écrire dans `storage/app/pw/` — **déjà git-ignoré** (`storage/app/.gitignore` contient `*`),
donc ni script ni captures ne polluent le dépôt.

```js
// storage/app/pw/check.mjs   → docker compose exec -T node sh -lc 'node storage/app/pw/check.mjs'
import { chromium } from '/opt/pw/node_modules/playwright/index.mjs';
const BASE = 'http://nginx', SHOT = '/var/www/storage/app/pw';
let ko = 0;
const ok = (label, cond, detail = '') => {
    console.log(`   ${cond ? '✅' : '❌'} ${label}${detail ? '  — ' + detail : ''}`);
    if (!cond) ko++;
};

const b = await chromium.launch({ args: ['--disable-web-security'] });          // cf. §2
const c = await b.newContext({ viewport: { width: 1500, height: 1050 }, bypassCSP: true });
const p = await c.newPage();
p.on('pageerror', (e) => { console.log('  [pageerror]', e.message.slice(0, 160)); ko++; });

// Inertia recharge en XHR : attendre le réseau ET le rendu, pas une navigation.
const settle = async () => { await p.waitForLoadState('networkidle'); await p.waitForTimeout(3000); };
const txt = () => p.locator('body').innerText();

await p.goto(`${BASE}/login`, { waitUntil: 'networkidle' });
await p.fill('input[type=email]', 'pw-test@cimeo.local');
await p.fill('input[type=password]', 'pw-test-1234');
await p.click('button[type=submit]');
await settle();
ok('connexion', !p.url().includes('/login'));

// … le scénario à vérifier …
await p.goto(`${BASE}/?mon=filtre`, { waitUntil: 'networkidle' });
await settle();
ok('filtre restitué', (await txt()).includes('libellé attendu'));
console.log('   URL :', decodeURIComponent(p.url()).replace(BASE, ''));
await p.screenshot({ path: `${SHOT}/1-etat.png` });

console.log(`\n${ko === 0 ? '✅ TOUT PASSE' : '❌ ' + ko + ' ECHEC(S)'}`);
await b.close();
process.exit(ko === 0 ? 0 : 1);
```

**Écrire les assertions APRÈS avoir vu la page.** Une première passe qui affiche
`body.innerText` et la liste des boutons (`getByRole('button')`) évite d'inventer des sélecteurs
qui n'existent pas — et évite surtout de conclure « la fonctionnalité est cassée » alors que c'est
le sélecteur qui l'est.

⚠️ **Regarder les captures**, ne pas se contenter des ✅ : une page blanche passe silencieusement
toutes les assertions « ne contient pas ». Même piège en plus discret sur un graphe : **asserter
d'abord que la liste lue est non vide**, sinon `ticks.filter(t => /_/.test(t)).length === 0` est vrai
parce qu'il n'y a pas de ticks du tout. Constaté le 18/08/2026 — deux passes vertes sur un axe qui
ne rendait rien. Lire le `.png` avec l'outil `Read`.

⚠️ **Les sélecteurs recharts se lisent, ne se devinent pas.** Les ticks d'axe sont
`.recharts-cartesian-axis-tick-value` (et non `.recharts-yAxis text`, qui ne matche rien) ; un
libellé long est découpé en plusieurs `<tspan>`, donc `textContent` les **recolle sans espace**
(« Commercealimentaire ») — comparer en neutralisant les espaces.

⚠️ **Dumper l'URL** après chaque étape (`decodeURIComponent(p.url())`) : c'est là qu'on voit la
réécriture des paramètres par Laravel, invisible partout ailleurs.

---

## 5. Nettoyage — obligatoire

Le dépôt et la base sont **partagés** avec d'autres sessions. Ne rien laisser derrière :

```bash
# données créées par le scénario + utilisateur de test
docker compose exec -T app sh -lc 'php artisan tinker --execute="
DB::table(\"saved_searches\")->where(\"name\",\"like\",\"TEST-PW%\")->delete();
App\Models\User::where(\"email\",\"pw-test@cimeo.local\")->delete();
"'
rm -rf storage/app/pw          # script + captures
```

Puis vérifier : `git status --short` ne doit contenir **aucun** fichier lié au test.

---

## 6. Quand NE PAS utiliser cette skill

- Vérifier un calcul, un filtre SQL, une agrégation → une requête dispatchée dans le noyau HTTP
  (`app(Kernel::class)->handle($request)`) est plus rapide et plus précise.
- Vérifier qu'un type ou une signature tient → `npm run types`, `php -l`.
- ⚠️ **Tester un cookie applicatif depuis un test PHP** : les cookies sont **chiffrés** par
  `EncryptCookies`. En passer un en clair à `Request::create()` mesure sa propre erreur, pas le code
  (constaté : un test de cloisonnement renvoyait 0 à tort). Le chiffrer, ou passer par le navigateur.

---

## Garde-fous

- **Aucune installation dans le projet** — `/opt/pw`, et `package.json` intact.
- **Aucune modification de la config partagée** (Vite, CSP, `public/hot`, conteneurs) pour faire
  passer un test : le contournement vit dans les options du navigateur de test.
- **Toujours nettoyer** utilisateur, données et fichiers.
- Si l'installation a dû être refaite ou adaptée, **mettre à jour cette skill** — c'est son seul but.
