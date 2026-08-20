# Aborted run — kept as evidence, not as data

This run used the first protocol: 5 repetitions × 30 s at 64 connections,
median across repetitions. It was stopped after repetition 3 because the raw
files show a contradiction that invalidates the throughput numbers:

```
slim /json r1: 15260 rps, p50 0.23 ms
slim /json r2:  2107 rps, p50 0.24 ms
```

Identical per-request latency, seven times fewer requests. The application was
answering just as fast; the run simply did not get enough CPU to keep the 64
connections busy. Tracing it back, the host is a laptop running its normal
desktop workload — the window server, a terminal, an editor and this agent were
taking a large share of the physical cores that back the Docker VM's twelve
vCPUs. Pinning containers to cpusets isolates them *inside* the VM; it cannot
isolate the VM from macOS.

Two things were learned and folded into the final protocol:

1. **Interference only ever subtracts throughput.** A run can be slowed by a
   noisy neighbour; it can never be made faster than the machine allows. On a
   host that cannot be quiesced, the best of N repetitions is a better estimator
   of capacity than the median of N, and the median mostly measures how busy the
   laptop was.
2. **The noise has to be measured, not assumed.** The final protocol probes a
   fixed reference — an nginx `return 200` that never reaches PHP — immediately
   before and after every candidate's block, so the host's available capacity at
   that moment is recorded next to the measurement it might have distorted.

The raw files are kept so the claim above can be checked.
