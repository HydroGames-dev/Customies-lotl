'use strict';
// Converts definitions/*.block.json with the website's JSON-to-PHP converter (website/authoring-lib.js) and
// writes the generated class and conversion report to converted/<Class>/. The output is committed unchanged.
//   node tools/convert.cjs           regenerate converted/
//   node tools/convert.cjs --check   exit 1 if converted/ differs from what the converter produces now
const fs = require('node:fs'), path = require('node:path');
const A = require('../../../website/authoring-lib.js');
const base = path.resolve(__dirname, '..');

// Definition file => PHP class name. The converter puts each class in namespace "content" + lowercase class name.
const DEFINITIONS = {
	'hoarfrost_spikes.block.json': 'HoarfrostSpikes',
	'hoarfrost_spikes_legacy.block.json': 'HoarfrostSpikesLegacy',
	'rime_bricks.block.json': 'RimeBricks',
	'powder_drift.block.json': 'PowderDrift'
};

const check = process.argv.includes('--check');
const stale = [];
for(const [file, className] of Object.entries(DEFINITIONS)){
	const source = fs.readFileSync(path.join(base, 'definitions', file), 'utf8');
	const result = A.convert(source, {className});
	const outputs = {
		[className + '.php']: result.files['src/' + className + '.php'],
		'conversion-report.json': result.files['conversion-report.json']
	};
	for(const [name, content] of Object.entries(outputs)){
		const target = path.join(base, 'converted', className, name);
		if(check){
			if(!fs.existsSync(target) || fs.readFileSync(target, 'utf8') !== content){ stale.push(path.relative(base, target)); }
			continue;
		}
		fs.mkdirSync(path.dirname(target), {recursive: true});
		fs.writeFileSync(target, content);
	}
	if(!check){ console.log(file + ' -> converted/' + className + ' (' + result.report.converted_components + ' components, ' + result.report.review.length + ' review notes)'); }
}
if(check){
	if(stale.length){
		console.error('Converter output differs from the committed files: ' + stale.join(', ') + '\nRun: node examples/CustomiesPreview/tools/convert.cjs');
		process.exit(1);
	}
	console.log('PASS: ' + Object.keys(DEFINITIONS).length + ' committed conversions match website/authoring-lib.js');
}
