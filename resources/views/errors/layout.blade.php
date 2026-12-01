<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title }}</title>
        <style>
            body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; font-family: system-ui, sans-serif; color: #171717; background: #fff; text-align: center; padding: 1rem; }
            @media (prefers-color-scheme: dark) { body { color: #fafafa; background: #0a0a0a; } }
            h1 { font-size: 1.25rem; margin: 0 0 .5rem; }
            p { margin: 0; opacity: .7; }
        </style>
    </head>
    <body>
        <main>
            <h1>{{ $title }}</h1>
            <p>{{ $message }}</p>
        </main>
    </body>
</html>
