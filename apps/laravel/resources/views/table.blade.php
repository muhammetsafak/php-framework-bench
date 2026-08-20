<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Template</title></head>
<body><table>
@foreach ($rows as $row)
<tr><td>{{ $row['id'] }}</td><td>{{ $row['message'] }}</td></tr>
@endforeach
</table></body></html>
