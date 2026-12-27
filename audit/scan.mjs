/**
 * Lance les deux analyses SonarQube (Avant puis Apres) avec la meme configuration,
 * exporte les resultats et remplit le tableau du rapport Word.
 *
 * Utilisation (PowerShell), depuis le dossier audit :
 *   npm install
 *   $env:SONAR_TOKEN = "votre_jeton_utilisateur"
 *   npm run scan
 *
 * Variables : SONAR_TOKEN (obligatoire), SONAR_HOST_URL (http://localhost:9000 par defaut),
 *             RAPPORT (chemin du .docx a remplir, facultatif)
 */
import { spawnSync, execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { createInterface } from 'node:readline/promises';
import { fileURLToPath } from 'node:url';
import JSZip from 'jszip';

const AUDIT = dirname(fileURLToPath(import.meta.url));
const REPO = resolve(AUDIT, '..');
const OUT = join(AUDIT, 'resultats');
const HOST = (process.env.SONAR_HOST_URL || 'http://localhost:9000').replace(/\/+$/, '');
const TOKEN = process.env.SONAR_TOKEN;
const KEY = 'phpmyadmin-2001-audit';
const METRICS = {
  ncloc: 'Lignes de code', bugs: 'Bugs', vulnerabilities: 'Vulnérabilités',
  security_hotspots: 'Security Hotspots', code_smells: 'Code Smells', violations: 'Total des issues',
  blocker_violations: 'Issues Blocker', critical_violations: 'Issues Critical',
  duplicated_lines_density: 'Lignes dupliquées (%)', duplicated_blocks: 'Blocs dupliqués',
  cognitive_complexity: 'Complexité cognitive', sqale_index: 'Dette technique (min)',
  reliability_rating: 'Note Fiabilité', security_rating: 'Note Sécurité', sqale_rating: 'Note Maintenabilité'
};

const stop = (message) => { console.error('\nARRET : ' + message); process.exit(1); };
const git = (...args) => execFileSync('git', ['-C', REPO, ...args], { encoding: 'utf8' }).trim();
const wait = (ms) => new Promise((done) => setTimeout(done, ms));

async function api(path, params = {}) {
  const url = HOST + path + '?' + new URLSearchParams(params);
  const res = await fetch(url, { headers: { Authorization: 'Bearer ' + TOKEN } });
  if (!res.ok) { throw new Error(path + ' -> HTTP ' + res.status + ' ' + (await res.text()).slice(0, 200)); }
  return res.json();
}

function runScanner(version) {
  const custom = process.env.SCANNER_JS;
  const dir = join(AUDIT, 'node_modules', '@sonar', 'scan');
  let script = custom;
  if (!script) {
    if (!existsSync(dir)) { stop('lancez d\'abord "npm install" dans le dossier audit.'); }
    const bin = JSON.parse(readFileSync(join(dir, 'package.json'), 'utf8')).bin;
    script = join(dir, typeof bin === 'string' ? bin : Object.values(bin)[0]);
  }
  const run = spawnSync(process.execPath, [script, '-Dsonar.projectVersion=' + version], {
    cwd: REPO, stdio: 'inherit', env: { ...process.env, SONAR_HOST_URL: HOST, SONAR_TOKEN: TOKEN }
  });
  if (run.status !== 0) { throw new Error('le scanner a échoué (voir les messages ci-dessus).'); }
}

async function waitForReport() {
  const report = readFileSync(join(REPO, '.scannerwork', 'report-task.txt'), 'utf8');
  const id = /^ceTaskId=(.+)$/m.exec(report)[1].trim();
  for (let i = 0; i < 200; i++) {
    const { task } = await api('/api/ce/task', { id });
    if (task.status === 'SUCCESS') { return task; }
    if (task.status === 'FAILED' || task.status === 'CANCELED') { throw new Error('analyse ' + task.status + ' : ' + (task.errorMessage || '')); }
    await wait(1500);
  }
  throw new Error('SonarQube n\'a pas fini le traitement après 5 minutes.');
}

async function collect(label, commit, task) {
  const known = new Set((await api('/api/metrics/search', { ps: 500 })).metrics.map((m) => m.key));
  const metricKeys = Object.keys(METRICS).filter((k) => known.has(k)).join(',');
  const { component } = await api('/api/measures/component', { component: KEY, metricKeys });
  const issues = await api('/api/issues/search', { components: KEY, componentKeys: KEY, resolved: 'false', facets: 'types,severities,rules', ps: 1 });
  const gate = (await api('/api/qualitygates/project_status', { projectKey: KEY })).projectStatus;
  let profiles = [];
  try { profiles = (await api('/api/qualityprofiles/search', { project: KEY })).profiles.map((p) => p.languageName + ' : ' + p.name); } catch { /* droit absent */ }
  return {
    label, commit, date: task.executedAt || task.submittedAt, analysisId: task.analysisId, profiles,
    measures: Object.fromEntries(component.measures.map((m) => [m.metric, m.value])),
    facets: Object.fromEntries((issues.facets || []).map((f) => [f.property, f.values])),
    gate
  };
}

const RATING = { 1: 'A', 2: 'B', 3: 'C', 4: 'D', 5: 'E' };
const show = (key, value) => value === undefined ? 'n/d' : key.endsWith('_rating') ? (RATING[Math.round(Number(value))] || value) : String(value).replace('.', ',');
const day = (iso) => new Date(iso).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
function delta(key, a, b) {
  if (a === undefined || b === undefined || key.endsWith('_rating')) { return a !== undefined && a === b ? '=' : '–'; }
  const d = Math.round((Number(b) - Number(a)) * 10) / 10;
  return (d > 0 ? '+' : '') + String(d).replace('.', ',') + (Number(a) ? ' (' + Math.round(100 * d / Number(a)) + ' %)' : '');
}
const gateText = (gate) => ({ OK: 'Réussi', ERROR: 'Échoué', NONE: 'Non évalué' }[gate.status] || gate.status);

// Le tableau de bord ne montre que la derniere analyse : pause pour capturer et filmer l'etat Avant
async function pauseForCapture() {
  if (!process.stdin.isTTY) { return; }
  console.log('\n>>> PAUSE : ouvrez ' + HOST + '/dashboard?id=' + KEY + ' (onglet "Overall Code")');
  console.log('>>> Faites la capture 2 et filmez le scan initial et le triage MAINTENANT.');
  const input = createInterface({ input: process.stdin, output: process.stdout });
  await input.question('>>> Appuyez sur Entrée pour lancer le scan Après... ');
  input.close();
}

async function fillReport(tokens) {
  const folder = resolve(REPO, '..', '..', 'rapport');
  const found = existsSync(folder) ? readdirSync(folder).find((f) => f.endsWith('.docx') && !f.includes('_rempli') && !f.startsWith('~$')) : null;
  const source = process.env.RAPPORT || (found && join(folder, found));
  if (!source || !existsSync(source)) { console.log('Rapport Word introuvable : reportez les chiffres de comparaison.md à la main.'); return; }
  const zip = await JSZip.loadAsync(readFileSync(source));
  let xml = await zip.file('word/document.xml').async('string');
  let count = 0;
  for (const [name, value] of Object.entries(tokens)) {
    const safe = String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    count += xml.split('[[' + name + ']]').length - 1;
    xml = xml.split('[[' + name + ']]').join(safe);
  }
  xml = xml.split('<w:highlight w:val="yellow"/>').join('');
  zip.file('word/document.xml', xml);
  const target = source.replace(/\.docx$/, '_rempli.docx');
  writeFileSync(target, await zip.generateAsync({ type: 'nodebuffer', compression: 'DEFLATE' }));
  console.log(count + ' valeurs écrites dans : ' + target);
}

async function main() {
  if (!TOKEN) { stop('la variable SONAR_TOKEN est vide. Créez un jeton de type "User Token" dans SonarQube (Mon compte > Sécurité).'); }
  if (git('status', '--porcelain', '--untracked-files=no')) { stop('des fichiers suivis par Git sont modifiés. Faites un commit avant de lancer les scans.'); }
  let status;
  try { status = await api('/api/system/status'); } catch (e) { stop('SonarQube ne répond pas sur ' + HOST + ' (' + e.message + ').'); }
  if (status.status !== 'UP') { stop('SonarQube est en état ' + status.status + '. Attendez la fin du démarrage.'); }
  const branch = git('rev-parse', '--abbrev-ref', 'HEAD');
  if (branch === 'HEAD') { stop('placez-vous d\'abord sur la branche : git checkout audit/sonarqube'); }
  mkdirSync(OUT, { recursive: true });

  const results = {};
  try {
    for (const [label, ref] of [['avant', 'avant'], ['apres', branch]]) {
      console.log('\n===== Scan ' + label.toUpperCase() + ' (' + ref + ') =====');
      git('checkout', '-q', ref);
      const commit = git('rev-parse', '--short', 'HEAD');
      runScanner('2.2.0-' + label);
      results[label] = await collect(label, commit, await waitForReport());
      writeFileSync(join(OUT, label + '.json'), JSON.stringify(results[label], null, 2));
      if (label === 'avant') { await pauseForCapture(); }
    }
  } finally {
    git('checkout', '-q', branch);
  }

  const { avant, apres } = results;
  const tokens = {
    VERSION: status.version, PROFIL: apres.profiles.join(' ; ') || 'n/d',
    DATE_AVANT: day(avant.date), DATE_APRES: day(apres.date), COMMIT_AVANT: avant.commit, COMMIT_APRES: apres.commit,
    GATE_AVANT: gateText(avant.gate), GATE_APRES: gateText(apres.gate),
    GATE_DETAIL: (apres.gate.conditions || []).filter((c) => c.status === 'ERROR').map((c) => c.metricKey + ' = ' + c.actualValue + ' (seuil ' + c.errorThreshold + ')').join(' ; ') || 'aucune condition en échec'
  };
  const rows = Object.entries(METRICS).map(([key, name]) => {
    const a = avant.measures[key]; const b = apres.measures[key];
    tokens['AV_' + key] = show(key, a); tokens['AP_' + key] = show(key, b); tokens['EC_' + key] = delta(key, a, b);
    return '| ' + [name, show(key, a), show(key, b), delta(key, a, b)].join(' | ') + ' |';
  });
  const top = (r) => (r.facets.rules || []).slice(0, 12).map((v) => '- ' + v.val + ' : ' + v.count).join('\n');
  writeFileSync(join(OUT, 'comparaison.md'), [
    '# Avant / Après - ' + KEY, '',
    'SonarQube ' + tokens.VERSION + ' - Profils : ' + tokens.PROFIL, '',
    '| | Avant | Après | Écart |', '|---|---|---|---|',
    '| Commit | ' + avant.commit + ' | ' + apres.commit + ' | |',
    '| Date du scan | ' + tokens.DATE_AVANT + ' | ' + tokens.DATE_APRES + ' | |',
    ...rows, '| Quality Gate | ' + tokens.GATE_AVANT + ' | ' + tokens.GATE_APRES + ' | |', '',
    'Conditions en échec après : ' + tokens.GATE_DETAIL, '',
    '## Règles les plus fréquentes avant', top(avant), '', '## Règles les plus fréquentes après', top(apres), ''
  ].join('\n'));
  await fillReport(tokens);
  console.log('\nTERMINE. Résultats : ' + join(OUT, 'comparaison.md'));
  console.log('Captures à faire : ' + HOST + '/dashboard?id=' + KEY + ' et ' + HOST + '/project/activity?id=' + KEY);
}

main().catch((e) => stop(e.message));
