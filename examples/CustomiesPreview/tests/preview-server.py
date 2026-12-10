"""Start real Axolotl server processes with CustomiesPreview against one isolated world.

Cycle 0 places every preview block and fills the Frost Locker; later cycles reload them from native world storage.
Every cycle checks the startup version report, asks each async worker how it sees the placed states and shuts the
server down. No Bedrock client connects.

    python3 examples/CustomiesPreview/tests/preview-server.py HOST [--php PHP] [--port 19268] [--cycles 2]
"""
from pathlib import Path
import argparse, json, re, subprocess, tempfile

parser = argparse.ArgumentParser()
parser.add_argument('host', type=Path)
parser.add_argument('--php', default='php')
parser.add_argument('--port', type=int, default=19268, help='UDP port for the test server (default 19268)')
parser.add_argument('--cycles', type=int, default=2)
args = parser.parse_args()
example = Path(__file__).resolve().parents[1]
host = args.host.resolve()
php = str(Path(args.php).resolve()) if Path(args.php).exists() else args.php
if not (host/'vendor/autoload.php').is_file() or not 1 <= args.cycles <= 20 or not 1024 <= args.port <= 65535:
    parser.error('Supply an installed host, 1-20 cycles and a port from 1024 to 65535')
data = Path(tempfile.mkdtemp(prefix='customies-preview-server-')).resolve()
(data/'plugins').mkdir()
(data/'server.properties').write_text(f'server-ip=127.0.0.1\nserver-port={args.port}\nenable-ipv6=off\nenable-query=off\nlevel-name=preview-test\nlevel-type=FLAT\nview-distance=2\nmax-players=1\nauto-save=on\n', encoding='utf-8')
(data/'pocketmine.yml').write_text('settings:\n  language: eng\n  async-workers: 2\n  enable-dev-builds: true\ntransport:\n  name: raknet\nconsole:\n  enable-input: false\nanonymous-statistics:\n  enabled: false\nauto-updater:\n  enabled: false\nauto-report:\n  enabled: false\n', encoding='utf-8')
subprocess.run([php, '-dphar.readonly=0', str(example/'tools/build.php'), str(data/'plugins')], check=True, capture_output=True)
builder = data/'build-probe.php'
# One class per file, as in a real plugin: async workers autoload classes from the plugin's src folder.
builder.write_text('<?php\n$p = new Phar($argv[1]); $p->setStub("<?php __HALT_COMPILER();"); $p->addFromString("plugin.yml", "name: PreviewProbe\\nmain: customiesdevs\\\\previewtest\\\\PreviewProbe\\nsrc-namespace-prefix: customiesdevs\\\\previewtest\\nversion: 1.0.0\\napi: 5.51.0\\ndepend: [Customies-Axolotl, CustomiesPreview]\\n"); foreach(glob($argv[2] . "/*.php") as $file){ $p->addFile($file, "src/" . basename($file)); }', encoding='utf-8')
subprocess.run([php, '-dphar.readonly=0', str(builder), str(data/'plugins/PreviewProbe.phar'), str(example/'tests/server-probe')], check=True, capture_output=True)
print('Isolated preview server data:', data, 'port', args.port, flush=True)

REPORT = re.compile(r'\[CustomiesPreview\] (.*)$', re.M)
for cycle in range(args.cycles):
    log_file = data/f'cycle-{cycle:02}.log'
    # Explicit plugin path: Axolotl's default is relative to cwd, not --data.
    with log_file.open('w', encoding='utf-8') as log:
        result = subprocess.run([php, str(host/'src/PocketMine.php'), '--no-wizard', '--disable-ansi', '--data='+str(data), '--plugins='+str(data/'plugins')], cwd=host, stdout=log, stderr=subprocess.STDOUT, timeout=120)
    output = log_file.read_text(encoding='utf-8')
    marker = f'PREVIEW PASS {cycle}:'
    if result.returncode != 0 or marker not in output or 'CRITICAL' in output or 'PREVIEW FAIL' in output or 'item will be replaced by AIR' in output:
        raise RuntimeError(f'Cycle {cycle} failed; inspect {log_file}\n'+output[-9000:])
    if json.loads((data/'preview-cycle.json').read_text()) != cycle+1:
        raise RuntimeError('Probe did not commit the cycle result')
    report = [line.strip() for line in REPORT.findall(output)]
    limit = re.search(r'collision box limit (\d+)$', report[0] if report else '')
    gates = dict(re.findall(r'^gate (\S+)\s+from \S+\s+(active|inactive)$', '\n'.join(report), re.M))
    if limit is None or set(gates) != {'collision_box_32', 'collision_box_shape', 'container_show_ui'}:
        raise RuntimeError('Startup version report is missing or incomplete:\n'+'\n'.join(report))
    modern = limit[1] == '32'
    expected = [
        f'rime_dome: {limit[1]} collision boxes',
        'hoarfrost_spikes: converted HoarfrostSpikes' + ('' if modern else 'Legacy'),
        'frost_locker: show_ui_on_interaction ' + ('sent, use opens the PHP menu' if modern else 'not sent, use opens the server inventory window'),
        'sounds: 1.26.70 sounds in use' if modern else 'sounds: 26.60 fallbacks'
    ]
    missing = [text for text in expected if not any(line.startswith(text) for line in report)]
    if missing or any((state == 'active') != modern for state in gates.values()):
        raise RuntimeError('Version report does not match the host box limit: '+repr(missing)+'\n'+'\n'.join(report))
    if cycle == 0:
        print('\n'.join('  '+line for line in report), flush=True)
    print(f'PASS server process {cycle+1}/{args.cycles}', flush=True)
print('CustomiesPreview server test passed; no Bedrock client was connected. Logs:', data)
