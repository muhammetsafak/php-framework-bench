<?php
use yii\helpers\Html;
/** @var array $rows */
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Template</title></head>
<body><table>
<?php foreach ($rows as $row): ?>
<tr><td><?= (int) $row['id'] ?></td><td><?= Html::encode($row['message']) ?></td></tr>
<?php endforeach; ?>
</table></body></html>
