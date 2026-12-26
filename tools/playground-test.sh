#!/usr/bin/env bash
set -euo pipefail
tmp=$(mktemp -d)
unzip -q build/hi-wpessential.zip -d "$tmp"
cp tools/playground.json "$tmp/"
cd "$tmp"
npx --yes @wp-playground/cli@3.1.72 start --php=8.3 --port=9400 --mount="$tmp/hi-wpessential:/wordpress/wp-content/themes/hi-wpessential" --blueprint=playground.json >server.log 2>&1 &
pid=$!
trap 'kill "$pid" 2>/dev/null || true; tail -c 4500 server.log' EXIT
for i in {1..90}; do
  kill -0 "$pid" || exit 1
  if grep -q 'Ready!' server.log; then break; fi
  sleep 2
done
python3 - <<'PY'
import re, urllib.request, urllib.error
client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor())
for route in ['', '?p=1', '?s=hello', '?page_id=999999', '?pagename=canvas-full-width', '?pagename=canvas-landing', '?pagename=canvas-blank']:
    try:
        response = client.open('http://127.0.0.1:9400/' + route,timeout=60)
    except urllib.error.HTTPError as err:
        response = err
    html = response.read().decode()
    print(route or '/',response.status,len(html),response.geturl().split("?")[0],flush=True)
    print(re.findall(r'<title>(.*?)</title>|<b>(.{0,35}?)</b>',html)[:5],flush=True)
    assert response.status == (404 if '999999' in route else 200)
    assert 'hi-wpessential' in html and '<main' in html
    assert not re.search(r'(Fatal error|Warning|Notice|Deprecated)</b>|See Pro plans|wpessential_order_received|Free shipping on orders over',html)
    if not route:
        assert 'wpe-hero-dark' in html
    if 'canvas-' in route:
        assert 'mx-auto' in html and 'wpe-mx-auto' not in html and 'skip-link' in html and 'wpe-main--canvas' in html
PY
