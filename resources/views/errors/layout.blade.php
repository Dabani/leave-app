<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') — {{ config('app.name', 'Leave Management') }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
               font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
               background: linear-gradient(135deg, #eef2ff, #f8fafc); color: #1f2937; padding: 24px; }
        .card { max-width: 520px; width: 100%; background: #fff; border-radius: 16px; padding: 40px 32px;
                box-shadow: 0 10px 30px rgba(30, 41, 59, .08); text-align: center; }
        .code { font-size: 64px; font-weight: 800; color: #4f46e5; line-height: 1; margin: 0 0 8px; }
        h1 { font-size: 22px; margin: 0 0 12px; }
        p { color: #6b7280; line-height: 1.6; margin: 0 0 24px; }
        a.btn { display: inline-block; background: #4f46e5; color: #fff; text-decoration: none;
                padding: 10px 20px; border-radius: 8px; font-weight: 600; }
        a.link { display: inline-block; margin-left: 12px; color: #4f46e5; text-decoration: none; }
    </style>
</head>
<body>
    <div class="card">
        <p class="code">@yield('code')</p>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <a class="btn" href="{{ url('/') }}">Back to home</a>
        <a class="link" href="javascript:history.back()">Go back</a>
    </div>
</body>
</html>
