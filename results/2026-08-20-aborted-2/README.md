# Second aborted run — kept as evidence

Stopped in repetition 1. The database scenarios were returning HTTP 500 for
roughly half of all requests:

```
slim /db: {"200": 28563, "500": 25284}
```

The application log gives the reason directly:

```
SQLSTATE[HY000] [2002] Cannot assign requested address
```

php-fpm opens a fresh TCP connection to MySQL on every request, and at a few
thousand requests a second the container runs out of ephemeral ports. It is not
a framework defect — every candidate does the same thing, and the harness's
single pre-flight request passed because one request never exhausts anything.

Fixed by enabling persistent connections in all seven, which is the documented
production setting for php-fpm against MySQL: `PDO::ATTR_PERSISTENT` for Slim,
Laravel, Yii2, Laminas, Phalcon and Doctrine, `pConnect` for CodeIgniter's
MySQLi driver. `Max_used_connections` afterwards is 9 — one per php-fpm worker
plus the harness's own.

The effect on the numbers is large, so it is worth stating: with connections
per request, `/db` measured port churn; with persistent connections it measures
the data layer. Slim went from 3.594 to 14.074 rps on the same scenario.

The harness now counts non-200 responses after every single run and writes them
to `anomalies.jsonl` while the run is still going.
