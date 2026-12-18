<!DOCTYPE html>
<html class="page">
<head>
    <title>{{ $title ?? '' }}</title>
</head>
<body>
    <form method="POST" action="/!/forms/contact"><input name="email"></form>
    <form method="POST" action="/!/forms/callback"><input type="hidden" name="language" value="uk"></form>
    <form action="/search"><input name="q"></form>
</body>
</html>
