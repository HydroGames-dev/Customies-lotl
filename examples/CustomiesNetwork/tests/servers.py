"""Runs the example's lobby, survival and minigames servers as real Axolotl processes behind one (simulated) proxy.

Each round starts the three servers at the same time, each with its own data folder and port, the example
configuration from servers/ and one shared network registry folder. A test plugin stops each server once
CustomiesNetwork has written network-report.json. The servers are restarted the way README.md says until their
network fingerprints converge, then the test checks that they send identical item network IDs, block definitions,
block state network IDs and palettes for shared and imported content, and that tools/check_network.py agrees.
It also adds an item to one server later, and runs the servers without the registry folder.

Offset block network IDs always; hashed IDs too on hosts that support them (Axolotl 5.52.0 and later).
WaterdogPE and a Bedrock client are not run.

Usage: python3 tests/servers.py /path/to/axolotl-with-vendor [--php php] [--port 19400]
The servers use ports PORT to PORT+2.
"""
from pathlib import Path
import argparse, json, shutil, subprocess, sys, tempfile

parser = argparse.ArgumentParser()
parser.add_argument('host', type=Path)
parser.add_argument('--php', default='php')
parser.add_argument('--port', type=int, default=19400, help='first of three UDP ports (default 19400)')
parser.add_argument('--keep', action='store_true', help='keep the server folders after a pass')
args = parser.parse_args()
EXAMPLE = Path(__file__).resolve().parents[1]
host = args.host.resolve()
php = str(Path(args.php).resolve()) if Path(args.php).exists() else args.php
if not (host / 'vendor/autoload.php').is_file():
    parser.error('Supply an Axolotl checkout with its Composer dependencies installed')

SERVERS = ['lobby', 'survival', 'minigames']
SHARED_BLOCKS = {'cnet:hub_stone', 'cnet:route_sign'}
SHARED_ITEMS = {'cnet:travel_ticket', 'cnet:network_compass'}
OWN_BLOCKS = {'lobby': SHARED_BLOCKS | {'cnet:welcome_lamp'},
              'survival': SHARED_BLOCKS | {'cnet:amber_ore', 'cnet:moss_brick'},
              'minigames': SHARED_BLOCKS | {'cnet:score_panel', 'cnet:arena_barrier'}}
OWN_ITEMS = {'lobby': SHARED_ITEMS | {'cnet:confetti', 'cnet:lobby_badge'},
             'survival': SHARED_ITEMS | {'cnet:amber_shard', 'cnet:camp_ration'},
             'minigames': SHARED_ITEMS | {'cnet:confetti', 'cnet:team_flag'}}
STATE_COUNTS = {'cnet:hub_stone': 1, 'cnet:route_sign': 4, 'cnet:welcome_lamp': 2, 'cnet:amber_ore': 1,
                'cnet:moss_brick': 1, 'cnet:score_panel': 4, 'cnet:arena_barrier': 1}
LATE_ITEM = 'cnetlate:ticket_stub'
ALL_BLOCKS = set().union(*OWN_BLOCKS.values())
checks = 0


def check(ok, message):
    global checks
    if not ok:
        raise AssertionError(message)
    checks += 1


