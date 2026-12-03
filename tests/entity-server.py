"""Run custom entities on a real Axolotl server, then again after a restart, against one isolated world."""
from pathlib import Path
import argparse, json, subprocess, tempfile, time

parser = argparse.ArgumentParser()
parser.add_argument('host', type=Path)
parser.add_argument('--php', default='php')
parser.add_argument('--port', type=int, default=19266)
args = parser.parse_args()
root = Path(__file__).resolve().parents[1]
host = args.host.resolve()
php = str(Path(args.php).resolve()) if Path(args.php).exists() else args.php
if not (host/'vendor/autoload.php').is_file():
    parser.error('Supply an installed host')
data = Path(tempfile.mkdtemp(prefix='customies-entities-')).resolve()
(data/'plugins').mkdir()
(data/'server.properties').write_text(f'server-ip=127.0.0.1\nserver-port={args.port}\nenable-ipv6=off\nenable-query=off\nlevel-name=entity-test\nlevel-type=FLAT\nview-distance=2\nmax-players=1\nauto-save=off\n', encoding='utf-8')
(data/'pocketmine.yml').write_text('settings:\n  language: eng\n  async-workers: 1\n  enable-dev-builds: true\ntransport:\n  name: raknet\nconsole:\n  enable-input: false\nanonymous-statistics:\n  enabled: false\nauto-updater:\n  enabled: false\n', encoding='utf-8')
subprocess.run([php, '-dphar.readonly=0', str(root/'examples/CustomiesShowcase/tools/build.php'), str(data/'plugins')], check=True, capture_output=True)
builder = data/'build-probe.php'
builder.write_text('<?php\n$p = new Phar($argv[1]); $p->setStub("<?php __HALT_COMPILER();"); $p->addFromString("plugin.yml", "name: EntityProbe\\nmain: customiesdevs\\\\entitytest\\\\EntityProbe\\nsrc-namespace-prefix: customiesdevs\\\\entitytest\\nversion: 1.0.0\\napi: 5.51.0\\ndepend: [Customies-Axolotl]\\n"); foreach(glob($argv[2] . "/*.php") as $file){ $p->addFile($file, "src/" . basename($file)); }', encoding='utf-8')
subprocess.run([php, '-dphar.readonly=0', str(builder), str(data/'plugins/EntityProbe.phar'), str(root/'tests/entity-probe')], check=True, capture_output=True)
print('Isolated entity test data:', data, flush=True)
for cycle in range(2):
    log_path = data/f'cycle-{cycle}.log'
    with log_path.open('w', encoding='utf-8') as log:
        server = subprocess.Popen([php, str(host/'src/PocketMine.php'), '--no-wizard', '--disable-ansi', '--data='+str(data), '--plugins='+str(data/'plugins')], cwd=host, stdout=log, stderr=subprocess.STDOUT)
        deadline = time.monotonic() + 90
        # A crashed server waits two minutes before exiting; stop it as soon as the crash is logged.
        while server.poll() is None and time.monotonic() < deadline:
            if 'throttle automatic restart' in log_path.read_text(encoding='utf-8'):
                break
            time.sleep(0.5)
        if server.poll() is None:
            server.kill()
        returncode = server.wait()
    output = log_path.read_text(encoding='utf-8')
    if returncode != 0 or f'ENTITY PASS {cycle}:' not in output or 'CRITICAL' in output or 'ENTITY FAIL' in output:
        raise RuntimeError(f'Entity server run {cycle} failed; inspect {log_path}\n' + output[-6000:])
    if json.loads((data/'entity-cycle.json').read_text()) != cycle + 1:
        raise RuntimeError('Probe did not record the cycle result')
    print(f'PASS server process {cycle + 1}/2', flush=True)
print('Custom entity server test passed; no Bedrock client was connected. Logs:', data)
