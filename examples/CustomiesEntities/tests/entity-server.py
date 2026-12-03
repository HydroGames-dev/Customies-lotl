"""Runs the CustomiesEntities example on a real server, then again after a restart, in an isolated data folder.

A probe plugin (tests/server-probe) drives every entity: spawn eggs, timers, environment sensors, damage sensors,
interactions with a session-less player object, ageable growth, MenagerieRules, the /menagerie commands, and the saved
state after a restart.
No Bedrock client is connected.

    python3 tests/entity-server.py /path/to/axolotl --php /path/to/php [--port 19267]
"""
from pathlib import Path
import argparse, json, subprocess, tempfile, time

parser = argparse.ArgumentParser()
parser.add_argument('host', type=Path)
parser.add_argument('--php', default='php')
parser.add_argument('--port', type=int, default=19267)
parser.add_argument('--timeout', type=int, default=180, help='seconds per server process')
args = parser.parse_args()
example = Path(__file__).resolve().parents[1]
host = args.host.resolve()
php = str(Path(args.php).resolve()) if Path(args.php).exists() else args.php
if not (host / 'vendor/autoload.php').is_file():
    parser.error('Supply an installed host')

data = Path(tempfile.mkdtemp(prefix='customies-menagerie-')).resolve()
plugins = data / 'plugins'
plugins.mkdir()
(data / 'server.properties').write_text(
    f'server-ip=127.0.0.1\nserver-port={args.port}\nenable-ipv6=off\nenable-query=off\nlevel-name=menagerie-test\n'
    'level-type=FLAT\nview-distance=4\nmax-players=1\nauto-save=off\n', encoding='utf-8')
(data / 'pocketmine.yml').write_text(
    'settings:\n  language: eng\n  async-workers: 1\n  enable-dev-builds: true\ntransport:\n  name: raknet\n'
    'console:\n  enable-input: false\nanonymous-statistics:\n  enabled: false\nauto-updater:\n  enabled: false\n', encoding='utf-8')
subprocess.run([php, '-dphar.readonly=0', str(example / 'tools/build.php'), str(plugins)], check=True, capture_output=True)
# A low cap so the probe can reach it; the plugin keeps an existing config.yml.
(plugins / 'CustomiesEntities').mkdir()
(plugins / 'CustomiesEntities/config.yml').write_text('max-mosslings-per-world: 3\n', encoding='utf-8')
builder = data / 'build-probe.php'
builder.write_text(
    '<?php\n$p = new Phar($argv[1]); $p->setStub("<?php __HALT_COMPILER();");\n'
    '$p->addFromString("plugin.yml", "name: MenagerieProbe\\nmain: customiesdevs\\\\menagerietest\\\\MenagerieProbe\\n'
    'src-namespace-prefix: customiesdevs\\\\menagerietest\\nversion: 1.0.0\\napi: 5.51.0\\ndepend: [Customies-Axolotl, CustomiesEntities]\\n");\n'
    'foreach(glob($argv[2] . "/*.php") as $file){ $p->addFile($file, "src/" . basename($file)); }\n', encoding='utf-8')
subprocess.run([php, '-dphar.readonly=0', str(builder), str(plugins / 'MenagerieProbe.phar'), str(example / 'tests/server-probe')], check=True, capture_output=True)
print('Isolated test data:', data, flush=True)

for cycle in range(2):
    log_path = data / f'cycle-{cycle}.log'
    started = time.monotonic()
    with log_path.open('w', encoding='utf-8') as log:
        server = subprocess.Popen([php, str(host / 'src/PocketMine.php'), '--no-wizard', '--disable-ansi', '--data=' + str(data), '--plugins=' + str(plugins)],
                                  cwd=host, stdout=log, stderr=subprocess.STDOUT)
        deadline = started + args.timeout
        # A crashed server waits before exiting; stop it as soon as the crash is logged.
        while server.poll() is None and time.monotonic() < deadline:
            if 'throttle automatic restart' in log_path.read_text(encoding='utf-8'):
                break
            time.sleep(0.5)
        if server.poll() is None:
            server.kill()
        returncode = server.wait()
    output = log_path.read_text(encoding='utf-8')
    failures = [line for line in output.splitlines() if 'ENTITY FAIL' in line]
    if returncode != 0 or f'ENTITY PASS {cycle}:' not in output or 'CRITICAL' in output or failures:
        raise SystemExit(f'Server run {cycle} failed after {time.monotonic() - started:.0f}s; inspect {log_path}\n' + '\n'.join(failures) + '\n' + output[-5000:])
    if json.loads((data / 'menagerie-cycle.json').read_text()) != cycle + 1:
        raise SystemExit('The probe did not record the cycle result')
    if cycle == 0 and 'menagerie:flicker (object)' not in output:
        raise SystemExit('/menagerie list output missing from the log')
    summary = next(line for line in output.splitlines() if f'ENTITY PASS {cycle}:' in line)
    print(f'PASS server process {cycle + 1}/2 in {time.monotonic() - started:.0f}s: {summary.split("ENTITY PASS", 1)[1][3:].strip()}', flush=True)
print('CustomiesEntities server test passed; no Bedrock client was connected. Logs:', data)