work = Path(tempfile.mkdtemp(prefix='customies-network-')).resolve()
dist = work / 'dist'
subprocess.run([sys.executable, str(EXAMPLE / 'tools/build.py'), '--php', php, '--output', str(dist)], check=True, capture_output=True)
PACK_UUID = json.loads((EXAMPLE / 'resource_pack/manifest.json').read_text(encoding='utf-8'))['header']['uuid']
TERRAIN = set(json.loads((EXAMPLE / 'resource_pack/textures/terrain_texture.json').read_text(encoding='utf-8'))['texture_data'])
ITEM_ICONS = set(json.loads((EXAMPLE / 'resource_pack/textures/item_texture.json').read_text(encoding='utf-8'))['texture_data'])
probe_builder = work / 'build-probe.php'
probe_builder.write_text('<?php\n$p = new Phar($argv[1]); $p->setStub("<?php __HALT_COMPILER();"); $p->addFromString("plugin.yml", "name: NetworkProbe\\nmain: customiesdevs\\\\networkprobe\\\\NetworkProbe\\nsrc-namespace-prefix: customiesdevs\\\\networkprobe\\nversion: 1.0.0\\napi: 5.51.0\\ndepend: [Customies-Axolotl, CustomiesNetwork]\\n"); $p->addFile($argv[2], "src/NetworkProbe.php");', encoding='utf-8')
subprocess.run([php, '-dphar.readonly=0', str(probe_builder), str(dist / 'NetworkProbe.phar'), str(EXAMPLE / 'tests/probe/NetworkProbe.php')], check=True, capture_output=True)
hashed_supported = 'block-network-ids-are-hashes' in (host / 'resources/pocketmine.yml').read_text(encoding='utf-8')
print(f'Test folders: {work}; hashed block network IDs {"supported" if hashed_supported else "not supported"} on this host', flush=True)


def replace_once(path, old, new):
    text = path.read_text(encoding='utf-8')
    check(text.count(old) == 1, f'{path} must contain {old!r} once')
    path.write_text(text.replace(old, new), encoding='utf-8')


def prepare(base, folder, hashed, plugin_data=False):
    """Copies servers/<name> from the example and changes only the ports and the registry folder (one for all, or per server)."""
    datas = {}
    for index, name in enumerate(SERVERS):
        server_folder = folder.get(name) if isinstance(folder, dict) else folder
        data = base / name
        shutil.copytree(EXAMPLE / 'servers' / name, data)
        properties = data / 'server.properties'
        replace_once(properties, f'server-port={19133 + index}', f'server-port={args.port + index}')
        with properties.open('a', encoding='utf-8') as out:
            out.write('level-name=network-test\nlevel-type=FLAT\nview-distance=2\nmax-players=1\nenable-query=off\n')
        replace_once(data / 'plugins/Customies-Axolotl/config.yml', '"/srv/customies-network"', json.dumps(str(server_folder)) if server_folder else '""')
        check(f'content-set: {name}' in (data / 'plugins/CustomiesNetwork/config.yml').read_text(encoding='utf-8'), f'{name} config chooses its set')
        (data / 'pocketmine.yml').write_text('settings:\n  language: eng\n  async-workers: 2\n  enable-dev-builds: true\ntransport:\n  name: raknet\n'
                                             'console:\n  enable-input: false\nanonymous-statistics:\n  enabled: false\nauto-updater:\n  enabled: false\n'
                                             + ('network:\n  block-network-ids-are-hashes: true\n' if hashed else '')
                                             + ('plugins:\n  legacy-data-dir: false\n' if plugin_data else ''), encoding='utf-8')
        if plugin_data:
            # With plugins.legacy-data-dir off, plugin configuration lives in plugin_data/.
            (data / 'plugins').rename(data / 'plugin_data')
            (data / 'plugins').mkdir()
        for phar in ('Customies-Axolotl.phar', 'CustomiesNetwork.phar', 'NetworkProbe.phar'):
            shutil.copy(dist / phar, data / 'plugins' / phar)
        # The enable_packs: false variant: every server offers the pack itself.
        (data / 'resource_packs').mkdir()
        shutil.copy(EXAMPLE / 'servers/resource_packs.yml', data / 'resource_packs/resource_packs.yml')
        shutil.copy(dist / 'CustomiesNetwork.mcpack', data / 'resource_packs/CustomiesNetwork.mcpack')
        datas[name] = data
    return datas


