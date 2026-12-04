<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Test payment · {{ $amount }}</title>
    <style>
        :root { color-scheme: light dark; --bg:#f6f5f2; --card:#fff; --ink:#1c1b19; --muted:#6b6862; --line:#e4e1da; --ok:#1f7a4d; --no:#a3322a; }
        @media (prefers-color-scheme: dark) { :root { --bg:#151413; --card:#1f1e1c; --ink:#f2f0ec; --muted:#a19d95; --line:#34322f; } }
        body { margin:0; min-height:100vh; display:grid; place-items:center; background:var(--bg); color:var(--ink); font:16px/1.5 system-ui, sans-serif; padding:16px; }
        .card { background:var(--card); border:1px solid var(--line); border-radius:14px; padding:28px; width:100%; max-width:380px; }
        .tag { display:inline-block; font-size:12px; letter-spacing:.04em; text-transform:uppercase; color:var(--muted); border:1px dashed var(--line); border-radius:6px; padding:2px 8px; }
        h1 { font-size:32px; margin:14px 0 4px; font-variant-numeric:tabular-nums; }
        p { margin:0 0 20px; color:var(--muted); }
        form { display:flex; gap:10px; }
        button { flex:1; border:0; border-radius:10px; padding:12px; font:inherit; font-weight:600; color:#fff; cursor:pointer; }
        .ok { background:var(--ok); } .no { background:var(--no); }
    </style>
</head>
<body>
<main class="card">
    <span class="tag">Test gateway · no money moves</span>
    <h1>{{ $amount }}</h1>
    <p>Order {{ $payment->order_number }} · {{ $payment->email }}</p>
    <form method="post">
        <button class="ok" name="outcome" value="success">Pay</button>
        <button class="no" name="outcome" value="failed">Decline</button>
    </form>
</main>
</body>
</html>
