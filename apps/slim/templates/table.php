<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Template</title></head>
<body><table>
<?php foreach ($rows as $row): ?>
<tr><td><?= (int) $row['id'] ?></td><td><?= htmlspecialchars($row['message'], ENT_QUOTES, 'UTF-8') ?></td></tr>
<?php endforeach; ?>
</table></body></html>
