// Synchronise les issues GitHub du repo vers une base Notion.
// Epics détectés par : label "epic", sub-issues GitHub, ou "Epic: #12" / "Parent: #12" dans la description.
// Aucune dépendance : Node 18+ (fetch natif) ; process importé pour ESLint (no-undef).
import process from "node:process";

// ─── Configuration (adapte les noms à ta base Notion) ─────────────────────────
const CONFIG = {
  epicLabels: ["epic"],                       // labels qui marquent un epic
  inProgressLabels: ["en cours", "in progress", "wip"],
  assignedMeansInProgress: true,              // issue ouverte + assignée => "En cours"
  archiveMissing: true,                       // archive dans Notion les issues supprimées sur GitHub
  statuses: { todo: "À faire", inProgress: "En cours", done: "Terminé", abandoned: "Abandonné" },
  types: { epic: "Epic", ticket: "Ticket" },
  props: {
    number: "Numéro",
    status: "Statut",
    type: "Type",
    epic: "Epic",
    progress: "Avancement",
    labels: "Labels",
    assignees: "Assignés",
    url: "Lien GitHub",
    updated: "Mis à jour",
  },
};

// ─── Environnement ────────────────────────────────────────────────────────────
const { NOTION_TOKEN, NOTION_DATABASE_ID, GITHUB_TOKEN, GITHUB_REPOSITORY } = process.env;
for (const [k, v] of Object.entries({ NOTION_TOKEN, NOTION_DATABASE_ID, GITHUB_TOKEN, GITHUB_REPOSITORY })) {
  if (!v) { console.error(`❌ Variable manquante : ${k}`); process.exit(1); }
}
const P = CONFIG.props, S = CONFIG.statuses, T = CONFIG.types;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const bareId = (id) => id.replace(/-/g, "");

// Accepte un ID brut ou un lien Notion complet
function normalizeId(raw) {
  const path = raw.trim().split("?")[0].split("#")[0];
  const id = path.replace(/-/g, "").slice(-32);
  if (!/^[0-9a-f]{32}$/i.test(id)) throw new Error(`NOTION_DATABASE_ID invalide : "${raw}"`);
  return id;
}

// ─── Clients API ──────────────────────────────────────────────────────────────
let lastNotionCall = 0;
async function notion(method, path, body) {
  for (let attempt = 0; attempt < 5; attempt++) {
    const wait = lastNotionCall + 350 - Date.now();   // ~3 requêtes/s max
    if (wait > 0) await sleep(wait);
    lastNotionCall = Date.now();
    const res = await fetch(`https://api.notion.com/v1${path}`, {
      method,
      headers: {
        Authorization: `Bearer ${NOTION_TOKEN}`,
        "Notion-Version": "2022-06-28",
        "Content-Type": "application/json",
      },
      body: body ? JSON.stringify(body) : undefined,
    });
    if (res.status === 429 || res.status >= 500) {
      await sleep((Number(res.headers.get("retry-after")) || 2 ** attempt) * 1000);
      continue;
    }
    const data = await res.json();
    if (!res.ok) {
      const hint = res.status === 404
        ? " (as-tu bien ajouté l'intégration à la page via ••• → Connexions ?)" : "";
      throw new Error(`Notion ${method} ${path} → ${res.status} : ${data.message}${hint}`);
    }
    return data;
  }
  throw new Error(`Notion ${method} ${path} : trop de tentatives`);
}

async function gh(path) {
  const res = await fetch(`https://api.github.com${path}`, {
    headers: {
      Authorization: `Bearer ${GITHUB_TOKEN}`,
      Accept: "application/vnd.github+json",
      "X-GitHub-Api-Version": "2022-11-28",
    },
  });
  if (!res.ok) {
    const err = new Error(`GitHub ${path} → ${res.status}`);
    err.status = res.status;
    throw err;
  }
  return res.json();
}

async function ghAll(path) {
  const out = [];
  for (let page = 1; ; page++) {
    const sep = path.includes("?") ? "&" : "?";
    const batch = await gh(`${path}${sep}per_page=100&page=${page}`);
    out.push(...batch);
    if (batch.length < 100) return out;
  }
}

