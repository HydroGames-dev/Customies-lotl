"""Tests for the snapshot comparison in bds_data.py: python website/bds_data_test.py"""
from pathlib import Path
import json, shutil, sys, tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import bds_data

ROOT = Path(__file__).resolve().parents[1]
SNAPSHOTS = ROOT / 'tools/fetch-data/mc-versions'
failures = []


def check(ok, message):
    if not ok:
        failures.append(message)


# Lists of plain values are compared as multisets, keyed by type too.
check(bds_data.json_changes(['a', 'a', 'b'], ['a', 'b'], 'p') == ['`p`: removed `"a"`'], 'a dropped duplicate is a removal')
check(bds_data.json_changes([1], [True], 'p') == ['`p`: added `true`; removed `1`'], '1 becoming true is a change')
check(bds_data.json_changes(['a', 'b'], ['b', 'a'], 'p') == ['`p`: same values in another order'], 'reordering is reported as such')
check(bds_data.json_changes(['hot'], ['hot', 'cold'], 'p') == ['`p`: added `"cold"`'], 'a value added to a list is named')
check(bds_data.json_changes('a', 'b', 'p') == ['`p`: `"a"` → `"b"`'], 'short values show both sides')
check(bds_data.json_changes({'a': 1}, {'a': 1, 'b': 2}) == ['`b` added (`2`)'], 'added key')
check(bds_data.json_changes({'a': 1}, {}) == ['`a` removed (was `1`)'], 'removed key')
check(bds_data.json_changes({'a': {'b': 1}}, {'a': {'b': 2}}) == ['`a.b`: `1` → `2`'], 'nested change')

# A snapshot fetched without the JSON form (--formats nbt) must not break the comparison or the site build.
committed = sorted(p for p in SNAPSHOTS.iterdir() if bds_data.is_snapshot(p))
if len(committed) >= 2:
    with tempfile.TemporaryDirectory() as tmp:
        older, newer = committed[0], committed[-1]
        shutil.copytree(older, Path(tmp) / 'old')
        shutil.copytree(newer, Path(tmp) / 'new')
        shutil.rmtree(Path(tmp) / 'new/json')
        summary = json.loads((Path(tmp) / 'new/summary.json').read_text(encoding='utf-8'))
        summary['formats'] = ['nbt', 'snbt']
        (Path(tmp) / 'new/summary.json').write_text(json.dumps(summary), encoding='utf-8')
        found = sorted(bds_data.find_snapshots(Path(tmp), [Path(tmp)]), key=bds_data.version_key)
        try:
            text = bds_data.changes_section(found[0], found[1], {})
            check('Changes since the previous snapshot' in text, 'the comparison is written without JSON files')
        except FileNotFoundError as error:
            check(False, f'a snapshot without JSON files crashes the comparison: {error}')
    old, new = (bds_data.find_snapshots(ROOT, [p])[0] for p in (committed[0], committed[-1]))
    old, new = sorted([old, new], key=bds_data.version_key)
    forward, backward = bds_data.changes_section(old, new, {}), bds_data.changes_section(new, old, {})
    check('Changed values' in forward, 'the intro says only changed values of the world are left out')
    added = [line for line in forward.splitlines() if 'sent it for no' in line]
    removed = [line for line in backward.splitlines() if 'sends it for no' in line]
    check(all('Now in' in line for line in added), 'components a snapshot sends first say where they are now')
    check(bool(removed) == bool(added) and all('Was in' in line for line in removed), 'components a snapshot no longer sends say where they were')
else:
    print('SKIP: fewer than two committed snapshots')

if failures:
    print('FAIL:\n- ' + '\n- '.join(failures))
    sys.exit(1)
print('PASS: snapshot comparison: multiset lists, nested paths and snapshots without JSON files.')
