#!/usr/bin/env node
/**
 * Turns raw oha JSON into the numbers the report quotes.
 *
 * Estimator, and why it is not the median:
 * the host is a laptop running its normal desktop workload, so a repetition can
 * only ever be slowed by interference, never sped up past what the hardware
 * allows. On such a host the BEST of N repetitions is the estimator of capacity
 * and the median is largely a measurement of how busy the laptop was. Both are
 * computed, together with the spread between them, and the `/probe` reference
 * — an nginx `return 200` that never reaches PHP — is reported next to each
 * block so the reader can see the host capacity that block was given.
 *
 * Latency is taken from the same repetition that produced the best throughput,
 * so the percentile figures and the rps figure describe one single run rather
 * than a blend of several.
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

const RUN = /^(main|sweep)_([a-z0-9]+)_([a-z]+)_c(\d+)_r(\d+)\.json$/;
const PROBE = /^probe_([a-z0-9]+)_(before|after)_c(\d+)_r(\d+)\.json$/;

const readJson = (name) => {
  try { return JSON.parse(readFileSync(join(rawDir, name), 'utf8')); } catch { return null; }
};

const runs = [];
const probes = [];
for (const name of readdirSync(rawDir)) {
  const p = PROBE.exec(name);
  if (p) {
    const json = readJson(name);
    if (json?.summary) probes.push({ framework: p[1], when: p[2], rep: +p[4], rps: json.summary.requestsPerSec });
    continue;
  }
  const m = RUN.exec(name);
  if (!m) continue;
  const [, tag, framework, scenario, conns, rep] = m;
  const json = readJson(name);
  if (!json) { runs.push({ tag, framework, scenario, conns: +conns, rep: +rep, broken: true }); continue; }
  const codes = json.statusCodeDistribution ?? {};
  const total = Object.values(codes).reduce((a, b) => a + b, 0);
  runs.push({
    tag, framework, scenario, conns: +conns, rep: +rep,
    rps: json.summary?.requestsPerSec ?? null,
    p50: ms(json.latencyPercentiles?.p50),
    p95: ms(json.latencyPercentiles?.p95),
    p99: ms(json.latencyPercentiles?.p99),
    // Carried as raw evidence, NOT published as framework properties: oha
    // counts the connections still in flight when the deadline hits as
    // requests, so `mean` and `slowest` are contaminated by them. The
    // giveaway is that `slowest * rps` comes out at 59-65 million across every
    // candidate and three different scenarios — a quantity that cannot depend
    // on the framework. p50/p95/p99 are unaffected and stable across
    // repetitions and concurrency levels, so those are what the report quotes.
    p999: ms(json.latencyPercentiles?.['p99.9']),
    mean: ms(json.summary?.average),
    worst: ms(json.summary?.slowest),
    total,
    nonOk: total - (codes['200'] ?? 0),
    // oha counts the connections still in flight when the deadline hits; that
    // is bookkeeping, not a failed request, so it is excluded here.
    errors: Object.entries(json.errorDistribution ?? {})
      .filter(([k]) => !/aborted due to deadline/i.test(k))
      .map(([k, v]) => `${v}× ${k}`),
  });
}

const probeBest = Math.max(0, ...probes.map((p) => p.rps));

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
  if (!good.length) continue;
  const best = good.reduce((a, b) => (b.rps > a.rps ? b : a));
  const rpsValues = good.map((r) => r.rps);
  const med = median(rpsValues);
  // Host capacity available while the winning repetition ran, as a fraction of
  // the best probe seen all session. Near 1 means the run was not starved.
  const bestProbe = probes.filter((p) => p.framework === framework && p.rep === best.rep);
  const probeRatio = bestProbe.length && probeBest
    ? Math.min(...bestProbe.map((p) => p.rps)) / probeBest
    : null;

  summary.push({
    tag, framework, scenario, connections: +conns,
    repetitions: rs.length,
    usableRepetitions: good.length,
    rps: round(best.rps),                 // headline: capacity
    rpsMedian: round(med),                // secondary: typical run on this host
    rpsWorst: round(Math.min(...rpsValues)),
    medianToBestPct: round((med / best.rps) * 100, 1),
    // How often the machine actually let this scenario run at capacity. The
    // host shows an episodic slow regime on the application cores that the
    // nginx-only probe does not see; this is the number that says how much of
    // the run was affected, instead of leaving it as an impression.
    repsWithin20PctOfBest: rpsValues.filter((v) => v >= best.rps * 0.8).length,
    bestRep: best.rep,
    hostCapacityAtBestRun: round(probeRatio, 3),
    p50: best.p50, p95: best.p95, p99: best.p99, p999: best.p999,
    mean: best.mean, worst: best.worst,
    // Ratio of mean to p50: 1 means no queueing tail worth speaking of, a large
    // value means most requests are fast and a few are catastrophically slow.
    tailFactor: best.p50 ? round(best.mean / best.p50, 1) : null,
    nonOkTotal: good.reduce((a, r) => a + (r.nonOk ?? 0), 0),
    errors: [...new Set(good.flatMap((r) => r.errors))],
  });
}
summary.sort((a, b) =>
  a.tag.localeCompare(b.tag) || a.scenario.localeCompare(b.scenario) ||
  a.connections - b.connections || (b.rps ?? 0) - (a.rps ?? 0));

const anomaliesPath = join(dir, 'anomalies.jsonl');
const anomalies = existsSync(anomaliesPath)
  ? readFileSync(anomaliesPath, 'utf8').trim().split('\n').filter(Boolean).map((l) => JSON.parse(l))
  : [];
const staticPath = join(dir, 'static.json');
const staticMetrics = existsSync(staticPath) ? JSON.parse(readFileSync(staticPath, 'utf8')) : null;

const probeSummary = {
  samples: probes.length,
  best: round(probeBest),
  median: round(median(probes.map((p) => p.rps))),
  worst: round(Math.min(...probes.map((p) => p.rps))),
  worstAsFractionOfBest: round(Math.min(...probes.map((p) => p.rps)) / probeBest, 3),
};

writeFileSync(join(dir, 'summary.json'),
  JSON.stringify({ stamp, estimator: 'best-of-N with median and spread', probeSummary, summary, anomalies, staticMetrics }, null, 2));

const cols = ['tag', 'framework', 'scenario', 'connections', 'rps', 'rpsMedian', 'rpsWorst',
  'medianToBestPct', 'repsWithin20PctOfBest', 'p50', 'p95', 'p99', 'p999', 'mean', 'worst',
  'tailFactor', 'usableRepetitions', 'nonOkTotal', 'hostCapacityAtBestRun'];
writeFileSync(join(dir, 'summary.csv'),
  [cols.join(','), ...summary.map((r) => cols.map((c) => r[c] ?? '').join(','))].join('\n') + '\n');

console.log('latency: p50/p95/p99 are the published figures. mean and max are contaminated by the\n' +
  '         connections oha aborts at the deadline (64 per run) — max*rps is ~61M for every\n' +
  '         candidate, so max carries no information about the framework. Kept as evidence only.\n');
console.log(`host capacity probe: best ${probeSummary.best} rps, median ${probeSummary.median}, ` +
  `worst ${probeSummary.worst} (${Math.round(probeSummary.worstAsFractionOfBest * 100)}% of best) over ${probeSummary.samples} samples`);

const main = summary.filter((r) => r.tag === 'main');
for (const s of [...new Set(main.map((r) => r.scenario))]) {
  const rows = main.filter((r) => r.scenario === s).sort((a, b) => (b.rps ?? 0) - (a.rps ?? 0));
  console.log(`\n## ${s}`);
  for (const r of rows) {
    console.log(
      `  ${r.framework.padEnd(12)} ${String(r.rps).padStart(9)} rps  (median ${String(r.rpsMedian).padStart(8)}, ` +
      `${r.medianToBestPct}% of best, ${r.repsWithin20PctOfBest}/${r.usableRepetitions} clean)   ` +
      `p50 ${String(r.p50).padStart(6)} p99 ${String(r.p99).padStart(6)} ` +
      `p99.9 ${String(r.p999).padStart(8)} mean ${String(r.mean).padStart(7)} max ${String(r.worst).padStart(9)} ms` +
      (r.nonOkTotal ? `   NON-200: ${r.nonOkTotal}` : '') +
      (r.errors.length ? `   ERR ${r.errors.join(', ')}` : ''));
  }
}
if (anomalies.length) {
  console.log(`\n## anomalies (${anomalies.length}) — every one of these goes into the report`);
  for (const a of anomalies) console.log('  ', JSON.stringify(a));
}
console.log(`\nwrote ${join(dir, 'summary.json')} and summary.csv`);
