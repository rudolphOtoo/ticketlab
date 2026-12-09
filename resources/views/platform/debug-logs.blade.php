{{-- TEMPORARY: delete this route and view once debugging is done. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Debug Logs — TicketLab</title>
    <style>
        body { font-family: ui-monospace, monospace; background: #0b0b0b; color: #d1d5db; padding: 1rem; }
        pre { background: #000; color: #86efac; padding: 1rem; border-radius: 8px; overflow: auto; max-height: 80vh; white-space: pre-wrap; word-break: break-word; }
        .meta { color: #9ca3af; font-size: 12px; margin-bottom: 1rem; }
    </style>
</head>
<body>
    <h1 style="font-size:18px;margin-bottom:8px;">Debug Logs (temporary)</h1>
    <p class="meta">Read-only tail of storage/logs/laravel.log. Nothing is stored here. On Vercel the file is usually empty (ephemeral FS); check the Vercel dashboard, or set LOG_CHANNEL=stderr.</p>
    <p class="meta">APP_DEBUG={{ config('app.debug') ? 'true' : 'false' }} | LOG_CHANNEL={{ config('logging.default') }} | LOG_LEVEL={{ config('logging.channels.' . config('logging.default') . '.level', 'n/a') }}</p>
    <pre>{{ $tail }}</pre>
</body>
</html>