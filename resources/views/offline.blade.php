<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#C2410C">
    <title>Hors connexion</title>
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;
             padding:1.5rem;background:radial-gradient(40rem 24rem at 90% 0%,rgba(234,88,12,.14),transparent 60%),radial-gradient(36rem 22rem at 0% 100%,rgba(194,65,12,.10),transparent 60%),#FFFBF7;color:#1F140E;font-family:system-ui,-apple-system,"Segoe UI",sans-serif;text-align:center}
        main{max-width:26rem}
        .ico{width:4.5rem;height:4.5rem;margin:0 auto 1.5rem;border-radius:24%;background:#C2410C;color:#fff;box-shadow:0 14px 30px -12px rgba(194,65,12,.8);
             display:flex;align-items:center;justify-content:center;font-size:2.2rem;font-weight:800}
        h1{font-size:1.6rem;margin:0 0 .75rem;letter-spacing:-.02em}
        p{margin:0 0 1.5rem;color:#75655A;line-height:1.55}
        button{border:0;border-radius:999px;padding:.85rem 1.75rem;background:linear-gradient(135deg,#EA580C,#C2410C);color:#fff;font-weight:700;font-size:1rem;cursor:pointer;box-shadow:0 10px 24px -12px rgba(194,65,12,.85)}
    </style>
</head>
<body>
    <main>
        <div class="ico" aria-hidden="true">S</div>
        <h1>Vous êtes hors connexion</h1>
        <p>Impossible de joindre la boutique pour le moment. Vérifiez votre réseau puis réessayez.</p>
        <button type="button" onclick="location.reload()">Réessayer</button>
    </main>
</body>
</html>