def start(datas, label):
    """Starts the given servers at the same time and waits until all have stopped."""
    running = []
    for name, data in datas.items():
        for stale in (data / 'probe.json', data / 'plugins/CustomiesNetwork/network-report.json', data / 'plugin_data/CustomiesNetwork/network-report.json'):
            stale.unlink(missing_ok=True)
        log = (data / f'{label}.log').open('w', encoding='utf-8')
        # Explicit plugin path: Axolotl's default is relative to the working directory, not --data.
        process = subprocess.Popen([php, str(host / 'src/PocketMine.php'), '--no-wizard', '--disable-ansi', '--data=' + str(data), '--plugins=' + str(data / 'plugins')],
                                   cwd=data, stdout=log, stderr=subprocess.STDOUT)
        running.append((name, data, process, log))
    results = {}
    for name, data, process, log in running:
        try:
            code = process.wait(timeout=180)
        finally:
            log.close()
        output = (data / f'{label}.log').read_text(encoding='utf-8', errors='replace')
        if code != 0 or 'NETWORK PROBE DONE' not in output or 'CRITICAL' in output or 'EMERGENCY' in output:
            raise AssertionError(f'{label}: server {name} failed (exit {code}); see {data}/{label}.log\n' + output[-6000:])
        report_file = next(f for f in (data / 'plugins/CustomiesNetwork/network-report.json', data / 'plugin_data/CustomiesNetwork/network-report.json') if f.is_file())
        report = json.loads(report_file.read_text(encoding='utf-8'))
        probe = json.loads((data / 'probe.json').read_text(encoding='utf-8'))
        logged = [line.split('Network fingerprint ')[1][:64] for line in output.splitlines() if 'Network fingerprint ' in line]
        results[name] = {'report': report, 'probe': probe, 'log': output, 'logged': logged[-1] if logged else None}
    return results


def tool(datas):
    result = subprocess.run([sys.executable, str(EXAMPLE / 'tools/check_network.py'), *map(str, datas.values())], capture_output=True, text=True)
    return result.returncode, result.stdout + result.stderr


def fingerprints(results):
    return {name: r['report']['network_fingerprint'] for name, r in results.items()}


def assert_self_consistent(results, mode):
    for name, r in results.items():
        report, probe = r['report'], r['probe']
        check(report['block_network_ids'] == mode, f'{name}: expected {mode} block network IDs, got {report["block_network_ids"]}')
        check(probe['resource_packs'] == [[PACK_UUID, '1.0.0']] and probe['force_resources'] is True, f'{name}: the server must offer CustomiesNetwork.mcpack: {probe["resource_packs"]}')
        check(f"Content set {report['content_set']}, {mode} block network IDs, protocol {report['protocol']}" in r['log'] and 'Run /cnet kit in game.' in r['log'], f'{name}: /cnet must answer on the console')
        textures = probe['textures']
        check(textures['blocks'] and set(textures['blocks']) <= TERRAIN and set(textures['items']) <= ITEM_ICONS, f'{name}: definitions reference textures the pack lacks: {sorted(set(textures["blocks"]) - TERRAIN)} {sorted(set(textures["items"]) - ITEM_ICONS)}')
        check(r['logged'] == report['network_fingerprint'] == probe['diagnostics_fingerprint'] == probe['summary']['fingerprint'],
              f'{name}: startup log, report, Diagnostics and sync summary must show one fingerprint')
        cnet = {k: v for k, v in probe['items'].items() if k.startswith('cnet')}
        check(cnet == {k: v['id'] for k, v in report['items'].items()}, f'{name}: the item registry packet must carry the reported IDs')
        for identifier, entry in report['items'].items():
            check(8192 <= entry['id'] <= 32767, f'{name}: {identifier} has network ID {entry["id"]} outside the custom range')


