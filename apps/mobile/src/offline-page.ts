export interface OfflineStrings {
  'offline.title': string;
  'offline.body': string;
  'offline.retry': string;
  'offline.server': string;
  'offline.checking': string;
}

const escapeHtml = (text: string): string =>
  text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');

/**
 * The static page the WebView shows when the server is unreachable (Capacitor `server.errorPath`). It cannot load the web app's CSS (that is exactly
 * what failed), so it is one self-contained file: strings come from apps/mobile/lang/<locale>.json, the colours follow the system light/dark setting,
 * the layout honours the notch (safe-area) and the button is 48px tall. No script other than the retry handler, and no secret: the server URL is public.
 */
export function renderOfflinePage(strings: OfflineStrings, serverUrl: string, locale: 'ar' | 'en' = 'ar'): string {
  const dir = locale === 'ar' ? 'rtl' : 'ltr';

  return `<!doctype html>
<html lang="${locale}" dir="${dir}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light dark">
<title>${escapeHtml(strings['offline.title'])}</title>
<style>
:root{--bg:#f7f8f6;--fg:#1c2420;--muted:#5b6660;--accent:#2f7d4f;--on-accent:#fff}
@media (prefers-color-scheme:dark){:root{--bg:#141a17;--fg:#e8eee9;--muted:#9aa7a0;--accent:#5fbf86;--on-accent:#0b1410}}
*{box-sizing:border-box}
html,body{margin:0;min-height:100dvh;background:var(--bg);color:var(--fg);font-family:Almarai,Tajawal,system-ui,sans-serif}
main{min-height:100dvh;display:flex;flex-direction:column;justify-content:center;gap:16px;padding:max(24px,env(safe-area-inset-top)) max(24px,env(safe-area-inset-right)) max(24px,env(safe-area-inset-bottom)) max(24px,env(safe-area-inset-left));max-width:32rem;margin-inline:auto}
h1{font-size:1.5rem;margin:0}
p{margin:0;line-height:1.7;color:var(--muted)}
small{color:var(--muted)}
bdi{unicode-bidi:isolate}
button{min-height:48px;border:0;border-radius:12px;background:var(--accent);color:var(--on-accent);font:inherit;font-weight:700;padding-inline:24px}
</style>
</head>
<body>
<main data-offline>
<h1>${escapeHtml(strings['offline.title'])}</h1>
<p>${escapeHtml(strings['offline.body'])}</p>
<small>${escapeHtml(strings['offline.server'])}: <bdi dir="ltr">${escapeHtml(serverUrl)}</bdi></small>
<button type="button" id="retry" data-checking="${escapeHtml(strings['offline.checking'])}">${escapeHtml(strings['offline.retry'])}</button>
</main>
<script>
document.getElementById('retry').addEventListener('click',function(e){var b=e.currentTarget;b.disabled=true;b.textContent=b.dataset.checking;location.href=${JSON.stringify(serverUrl).replace(/</g, "\\u003c")};});
</script>
</body>
</html>
`;
}
