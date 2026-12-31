<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        <title inertia>{{ config('app.name', 'SIM Klinik') }}</title>

        <link rel="preload" href="/assets/fonts/PlusJakartaSans-Regular.ttf" as="font" type="font/ttf" crossorigin>
        <link rel="preload" href="/assets/fonts/PlusJakartaSans-SemiBold.ttf" as="font" type="font/ttf" crossorigin>
        <link rel="preload" href="/assets/fonts/PlusJakartaSans-Bold.ttf" as="font" type="font/ttf" crossorigin>

        @routes
        @viteReactRefresh
        @vite(['resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body class="bg-[#F8F9F7] font-sans text-[#162220] antialiased">
        @inertia
    </body>
</html>
