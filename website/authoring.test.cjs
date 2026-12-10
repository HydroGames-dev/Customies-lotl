'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),A=require('./authoring-lib.js');
const fixtures=[];
for(const [kind,presets] of [['block',['cube','cardinal','slab']],['item',['basic','food','durable','armor']]])for(const preset of presets){
  const className='Test'+preset[0].toUpperCase()+preset.slice(1),identifier='documentation:'+preset;
  const out=A.generate({kind,preset,className,identifier,name:'Prism '+preset,stack:['durable','armor'].includes(preset)?1:16});
  assert.match(out.files['plugin.yml'],/api: 5.51.0/);assert.match(out.files['src/ContentPlugin.php'],/newId\(\)/);assert.ok(!out.files['src/ContentPlugin.php'].includes('\\\\pocketmine'));
  assert.match(out.files['src/ContentPlugin.php'],/public function onLoad\(\)/);assert.doesNotMatch(out.files['src/ContentPlugin.php'],/function onEnable\(\)/);
  const manifest=JSON.parse(out.files['resource_pack/manifest.json']);assert.match(manifest.header.uuid,/^[0-9a-f-]{36}$/);assert.notEqual(manifest.header.uuid,manifest.modules[0].uuid);
  fixtures.push({kind,preset,className,identifier,...out});
}
const block={format_version:'1.26.60','minecraft:block':{description:{identifier:'documentation:converted','states':{'documentation:lit':[false,true]},traits:{'minecraft:placement_direction':{enabled_states:['minecraft:cardinal_direction']}}},components:{'minecraft:geometry':{identifier:'minecraft:geometry.full_block'},'minecraft:material_instances':{'*':{texture:'test',render_method:'alpha_test_single_sided',tint_method:'grass'}},'minecraft:collision_box':{min:[0,0,0],max:[8,8,16]},'minecraft:selection_box':{origin:[-8,0,-8],size:[16,8,16]},'minecraft:light_emission':0,'minecraft:light_dampening':2,'minecraft:friction':.4,'minecraft:display_name':{value:"Test 'quote' \\ slash"},'minecraft:custom_components':['untranslated:hook']},permutations:[{condition:"q.block_state('documentation:lit') == true",components:{'minecraft:light_emission':15,'minecraft:collision_box':false,'minecraft:selection_box':false}}]}};
let out=A.convert(block,{className:'ConvertedLamp'});assert.equal(out.report.state_combinations,8);assert.ok(out.report.review.some(s=>s.includes('custom_components')));fixtures.push({kind:'block',preset:'converted',className:'ConvertedLamp',identifier:'documentation:converted',...out});
const complex=structuredClone(block);complex['minecraft:block'].description.identifier='documentation:manual';complex['minecraft:block'].permutations[0].condition='q.time_of_day > 0.5';out=A.convert(complex,{className:'ManualLamp'});assert.ok(out.report.review.some(s=>s.includes('server evaluation')));
assert.ok(A.condition("!q.block_state('x:y') || (query.block_state('x:y') == 'yes' && 2 >= 1)",{'x:y':['yes','no']}));
assert.equal(A.condition("q.block_state('unknown:key') == 1",{}),null);assert.equal(A.condition('phpinfo()',{}),null);assert.equal(A.condition('true; exit',{}),null);
assert.deepEqual(A.visualize('{"collision":false,"selection":false}').collision,[]);
assert.deepEqual(A.bounds({origin:[0,0,-8],size:[8,8,8]}).local,[0,0,0,.5,.5,.5]);
let box=[0,0,0,.5,1,.5];for(let i=0;i<4;i++)box=A.rotate(box,'west');assert.deepEqual(box,[0,0,0,.5,1,.5]);
assert.equal(A.visualize('{"collision":[{"min":[0,0,0],"max":[16,24,16]}]}').collision[0][4],1.5);
for(const bad of ['{}','null','{"minecraft:block":{}}','{"minecraft:item":{},"minecraft:block":{}}'])assert.throws(()=>A.convert(bad));
for(const bad of ['class','Vector3','B','ContentPlugin',"X');exit();//",''] )assert.throws(()=>A.convert(block,{className:bad}));
assert.throws(()=>A.parse('['.repeat(34)+'0'+']'.repeat(34)),/depth/);
assert.throws(()=>A.parse('x'.repeat(131073)),/128/);
assert.throws(()=>A.parse('{"x":1e999}'),/finite/);
assert.throws(()=>A.convert(JSON.stringify({format_version:'1.21.60','minecraft:block':{description:{identifier:'demo:x'},components:{'minecraft:collision_box':{origin:[0,0,0],size:[-1,1,1]}}}})),e=>e.message==='components.minecraft:collision_box[0]: sizes must be positive.');
assert.throws(()=>A.parse('{"x":9007199254740993}'),/safely/);
assert.throws(()=>A.visualize('{"collision":{"min":[0,0,0],"max":[17,8,8]}}'),/bounds/);
assert.throws(()=>A.visualize('{"selection":[{},{}]}'),/single/);
assert.throws(()=>A.generate({kind:'item',preset:'armor',stack:64}),/stack size/);
assert.throws(()=>A.generate({identifier:'minecraft:stone'}),/namespace/);
assert.throws(()=>A.zip({'../evil.php':'bad'}),/Unsafe/);
const malicious=structuredClone(block);malicious['minecraft:block'].components['constructor']={};out=A.convert(malicious);assert.ok(out.report.review.some(s=>s.includes('constructor')));
const escaped=A.convert({'minecraft:item':{description:{identifier:'documentation:escaped'},components:{'minecraft:display_name':"'; phpinfo(); //",'minecraft:max_stack_size':16}}},{className:'EscapedContent'});fixtures.push({kind:'item',preset:'escaped',className:'EscapedContent',identifier:'documentation:escaped',...escaped});
const nativeSamples={block:{friction:.4,light_emission:3,light_dampening:2,display_name:'Adapters',collision_box:[{min:[0,0,0],max:[16,8,16]}],selection_box:true,geometry:'minecraft:geometry.full_block',material_instances:{'*':{texture:'test'}},transformation:{rotation:[0,90,0]},destructible_by_mining:{seconds_to_destroy:1},destructible_by_explosion:{explosion_resistance:2},map_color:'#334455',flammable:{catch_chance_modifier:5,destroy_chance_modifier:20,lava_flammable:true},movable:{movement_type:'immovable'},block_entity:{dynamic_properties:true,container:{slot_count:9,title:'Container'},entity_storage:true},crafting_table:{crafting_tags:['crafting_table'],table_name:'Table'},replaceable:{},flower_pottable:{},entity_fall_on:{minimum_fall_distance:2},redstone_conductivity:{redstone_conductor:true,allows_wire_to_step_down:false}},item:{max_stack_size:16,damage:4,fuel:{duration:10},swing_duration:.4,storage_weight_limit:64,display_name:{value:'Adapters'},allow_off_hand:true,can_destroy_in_creative:true,glint:true,hand_equipped:true,liquid_clipped:false,should_despawn:true,stacked_by_data:false,icon:{textures:{default:'test',dyed:'test_dyed'}},enchantable:{slot:'all',value:12},cooldown:{category:'test',duration:2,type:'use'},digger:{use_efficiency:true,destroy_speeds:[]},use_animation:'eat',use_modifiers:{use_duration:1.6,movement_modifier:.35},swing_sounds:{attack_hit:'attack.strong'},rarity:'rare',fire_resistant:{}}};
for(const [kind,sample] of Object.entries(nativeSamples)){
  const className=kind==='block'?'BlockAdapters':'ItemAdapters',identifier='documentation:'+kind+'_adapters';
  const converted=A.convert({['minecraft:'+kind]:{description:{identifier},components:Object.fromEntries(Object.entries(sample).map(([k,v])=>['minecraft:'+k,v]))}},{className});
  fixtures.push({kind,preset:'adapters',className,identifier,...converted});
}
assert.ok(Object.values(fixtures.find(f=>f.preset==='adapters'&&f.kind==='block').files).some(s=>typeof s==='string'&&s.includes('new B\\RedstoneConductivityComponent(true, false)')),'redstone conductivity adapter keeps both flags');
const serverOnlyNames=['vibration_properties','neighbor_change','enchantment_power_transmitter','jukebox_playlist_source'];
const serverOnly=A.convert({'format_version':'1.26.60','minecraft:block':{description:{identifier:'documentation:server_only'},components:{'minecraft:geometry':'minecraft:geometry.full_block','minecraft:vibration_properties':{dampen_vibrations:true,occlude_vibrations:true},'minecraft:neighbor_change':{neighbor_directions:['up','down']},'minecraft:enchantment_power_transmitter':true,'minecraft:jukebox_playlist_source':{}}}},{className:'ServerOnly'});
for(const name of serverOnlyNames){assert.ok(serverOnly.report.review.some(s=>s.includes('minecraft:'+name)&&!s.includes('no safe adapter')),name+' needs specific migration guidance');assert.ok(!Object.values(serverOnly.files).some(s=>typeof s==='string'&&s.includes('minecraft:'+name)&&s.includes('<?php')),name+' must not be sent to clients');}
fixtures.push({kind:'block',preset:'server_only',className:'ServerOnly',identifier:'documentation:server_only',...serverOnly});
const ticks=A.convert({'format_version':'1.26.70','minecraft:block':{description:{identifier:'documentation:mining_time'},components:{'minecraft:geometry':'minecraft:geometry.full_block','minecraft:destructible_by_mining':{base_time_to_destroy:1.5}}}},{className:'MiningTime'});
assert.ok(Object.values(ticks.files).some(s=>typeof s==='string'&&s.includes('new B\\DestructibleByMiningComponent(1.5)')),'1.26.70 base_time_to_destroy must be sent unchanged');assert.ok(ticks.report.review.some(s=>s.includes('base_time_to_destroy')&&s.includes('unchanged')),'the pass-through must be reported');
assert.throws(()=>A.convert({'minecraft:block':{description:{identifier:'documentation:mining_both'},components:{'minecraft:destructible_by_mining':{base_time_to_destroy:30,seconds_to_destroy:1}}}},{className:'MiningBoth'}),/either seconds_to_destroy or base_time_to_destroy/);
fixtures.push({kind:'block',preset:'mining_time',className:'MiningTime',identifier:'documentation:mining_time',...ticks});
// Format 1.26.70: 32 collision boxes, named shapes, min/max boxes and container show_ui_on_interaction.
const slab=i=>({min:[0,i/4,0],max:[16,i/4+.25,16]}),modernBlock=(components,format='1.26.70')=>({format_version:format,'minecraft:block':{description:{identifier:'documentation:modern'},components:{'minecraft:geometry':'minecraft:geometry.full_block',...components}}});
const php=r=>Object.values(r.files).filter(s=>typeof s==='string').join('\n');
let modern=A.convert(modernBlock({'minecraft:collision_box':Array.from({length:32},(_,i)=>slab(i))}),{className:'ThirtyTwoBoxes'});
assert.equal((php(modern).match(/Box::fromMinMax/g)||[]).length,32,'format 1.26.70 accepts 32 collision boxes');assert.ok(modern.report.review.some(s=>s.includes('1.26.70 or later host')),'more than 16 boxes must name the host requirement');
assert.throws(()=>A.convert(modernBlock({'minecraft:collision_box':Array.from({length:33},(_,i)=>slab(i%32))}),{className:'TooMany'}),/at most 32 boxes/);
assert.throws(()=>A.convert(modernBlock({'minecraft:collision_box':Array.from({length:17},(_,i)=>slab(i))},'1.26.60'),{className:'TooManyOld'}),/at most 16 boxes on Bedrock 26.60/);
modern=A.convert(modernBlock({'minecraft:collision_box':'minecraft:empty','minecraft:selection_box':true,'minecraft:block_entity':{container:{slot_count:9,show_ui_on_interaction:false}}}),{className:'ModernShapes'});
assert.ok(php(modern).includes('new B\\CollisionBoxComponent(false)'),'minecraft:empty disables collision');assert.ok(modern.report.review.some(s=>s.includes('VoxelShape experiment')),'the experiment requirement of named shapes is reported');assert.ok(php(modern).includes('new B\\BlockEntityComponent(false, 9, false, null, false)'),'show_ui_on_interaction: false is converted');
assert.ok(modern.report.review.some(s=>s.includes('show_ui_on_interaction')),'the client-version limit of show_ui_on_interaction is reported');assert.ok(/recalculateCollisionBoxes\(\): array \{\n\s+\$result = \[\];/.test(php(modern)),'minecraft:empty also clears the server collision boxes');
fixtures.push({kind:'block',preset:'format_1_26_70',className:'ModernShapes',identifier:'documentation:modern',...modern});
assert.ok(php(A.convert(modernBlock({'minecraft:collision_box':'minecraft:unit_cube'}),{className:'UnitCube'})).includes('Box::fromMinMax(new Vector3(0, 0, 0), new Vector3(16, 16, 16))'),'minecraft:unit_cube is a full box');
assert.throws(()=>A.convert(modernBlock({'minecraft:collision_box':'minecraft:unit_cube'},'1.26.60'),{className:'OldShape'}),/format_version 1.26.70/);
assert.throws(()=>A.convert(modernBlock({'minecraft:collision_box':'documentation:voxel'}),{className:'Voxel'}),/VoxelShape/);
assert.throws(()=>A.convert(modernBlock({'minecraft:block_entity':{container:{slot_count:9,show_ui_on_interaction:'no'}}}),{className:'BadUi'}),/true or false/);
assert.ok(A.convert(modernBlock({'minecraft:collision_box':[{origin:[-8,0,-8],size:[16,8,16]}]}),{className:'OldFields'}).report.review.some(s=>s.includes('use min/max')),'origin/size in a 1.26.70 file is reported');
// Format 1.26.70 items default minimum_critical_power to -1 (no critical hits); earlier formats default to 0.
const projectileItem=(format,projectile)=>({format_version:format,'minecraft:item':{description:{identifier:'documentation:dart'},components:{'minecraft:icon':'documentation_dart','minecraft:projectile':projectile}}});
let dart=A.convert(projectileItem('1.26.70',{projectile_entity:'minecraft:arrow'}),{className:'ModernDart'});
assert.ok(php(dart).includes("new I\\ProjectileComponent(I\\ProjectileComponent::NO_CRITICAL_HITS, 'minecraft:arrow')"),'format 1.26.70 projectiles default to no critical hits');assert.ok(dart.report.review.some(s=>s.includes('default -1')),'the 1.26.70 default is reported');
fixtures.push({kind:'item',preset:'format_1_26_70_projectile',className:'ModernDart',identifier:'documentation:dart',expectedStack:64,...dart});
assert.ok(php(A.convert(projectileItem('1.26.60',{projectile_entity:'minecraft:arrow'}),{className:'OldDart'})).includes("new I\\ProjectileComponent(0, 'minecraft:arrow')"),'earlier formats keep the 0 default');
assert.ok(php(A.convert(projectileItem('1.26.70',{projectile_entity:'minecraft:arrow',minimum_critical_power:.5}),{className:'CritDart'})).includes("new I\\ProjectileComponent(0.5, 'minecraft:arrow')"),'an explicit power is kept');
assert.throws(()=>A.convert(projectileItem('1.26.70',{minimum_critical_power:.5}),{className:'NoEntity'}),/expected a string/);
// The generator writes format 1.26.70 definitions with base_time_to_destroy.
const generated=JSON.parse(A.generate({kind:'block',preset:'cube',className:'GeneratedModern',identifier:'documentation:generated',hardness:2}).files['source.json']);
assert.equal(generated.format_version,'1.26.70');assert.deepEqual(generated['minecraft:block'].components['minecraft:destructible_by_mining'],{base_time_to_destroy:3});
const archive=A.zip({'hello.txt':'Prism ◆\n','src/Test.php':'<?php\n'});assert.equal(new DataView(archive.buffer).getUint32(0,true),0x04034b50);
const rotation={'format_version':'1.26.60','minecraft:block':{description:{identifier:'documentation:rotated',traits:{'minecraft:placement_direction':{enabled_states:['minecraft:cardinal_direction']}}},components:{'minecraft:geometry':'minecraft:geometry.full_block','minecraft:collision_box':{min:[0,0,0],max:[4,8,12]},'minecraft:selection_box':{min:[0,0,0],max:[4,8,12]}},permutations:['north','west','south','east'].map((d,i)=>({condition:"q.block_state('minecraft:cardinal_direction') == '"+d+"'",components:{'minecraft:transformation':{rotation:[0,i*90,0]}}}))}};
const rotated=A.convert(rotation,{className:'RotatedShape'});assert.ok(Array.isArray(JSON.parse(rotated.files['source.json'])['minecraft:block'].components['minecraft:collision_box']));assert.ok(rotated.report.review.some(s=>s.includes('normalized legacy')));fixtures.push({kind:'block',preset:'rotation',className:'RotatedShape',identifier:'documentation:rotated',...rotated});
for(const options of [{kind:'item',preset:'food',className:'ConfiguredFood',identifier:'documentation:configured_food',stack:16,nutrition:10,saturation:.9,lore:'A $& treat'},{kind:'item',preset:'armor',className:'ConfiguredArmor',identifier:'documentation:configured_armor',stack:1,durability:512,slot:'slot.armor.chest',protection:8,lore:"A 'quoted' chestplate"},{kind:'block',preset:'slab',className:'ConfiguredSlab',identifier:'documentation:configured_slab',hardness:2,light:9,lore:'A luminous slab'}]){fixtures.push({...options,preset:'configured',expectedStack:options.stack??16,configuration:options,...A.generate(options)});}
assert.throws(()=>A.generate({kind:'item',preset:'food',nutrition:101}),/nutrition/);
assert.throws(()=>A.generate({kind:'block',preset:'cube',hardness:-1}),/hardness/);
const shapes=JSON.parse(fs.readFileSync(path.join(__dirname,'shape-fixtures.json'),'utf8'));assert.equal(shapes.length,40);
function occupancy(boxes){return [.25,.75].flatMap(x=>[.25,.75].flatMap(y=>[.25,.75].map(z=>boxes.some(([a,b,c,d,e,f])=>x>a&&x<d&&y>b&&y<e&&z>c&&z<f))));}
for(const f of shapes){assert.deepEqual(occupancy(f.client),occupancy(f.server));assert.deepEqual(occupancy(f.server),occupancy(f.vanilla));}
// Geometry texture checker: stretched/out-of-texture UVs, z-fighting faces, flat cubes and block size limits.
const geo=(cubes,description={})=>({format_version:'1.12.0','minecraft:geometry':[{description:{identifier:'geometry.test',texture_width:16,texture_height:16,...description},bones:[{name:'root',pivot:[0,0,0],cubes}]}]});
const full=f=>({uv:[0,0],uv_size:[16,16],...f});
assert.deepEqual(A.faceUv('north',[-8,0,-8],[16,16,16]),{uv:[0,0],uv_size:[16,16]});
assert.deepEqual(A.faceUv('up',[-8,0,-8],[16,16,16]),{uv:[16,16],uv_size:[-16,-16]},'up faces are written flipped, as Blockbench does');
assert.deepEqual(A.faceUv('north',[-5,0,-5],[10,8,10]),{uv:[3,8],uv_size:[10,8]},'a face samples the texture where it sits in the block');
let model=A.checkModel(JSON.stringify(geo([{origin:[-5,0,-5],size:[10,16,10],uv:Object.fromEntries(['north','south','east','west','up','down'].map(f=>[f,full({})]))}])),{fileName:'C:\\pack\\models\\blocks\\pillar.geo.json'});
assert.equal(model.report.before.warnings,6,'a full texture on 10-pixel faces is squeezed on six faces');
assert.ok(model.report.findings[0].message.includes('1.6× squeezed'));
assert.equal(model.report.after.warnings+model.report.after.errors,0,'repair maps one texel per pixel');
const pillar=JSON.parse(model.files['fixed/pillar.geo.json']);assert.deepEqual(pillar['minecraft:geometry'][0].bones[0].cubes[0].uv.north,{uv:[3,0],uv_size:[10,16]});
assert.ok(Object.keys(model.files).every(name=>!name.includes('\\')&&!name.includes('..')),'output names are sanitised');
model=A.checkModel(geo([{origin:[-8,0,-8],size:[16,16,16],uv:{north:{uv:[8,0],uv_size:[16,16]}}}]),{repair:false});
assert.equal(model.report.before.errors,1,'UVs outside the texture bleed into neighbouring atlas textures');assert.equal(Object.keys(model.files).length,1,'repair:false writes only the report');
model=A.checkModel(geo([{origin:[-8,0,-8],size:[16,8,16],uv:{up:{uv:[16,16],uv_size:[-16,-16]},north:full({uv:[0,8],uv_size:[16,8]})}},{origin:[-4,0,-8],size:[8,8,8],uv:{north:{uv:[4,8],uv_size:[8,8]}}}]));
assert.equal(model.report.before.warnings,1,'a covered coplanar face z-fights');assert.ok(model.report.changes.some(c=>c.includes('covered by')));assert.equal(model.report.after.warnings,0);
assert.equal(JSON.parse(Object.entries(model.files).find(([k])=>k.startsWith('fixed/'))[1])['minecraft:geometry'][0].bones[0].cubes.length,1,'a cube without faces is removed');
model=A.checkModel(geo([{origin:[-8,0,-8],size:[12,8,16],uv:{north:{uv:[4,8],uv_size:[12,8]}}},{origin:[-4,0,-8],size:[12,8,8],uv:{north:{uv:[0,8],uv_size:[12,8]}}}]));
assert.equal(model.report.before.errors,1,'partial coplanar overlaps are reported');assert.equal(model.report.after.errors,1,'partial overlaps need a geometry change, not a UV repair');
model=A.checkModel(geo([{origin:[-5,0,0],size:[10,12,0],pivot:[0,0,0],rotation:[0,45,0],uv:{north:{uv:[3,4],uv_size:[10,12]},south:{uv:[3,4],uv_size:[10,12]},east:{uv:[0,0],uv_size:[0,12]}}}]));
assert.ok(model.report.findings.some(f=>f.message.includes('Zero-area'))&&model.report.findings.some(f=>f.message.includes('back-to-back')||f.message.includes('Flat cube')),'flat cross planes keep one face');
assert.deepEqual(Object.keys(JSON.parse(model.files['fixed/model.geo.json'])['minecraft:geometry'][0].bones[0].cubes[0].uv),['north']);
assert.ok(!model.report.findings.some(f=>f.message.includes('base block')),'flat planes inside the block are valid');
model=A.checkModel(geo([{origin:[-8,0,-8],size:[16,16,16],uv:[0,0]}]));
assert.equal(model.report.before.errors,1,'box UV of a 16 cube needs 64×32 texels');assert.equal(Object.keys(JSON.parse(model.files['fixed/model.geo.json'])['minecraft:geometry'][0].bones[0].cubes[0].uv).length,6,'block box UV becomes per-face UV');
model=A.checkModel(geo([{origin:[-4,0,-2],size:[8,12,4],uv:[0,0]},{origin:[-4,0,-2],size:[8,12,4],uv:[16,0]}],{texture_width:64,texture_height:64}),{mode:'entity'});
assert.equal(model.report.before.warnings,6,'identical cubes z-fight on all six faces');assert.ok(model.report.changes.some(c=>c.startsWith('Skipped')),'entity box UVs are artwork layouts and are not rewritten');assert.ok(!model.files['fixed/model.geo.json']);
model=A.checkModel(geo([{origin:[-8,0,-8],size:[16,40,16],uv:{north:{uv:[0,0],uv_size:[16,16]}}}]),{repair:false});assert.ok(model.report.findings.some(f=>f.level==='error'&&f.message.includes('30 × 30 × 30')));
model=A.checkModel(geo([{origin:[20,0,-8],size:[4,4,4],uv:{north:{uv:[0,12],uv_size:[4,4]}}}]),{repair:false});assert.ok(model.report.findings.some(f=>f.message.includes('base block')),'a model must overlap the base block');
model=A.checkModel({format_version:'1.8.0','geometry.legacy':{texturewidth:64,textureheight:32,bones:[{name:'body',cubes:[{origin:[-4,0,-2],size:[8,12,4],uv:[0,0]}]}]}},{mode:'entity'});assert.equal(model.report.stats.cubes,1,'legacy geometry is read');
for(const bad of ['{}','{"minecraft:geometry":{}}','{"minecraft:geometry":[{"bones":[{"cubes":[{"size":[1,2]}]}]}]}'])assert.throws(()=>A.checkModel(bad));
// The Showcase pack must stay clean: every block and gear model passes without warnings.
const showcaseModels=path.join(__dirname,'../examples/CustomiesShowcase/resource_pack/models');
for(const [folder,mode] of [['blocks','block'],['entity','entity']])for(const file of fs.readdirSync(path.join(showcaseModels,folder))){
  const r=A.checkModel(fs.readFileSync(path.join(showcaseModels,folder,file),'utf8'),{mode,repair:false});assert.equal(r.report.before.errors+r.report.before.warnings,0,file+': '+JSON.stringify(r.report.findings[0]));
}
if(process.argv[2]==='--fixtures'){fs.mkdirSync(path.dirname(process.argv[3]),{recursive:true});fs.writeFileSync(process.argv[3],JSON.stringify(fixtures,null,2));fs.writeFileSync(path.join(path.dirname(process.argv[3]),'authoring-test.zip'),archive);}
console.log('PASS: 7 generator patterns, native conversion, safe PHP strings, state/permutation handling, input limits, ZIP, 40 tested rotation fixtures and the geometry texture checker (Showcase models clean).');
