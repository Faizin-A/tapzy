<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>TAPZY Super Admin</title>
    @vite(['resources/css/app.css', 'resources/js/admin/main.js'])
</head>
<body class="min-h-screen bg-canvas text-ink antialiased">
    <div id="admin-app"></div>
</body>
</html>