def assert_identical(results, mode, extra_items=None):
    """Every server sends the union of all sets, with identical IDs and definitions, and marks only others' content client-only."""
    extra_items = extra_items or {}
    assert_self_consistent(results, mode)
    reports = {name: r['report'] for name, r in results.items()}
    check(len(set(fingerprints(results).values())) == 1, f'{mode}: fingerprints differ: {fingerprints(results)}')
    expected_items = ALL_BLOCKS | set().union(*OWN_ITEMS.values()) | set(extra_items)
    for name, report in reports.items():
        check(set(report['blocks']) == ALL_BLOCKS, f'{mode}: {name} must send every block: {sorted(report["blocks"])}')
        check(set(report['items']) == expected_items, f'{mode}: {name} must send every item: {sorted(set(report["items"]) ^ expected_items)}')
        own_items = OWN_BLOCKS[name] | OWN_ITEMS[name] | {i for i, owner in extra_items.items() if owner == name}
        for identifier, block in report['blocks'].items():
            check(block['client_only'] == (identifier not in OWN_BLOCKS[name]), f'{mode}: {name} {identifier} client_only flag')
            check(len(block['states']) == STATE_COUNTS[identifier], f'{mode}: {name} {identifier} has {len(block["states"])} states')
        for identifier, item in report['items'].items():
            check(item['client_only'] == (identifier not in own_items), f'{mode}: {name} {identifier} client_only flag')
    first = reports[SERVERS[0]]
    for name, report in reports.items():
        for identifier in expected_items:
            check((report['items'][identifier]['id'], report['items'][identifier]['definition']) == (first['items'][identifier]['id'], first['items'][identifier]['definition']),
                  f'{mode}: item {identifier} differs between {SERVERS[0]} and {name}')
        for identifier in ALL_BLOCKS:
            check(report['blocks'][identifier] | {'client_only': None} == first['blocks'][identifier] | {'client_only': None},
                  f'{mode}: block {identifier} differs between {SERVERS[0]} and {name}: {report["blocks"][identifier]} / {first["blocks"][identifier]}')
        check(report['palette'] == first['palette'], f'{mode}: block palettes differ between {SERVERS[0]} and {name}')
        check(sorted(report['registry']['other_servers']) == sorted(set(SERVERS) - {name}), f'{mode}: {name} read {report["registry"]["other_servers"]}')
    block_ids = sorted(b['block_id'] for b in first['blocks'].values())
    check(block_ids == list(range(10000, 10000 + len(ALL_BLOCKS))), f'{mode}: block_id values must be 10000.. in palette order: {block_ids}')


def converge(datas, mode, label):
    """README procedure: start every server, then restart all until they log the same fingerprint."""
    history = []
    for round_number in range(1, 4):
        results = start(datas, f'{label}-round{round_number}')
        history.append(results)
        code, output = tool(datas)
        if len(set(fingerprints(results).values())) == 1:
            check(code == 0 and 'OK: 3 servers send identical custom definitions' in output, f'{mode}: check_network.py must agree:\n{output}')
            print(f'PASS {mode}: fingerprints converged after {round_number} rounds ({fingerprints(results)["lobby"][:16]}...)', flush=True)
            return history
        check(code == 1 and 'MISMATCH' in output and 'Different network fingerprints' in output, f'{mode}: check_network.py must report the mismatch:\n{output}')
        print(f'{mode}: round {round_number}: fingerprints differ, restarting all servers', flush=True)
    raise AssertionError(f'{mode}: fingerprints did not converge in 3 rounds')


