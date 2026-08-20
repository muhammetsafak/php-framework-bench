#!/usr/bin/env node
/**
 * Turns raw oha JSON into the numbers the report quotes.
 *
 * Rules that matter for honesty:
 *   * the reported value is the MEDIAN across repetitions, never the best run
 *   * a repetition whose status distribution contains anything but 200 is kept
 *     in the data but flagged, and the flag travels into the summary
 *   * latency is reported as p50/p95/p99, never as a mean — a mean hides the
 *     tail that decides whether a service is usable under load
 */
import { readdirSync, readFileSync, writeFileSync, existsSync } from 'node:fs';
import { join } from 'node:path';

const stamp = process.argv[2];
if (!stamp) {
  console.error('usage: node bench/report.mjs <YYYY-MM-DD>');
  process.exit(1);
}
const dir = join(process.cwd(), 'results', stamp);
const rawDir = join(dir, 'raw');

const median = (xs) => {
  const s = [...xs].sort((a, b) => a - b);
  if (!s.length) return null;
  const mid = s.length >> 1;
  return s.length % 2 ? s[mid] : (s[mid - 1] + s[mid]) / 2;
};
const ms = (seconds) => (seconds == null ? null : Math.round(seconds * 1e5) / 100);
const round = (x, d = 1) => (x == null ? null : Math.round(x * 10 ** d) / 10 ** d);

/** main_<fw>_<scenario>_c<conns>_r<rep>.json */
const FILE = /^(main|sweep)_([a-z0-9]+)_([a-z]+)_c(\d+)_r(\d+)\.json$/;

const runs = [];
for (const name of readdirSync(rawDir)) {
  const m = FILE.exec(name);
  if (!m) continue;
  const [, tag, framework, scenario, conns, rep] = m;
  let json;
  try {
    json = JSON.parse(readFileSync(join(rawDir, name), 'utf8'));
  } catch {
    runs.push({ tag, framework, scenario, conns: +conns, rep: +rep, broken: true });
    continue;
  }
  const codes = json.statusCodeDistribution ?? {};
  const total = Object.values(codes).reduce((a, b) => a + b, 0);
  const ok = codes['200'] ?? 0;
  runs.push({
    tag,
    framework,
    scenario,
    conns: +conns,
    rep: +rep,
    rps: json.summary?.requestsPerSec ?? null,
    p50: ms(json.latencyPercentiles?.p50),
    p95: ms(json.latencyPercentiles?.p95),
    p99: ms(json.latencyPercentiles?.p99),
    max: ms(json.summary?.slowest),
    total,
    nonOk: total - ok,
    errors: Object.entries(json.errorDistribution ?? {}).map(([k, v]) => `${v}× ${k}`),
  });
}

const key = (r) => `${r.tag}|${r.framework}|${r.scenario}|${r.conns}`;
const groups = new Map();
for (const r of runs) {
  if (!groups.has(key(r))) groups.set(key(r), []);
  groups.get(key(r)).push(r);
}

const summary = [];
for (const [k, rs] of groups) {
  const [tag, framework, scenario, conns] = k.split('|');
  const good = rs.filter((r) => !r.broken && r.rps != null);
  summary.push({
    tag,
    framework,
    scenario,
    connections: +conns,
    repetitions: rs.length,
    usableRepetitions: good.length,
    rps: round(median(good.map((r) => r.rps))),
    p50: round(median(good.map((r) => r.p50)), 2),
    p95: round(median(good.map((r) => r.p95)), 2),
    p99: round(median(good.map((r) => r.p99)), 2),
    worst: round(Math.max(...good.map((r) => r.max ?? 0)), 2),
    rpsSpreadPct: (() => {
      const v = good.map((r) => r.rps);
      if (v.length < 2) return null;
      return round(((Math.max(...v) - Math.min(...v)) / median(v)) * 100, 1);
    })(),
    nonOkTotal: good.reduce((a, r) => a + (r.nonOk ?? 0), 0),
    errors: [...new Set(good.flatMap((r) => r.errors))],
  });
}
summary.sort((a, b) =>
  a.tag.localeCompare(b.tag) ||
  a.scenario.localeCompare(b.scenario) ||
  a.connections - b.connections ||
  (b.rps ?? 0) - (a.rps ?? 0));

const anomaliesPath = join(dir, 'anomalies.jsonl');
const anomalies = existsSync(anomaliesPath)
  ? readFileSync(anomaliesPath, 'utf8').trim().split('\n').filter(Boolean).map((l) => JSON.parse(l))
  : [];

const staticPath = join(dir, 'static.json');
const staticMetrics = existsSync(staticPath) ? JSON.parse(readFileSync(staticPath, 'utf8')) : null;

writeFileSync(join(dir, 'summary.json'), JSON.stringify({ stamp, summary, anomalies, staticMetrics }, null, 2));

const cols = ['tag', 'framework', 'scenario', 'connections', 'rps', 'p50', 'p95', 'p99', 'worst', 'rpsSpreadPct', 'usableRepetitions', 'nonOkTotal'];
writeFileSync(
  join(dir, 'summary.csv'),
  [cols.join(','), ...summary.map((r) => cols.map((c) => r[c] ?? '').join(','))].join('\n') + '\n',
);

const main = summary.filter((r) => r.tag === 'main');
const scenarios = [...new Set(main.map((r) => r.scenario))];
for (const s of scenarios) {
  const rows = main.filter((r) => r.scenario === s).sort((a, b) => (b.rps ?? 0) - (a.rps ?? 0));
  console.log(`\n## ${s}`);
  for (const r of rows) {
    console.log(
      `  ${r.framework.padEnd(12)} ${String(r.rps).padStart(9)} rps   p50 ${String(r.p50).padStart(7)}  ` +
      `p95 ${String(r.p95).padStart(7)}  p99 ${String(r.p99).padStart(7)} ms   spread ${r.rpsSpreadPct}%` +
      (r.nonOkTotal ? `   NON-200: ${r.nonOkTotal}` : ''),
    );
  }
}
if (anomalies.length) {
  console.log(`\n## anomalies (${anomalies.length}) — every one of these goes into the report`);
  for (const a of anomalies) console.log('  ', JSON.stringify(a));
}
console.log(`\nwrote ${join(dir, 'summary.json')} and summary.csv`);
