<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>Isolated test control</title></head>
<body>
<h1>Test fixture: {{ $onoff }}</h1>
<form method="POST" action="{{ action('TestController@on') }}">
    @csrf
    <button type="submit">On</button>
</form>
<form method="POST" action="{{ action('TestController@off') }}">
    @csrf
    <button type="submit">Off</button>
</form>
</body>
</html>