def run_mode(mode):
    base = work / mode
    folder = base / 'registry'
    folder.mkdir(parents=True)
    datas = prepare(base, folder, mode == 'hashed')
    history = converge(datas, mode, mode)
    # The first starters cannot know the others' content, so one restart is needed and enough.
    check(len(history) == 2, f'{mode}: expected convergence after exactly one restart, took {len(history)} rounds')
    first = history[0]
    check(any(r['report']['registry']['other_servers'] == [] for r in first.values()), f'{mode}: some server must have started alone')
    assert_identical(history[1], mode)
    check(sorted(p.name for p in folder.iterdir()) == ['lobby.json', 'minigames.json', 'survival.json'], f'{mode}: registry folder holds one file per server')
    for name in SERVERS:
        exported = json.loads((folder / f'{name}.json').read_text(encoding='utf-8'))
        check(exported['server'] == name and {b['name'] for b in exported['blocks']} == OWN_BLOCKS[name]
              and {i['name'] for i in exported['items']} == OWN_BLOCKS[name] | OWN_ITEMS[name], f'{mode}: {name}.json must hold only its own content')
    # From then on restarts keep the fingerprint, and no server warns about the others.
    third = start(datas, f'{mode}-round3')
    assert_identical(third, mode)
    check(fingerprints(third) == fingerprints(history[1]), f'{mode}: a further restart must keep the fingerprint')
    for name, r in third.items():
        check(r['report']['registry']['mismatched'] == [] and 'These servers last started without' not in r['log'], f'{mode}: {name} still warns about other servers')
    code, output = tool(datas)
    check(code == 0 and 'Note:' not in output, f'{mode}: check_network.py must pass without notes:\n{output}')
    (base / 'check_network.txt').write_text(output, encoding='utf-8')
    print(f'PASS {mode}: identical item IDs, block definitions, state IDs and palettes on all servers; restarts keep them', flush=True)
    return datas, third


def run_late_content(datas, before):
    """README "Adding content later": restart the changed server first, then every other server."""
    (datas['survival'] / 'probe-input.json').write_text(json.dumps({'extra_items': [LATE_ITEM]}), encoding='utf-8')
    changed = start({'survival': datas['survival']}, 'late-survival')
    check(changed['survival']['report']['network_fingerprint'] != fingerprints(before)['lobby'], 'new content must change the fingerprint')
    check(changed['survival']['report']['items'][LATE_ITEM]['client_only'] is False, 'the late item is survival\'s own')
    check(sorted(changed['survival']['report']['registry']['mismatched']) == ['lobby', 'minigames'], 'survival must warn that the others lack its new content')
    check('These servers last started without this server\'s current content' in changed['survival']['log'], 'survival logs the warning')
    code, output = tool(datas)
    check(code == 1 and 'Item cnetlate:ticket_stub is not sent by lobby, minigames' in output, f'check_network.py must name the missing item:\n{output}')
    others = start({'lobby': datas['lobby'], 'minigames': datas['minigames']}, 'late-others')
    results = {'lobby': others['lobby'], 'survival': changed['survival'], 'minigames': others['minigames']}
    assert_identical(results, 'offsets', {LATE_ITEM: 'survival'})
    code, output = tool(datas)
    check(code == 0, f'check_network.py must pass after the other servers restarted:\n{output}')
    print('PASS offsets: an item added to survival later reaches lobby and minigames after they restart', flush=True)
    # Removing it again: the same order brings every server back to the earlier fingerprint.
    (datas['survival'] / 'probe-input.json').unlink()
    changed = start({'survival': datas['survival']}, 'removed-survival')
    others = start({'lobby': datas['lobby'], 'minigames': datas['minigames']}, 'removed-others')
    results = {'lobby': others['lobby'], 'survival': changed['survival'], 'minigames': others['minigames']}
    assert_identical(results, 'offsets')
    check(fingerprints(results) == fingerprints(before), 'removing the item must restore the earlier fingerprint')
    print('PASS offsets: removing it again restores the earlier fingerprint on every server', flush=True)