// ─── Schéma Notion : crée les colonnes manquantes ────────────────────────────
async function ensureSchema(dbId) {
  const db = await notion("GET", `/databases/${dbId}`);
  const titleProp = Object.entries(db.properties).find(([, p]) => p.type === "title")[0];
  const colors = { [S.todo]: "gray", [S.inProgress]: "blue", [S.done]: "green", [S.abandoned]: "red" };
  const wanted = {
    [P.number]: { number: { format: "number" } },
    [P.status]: { select: { options: Object.values(S).map((name) => ({ name, color: colors[name] })) } },
    [P.type]: { select: { options: [{ name: T.epic, color: "purple" }, { name: T.ticket, color: "default" }] } },
    [P.epic]: { relation: { database_id: db.id, single_property: {} } },
    [P.progress]: { number: { format: "percent" } },
    [P.labels]: { multi_select: {} },
    [P.assignees]: { multi_select: {} },
    [P.url]: { url: {} },
    [P.updated]: { date: {} },
  };
  const missing = {};
  for (const [name, def] of Object.entries(wanted)) {
    const type = Object.keys(def)[0];
    const existing = db.properties[name];
    if (!existing) missing[name] = def;
    else if (existing.type !== type) {
      throw new Error(`La colonne "${name}" existe mais est de type "${existing.type}" au lieu de "${type}". Renomme-la ou supprime-la.`);
    }
  }
  if (Object.keys(missing).length) {
    await notion("PATCH", `/databases/${dbId}`, { properties: missing });
    console.log(`🧱 Colonnes créées : ${Object.keys(missing).join(", ")}`);
  }
  return { titleProp, dbId: db.id };
}

async function loadPages(dbId) {
  const map = new Map();
  let cursor;
  do {
    const r = await notion("POST", `/databases/${dbId}/query`, { page_size: 100, start_cursor: cursor });
    for (const p of r.results) {
      const n = p.properties[P.number]?.number;
      if (n != null) map.set(n, p);
    }
    cursor = r.has_more ? r.next_cursor : undefined;
  } while (cursor);
  return map;
}

// ─── Logique GitHub ───────────────────────────────────────────────────────────
const labelNames = (issue) =>
  [...new Set(issue.labels
    .map((l) => (typeof l === "string" ? l : l.name))
    .map((n) => n.replace(/,/g, " ").replace(/\s+/g, " ").trim().slice(0, 100))
    .filter(Boolean))];

function statusOf(issue) {
  if (issue.state === "closed") {
    return ["not_planned", "duplicate"].includes(issue.state_reason) ? S.abandoned : S.done;
  }
  const labels = labelNames(issue).map((l) => l.toLowerCase());
  if (labels.some((l) => CONFIG.inProgressLabels.includes(l))) return S.inProgress;
  if (CONFIG.assignedMeansInProgress && issue.assignees?.length) return S.inProgress;
  return S.todo;
}

async function buildParentMap(issues, byNumber, repo) {
  const parentOf = new Map();
  // 1. Sub-issues natives GitHub
  for (const issue of issues) {
    if (!(issue.sub_issues_summary?.total > 0)) continue;
    try {
      const subs = await ghAll(`/repos/${repo}/issues/${issue.number}/sub_issues`);
      for (const s of subs) if (byNumber.has(s.number)) parentOf.set(s.number, issue.number);
    } catch (e) {
      console.warn(`⚠️ Sub-issues de #${issue.number} illisibles (${e.message})`);
    }
  }
  // 2. Repli : "Epic: #12" ou "Parent: #12" dans la description
  const re = /(?:epic|parent)\s*:?\s*#(\d+)/i;
  for (const issue of issues) {
    if (parentOf.has(issue.number)) continue;
    const m = (issue.body || "").match(re);
    const target = m && Number(m[1]);
    if (target && target !== issue.number && byNumber.has(target)) parentOf.set(issue.number, target);
  }
  return parentOf;
}

