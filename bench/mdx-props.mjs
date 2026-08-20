#!/usr/bin/env node
/**
 * Turns summary.json into the exact prop blocks the report's MDX components
 * take, so no number is retyped by hand between the measurement and the page.
 *
 * The chart palette on the target site has six slots and there are seven
 * candidates, so the saturation sweep is emitted as two figures (4 + 3): a
 * seventh series would reuse a colour and two frameworks would share a line.
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';

const stamp = process.argv[2];
if (!stamp) {
  console.error('usage: node bench/mdx-props.mjs <YYYY-MM-DD>');
  process.exit(1);
}
const dir = join(process.cwd(), 'results', stamp);
const { summary, staticMetrics, anomalies } = JSON.parse(readFileSync(join(dir, 'summary.json'), 'utf8'));

const LABEL = {
  laravel: 'Laravel', symfony: 'Symfony', codeigniter: 'CodeIgniter',
  yii2: 'Yii2', phalcon: 'Phalcon', laminas: 'Laminas', slim: 'Slim',
};
const tr = (n) => (n == null ? '—' : String(n).replace('.', ','));
const main = summary.filter((r) => r.tag === 'main');
const order = [...new Set(main.filter((r) => r.scenario === 'json')
  .sort((a, b) => (b.rps ?? 0) - (a.rps ?? 0)).map((r) => r.framework))];
const pick = (scenario) => order.map((fw) => main.find((r) => r.framework === fw && r.scenario === scenario));

const labels = order.map((fw) => LABEL[fw] ?? fw);
const arr = (xs) => `[${xs.join(', ')}]`;
const strArr = (xs) => `[${xs.map((x) => `'${x}'`).join(', ')}]`;

console.log('/* ---- rps per scenario, one series each ---- */');
for (const s of ['plaintext', 'json', 'route', 'db', 'dblist', 'template', 'pipeline']) {
  const rows = pick(s);
  if (!rows.length || rows.some((r) => !r)) continue;
  console.log(`\n<Chart id="rps-${s}" kind="bar"
  labels={${strArr(labels)}}
  series={[{ label: 'istek/sn', data: ${arr(rows.map((r) => r.rps))} }]}
  y={{ unit: '', label: 'istek/sn' }} />`);
}

console.log('\n/* ---- latency percentiles, json scenario ---- */');
const lat = pick('json');
console.log(`<Chart id="latency" kind="bar"
  labels={${strArr(labels)}}
  series={[
    { label: 'p50', data: ${arr(lat.map((r) => r.p50))} },
    { label: 'p95', data: ${arr(lat.map((r) => r.p95))} },
    { label: 'p99', data: ${arr(lat.map((r) => r.p99))} },
  ]}
  y={{ unit: ' ms', label: 'gecikme' }} lowerIsBetter />`);

console.log('\n/* ---- saturation sweep, split 4 + 3 (six palette slots) ---- */');
const sweep = summary.filter((r) => r.tag === 'sweep');
const levels = [...new Set(sweep.map((r) => r.connections))].sort((a, b) => a - b);
for (const [i, group] of [order.slice(0, 4), order.slice(4)].entries()) {
  const series = group.map((fw) => ({
    label: LABEL[fw] ?? fw,
    data: levels.map((c) => sweep.find((r) => r.framework === fw && r.connections === c)?.rps ?? null),
  }));
  console.log(`\n<Chart id="sweep-${i + 1}" kind="line"
  labels={${strArr(levels.map(String))}}
  series={${JSON.stringify(series)}}
  x={{ label: 'eşzamanlı bağlantı' }} y={{ unit: '', label: 'istek/sn' }} />`);
}

console.log('\n/* ---- full number matrix ---- */');
const scenarios = ['plaintext', 'json', 'route', 'db', 'dblist', 'template', 'pipeline'];
console.log(`<Matrix
  columns={['Framework', ${scenarios.map((s) => `'${s}'`).join(', ')}]}
  rows={[`);
for (const fw of order) {
  const cells = scenarios.map((s) => tr(main.find((r) => r.framework === fw && r.scenario === s)?.rps));
  console.log(`    { label: '${LABEL[fw]}', cells: ['${LABEL[fw]}', ${cells.map((c) => `'${c}'`).join(', ')}] },`);
}
console.log(`  ]} />`);

if (staticMetrics) {
  console.log('\n/* ---- footprint matrix ---- */');
  const byFw = Object.fromEntries(staticMetrics.map((m) => [m.framework, m]));
  const sorted = [...staticMetrics].sort((a, b) => a.vendorBytes - b.vendorBytes).map((m) => m.framework);
  console.log(`<Matrix
  columns={['Framework', 'Paket', 'vendor', 'Dosya', 'Yüklenen dosya', 'Tepe bellek', 'Boot', 'composer install']}
  rows={[`);
  for (const fw of sorted) {
    const m = byFw[fw];
    console.log(`    { label: '${LABEL[fw]}', cells: ['${LABEL[fw]}', '${m.composerPackages}', ` +
      `'${tr((m.vendorBytes / 1048576).toFixed(1))} MB', '${m.vendorFiles}', ` +
      `'${m.request.includedFiles}', '${tr((m.request.peakMemoryBytes / 1024).toFixed(0))} kB', ` +
      `'${tr(m.request.bootMs)} ms', '${tr((m.composerInstallMs / 1000).toFixed(1))} sn'] },`);
  }
  console.log(`  ]} />`);
}

console.log(`\n/* ---- anomalies: ${anomalies.length} ---- */`);
for (const a of anomalies) console.log('// ' + JSON.stringify(a));
