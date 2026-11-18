<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#f7f7f5">
    <meta name="description" content="TAPZY Merchant — kelola antrean, pesanan, menu, dan rekap toko.">
    <title>TAPZY Merchant</title>
    @vite(['resources/css/app.css', 'resources/js/merchant/main.js'])
</head>
<body class="min-h-screen bg-canvas text-ink antialiased">
    <div id="merchant-app"></div>
</body>
</html>