// ─── Programme principal ─────────────────────────────────────────────────────
async function main() {
  const repo = GITHUB_REPOSITORY;
  const { titleProp, dbId } = await ensureSchema(normalizeId(NOTION_DATABASE_ID));

  const issues = (await ghAll(`/repos/${repo}/issues?state=all`)).filter((i) => !i.pull_request);
  const byNumber = new Map(issues.map((i) => [i.number, i]));
  const parentOf = await buildParentMap(issues, byNumber, repo);
  const childrenOf = new Map();
  for (const [child, parent] of parentOf) {
    if (!childrenOf.has(parent)) childrenOf.set(parent, []);
    childrenOf.get(parent).push(byNumber.get(child));
  }
  console.log(`📥 ${issues.length} issues GitHub, ${parentOf.size} rattachées à un epic`);

  const pages = await loadPages(dbId);
  const pageIdOf = new Map();
  const stats = { created: 0, updated: 0, unchanged: 0, linked: 0, archived: 0 };

  // Passe 1 : créer / mettre à jour les fiches
  for (const issue of issues) {
    const children = childrenOf.get(issue.number) || [];
    const summary = issue.sub_issues_summary;
    const isEpic =
      labelNames(issue).some((l) => CONFIG.epicLabels.includes(l.toLowerCase())) ||
      summary?.total > 0 || children.length > 0;

    let progress = null;
    if (isEpic) {
      if (summary?.total > 0) progress = summary.percent_completed / 100;
      else {
        // Les tickets abandonnés (not planned / duplicate) ne comptent pas dans l'avancement
        const active = children.filter((c) => statusOf(c) !== S.abandoned);
        if (active.length) progress = active.filter((c) => c.state === "closed").length / active.length;
      }
    }
    if (progress != null) progress = Math.round(progress * 100) / 100;
    const type = isEpic ? T.epic : T.ticket;

    const properties = {
      [titleProp]: { title: [{ text: { content: issue.title.slice(0, 2000) } }] },
      [P.number]: { number: issue.number },
      [P.status]: { select: { name: statusOf(issue) } },
      [P.type]: { select: { name: type } },
      [P.progress]: { number: progress },
      [P.labels]: { multi_select: labelNames(issue).map((name) => ({ name })) },
      [P.assignees]: { multi_select: (issue.assignees || []).map((a) => ({ name: a.login })) },
      [P.url]: { url: issue.html_url },
      [P.updated]: { date: { start: issue.updated_at } },
    };

    const existing = pages.get(issue.number);
    if (!existing) {
      const created = await notion("POST", "/pages", { parent: { database_id: dbId }, properties });
      pages.set(issue.number, created);
      pageIdOf.set(issue.number, created.id);
      stats.created++;
      continue;
    }
    pageIdOf.set(issue.number, existing.id);
    const ep = existing.properties;
    const sameDate = ep[P.updated]?.date?.start &&
      new Date(ep[P.updated].date.start).getTime() === new Date(issue.updated_at).getTime();
    const unchanged = sameDate && ep[P.progress]?.number === progress && ep[P.type]?.select?.name === type;
    if (unchanged) { stats.unchanged++; continue; }
    await notion("PATCH", `/pages/${existing.id}`, { properties });
    stats.updated++;
  }

  // Passe 2 : relier chaque ticket à son epic
  for (const issue of issues) {
    const page = pages.get(issue.number);
    const current = (page.properties?.[P.epic]?.relation || []).map((r) => bareId(r.id)).sort().join(",");
    const parentNum = parentOf.get(issue.number);
    const desired = parentNum ? bareId(pageIdOf.get(parentNum)) : "";
    if (current === desired) continue;
    await notion("PATCH", `/pages/${page.id}`, {
      properties: { [P.epic]: { relation: desired ? [{ id: pageIdOf.get(parentNum) }] : [] } },
    });
    stats.linked++;
  }

  // Passe 3 : archiver les fiches dont l'issue n'existe plus
  if (CONFIG.archiveMissing) {
    for (const [num, page] of pages) {
      if (byNumber.has(num)) continue;
      await notion("PATCH", `/pages/${page.id}`, { archived: true });
      stats.archived++;
    }
  }

  console.log(`✅ Terminé : ${stats.created} créées, ${stats.updated} mises à jour, ` +
    `${stats.unchanged} inchangées, ${stats.linked} liens epic, ${stats.archived} archivées`);
}

main().catch((e) => { console.error(`❌ ${e.message}`); process.exit(1); });
