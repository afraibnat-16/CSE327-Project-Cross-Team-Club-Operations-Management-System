<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NSU ACM Student Chapter · CAPTrack</title>
    {{-- If JavaScript is off, still move on to the login page after a few seconds. --}}
    <meta http-equiv="refresh" content="6;url={{ route('login') }}">
    <style>
        html, body { height: 100%; margin: 0; }
        body { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1.4rem; background: #e6e6e6; font-family: ui-sans-serif, system-ui, sans-serif; color: #0f2454; animation: out .6s ease 3.2s forwards; cursor: pointer; }
        /* The logo is revealed by a circle that opens from its centre. */
        img { width: min(60vw, 280px); animation: reveal 1.3s cubic-bezier(.2, .7, .2, 1) both; }
        h1 { margin: 0; font-size: clamp(1rem, 3.4vw, 1.35rem); font-weight: 600; letter-spacing: .32em; text-transform: uppercase; animation: rise .9s ease .9s both; }
        p { margin: 0; font-size: .8rem; letter-spacing: .18em; color: #d9791a; animation: rise .9s ease 1.3s both; }
        /* Two faint diamonds echo the logo's shape. */
        body::before, body::after { content: ""; position: fixed; width: 46vmin; height: 46vmin; transform: rotate(45deg); border: 2px solid rgba(47, 146, 208, .22); z-index: -1; animation: fade 1.6s ease both; }
        body::before { top: -23vmin; left: -23vmin; }
        body::after { bottom: -23vmin; right: -23vmin; border-color: rgba(232, 137, 43, .28); }
        i { display: block; width: 0; height: 2px; background: linear-gradient(90deg, #2f92d0, #e8892b); animation: line 1s ease 1.1s forwards; }
        @keyframes reveal { from { clip-path: circle(0 at 50% 45%); opacity: 0; transform: scale(.92); } to { clip-path: circle(75% at 50% 45%); opacity: 1; transform: none; } }
        @keyframes rise { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
        @keyframes line { to { width: 72px; } }
        @keyframes fade { from { opacity: 0; } to { opacity: 1; } }
        @keyframes out { to { opacity: 0; } }
        @media (prefers-reduced-motion: reduce) { * { animation-duration: .01s !important; animation-delay: 0s !important; } body { animation: out .01s ease 1.5s forwards !important; } }
    </style>
</head>
<body>
    <img src="{{ asset('images/nsu-acm-sc.png') }}" alt="NSU ACM Student Chapter">
    <h1>NSU ACM Student Chapter</h1>
    <i></i>
    <p>CAPTrack</p>
    <script>
        // Go to the login page when the animation ends, or at once on a click or key press.
        const go = () => location.replace('{{ route('login') }}');
        setTimeout(go, 3800);
        addEventListener('click', go);
        addEventListener('keydown', go);
    </script>
</body>
</html>
