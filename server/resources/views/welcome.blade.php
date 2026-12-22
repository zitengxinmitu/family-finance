<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Family Finance') }}</title>
</head>
<body>
    <h1>{{ config('app.name', 'Family Finance') }}</h1>
    <p>Laravel 11 API skeleton is running. Health check: <code>GET /api/v1/health</code></p>
</body>
</html>
