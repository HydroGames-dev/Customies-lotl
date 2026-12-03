"""Compares what several Customies servers behind one proxy send clients.

Usage: python3 tools/check_network.py SERVER_DATA_FOLDER [SERVER_DATA_FOLDER ...]

Each argument is a server's data folder (the folder with server.properties) or a network-report.json file. The
CustomiesNetwork plugin writes that report at every startup to plugins/CustomiesNetwork/ (plugin_data/CustomiesNetwork/
when plugins.legacy-data-dir is off). The last "Network fingerprint" line of the folder's server.log is checked
against the report too.

Prints each server's network fingerprint and the network IDs of every custom item and block, then lists every
difference. Exits with 0 when all servers send identical custom definitions, 1 when they differ and 2 when a report
is missing or unreadable.
"""
from pathlib import Path
import argparse, json, re, sys

REPORT = 'network-report.json'
FINGERPRINT_LINE = re.compile(r'Network fingerprint ([0-9a-f]{64})\.')


def fail(message):
    print(message, file=sys.stderr)
    sys.exit(2)


def load(argument):
    path = Path(argument)
    if path.is_file():
        report_file, log = path, None
    else:
        candidates = [path / 'plugins/CustomiesNetwork' / REPORT, path / 'plugin_data/CustomiesNetwork' / REPORT]
        report_file = next((c for c in candidates if c.is_file()), None)
        if report_file is None:
            fail(f'{argument}: no {REPORT} in plugins/CustomiesNetwork or plugin_data/CustomiesNetwork. '
                             'Install CustomiesNetwork and start the server once.')
        log = path / 'server.log'
    try:
        report = json.loads(report_file.read_text(encoding='utf-8'))
    except (OSError, ValueError) as error:
        fail(f'{report_file}: cannot read the report: {error}')
    if report.get('format') != 1:
        fail(f'{report_file}: unknown report format; use the check_network.py of the same example version')
    logged = None
    if log is not None and log.is_file():
        found = FINGERPRINT_LINE.findall(log.read_text(encoding='utf-8', errors='replace'))
        logged = found[-1] if found else None
    name = report.get('server') or (path.name if path.is_dir() else path.parent.name)
    return name, report, logged


def cell(entry, key):
    if entry is None:
        return '-'
    return f"{entry[key]}{'*' if entry['client_only'] else ''}"


def table(rows, header):
    widths = [max(len(str(row[i])) for row in [header] + rows) for i in range(len(header))]
    for row in [header] + rows:
        print('  '.join(str(value).ljust(width) for value, width in zip(row, widths)).rstrip())


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('servers', nargs='+', help='server data folders or network-report.json files')
    args = parser.parse_args()
    servers = [load(argument) for argument in args.servers]
    names = [name for name, _, _ in servers]
    problems = []
    notes = []

    print('Servers')
    rows = []
    for name, report, logged in servers:
        own_blocks = sum(not b['client_only'] for b in report['blocks'].values())
        own_items = sum(not i['client_only'] for i in report['items'].values())
        rows.append([name, report['content_set'], report['protocol'], report['block_network_ids'], report['network_fingerprint'],
                     f"{own_blocks}+{len(report['blocks']) - own_blocks}", f"{own_items}+{len(report['items']) - own_items}"])
        if logged is not None and logged != report['network_fingerprint']:
            problems.append(f'{name}: server.log shows fingerprint {logged[:12]}, the report {report["network_fingerprint"][:12]}. '
                            'The report is from another startup; start the server again.')
        registry = report['registry']
        if registry['mismatched']:
            # Expected once after content changed: the other servers wrote their files before they saw this one.
            notes.append(f"{name}: when it started, the registry files of {', '.join(registry['mismatched'])} had another fingerprint. "
                         'If the fingerprints below still differ, restart those servers; otherwise restart this one to clear the warning.')
        if registry['skipped']:
            problems.append(f"{name}: Customies could not add {', '.join(registry['skipped'])}; see the \"Cannot add\" warnings in its log.")
    table(rows, ['server', 'set', 'protocol', 'block IDs', 'network fingerprint', 'blocks', 'items'])
    print('  (blocks and items: own + client-only content of other servers)')

    for key, label in (('protocol', 'protocols'), ('block_network_ids', 'block network ID modes'), ('network_fingerprint', 'network fingerprints')):
        values = {report[key] for _, report, _ in servers}
        if len(values) > 1:
            problems.append(f'Different {label}: ' + ', '.join(f'{name} {str(report[key])[:12]}' for name, report, _ in servers))

    print('\nItems: network ID per server (* = client-only, - = not sent)')
    identifiers = sorted({i for _, report, _ in servers for i in report['items']})
    rows = []
    for identifier in identifiers:
        entries = [report['items'].get(identifier) for _, report, _ in servers]
        rows.append([identifier] + [cell(entry, 'id') for entry in entries])
        missing = [name for name, entry in zip(names, entries) if entry is None]
        present = [entry for entry in entries if entry is not None]
        if missing:
            problems.append(f'Item {identifier} is not sent by {", ".join(missing)}')
        if len({entry['id'] for entry in present}) > 1:
            problems.append(f'Item {identifier} has different network IDs: ' + ', '.join(f'{n} {cell(e, "id")}' for n, e in zip(names, entries) if e))
        elif len({entry['definition'] for entry in present}) > 1:
            problems.append(f'Item {identifier} is defined differently (component NBT)')
    table(rows, ['identifier'] + names)

    print('\nBlocks: vanilla_block_data block_id per server (* = client-only, - = not sent)')
    identifiers = sorted({b for _, report, _ in servers for b in report['blocks']})
    rows = []
    for identifier in identifiers:
        entries = [report['blocks'].get(identifier) for _, report, _ in servers]
        present = [entry for entry in entries if entry is not None]
        states = present[0]['states'] if present else {}
        rows.append([identifier] + [cell(entry, 'block_id') for entry in entries] + [len(states), ' '.join(str(v) for v in list(states.values())[:4]) + (' ...' if len(states) > 4 else '')])
        missing = [name for name, entry in zip(names, entries) if entry is None]
        if missing:
            problems.append(f'Block {identifier} is not sent by {", ".join(missing)}')
        if len({entry['block_id'] for entry in present}) > 1:
            problems.append(f'Block {identifier} has different block_id values: ' + ', '.join(f'{n} {cell(e, "block_id")}' for n, e in zip(names, entries) if e))
        elif len({entry['definition'] for entry in present}) > 1:
            problems.append(f'Block {identifier} is defined differently (StartGame definition)')
        if len({json.dumps(entry['states'], sort_keys=True) for entry in present}) > 1:
            problems.append(f'Block {identifier} states have different network IDs')
    table(rows, ['identifier'] + names + ['states', 'state network IDs (first server)'])
    if len({report['palette'] for _, report, _ in servers}) > 1:
        problems.append('The block palettes differ (vanilla or custom network IDs)')

    print()
    for note in notes:
        print('Note: ' + note)
    if problems:
        print(f'MISMATCH: {len(problems)} problem(s). Players who switch between these servers see wrong items or blocks.')
        for problem in problems:
            print(' - ' + problem)
        return 1
    print(f'OK: {len(servers)} servers send identical custom definitions; network fingerprint {servers[0][1]["network_fingerprint"]}')
    return 0


if __name__ == '__main__':
    sys.exit(main())
