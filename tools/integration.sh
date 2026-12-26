#!/usr/bin/env bash
set -euo pipefail
bash tools/build-zips.sh --theme-only
mkdir -p build/review
cp tools/{review.mjs,guest.mjs,fixtures.php,order-check.php} build/
cd build
npm install --no-audit --no-fund --no-save puppeteer-core@24 @wp-playground/cli@3.1.72
for plugin in theme-check woocommerce elementor; do
  curl -fsSL --retry 3 --max-time 120 "https://downloads.wordpress.org/plugin/$plugin.latest-stable.zip" -o "$plugin.zip"
  unzip -qo "$plugin.zip"
done
node --input-type=module <<'JS'
import fs from 'node:fs';
const steps = JSON.parse(fs.readFileSync('../tools/playground.json')).steps;
for(const name of ['theme-check','elementor','woocommerce']){
  if(name==='woocommerce'){
    steps.push({step:'runPHP',code:`<?php
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user( 1 );
$result = activate_plugin( 'woocommerce/woocommerce.php' );
if ( is_wp_error( $result ) ) {
    file_put_contents('/review/activation.txt', $result->get_error_message() . "\\n" . strip_tags( (string) $result->get_error_data() ) );
}
if ( ! is_plugin_active( 'woocommerce/woocommerce.php' ) ) { throw new Exception('WooCommerce activation failed'); }
`});
    continue;
  }
  steps.push({step:'activatePlugin',pluginPath:name+'/'+name+'.php'});
}
steps.push({step:'runPHP',code:fs.readFileSync('fixtures.php','utf8')});
if(process.env.SUITE==='guest'){
  steps.push({step:'writeFile',path:'/wordpress/wp-content/mu-plugins/test-order.php',data:fs.readFileSync('order-check.php','utf8')});
}
fs.writeFileSync('blueprint.json',JSON.stringify({steps}));
JS
mounts=()
if [[ "${SUITE:-review}" == guest ]]; then
  mounts+=(--login=false)
fi
for plugin in theme-check woocommerce elementor; do
  mounts+=("--mount=$PWD/$plugin:/wordpress/wp-content/plugins/$plugin")
done
node_modules/.bin/$(node -p "Object.keys(require('./node_modules/@wp-playground/cli/package.json').bin)[0]") start --php=8.3 --port=9400 --no-auto-mount \
  --mount="$PWD/theme/hi-wpessential:/wordpress/wp-content/themes/hi-wpessential" \
  --mount="$PWD/review:/review" "${mounts[@]}" --blueprint=blueprint.json >server.log 2>&1 &
pid=$!
trap 'kill "$pid" 2>/dev/null || true; tail -c 3500 server.log' EXIT
for i in {1..120}; do
  kill -0 "$pid" || exit 1
  if test -e server.log && grep -q 'Ready!' server.log; then break; fi
  sleep 2
done
if test -f review/activation.txt; then head -c 1600 review/activation.txt; fi
head -c 5500 review/theme-check.txt
node "${SUITE:-review}.mjs"
grep -q '^PASS' review/theme-check.txt