def run_decommission(datas):
    """README "Removing a server": its file must be deleted, or the others keep sending its content."""
    folder = datas['lobby'].parent / 'registry'
    kept = start({'lobby': datas['lobby']}, 'decommission-kept')
    check(kept['lobby']['report']['blocks']['cnet:score_panel']['client_only'], 'a stopped server\'s content stays while its file exists')
    (folder / 'minigames.json').unlink()
    results = start({'lobby': datas['lobby'], 'survival': datas['survival']}, 'decommission')
    check(len(set(fingerprints(results).values())) == 1, 'lobby and survival must agree without minigames')
    for name, r in results.items():
        check(set(r['report']['blocks']) == OWN_BLOCKS['lobby'] | OWN_BLOCKS['survival'], f'{name} must drop minigames\' blocks')
        check(set(r['report']['items']) == OWN_BLOCKS['lobby'] | OWN_BLOCKS['survival'] | OWN_ITEMS['lobby'] | OWN_ITEMS['survival'], f'{name} must drop minigames\' items')
    code, output = tool({'lobby': datas['lobby'], 'survival': datas['survival']})
    check(code == 0, f'check_network.py must pass for the remaining servers:\n{output}')
    print('PASS offsets: after deleting minigames.json and restarting, lobby and survival drop its content and agree', flush=True)


def run_without_folder():
    """README "Without the registry folder": every server sends only its own set."""
    base = work / 'no-registry'
    base.mkdir()
    # minigames names a folder that does not exist: Customies turns the registry off with an error.
    datas = prepare(base, {'lobby': None, 'survival': None, 'minigames': base / 'missing'}, False, plugin_data=True)
    results = start(datas, 'no-registry')
    check(f'Network registry disabled: Network registry folder does not exist: {base / "missing"}' in results['minigames']['log'], 'a missing folder must be logged')
    assert_self_consistent(results, 'offsets')
    reports = {name: r['report'] for name, r in results.items()}
    check(len(set(fingerprints(results).values())) == 3, 'without the folder the fingerprints differ')
    for name, report in reports.items():
        check(set(report['blocks']) == OWN_BLOCKS[name] and set(report['items']) == OWN_BLOCKS[name] | OWN_ITEMS[name], f'{name} must send only its own set')
        check(not any(e['client_only'] for e in [*report['blocks'].values(), *report['items'].values()]), f'{name} has no client-only content')
        check(report['registry']['other_servers'] == [], f'{name} reads no other server')
    # Shared items keep their IDs (they come from the identifier), but shared blocks get other block_id values and,
    # with offsets, other state network IDs, because each server numbers only its own blocks.
    for identifier in SHARED_ITEMS:
        check(len({r['items'][identifier]['id'] for r in reports.values()}) == 1, f'shared item {identifier} keeps its ID')
    differing = [i for i in SHARED_BLOCKS if len({json.dumps([r['blocks'][i]['block_id'], r['blocks'][i]['states']]) for r in reports.values()}) > 1]
    check(differing != [], 'without the folder shared blocks must differ between servers')
    check(len({r['palette'] for r in reports.values()}) == 3, 'without the folder the palettes differ')
    for name, data in datas.items():
        check((data / 'plugin_data/CustomiesNetwork/network-report.json').is_file() and not (data / 'plugins/CustomiesNetwork').exists(), f'{name}: plugin data must be in plugin_data/')
    code, output = tool(datas)
    check(code == 1 and 'is not sent by' in output, f'check_network.py must report missing content:\n{output}')
    code, output = tool({'nowhere': base / 'nowhere'})
    check(code == 2 and 'no network-report.json' in output, f'check_network.py must exit with 2 without a report:\n{output}')
    print(f'PASS no registry folder: fingerprints differ, other servers\' content is missing and shared blocks {sorted(differing)} differ', flush=True)


try:
    datas, converged = run_mode('offsets')
    run_late_content(datas, converged)
    run_decommission(datas)
    run_without_folder()
    if hashed_supported:
        run_mode('hashed')
    print(f'CustomiesNetwork server test passed: {checks} checks over ' + ('offset and hashed' if hashed_supported else 'offset')
          + ' block network IDs with three real servers; WaterdogPE and a Bedrock client were not run.')
except BaseException:
    print(f'Server folders kept for inspection: {work}', file=sys.stderr)
    raise
else:
    if args.keep:
        print('Server folders:', work)
    else:
        shutil.rmtree(work)
