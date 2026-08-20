-- Deterministic fixture: the same 10.000 rows on every machine, seeded from the
-- row number rather than RAND(), so a re-run anywhere produces the same table.
SET SESSION cte_max_recursion_depth = 20000;

CREATE TABLE IF NOT EXISTS world (
  id INT NOT NULL PRIMARY KEY,
  randomNumber INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO world (id, randomNumber)
WITH RECURSIVE seq(n) AS (
  SELECT 1 UNION ALL SELECT n + 1 FROM seq WHERE n < 10000
)
SELECT n, (n * 7919) MOD 10000 + 1 FROM seq;
