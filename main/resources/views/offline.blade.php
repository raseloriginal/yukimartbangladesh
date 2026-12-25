{{-- Kept on the phone by public/sw.js, so it brings everything it needs. --}}
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0F4C5C">
    <title>{{ t('offline.title') }} – {{ t('app') }}</title>
    <style>
        body { margin: 0; min-height: 100dvh; display: flex; flex-direction: column; justify-content: center; gap: 12px; box-sizing: border-box; max-width: 430px; margin-inline: auto; padding: 24px 20px; background: #F3F7F7; color: #14232A; font: 16px/1.5 'Anek Bangla', 'Noto Sans Bengali', sans-serif; }
        h1 { margin: 0; font-size: 26px; } p { margin: 0 0 12px; font-size: 18px; }
        b { color: #0F4C5C; font-size: 28px; font-weight: 800; }
        button { min-height: 56px; border: 0; border-radius: 10px; background: #0F4C5C; color: #fff; font: inherit; font-size: 18px; font-weight: 700; }
        button:focus-visible { outline: 3px solid #F2A900; outline-offset: 2px; }
    </style>
</head>
<body>
    <b>{{ t('app') }}</b>
    <h1>{{ t('offline.title') }}</h1>
    <p>{{ t('offline.help') }}</p>
    <button type="button" onclick="location.reload()">{{ t('offline.again') }}</button>
    <script>
        // Opens the page again by itself, but only once the website really answers.
        const check = () => fetch('/app.webmanifest', { cache: 'no-store' }).then((reply) => reply.ok && location.reload()).catch(() => {});
        addEventListener('online', check);
        setInterval(check, 5000);
    </script>
</body>
</html>
