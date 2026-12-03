"""Start a real Axolotl server with Customies, CustomiesRecipes and a probe plugin, and check the recipe startup.

Usage: python3 tests/server.py /path/to/axolotl-checkout-with-vendor [--php PHP] [--port PORT]
The probe checks the live recipe counts, RecipeListener, the crafting packet and the custom tables in a real world,
then stops the server. No Bedrock client connects.
"""
from pathlib import Path
import argparse, json, subprocess, tempfile

parser = argparse.ArgumentParser()
parser.add_argument('host', type=Path)
parser.add_argument('--php', default='php')
parser.add_argument('--port', type=int, default=19355, help='server port (UDP); use a free one')
parser.add_argument('--hashed-ids', action='store_true', help='enable network.block-network-ids-are-hashes (Axolotl 5.52.0+)')
args = parser.parse_args()
example = Path(__file__).resolve().parents[1]
host = args.host.resolve()
php = str(Path(args.php).resolve()) if Path(args.php).exists() else args.php
if not (host / 'vendor/autoload.php').is_file():
    parser.error('Supply an Axolotl checkout with vendor/ installed')

data = Path(tempfile.mkdtemp(prefix='customies-recipes-server-')).resolve()
(data / 'plugins').mkdir()
(data / 'server.properties').write_text(f'server-ip=127.0.0.1\nserver-port={args.port}\nenable-ipv6=off\nenable-query=off\nlevel-name=recipes-test\nlevel-type=FLAT\nview-distance=2\nmax-players=1\nauto-save=off\n', encoding='utf-8')
(data / 'pocketmine.yml').write_text('settings:\n  language: eng\n  async-workers: 1\n  enable-dev-builds: true\ntransport:\n  name: raknet\nconsole:\n  enable-input: false\nanonymous-statistics:\n  enabled: false\nauto-updater:\n  enabled: false\n' + ('network:\n  block-network-ids-are-hashes: true\n' if args.hashed_ids else ''), encoding='utf-8')
subprocess.run([php, '-dphar.readonly=0', str(example / 'tools/build.php'), str(data / 'plugins')], check=True, capture_output=True)
builder = data / 'build-probe.php'
builder.write_text('<?php\n$p = new Phar($argv[1]); $p->setStub("<?php __HALT_COMPILER();"); $p->addFromString("plugin.yml", "name: CustomiesRecipesProbe\\nmain: customiesdevs\\\\recipesprobe\\\\RecipesProbe\\nsrc-namespace-prefix: customiesdevs\\\\recipesprobe\\nversion: 1.0.0\\napi: 5.51.0\\ndepend: [Customies-Axolotl, CustomiesRecipes]\\n"); foreach(glob($argv[2] . "/*.php") as $file){ $p->addFile($file, "src/" . basename($file)); }', encoding='utf-8')
subprocess.run([php, '-dphar.readonly=0', str(builder), str(data / 'plugins/CustomiesRecipesProbe.phar'), str(example / 'tests/server-probe')], check=True, capture_output=True)

log = data / 'server.log'
with log.open('w', encoding='utf-8') as out:
    # Explicit plugin path: Axolotl's default is relative to the working directory, not --data.
    result = subprocess.run([php, str(host / 'src/PocketMine.php'), '--no-wizard', '--disable-ansi', '--data=' + str(data), '--plugins=' + str(data / 'plugins')], cwd=host, stdout=out, stderr=subprocess.STDOUT, timeout=120)
output = log.read_text(encoding='utf-8')

problems = []
if result.returncode != 0:
    problems.append(f'exit code {result.returncode}')
for marker in ['RECIPES SERVER PASS', '27 recipes registered in PHP; recipe files: 8 loaded, 5 skipped', '[Recipes] 27 PHP recipes, 8 recipe files loaded, 5 skipped']:
    if marker not in output:
        problems.append(f'missing log line: {marker}')
skipped = ['recipes:fox_charm', 'recipes:gilded_ring_upgrade', 'recipes:moonstone_reduction', 'recipes:moonstone_trim', 'recipes:silver_inlay']
for identifier in skipped:
    if f'Recipe {identifier} was not loaded:' not in output:
        problems.append(f'missing skip warning for {identifier}')
for bad in ['/CRITICAL]', '/ERROR]', 'Exception']:
    if bad in output:
        problems.append(f'log contains {bad}')
if problems:
    raise SystemExit('Recipe server test failed (' + '; '.join(problems) + f'). Log: {log}\n' + output[-6000:])
summary = json.loads((data / 'recipes-probe.json').read_text(encoding='utf-8'))
if summary['files_skipped'] != skipped:
    raise SystemExit(f'Unexpected skipped recipes: {summary["files_skipped"]}')
if summary['hashed_block_ids'] != args.hashed_ids:
    raise SystemExit(f'Expected hashed block network IDs: {args.hashed_ids}, server used: {summary["hashed_block_ids"]}')
print('Recipe server test passed on port', args.port, '(hashed block network IDs)' if args.hashed_ids else '(block network ID offsets)', json.dumps(summary), '; no Bedrock client was connected. Log:', log)
