<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Correo confirmado</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="flex min-h-screen items-center justify-center bg-gray-50 p-4 font-sans text-gray-800">
<div class="max-w-md rounded-2xl bg-white p-8 text-center shadow">
    <p class="text-4xl">✅</p>
    <h1 class="mt-2 text-xl font-bold">¡Correo confirmado!</h1>
    <p class="mt-2 text-sm text-gray-600">Gracias. {{ $taller->nombre_comercial }} podrá enviarte tus órdenes de servicio e inspecciones a este correo.</p>
</div>
</body>
</html>
