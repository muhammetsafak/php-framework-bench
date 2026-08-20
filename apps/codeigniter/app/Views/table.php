<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Template</title></head>
<body><table>
<?php foreach ($rows as $row): ?>
<tr><td><?= (int) $row['id'] ?></td><td><?= esc($row['message']) ?></td></tr>
<?php endforeach; ?>
</table></body></html>
