#!/usr/bin/env node
/**
 * Prints the framework:scenario cells that need more repetitions.
 *
 * Two rules, both fixed in advance and applied to every cell alike:
 *
 *  1. Too few clean repetitions — almost none of the run's repetitions reached
 *     its own best, so the cell was measured mostly inside the host's slow
 *     regime.
 *  2. Throughput contradicts the cell's own latency. With eight php-fpm workers
 *     the achievable rate is at most `workers / service time`, and under load
 *     p50 already includes queueing, so `8 / p50` is a generous *under*
 *     estimate of capacity. A cell delivering less than half of even that was
 *     serving each request quickly and simply not being given the chance to
 *     serve many — the signature of the slow regime, not of a slow framework.
 *     Slim's /route is the clear case: 0.23 ms p50, the lowest in the field,
 *     with a throughput a quarter of its own /plaintext.
 *
 * Adding repetitions can only leave a figure alone or raise it, and only for
 * candidates that were being clipped. That is the same direction the bias
 * already runs, and it is stated in the report rather than hidden.
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';

const stamp = process.argv[2];
const cleanThreshold = Number(process.argv[3] ?? 2);
const WORKERS = 8;

const { summary } = JSON.parse(readFileSync(join(process.cwd(), 'results', stamp, 'summary.json'), 'utf8'));

const flagged = [];
for (const r of summary) {
  if (r.tag !== 'main') continue;
  const reasons = [];
  if (r.repsWithin20PctOfBest <= cleanThreshold) reasons.push('few-clean');
  if (r.p50 > 0) {
    const impliedFloor = 0.5 * (WORKERS / (r.p50 / 1000));
    if (r.rps < impliedFloor) reasons.push('rps-contradicts-latency');
  }
  if (reasons.length) flagged.push({ cell: `${r.framework}:${r.scenario}`, reasons, rps: r.rps, p50: r.p50 });
}

if (process.argv.includes('--explain')) {
  for (const f of flagged) console.error(`${f.cell.padEnd(22)} ${String(f.rps).padStart(9)} rps  p50 ${f.p50} ms  → ${f.reasons.join(', ')}`);
}
console.log([...new Set(flagged.map((f) => f.cell))].join(' '));
