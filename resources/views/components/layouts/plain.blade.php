<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    {{-- Same grey as the logo's own background, so the logo blends in. --}}
    <body class="relative flex min-h-screen items-center justify-center overflow-hidden bg-[#e6e6e6] p-6 antialiased">
        {{-- Two faint diamonds echo the logo's shape. --}}
        <span class="pointer-events-none absolute -left-24 -top-24 size-72 rotate-45 border-2 border-[#2f92d0]/20"></span>
        <span class="pointer-events-none absolute -bottom-24 -right-24 size-72 rotate-45 border-2 border-[#e8892b]/30"></span>
        <div class="relative z-10 flex w-full justify-center">{{ $slot }}</div>
        @fluxScripts
    </body>
</html>
