<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Template</title></head>
<body><table>
{% for row in rows %}
<tr><td>{{ row['id'] }}</td><td>{{ row['message']|escape }}</td></tr>
{% endfor %}
</table></body></html>
