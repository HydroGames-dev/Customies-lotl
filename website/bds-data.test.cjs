// Checks the Bedrock data explorer helpers against every snapshot the site build published.
// Run after website/build.py: node website/bds-data.test.cjs [website/dist]
'use strict';
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { rows, filterRows, hexdump, snbtParts, preview, size } = require('./bds-data.js');

const dist = path.resolve(process.argv[2] || path.join(__dirname, 'dist'));
const base = path.join(dist, 'data/bds');
const versions = JSON.parse(fs.readFileSync(path.join(base, 'versions.json'), 'utf8'));
assert(versions.length > 0, 'no snapshot published; run website/build.py first');

let lines = 0;
for (const { label } of versions) {
  const folder = path.join(base, label);
  const data = JSON.parse(fs.readFileSync(path.join(folder, 'explorer.json'), 'utf8'));
  const counts = data.summary.counts;
  const items = rows(data, 'items');
  assert.strictEqual(items.length, counts.items, `${label}: item rows`);
  assert.strictEqual(filterRows(items, '', true).length, counts.items_with_data, `${label}: items with data`);
  assert.strictEqual(rows(data, 'blocks').length, counts.blocks, `${label}: block rows`);
  assert(rows(data, 'entities').length >= counts.entities, `${label}: entity rows`);
  assert.strictEqual(rows(data, 'packets').length, counts.packets, `${label}: packet rows`);
  for (const row of rows(data, 'files')) assert(fs.existsSync(path.join(folder, row.path)), `${label}: ${row.path} missing`);

  // Filtering by component name finds exactly the items whose data has that component.
  const food = filterRows(items, 'minecraft:food', true);
  for (const row of food) {
    const value = JSON.parse(fs.readFileSync(path.join(folder, 'json', row.file + '.json'), 'utf8'));
    assert('minecraft:food' in value.components, `${label}: ${row.id} matched food without the component`);
  }
  assert.strictEqual(filterRows(items, 'no such component anywhere', false).length, 0);

  for (const row of [...items.filter(r => r.file), ...rows(data, 'blocks'), ...rows(data, 'entities').filter(r => r.file)]) {
    for (const [index, form, ext] of [[0, 'json', 'json'], [1, 'nbt', 'nbt'], [2, 'snbt', 'snbt']]) {
      if (!data.formats.includes(form)) continue;
      const file = path.join(folder, form, `${row.file}.${ext}`);
      assert.strictEqual(fs.statSync(file).size, row.sizes[index], `${label}: size of ${form}/${row.file}`);
    }
    if (data.formats.includes('nbt')) {
      const bytes = fs.readFileSync(path.join(folder, 'nbt', row.file + '.nbt'));
      const dump = hexdump(new Uint8Array(bytes));
      assert(dump.startsWith('00000000  0a '), `${label}: ${row.file}.nbt does not start with a compound tag`);
      assert.strictEqual(dump.split('\n').length, Math.ceil(Math.min(bytes.length, 4096) / 16));
    }
    if (data.formats.includes('snbt')) {
      for (const line of fs.readFileSync(path.join(folder, 'snbt', row.file + '.snbt'), 'utf8').split('\n')) {
        const [value, comment] = snbtParts(line);
        assert.strictEqual(value + comment, line, 'snbtParts must keep every character');
        const typed = / \/\/ (Byte|Short|Int|Long|Float|Double|String|Compound|ByteArray|IntArray|LongArray|List<\w+>)$/.exec(line);
        if (typed) assert.strictEqual(comment, ' // ' + typed[1], `${label}: type comment not found in "${line}"`);
        lines++;
      }
    }
  }
}

assert.deepStrictEqual(snbtParts('  nutrition: 4, // Int'), ['  nutrition: 4,', ' // Int']);
assert.deepStrictEqual(snbtParts('  tags: [ // List<String>'), ['  tags: [', ' // List<String>']);
assert.deepStrictEqual(snbtParts('  name: "a // b"'), ['  name: "a // b"', '']);
assert.deepStrictEqual(snbtParts('// item minecraft:apple'), ['', '// item minecraft:apple']);
assert.strictEqual(preview({ RecipeID: 'minecraft:barrel', Width: 3 }), 'minecraft:barrel');
assert.strictEqual(preview([1, 2, 3]), '[1,2,3]');
assert.strictEqual(preview({ a: 1, b: { c: 2 } }), '');
assert.strictEqual(size(1536), '1.5 KB');
assert.strictEqual(hexdump(new Uint8Array([0x0a, 0x41, 0x00])), `00000000  ${'0a 41 00'.padEnd(47)}  |.A.|`);
console.log(`PASS: Bedrock data explorer helpers on ${versions.length} published snapshot(s): rows match summary.json, component filters, file sizes, NBT hex dumps and ${lines} SNBT lines.`);
