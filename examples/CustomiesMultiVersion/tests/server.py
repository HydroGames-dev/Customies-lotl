"""Starts a real server with Customies, CustomiesMultiVersion and a probe plugin, then checks the log.

The probe checks the registered content, the join packets the server's Customies listener builds for the oldest and
newest accepted protocols, and that every async worker translates an example block with those protocols' palettes.
"""
from pathlib import Path
import argparse, subprocess, tempfile

parser = argparse.ArgumentParser()
parser.add_argument('host', type=Path)
parser.add_argument('--php', default='php')
parser.add_argument('--port', type=int, default=19450)
parser.add_argument('--hashed-ids', action='store_true', help='enable network.block-network-ids-are-hashes (Axolotl 5.52.0+)')
args = parser.parse_args()
example = Path(__file__).resolve().parents[1]
host = args.host.resolve()
php = str(Path(args.php).resolve()) if Path(args.php).exists() else args.php
if not (host / 'vendor/autoload.php').is_file():
    parser.error('Supply a host checkout with vendor/ installed')
data = Path(tempfile.mkdtemp(prefix='customies-multiversion-server-')).resolve()
(data / 'plugins').mkdir()
(data / 'server.properties').write_text(f'server-ip=127.0.0.1\nserver-port={args.port}\nenable-ipv6=off\nenable-query=off\nlevel-name=multiversion-test\nlevel-type=FLAT\nview-distance=2\nmax-players=1\n', encoding='utf-8')
(data / 'pocketmine.yml').write_text('settings:\n  language: eng\n  async-workers: 2\n  enable-dev-builds: true\ntransport:\n  name: raknet\nconsole:\n  enable-input: false\nanonymous-statistics:\n  enabled: false\nauto-updater:\n  enabled: false\n'
                                     + ('network:\n  block-network-ids-are-hashes: true\n' if args.hashed_ids else ''), encoding='utf-8')


def build(*command):
    result = subprocess.run([php, '-dphar.readonly=0', *map(str, command)], capture_output=True, text=True)
    if result.returncode != 0:
        raise SystemExit(f'Build failed: {command}\n{result.stdout}{result.stderr}')


build(example / 'tools/build.php', data / 'plugins')
builder = data / 'build-probe.php'
# One class per file: async workers autoload the probe task by name.
builder.write_text('<?php\n$p = new Phar($argv[1]); $p->setStub("<?php __HALT_COMPILER();"); $p->addFromString("plugin.yml", "name: MultiVersionServerProbe\\nmain: customiesdevs\\\\multiversionprobe\\\\ServerProbe\\nsrc-namespace-prefix: customiesdevs\\\\multiversionprobe\\nversion: 1.0.0\\napi: 5.51.0\\ndepend: [Customies-Axolotl, CustomiesMultiVersion]\\n"); foreach(glob($argv[2] . "/*.php") as $file){ $p->addFile($file, "src/" . basename($file)); }', encoding='utf-8')
build(builder, data / 'plugins/MultiVersionServerProbe.phar', example / 'tests/server-probe')
log = data / 'console.log'  # PocketMine writes its own server.log into the data folder
with log.open('w', encoding='utf-8') as out:
    result = subprocess.run([php, str(host / 'src/PocketMine.php'), '--no-wizard', '--disable-ansi', '--data=' + str(data), '--plugins=' + str(data / 'plugins')],
                            cwd=host, stdout=out, stderr=subprocess.STDOUT, timeout=180)
output = log.read_text(encoding='utf-8')
problems = [marker for marker in ('CRITICAL', 'EMERGENCY', 'Error:', 'Could not load plugin') if marker in output]
if result.returncode != 0 or 'MULTIVERSION SERVER PASS' not in output or problems:
    raise SystemExit(f'Server test failed ({problems or result.returncode}); log: {log}\n' + output[-6000:])
loaded = next(line for line in output.splitlines() if 'Registered 4 blocks and 2 items' in line)
print(loaded.split('] ', 2)[-1])
print(next(line for line in output.splitlines() if 'MULTIVERSION SERVER PASS' in line).split('] ', 2)[-1])
print(f'Port {args.port}' + (', hashed block network IDs' if args.hashed_ids else '') + f'; no Bedrock client was connected. Log: {log}')
